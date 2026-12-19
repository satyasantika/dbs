<?php

namespace Tests\Feature;

use App\Models\ExaminerUnavailability;
use App\Services\Examination\ExamScheduleConflictDetector;
use App\Support\Schedule\ScheduleConflict;
use App\Support\Schedule\ScheduleEntry;
use Tests\TestCase;

class ExamScheduleConflictDetectorTest extends TestCase
{
    public function test_dosen_sama_di_dua_rencana_slot_sama_ruang_berbeda_satu_bentrok_dosen_merah(): void
    {
        $conflicts = $this->detect([
            $this->entry('plan', 1, 2, '1', ['examiner1_id' => 10]),
            $this->entry('plan', 2, 2, '2', ['examiner2_id' => 10]),
        ]);

        $this->assertCount(1, $conflicts);
        $this->assertSame('dosen', $conflicts[0]->kind);
        $this->assertSame('red', $conflicts[0]->severity);
        $this->assertSame(10, $conflicts[0]->userId);
        $this->assertEqualsCanonicalizing(['plan:1', 'plan:2'], $conflicts[0]->entryKeys);
        $this->assertStringContainsString('Pak Sepuluh', $conflicts[0]->message);
    }

    public function test_ruang_sama_slot_sama_bentrok_ruang(): void
    {
        $conflicts = $this->detect([
            $this->entry('plan', 1, 3, '2', ['examiner1_id' => 10]),
            $this->entry('plan', 2, 3, '2', ['examiner1_id' => 11]),
        ]);

        $this->assertSame(['room'], $this->kinds($conflicts));
        $this->assertSame('red', $conflicts[0]->severity);
        $this->assertNull($conflicts[0]->userId);
    }

    public function test_dua_ujian_daring_slot_sama_tanpa_dosen_sama_tidak_bentrok(): void
    {
        $conflicts = $this->detect([
            $this->entry('plan', 1, 3, null, ['examiner1_id' => 10]),
            $this->entry('plan', 2, 3, null, ['examiner1_id' => 11]),
        ]);

        $this->assertSame([], $conflicts);
    }

    public function test_satu_daring_satu_ber_ruang_tidak_bentrok_ruang_tetapi_dosen_tetap_diperiksa(): void
    {
        $conflicts = $this->detect([
            $this->entry('plan', 1, 3, null, ['examiner1_id' => 10]),
            $this->entry('plan', 2, 3, '1', ['examiner1_id' => 10]),
        ]);

        $this->assertSame(['dosen'], $this->kinds($conflicts));
    }

    public function test_slot_berbeda_tidak_bentrok(): void
    {
        $conflicts = $this->detect([
            $this->entry('plan', 1, 2, '1', ['examiner1_id' => 10]),
            $this->entry('plan', 2, 3, '1', ['examiner1_id' => 10]),
        ]);

        $this->assertSame([], $conflicts);
    }

    public function test_rencana_lawan_sintesys_merah_bila_segar_kuning_bila_usang(): void
    {
        $entries = [
            $this->entry('plan', 1, 2, '1', ['examiner1_id' => 10]),
            $this->entry('sintesys', 5, 2, '1', ['guide1_id' => 10]),
        ];

        $fresh = (new ExamScheduleConflictDetector)->detect($entries, [], true);
        $stale = (new ExamScheduleConflictDetector)->detect($entries, [], false);

        $this->assertSame(['dosen', 'room'], $this->kinds($fresh));
        $this->assertSame(['red', 'red'], array_map(fn (ScheduleConflict $c) => $c->severity, $fresh));
        $this->assertSame(['dosen', 'room'], $this->kinds($stale));
        $this->assertSame(['yellow', 'yellow'], array_map(fn (ScheduleConflict $c) => $c->severity, $stale));
    }

    public function test_rencana_lawan_rencana_tetap_merah_walau_sintesys_usang(): void
    {
        $conflicts = (new ExamScheduleConflictDetector)->detect([
            $this->entry('plan', 1, 2, '1', ['examiner1_id' => 10]),
            $this->entry('plan', 2, 2, '2', ['examiner1_id' => 10]),
        ], [], false);

        $this->assertSame('red', $conflicts[0]->severity);
    }

    public function test_dosen_berhalangan_pada_slot_tercakup_dan_di_luar_rentang_aman(): void
    {
        $unavailable = new ExaminerUnavailability(['user_id' => 10, 'slot_from' => 2, 'slot_to' => 3]);

        $inside = $this->detect([$this->entry('plan', 1, 3, '1', ['examiner1_id' => 10])], [$unavailable], false);
        $outside = $this->detect([$this->entry('plan', 1, 4, '1', ['examiner1_id' => 10])], [$unavailable]);

        $this->assertSame(['unavailable'], $this->kinds($inside));
        $this->assertSame('red', $inside[0]->severity);
        $this->assertSame(10, $inside[0]->userId);
        $this->assertSame(['plan:1'], $inside[0]->entryKeys);
        $this->assertSame([], $outside);
    }

    public function test_sintesys_berhalangan_mengikuti_kesegaran(): void
    {
        $unavailable = new ExaminerUnavailability(['user_id' => 10, 'slot_from' => 2, 'slot_to' => 3]);
        $entry = $this->entry('sintesys', 1, 3, '1', ['examiner1_id' => 10]);

        $stale = $this->detect([$entry], [$unavailable], false);
        $fresh = $this->detect([$entry], [$unavailable], true);

        $this->assertSame(['unavailable'], $this->kinds($stale));
        $this->assertSame('yellow', $stale[0]->severity);
        $this->assertSame(['sintesys:1'], $stale[0]->entryKeys);
        $this->assertSame('red', $fresh[0]->severity);
    }

    public function test_berhalangan_sehari_penuh_mencakup_semua_slot(): void
    {
        $unavailable = new ExaminerUnavailability(['user_id' => 10, 'slot_from' => null, 'slot_to' => null]);

        $conflicts = $this->detect([
            $this->entry('plan', 1, 1, '1', ['examiner1_id' => 10]),
            $this->entry('plan', 2, 8, '1', ['guide2_id' => 10]),
        ], [$unavailable]);

        $this->assertSame(['unavailable', 'unavailable'], $this->kinds($conflicts));
    }

    public function test_entri_di_luar_semua_slot_hanya_tercakup_berhalangan_sehari_penuh(): void
    {
        $entry = $this->entry('sintesys', 1, null, '1', ['examiner1_id' => 10], time: '12:20', offGrid: true);

        $full = $this->detect([$entry], [new ExaminerUnavailability(['user_id' => 10, 'slot_from' => null])]);
        $range = $this->detect([$entry], [new ExaminerUnavailability(['user_id' => 10, 'slot_from' => 1, 'slot_to' => 8])]);

        $this->assertSame(['unavailable'], $this->kinds($full));
        $this->assertSame([], $range);
    }

    public function test_dosen_berhalangan_lain_tidak_memicu_bentrok(): void
    {
        $unavailable = new ExaminerUnavailability(['user_id' => 99, 'slot_from' => null]);

        $this->assertSame([], $this->detect([$this->entry('plan', 1, 1, '1', ['examiner1_id' => 10])], [$unavailable]));
    }

    public function test_pembimbing_sekaligus_penguji_hanya_dual_role_warning(): void
    {
        $conflicts = $this->detect([
            $this->entry('plan', 1, 2, '1', ['examiner1_id' => 10, 'guide1_id' => 10, 'examiner2_id' => 11]),
        ]);

        $this->assertCount(1, $conflicts);
        $this->assertSame('dual_role', $conflicts[0]->kind);
        $this->assertSame('warning', $conflicts[0]->severity);
        $this->assertSame(10, $conflicts[0]->userId);
        $this->assertSame(['plan:1'], $conflicts[0]->entryKeys);
    }

    public function test_dual_role_dihitung_sekali_saat_bentrok_dengan_entri_lain(): void
    {
        $conflicts = $this->detect([
            $this->entry('plan', 1, 2, '1', ['examiner1_id' => 10, 'guide1_id' => 10]),
            $this->entry('plan', 2, 2, '2', ['examiner3_id' => 10]),
        ]);

        $this->assertSame(['dual_role', 'dosen'], $this->kinds($conflicts));
    }

    public function test_entri_dipindah_di_sintesys_diabaikan(): void
    {
        $unavailable = new ExaminerUnavailability(['user_id' => 10, 'slot_from' => null]);

        $conflicts = $this->detect([
            $this->entry('plan', 1, 2, '1', ['examiner1_id' => 11]),
            $this->entry('sintesys', 2, 2, '1', ['examiner1_id' => 11, 'guide1_id' => 10, 'guide2_id' => 10], moved: true),
        ], [$unavailable]);

        $this->assertSame([], $conflicts);
    }

    public function test_dua_entri_slot_null_jam_sama_dosen_sama_bentrok_dosen(): void
    {
        $conflicts = $this->detect([
            $this->entry('sintesys', 1, null, '1', ['examiner1_id' => 10], time: '12:20', offGrid: true),
            $this->entry('sintesys', 2, null, '2', ['examiner2_id' => 10], time: '12:20', offGrid: true),
        ]);

        $this->assertSame(['dosen'], $this->kinds($conflicts));
    }

    public function test_jam_berbeda_yang_beririsan_bentrok(): void
    {
        $conflicts = $this->detect([
            $this->entry('sintesys', 1, null, '1', ['examiner1_id' => 10], time: '12:20', offGrid: true),
            $this->entry('sintesys', 2, null, '2', ['examiner1_id' => 10], time: '12:30', offGrid: true),
        ]);

        $this->assertSame(['dosen'], $this->kinds($conflicts));
    }

    public function test_jam_luar_slot_beririsan_dengan_rencana_slot_6(): void
    {
        $conflicts = $this->detect([
            $this->entry('sintesys', 1, null, '1', ['examiner1_id' => 10], time: '12:20', offGrid: true),
            $this->entry('plan', 2, 6, '2', ['guide1_id' => 10]),
        ]);

        $this->assertSame(['dosen'], $this->kinds($conflicts));
    }

    public function test_slot_bersebelahan_tidak_bentrok(): void
    {
        $conflicts = $this->detect([
            $this->entry('plan', 1, 2, '1', ['examiner1_id' => 10]),
            $this->entry('plan', 2, 3, '1', ['examiner1_id' => 10]),
            $this->entry('sintesys', 3, 2, '3', ['examiner1_id' => 11], time: '08:05'),
            $this->entry('sintesys', 4, null, '3', ['examiner1_id' => 11], time: '09:10'),
        ]);

        $this->assertSame([], $conflicts);
    }

    public function test_jam_tak_persis_dalam_slot_2_beririsan_dengan_rencana_slot_3(): void
    {
        $conflicts = $this->detect([
            $this->entry('sintesys', 1, 2, '1', ['examiner1_id' => 10], time: '08:30', offGrid: true),
            $this->entry('plan', 2, 3, '2', ['examiner2_id' => 10]),
        ]);

        $this->assertSame(['dosen'], $this->kinds($conflicts));
    }

    public function test_entri_tanpa_slot_dan_jam_tidak_dibandingkan(): void
    {
        $conflicts = $this->detect([
            $this->entry('sintesys', 1, null, '1', ['examiner1_id' => 10]),
            $this->entry('sintesys', 2, null, '1', ['examiner1_id' => 10]),
        ]);

        $this->assertSame([], $conflicts);
    }

    public function test_ruang_di_luar_konfigurasi_tetap_ikut_bentrok_dosen(): void
    {
        $conflicts = $this->detect([
            $this->entry('sintesys', 1, 2, 'ruang daring', ['examiner1_id' => 10]),
            $this->entry('plan', 2, 2, '1', ['guide2_id' => 10]),
        ]);

        $this->assertSame(['dosen'], $this->kinds($conflicts));
    }

    public function test_ruang_teks_daring_online_zoom_dianggap_tanpa_ruang(): void
    {
        $conflicts = $this->detect([
            $this->entry('sintesys', 1, 2, 'Daring', ['examiner1_id' => 10], time: '08:05'),
            $this->entry('sintesys', 2, 2, ' DARING ', ['examiner1_id' => 11], time: '08:05'),
            $this->entry('sintesys', 3, 3, 'online', ['examiner1_id' => 10], time: '09:10'),
            $this->entry('sintesys', 4, 3, 'Online', ['examiner1_id' => 11], time: '09:10'),
            $this->entry('sintesys', 5, 4, 'Zoom', ['examiner1_id' => 10], time: '10:15'),
            $this->entry('sintesys', 6, 4, ' zoom', ['examiner1_id' => 11], time: '10:15'),
        ]);

        $this->assertSame([], $conflicts);
    }

    public function test_rencana_memakai_jendela_slot_walau_ada_jam(): void
    {
        // Rencana slot 3 (09.10-10.10) dengan jam keliru 08.30 tidak boleh beririsan dengan ujian 08.05.
        $conflicts = $this->detect([
            $this->entry('plan', 1, 3, '1', ['examiner1_id' => 10], time: '08:30'),
            $this->entry('sintesys', 2, 2, '2', ['examiner1_id' => 10], time: '08:05'),
        ]);

        $this->assertSame([], $conflicts);
    }

    /**
     * @param  array<int, ScheduleEntry>  $entries
     * @return array<int, ScheduleConflict>
     */
    private function detect(array $entries, array $unavailabilities = [], bool $fresh = true): array
    {
        return (new ExamScheduleConflictDetector)->detect($entries, $unavailabilities, $fresh, [10 => 'Pak Sepuluh', 11 => 'Bu Sebelas']);
    }

    /**
     * @param  array<int, ScheduleConflict>  $conflicts
     * @return array<int, string>
     */
    private function kinds(array $conflicts): array
    {
        return array_map(fn (ScheduleConflict $c) => $c->kind, $conflicts);
    }

    private function entry(string $source, int $id, ?int $slot, ?string $room, array $dosen, ?string $time = null, bool $offGrid = false, bool $moved = false): ScheduleEntry
    {
        return new ScheduleEntry(
            key: $source.':'.$id,
            source: $source,
            id: $id,
            student: 'Mahasiswa '.$id,
            typeLabel: 'Ujian Proposal',
            slot: $slot,
            time: $time,
            room: $room,
            dosen: array_merge(array_fill_keys(ScheduleEntry::DOSEN_KEYS, null), $dosen),
            offGridTime: $offGrid,
            movedInSintesys: $moved,
        );
    }
}
