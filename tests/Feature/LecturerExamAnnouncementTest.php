<?php

namespace Tests\Feature;

use App\Models\ExamApplication;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\User;
use App\Services\Examination\LecturerExamAnnouncement;
use App\Services\Examination\SintesysScheduleRefresher;
use App\Support\LecturerMentionName;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LecturerExamAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-12-14';

    private ExamType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        $this->type = ExamType::firstOrFail();
    }

    public function test_rekap_rencana_dan_sintesys_per_dosen_urut_kode_dan_jam(): void
    {
        $sri = $this->dosen('BBB', 'Dr. Sri Tirto Madawistama, S.Pd., M.Pd.');
        $hetty = $this->dosen('AAA', 'Dr. Hetty Patmawati, S.Pd., M.Pd');
        $satya = $this->dosen('CCC', 'Satya');
        $budi = $this->dosen(null, 'Ir. Budi Hartono');
        $idle = $this->dosen('DDD', 'Dr. Tanpa Jadwal, M.Pd.');
        $linkedOnly = $this->dosen('EEE', 'Hanya Terhubung');
        $movedOnly = $this->dosen('FFF', 'Hanya Dipindah');

        $this->plan('ALIFA NUR RENITA', [
            'plan_slot' => 1, 'plan_room' => '1',
            'plan_examiner1_id' => $hetty->id, 'plan_examiner2_id' => $sri->id,
            'plan_guide1_id' => $satya->id, 'plan_guide2_id' => $budi->id,
        ]);
        $this->registration('Budi Santoso', [
            'exam_time' => '09:10:00', 'room' => null,
            'examiner1_id' => $sri->id, 'chief_id' => $sri->id, 'examiner2_id' => $hetty->id,
        ]);
        $moved = $this->registration('Sudah Pindah', ['exam_time' => '08:05:00', 'examiner1_id' => $movedOnly->id, 'examiner2_id' => $hetty->id]);
        Cache::forever(SintesysScheduleRefresher::movedCacheKey(self::DATE), [$moved->id]);
        $official = $this->registration('Sudah Resmi', ['exam_date' => '2026-12-15', 'examiner1_id' => $hetty->id]);
        $this->plan('Rencana Terhubung', ['plan_slot' => 2, 'plan_room' => '2', 'plan_examiner1_id' => $linkedOnly->id, 'exam_registration_id' => $official->id]);
        $this->plan('Lain Hari', ['plan_date' => '2026-12-15', 'plan_slot' => 1, 'plan_examiner1_id' => $idle->id]);

        $expected = "*Jadwal Menguji pada Hari Senin (14 Desember 2026)*\n"
            ."https://supportfkip.unsil.ac.id/dbsmatematika\n"
            ."\n"
            ."Dr. Hetty Patmawati, S.Pd., M.Pd\n"
            ."(R1-07.00) ALIFA NUR RENITA (ketua)\n"
            ."(Daring-09.10) BUDI SANTOSO\n"
            ."\n"
            ."Dr. Sri Tirto Madawistama, S.Pd., M.Pd.\n"
            ."(R1-07.00) ALIFA NUR RENITA\n"
            ."(Daring-09.10) BUDI SANTOSO (ketua)\n"
            ."\n"
            ."Satya\n"
            ."(R1-07.00) ALIFA NUR RENITA (P1)\n"
            ."\n"
            ."Ir. Budi Hartono\n"
            ."(R1-07.00) ALIFA NUR RENITA (P2)\n"
            ."\n"
            .'@Hetty Patmawati @Sri Tirto @Satya @Budi Hartono';

        $this->assertSame($expected, app(LecturerExamAnnouncement::class)->text(self::DATE));
    }

    public function test_ketua_sintesys_mengikuti_chief_id_dan_jatuh_ke_penguji_1(): void
    {
        $first = $this->dosen('AAA', 'Penguji Satu');
        $chief = $this->dosen('BBB', 'Ketua Pilihan');
        $this->registration('Mahasiswa Satu', ['exam_time' => '07:00:00', 'room' => '2', 'examiner1_id' => $first->id, 'examiner2_id' => $chief->id, 'chief_id' => $chief->id]);
        $this->registration('Mahasiswa Dua', ['exam_time' => '08:05:00', 'room' => '2', 'examiner1_id' => $first->id, 'chief_id' => null]);

        $text = app(LecturerExamAnnouncement::class)->text(self::DATE);

        $this->assertStringContainsString("Penguji Satu\n(R2-07.00) MAHASISWA SATU\n(R2-08.05) MAHASISWA DUA (ketua)\n", $text);
        $this->assertStringContainsString("Ketua Pilihan\n(R2-07.00) MAHASISWA SATU (ketua)\n", $text);
    }

    public function test_peran_ganda_satu_baris_dan_dosen_tanpa_kode_di_akhir(): void
    {
        $noCode = $this->dosen(null, 'Aaa Tanpa Kode');
        $double = $this->dosen('ZZZ', 'Dr. Peran Ganda, M.Pd.');
        $this->plan('Mahasiswa Ganda', [
            'plan_slot' => 2, 'plan_room' => null,
            'plan_examiner1_id' => $double->id, 'plan_guide1_id' => $double->id, 'plan_examiner2_id' => $noCode->id,
        ]);

        $text = app(LecturerExamAnnouncement::class)->text(self::DATE);

        $this->assertStringContainsString("Dr. Peran Ganda, M.Pd.\n(Daring-08.05) MAHASISWA GANDA (ketua, P1)\n\nAaa Tanpa Kode\n", $text);
        $this->assertSame(1, substr_count($text, 'MAHASISWA GANDA (ketua'));
        $this->assertStringEndsWith('@Peran Ganda @Aaa Tanpa', $text);
    }

    public function test_ujian_resmi_dari_rencana_yang_terhubung_tampil_sekali(): void
    {
        $dosen = $this->dosen('AAA', 'Dosen Satu');
        $official = $this->registration('Mahasiswa Resmi', ['exam_time' => '07:00:00', 'room' => '3', 'examiner1_id' => $dosen->id]);
        $this->plan('Mahasiswa Resmi', ['plan_slot' => 1, 'plan_room' => '3', 'plan_examiner1_id' => $dosen->id, 'exam_registration_id' => $official->id]);

        $text = app(LecturerExamAnnouncement::class)->text(self::DATE);

        $this->assertSame(1, substr_count($text, 'MAHASISWA RESMI'));
        $this->assertStringContainsString("Dosen Satu\n(R3-07.00) MAHASISWA RESMI (ketua)\n\n@Dosen Satu", $text);
    }

    public function test_tanggal_tanpa_ujian(): void
    {
        $this->registration('Sudah Pindah', ['exam_time' => '08:05:00', 'examiner1_id' => $this->dosen('AAA', 'Dosen A')->id]);
        Cache::forever(SintesysScheduleRefresher::movedCacheKey(self::DATE), [ExamRegistration::first()->id]);

        $this->assertSame(
            "*Jadwal Menguji pada Hari Senin (14 Desember 2026)*\n\nTidak ada jadwal menguji pada tanggal ini.",
            app(LecturerExamAnnouncement::class)->text(self::DATE),
        );
    }

    #[DataProvider('mentionNames')]
    public function test_nama_mention_dua_kata_tanpa_gelar(string $name, string $expected): void
    {
        $this->assertSame($expected, LecturerMentionName::from($name));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function mentionNames(): array
    {
        return [
            'gelar depan dan belakang' => ['Dr. Hetty Patmawati, S.Pd., M.Pd', 'Hetty Patmawati'],
            'tiga kata' => ['Dr. Sri Tirto Madawistama, S.Pd., M.Pd.', 'Sri Tirto'],
            'beberapa gelar depan' => ['Prof. Dr. H. Ahmad Yani, M.Si.', 'Ahmad Yani'],
            'dra dan hj' => ['Dra. Hj. Euis Kurniasih, M.Pd.', 'Euis Kurniasih'],
            'ir tanpa gelar belakang' => ['Ir. Budi Hartono', 'Budi Hartono'],
            'drs huruf kecil tanpa titik' => ['drs Asep Sutisna', 'Asep Sutisna'],
            'satu kata' => ['Satya', 'Satya'],
            'singkatan nama bukan gelar' => ['M. Ridwan Ramdani, M.Pd.', 'M. Ridwan'],
            'gelar belakang tanpa koma' => ['Andi S.Pd.', 'Andi'],
            'koma menempel dan spasi ganda' => ['  Dr.  Rina   Marlina,M.Pd  ', 'Rina Marlina'],
            'hanya gelar' => ['Dr.', ''],
            'kosong' => ['', ''],
        ];
    }

    public function test_ujian_sintesys_daring_ditulis_daring(): void
    {
        $dosen = $this->dosen('AAA', 'Penguji Satu');
        $this->registration('Mahasiswa Satu', ['exam_time' => '07:00:00', 'room' => 'Ruang Sidang', 'online_link' => 'https://zoom.us/j/1', 'examiner1_id' => $dosen->id]);
        $this->registration('Mahasiswa Dua', ['exam_time' => '08:05:00', 'room' => 'daring', 'examiner1_id' => $dosen->id]);

        $text = app(LecturerExamAnnouncement::class)->text(self::DATE);

        $this->assertStringContainsString("Penguji Satu\n(Daring-07.00) MAHASISWA SATU (ketua)\n(Daring-08.05) MAHASISWA DUA (ketua)", $text);
        $this->assertStringNotContainsString('(RRuang', $text);
        $this->assertStringNotContainsString('(Rdaring', $text);
    }

    private function dosen(?string $initial, string $name): User
    {
        return User::factory()->create(['initial' => $initial, 'name' => $name])->assignRole('dosen');
    }

    private function plan(string $student, array $attrs): ExamApplication
    {
        return ExamApplication::create(array_merge([
            'user_id' => User::factory()->create(['name' => $student])->id,
            'exam_type_id' => $this->type->id,
            'application_order' => 1,
            'plan_date' => self::DATE,
        ], $attrs));
    }

    private function registration(string $student, array $attrs): ExamRegistration
    {
        $attrs = array_merge([
            'exam_date' => self::DATE, 'exam_time' => '07:00:00', 'room' => '1',
            'examiner1_id' => null, 'examiner2_id' => null, 'examiner3_id' => null,
            'guide1_id' => null, 'guide2_id' => null, 'chief_id' => null,
        ], $attrs);

        $registration = ExamRegistration::factory()->withoutSync()
            ->forStudent(User::factory()->create(['name' => $student]))->forExamType($this->type)
            ->create($attrs);

        // Factory mengisi dosen yang kosong dengan dosen mana saja; kembalikan ke isian tes.
        ExamRegistration::whereKey($registration->id)->update($attrs);

        return $registration->fresh();
    }
}
