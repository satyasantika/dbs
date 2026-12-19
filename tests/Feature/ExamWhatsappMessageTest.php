<?php

namespace Tests\Feature;

use App\Models\ExamApplication;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\User;
use App\Support\ExamRegistrationWhatsappLinks;
use App\Support\ExamWhatsappMessageData;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamWhatsappMessageTest extends TestCase
{
    use RefreshDatabase;

    /** Keluaran pesan ujian resmi yang direkam sebelum refactor; tidak boleh berubah satu karakter pun. */
    protected const GOLDEN = __DIR__.'/../Fixtures/exam-whatsapp-golden.json';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
    }

    public function test_pesan_ujian_resmi_sama_persis_dengan_sebelum_refactor(): void
    {
        $golden = json_decode((string) file_get_contents(self::GOLDEN), true, flags: JSON_THROW_ON_ERROR);
        $cases = $this->goldenCases();

        $this->assertSame(array_keys($golden), array_keys($cases));

        foreach ($cases as $name => $record) {
            $this->assertSame($golden[$name], $this->outputs($record), "Kasus {$name} berubah.");
        }
    }

    public function test_metode_for_dengan_data_dari_pendaftaran_sama_dengan_metode_lama(): void
    {
        foreach ($this->goldenCases() as $name => $record) {
            $record = $record->fresh();
            $data = ExamWhatsappMessageData::fromRegistration($record);

            $this->assertSame(ExamRegistrationWhatsappLinks::inviteMessage($record), ExamRegistrationWhatsappLinks::inviteMessageFor($data), $name);
            $this->assertSame(ExamRegistrationWhatsappLinks::ralatMessage($record), ExamRegistrationWhatsappLinks::ralatMessageFor($data), $name);
            $this->assertSame(ExamRegistrationWhatsappLinks::inviteUrl($record), ExamRegistrationWhatsappLinks::inviteUrlFor($data), $name);
            $this->assertSame(ExamRegistrationWhatsappLinks::ralatUrl($record), ExamRegistrationWhatsappLinks::ralatUrlFor($data), $name);
        }
    }

    public function test_rencana_tanpa_tautan_daring_luring_dengan_jam_slot(): void
    {
        $data = ExamWhatsappMessageData::fromPlan($this->plan(['plan_room' => '1']));

        $this->assertFalse($data->online);
        $this->assertSame('07.00 - 08.00', $data->timeLabel);
        $this->assertSame('2026-12-14', $data->date?->toDateString());

        $invite = ExamRegistrationWhatsappLinks::inviteMessageFor($data);
        $this->assertStringContainsString('Saudara *Alifa Nur Renita*,', $invite);
        $this->assertStringContainsString('*ujian ujian proposal* secara *LURING* pada hari *Senin (14 Desember 2026)* pukul *07.00 - 08.00 WIB*.', $invite);
        $this->assertStringContainsString("\nhttps://supportfkip.unsil.ac.id/dbsmatematika\n", $invite);
        $this->assertStringEndsWith('(ttd.) *Kajur Pendidikan Matematika*', $invite);

        $ralat = ExamRegistrationWhatsappLinks::ralatMessageFor($data);
        $this->assertStringContainsString('diubah ke hari *Senin, 14 Desember 2026 pukul 07.00 - 08.00 WIB* dilaksanakan *secara LURING*', $ralat);
        $this->assertStringContainsString("\nhttps://supportfkip.unsil.ac.id/dbsmatematika\n", $ralat);
        $this->assertStringNotContainsString('link_zoom', $ralat);
    }

    public function test_rencana_dengan_tautan_daring_ditutup_data_daring(): void
    {
        $data = ExamWhatsappMessageData::fromPlan($this->plan([
            'plan_slot' => 3,
            'plan_room' => null,
            'plan_online_link' => 'https://zoom.us/j/987',
            'plan_online_user' => '987 654',
            'plan_online_password' => 'rahasia',
        ]));

        $this->assertTrue($data->online);
        $closing = "\nmeeting id: 987 654\npasscode: rahasia\nlink_zoom: https://zoom.us/j/987";

        $invite = ExamRegistrationWhatsappLinks::inviteMessageFor($data);
        $this->assertStringContainsString('secara *DARING (link ujian di bawah pesan ini)* pada hari *Senin (14 Desember 2026)* pukul *09.10 - 10.10 WIB*.', $invite);
        $this->assertStringEndsWith('(ttd.) *Kajur Pendidikan Matematika*'.$closing, $invite);

        $ralat = ExamRegistrationWhatsappLinks::ralatMessageFor($data);
        $this->assertStringContainsString('*secara DARING (link ujian di bawah pesan ini)*', $ralat);
        $this->assertStringEndsWith('(ttd.) *Kajur Pendidikan Matematika*'.$closing, $ralat);
    }

    public function test_rencana_daring_tanpa_tautan_tetap_luring_tanpa_penutup(): void
    {
        $data = ExamWhatsappMessageData::fromPlan($this->plan([
            'plan_room' => null, 'plan_online_link' => '  ', 'plan_online_user' => '111', 'plan_online_password' => 'pw',
        ]));

        $this->assertFalse($data->online);
        $invite = ExamRegistrationWhatsappLinks::inviteMessageFor($data);
        $this->assertStringContainsString('secara *LURING*', $invite);
        $this->assertStringNotContainsString('meeting id', $invite);
        $this->assertStringNotContainsString('passcode', ExamRegistrationWhatsappLinks::ralatMessageFor($data));
    }

    public function test_url_rencana_ke_nomor_mahasiswa_dan_null_tanpa_nomor(): void
    {
        $data = ExamWhatsappMessageData::fromPlan($this->plan());

        $this->assertSame(
            'https://api.whatsapp.com/send/?phone=6281234567890&text='.rawurlencode(ExamRegistrationWhatsappLinks::inviteMessageFor($data)),
            ExamRegistrationWhatsappLinks::inviteUrlFor($data),
        );
        $this->assertSame(
            'https://api.whatsapp.com/send/?phone=6281234567890&text='.rawurlencode(ExamRegistrationWhatsappLinks::ralatMessageFor($data)),
            ExamRegistrationWhatsappLinks::ralatUrlFor($data),
        );

        foreach ([null, '', ' - '] as $phone) {
            $none = ExamWhatsappMessageData::fromPlan($this->plan([], $phone));
            $this->assertNull($none->phone);
            $this->assertNull(ExamRegistrationWhatsappLinks::inviteUrlFor($none));
            $this->assertNull(ExamRegistrationWhatsappLinks::ralatUrlFor($none));
        }
    }

    public function test_rencana_tanpa_slot_memakai_tanda_pisah(): void
    {
        $data = ExamWhatsappMessageData::fromPlan($this->plan(['plan_slot' => null]));

        $this->assertStringContainsString('pukul *— WIB*', ExamRegistrationWhatsappLinks::inviteMessageFor($data));
    }

    protected function plan(array $attrs = [], ?string $phone = '0812-3456-7890'): ExamApplication
    {
        return ExamApplication::create(array_merge([
            'user_id' => User::factory()->create(['name' => 'ALIFA NUR RENITA', 'phone' => $phone])->id,
            'exam_type_id' => ExamType::where('name', 'Ujian Proposal')->firstOrFail()->id,
            'application_order' => 1,
            'plan_date' => '2026-12-14',
            'plan_slot' => 1,
            'plan_room' => '1',
        ], $attrs));
    }

    /**
     * Variasi yang dicabangkan kode pesan: luring, daring lengkap, daring hanya tautan, tanpa tanggal/jam/nomor, sisa data daring tanpa tautan.
     *
     * @return array<string, ExamRegistration>
     */
    protected function goldenCases(): array
    {
        return [
            'luring' => $this->registration('ALIFA NUR RENITA', '0812-3456-7890', 'Ujian Proposal', [
                'exam_date' => '2026-12-14', 'exam_time' => '07:00:00', 'room' => '1',
            ]),
            'daring_lengkap' => $this->registration('muhammad IQBAL fauzi', '081 222 333 444', 'Ujian Hasil Penelitian', [
                'exam_date' => '2026-12-15', 'exam_time' => '09:10:00', 'room' => null,
                'schedule_link' => '  https://example.test/jadwal-ralat  ',
                'online_link' => 'https://zoom.us/j/123456789',
                'online_user' => '123 456 789',
                'online_password' => 'abc123',
            ]),
            'daring_hanya_tautan' => $this->registration('Siti Aminah', '6285711112222', 'Ujian Skripsi', [
                'exam_date' => '2026-12-16', 'exam_time' => '13:30:00', 'room' => null,
                'online_link' => 'https://meet.google.com/abc-defg-hij',
            ]),
            'tanpa_tanggal_jam_nomor' => $this->registration('Budi', null, 'Ujian Proposal', [
                'exam_date' => null, 'exam_time' => null, 'room' => '2',
            ]),
            'sisa_daring_tanpa_tautan' => $this->registration('Rina Kartika Sari', '0899', 'Ujian Skripsi', [
                'exam_date' => '2026-12-18', 'exam_time' => '10:00:00', 'room' => '3',
                'online_link' => '   ', 'online_user' => '999', 'online_password' => 'zzz',
            ]),
        ];
    }

    /**
     * @return array<string, ?string>
     */
    protected function outputs(ExamRegistration $record): array
    {
        $record = $record->fresh();

        return [
            'inviteMessage' => ExamRegistrationWhatsappLinks::inviteMessage($record),
            'ralatMessage' => ExamRegistrationWhatsappLinks::ralatMessage($record),
            'inviteUrl' => ExamRegistrationWhatsappLinks::inviteUrl($record),
            'ralatUrl' => ExamRegistrationWhatsappLinks::ralatUrl($record),
            'simpleChatUrl' => ExamRegistrationWhatsappLinks::simpleChatUrl($record),
        ];
    }

    protected function registration(string $name, ?string $phone, string $type, array $attrs): ExamRegistration
    {
        return ExamRegistration::factory()->withoutSync()
            ->forStudent(User::factory()->create(['name' => $name, 'phone' => $phone]))
            ->forExamType(ExamType::where('name', $type)->firstOrFail())
            ->create(array_merge([
                'examiner1_id' => null, 'examiner2_id' => null, 'examiner3_id' => null,
                'guide1_id' => null, 'guide2_id' => null, 'chief_id' => null,
                'schedule_link' => null, 'online_link' => null, 'online_user' => null, 'online_password' => null,
            ], $attrs));
    }
}
