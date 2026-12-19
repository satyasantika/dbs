<?php

namespace Tests\Feature;

use App\Filament\Dbs\Pages\SchedulePlanner;
use App\Models\ExamApplication;
use App\Models\ExaminerUnavailability;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\User;
use App\Services\Examination\SintesysSyncRecorder;
use Carbon\Carbon;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SchedulePlannerPageTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-12-21';

    private ExamType $type;

    private User $dbs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        $this->type = ExamType::firstOrFail();
        $this->dbs = User::factory()->create()->assignRole('dbs');
        Filament::setCurrentPanel(Filament::getPanel('dbs'));
    }

    public function test_halaman_terbuka_untuk_dbs(): void
    {
        $this->actingAs($this->dbs)
            ->get(SchedulePlanner::getUrl(panel: 'dbs'))
            ->assertOk()
            ->assertSeeText('Penyusun Jadwal');
    }

    public function test_halaman_terbuka_untuk_admin(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin)
            ->get(SchedulePlanner::getUrl(panel: 'admin'))
            ->assertOk();
    }

    public function test_ditolak_untuk_dosen_dan_mahasiswa(): void
    {
        foreach (['dosen', 'mahasiswa'] as $role) {
            $user = User::factory()->create()->assignRole($role);
            $this->actingAs($user);

            $this->assertFalse(SchedulePlanner::canAccess(), $role);
            $this->get(SchedulePlanner::getUrl(panel: 'dbs'))->assertForbidden();
        }
    }

    public function test_tanggal_bawaan_hari_ini_waktu_jakarta(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-19 18:30:00', 'UTC')); // 20 Des 01.30 WIB

        try {
            Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
                ->assertSet('date', '2026-12-20');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_waiting_applications_tanpa_yang_sudah_terhubung(): void
    {
        $waiting = $this->application();
        $linked = $this->application();
        $linked->update(['exam_registration_id' => $this->registration()->id]);

        $ids = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->instance()->waitingApplications()->pluck('id')->all();

        $this->assertSame([$waiting->id], $ids);
    }

    public function test_save_tanpa_bentrok_menyimpan_rencana(): void
    {
        $dosen = $this->dosen('SAT');
        $app = $this->application();

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('savePlacement', $app->id, 3, '2', ['examiner1_id' => $dosen->id])
            ->assertNotified('Rencana disimpan');

        $fresh = $app->fresh();
        $this->assertSame(self::DATE, $fresh->getRawOriginal('plan_date'));
        $this->assertSame(3, (int) $fresh->plan_slot);
        $this->assertSame('2', $fresh->plan_room);
        $this->assertSame($dosen->id, (int) $fresh->plan_examiner1_id);
    }

    public function test_bentrok_merah_butuh_konfirmasi(): void
    {
        $dosen = $this->dosen('SAT');
        $other = $this->application();
        $app = $this->application();
        $page = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)->set('date', self::DATE);
        $page->call('savePlacement', $other->id, 1, '1', ['examiner1_id' => $dosen->id]);

        $page->call('savePlacement', $app->id, 1, '2', ['examiner2_id' => $dosen->id])
            ->assertNotified('Ada bentrok merah, rencana belum disimpan');
        $this->assertNull($app->fresh()->plan_date);

        $page->call('savePlacement', $app->id, 1, '2', ['examiner2_id' => $dosen->id], [], true);
        $this->assertSame(self::DATE, $app->fresh()->getRawOriginal('plan_date'));
    }

    public function test_bentrok_kuning_tanggal_usang_menyimpan_tanpa_konfirmasi(): void
    {
        $dosen = $this->dosen('SAT');
        $this->registration(['examiner1_id' => $dosen->id, 'exam_time' => '07:00:00', 'room' => '2']);
        $app = $this->application();

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('savePlacement', $app->id, 1, '1', ['examiner1_id' => $dosen->id])
            ->assertNotified('Rencana disimpan dengan catatan');

        $this->assertSame(self::DATE, $app->fresh()->getRawOriginal('plan_date'));
    }

    public function test_preview_menyebut_dosen_slot_ruang_dan_sumber_sintesys(): void
    {
        $dosen = $this->dosen('SAT');
        $this->registration(['examiner1_id' => $dosen->id, 'exam_time' => '07:00:00', 'room' => '2']);
        app(SintesysSyncRecorder::class)->record(self::DATE, self::DATE);
        $app = $this->application();

        $preview = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->instance()->previewPlacement($app->id, 1, '1', ['examiner1_id' => $dosen->id]);

        $this->assertCount(1, $preview['red']);
        $this->assertSame([], $preview['yellow']);
        $line = $preview['red'][0];
        $this->assertStringContainsString('SAT', $line);
        $this->assertStringContainsString('07.00 - 08.00', $line);
        $this->assertStringContainsString('Ruang 2', $line);
        $this->assertStringContainsString('dari Sintesys', $line);
    }

    public function test_preview_kuning_saat_data_sintesys_usang(): void
    {
        $dosen = $this->dosen('SAT');
        $this->registration(['examiner1_id' => $dosen->id, 'exam_time' => '07:00:00', 'room' => '2']);
        $app = $this->application();

        $preview = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->instance()->previewPlacement($app->id, 1, '1', ['examiner1_id' => $dosen->id]);

        $this->assertSame([], $preview['red']);
        $this->assertCount(1, $preview['yellow']);
        $this->assertStringContainsString('belum segar', $preview['yellow'][0]);
    }

    public function test_save_daring_dengan_tautan_tampil_di_kolom_daring(): void
    {
        $app = $this->application();

        $page = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('savePlacement', $app->id, 2, null, [], ['link' => 'https://zoom.test/x', 'user' => '123', 'password' => 'abc'])
            ->assertNotified('Rencana disimpan');

        $fresh = $app->fresh();
        $this->assertNull($fresh->plan_room);
        $this->assertSame('https://zoom.test/x', $fresh->plan_online_link);

        $grid = $page->instance()->grid();
        $online = $grid['rows'][2]['cells']['online']['entries'];
        $this->assertSame(['plan:'.$app->id], array_column($online, 'key'));
        $page->assertSeeText('Daring');
    }

    public function test_daring_tanpa_tautan_memberi_peringatan_bukan_penolakan(): void
    {
        $app = $this->application();

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('savePlacement', $app->id, 2, null, [], ['link' => '', 'user' => '', 'password' => ''])
            ->assertNotified('Rencana disimpan dengan catatan');

        $fresh = $app->fresh();
        $this->assertSame(self::DATE, $fresh->getRawOriginal('plan_date'));
        $this->assertNull($fresh->plan_room);
        $this->assertNull($fresh->plan_online_link);
    }

    public function test_dosen_tidak_dikenal_ditolak_dengan_pesan(): void
    {
        $mahasiswa = User::factory()->create()->assignRole('mahasiswa');
        $app = $this->application();

        foreach ([999999, $mahasiswa->id] as $id) {
            Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
                ->set('date', self::DATE)
                ->call('savePlacement', $app->id, 1, '1', ['examiner1_id' => $id])
                ->assertNotified('Dosen tidak dikenal');
        }

        $this->assertNull($app->fresh()->plan_date);
    }

    public function test_pendaftaran_terhubung_tidak_bisa_ditempatkan(): void
    {
        $app = $this->application();
        $app->update(['exam_registration_id' => $this->registration()->id]);

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('savePlacement', $app->id, 1, '1', [])
            ->assertNotified('Rencana tidak disimpan');

        $this->assertNull($app->fresh()->plan_date);
    }

    public function test_clear_plan_mengosongkan(): void
    {
        $app = $this->application();
        $page = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)->set('date', self::DATE);
        $page->call('savePlacement', $app->id, 1, '1', []);
        $this->assertNotNull($app->fresh()->plan_date);

        $page->call('clearPlan', $app->id)->assertNotified('Rencana dihapus');

        $fresh = $app->fresh();
        $this->assertNull($fresh->plan_date);
        $this->assertNull($fresh->plan_slot);
        $this->assertNull($fresh->plan_room);
    }

    public function test_refresh_memperbarui_kesegaran_dan_menyebut_yang_dipindah(): void
    {
        $this->registration();
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('refreshFromSintesys')
            ->assertNotified('Data Sintesys ditarik')
            ->assertSeeText('ditarik');

        $this->assertTrue(app(SintesysSyncRecorder::class)->isFresh(self::DATE));
        $this->assertCount(1, Cache::get('sintesys-moved:'.self::DATE));
    }

    public function test_refresh_dengan_ujian_baru_tidak_mengaku_segar(): void
    {
        $this->registration();
        Http::fake(['*' => Http::response(['data' => [[
            'kode_prodi' => '2151',
            'nama' => 'MAHASISWA BARU',
            'nim' => '222151199',
            'jenis_ujian' => 'Ujian Proposal',
            'tanggal_ujian' => self::DATE.' 08:05:00',
            'tempat_ujian' => '1',
            'penguji' => [],
        ]]], 200)]);

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('refreshFromSintesys');

        // Pusat notifikasi menarik notifikasi dari sesi sekali, jadi judul dan isi dibaca bersama.
        $center = new \Filament\Notifications\Livewire\Notifications;
        $center->mount();
        $this->assertSame(['Ada ujian baru di Sintesys'], $center->notifications->map(fn ($n) => $n->getTitle())->values()->all());
        $body = $center->notifications->map(fn ($n) => (string) $n->getBody())->implode(' ');
        $this->assertStringContainsString('1 ujian baru di Sintesys belum disinkronkan', $body);
        $this->assertStringContainsString('jalankan Sinkron dulu, lalu segarkan lagi', $body);
        $this->assertStringContainsString('1 ujian lokal ditandai sudah dipindah', $body);
        $this->assertFalse(app(SintesysSyncRecorder::class)->isFresh(self::DATE));
    }

    public function test_daftar_dosen_tidak_menguji_pada_tanggal_ini(): void
    {
        $full = User::factory()->create(['name' => 'Dosen Sehari'])->assignRole('dosen');
        $partial = User::factory()->create(['name' => 'Dosen Sebagian'])->assignRole('dosen');
        ExaminerUnavailability::create(['user_id' => $full->id, 'date' => self::DATE, 'note' => 'Dinas luar kota']);
        ExaminerUnavailability::create(['user_id' => $partial->id, 'date' => self::DATE, 'slot_from' => 2, 'slot_to' => 3]);
        ExaminerUnavailability::create(['user_id' => $partial->id, 'date' => '2026-12-22']);

        $page = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)->set('date', self::DATE);

        $page->assertSeeText('Dosen tidak menguji pada tanggal ini')
            ->assertSeeText('Dosen Sehari')
            ->assertSeeText('Sehari penuh')
            ->assertSeeText('Dinas luar kota')
            ->assertSeeText('Dosen Sebagian')
            ->assertSeeText(\App\Support\ExamSlots::label(2).' s.d. '.\App\Support\ExamSlots::label(3))
            ->assertDontSeeText('Tidak ada dosen yang menandai tidak menguji');
        $this->assertCount(2, $page->instance()->unavailabilityList());
    }

    public function test_daftar_dosen_tidak_menguji_kosong(): void
    {
        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)->set('date', self::DATE)
            ->assertSeeText('Dosen tidak menguji pada tanggal ini')
            ->assertSeeText('Tidak ada dosen yang menandai tidak menguji pada tanggal ini.');
    }

    public function test_isian_menampilkan_tanggal_tujuan_dan_rencana_saat_ini(): void
    {
        $other = $this->application(['plan_date' => '2026-12-22', 'plan_slot' => 2, 'plan_room' => '1']);
        $same = $this->application(['plan_date' => self::DATE, 'plan_slot' => 3, 'plan_room' => '2']);
        $target = Carbon::parse(self::DATE)->translatedFormat('l, j F Y');

        $page = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)->set('date', self::DATE)
            ->call('selectApplication', $other->id)
            ->assertSeeText('Akan ditempatkan pada '.$target)
            ->assertSeeText('Rencana saat ini: '.Carbon::parse('2026-12-22')->translatedFormat('l, j F Y').', '.\App\Support\ExamSlots::label(2).', Ruang 1');

        $page->call('selectApplication', $same->id)
            ->assertSeeText('Akan ditempatkan pada '.$target)
            ->assertDontSeeText('Rencana saat ini:');
    }

    public function test_refresh_gagal_tidak_melempar(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('refreshFromSintesys')
            ->assertHasNoErrors()
            ->assertNotified('Gagal menarik data Sintesys');

        $this->assertFalse(app(SintesysSyncRecorder::class)->isFresh(self::DATE));
    }

    public function test_tampilan_grid_memuat_semua_jenis_entri(): void
    {
        $dosen = $this->dosen('SAT');
        $this->registration(['exam_time' => '17:30:00', 'room' => '1']);
        $this->registration(['exam_time' => '07:00:00', 'room' => 'Aula']);
        $moved = $this->registration(['exam_time' => '08:05:00', 'room' => '3']);
        Cache::put('sintesys-moved:'.self::DATE, [$moved->id], now()->addHour());
        ExaminerUnavailability::create(['user_id' => $dosen->id, 'date' => self::DATE]);
        $app = $this->application();

        $page = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('savePlacement', $app->id, 1, '1', ['examiner1_id' => $dosen->id], [], true)
            ->call('selectApplication', $this->application()->id)
            ->set('placement.slot', 1);

        $page->assertSeeText('Belum pernah ditarik')
            ->assertSeeText('Daring')
            ->assertSeeText('Ruang lain')
            ->assertSeeText('Di luar slot')
            ->assertSeeText('Sudah dipindah di Sintesys')
            ->assertSeeText('Rencana')
            ->assertSeeText('Merah')
            ->assertSeeText('(berhalangan, terpakai di slot ini)');

        $grid = $page->instance()->grid();
        $this->assertSame('red', $grid['rows'][1]['cells']['room:1']['severity']);
        $this->assertSame('Di luar slot', $grid['rows']['offgrid']['label']);
        $this->assertCount(1, $grid['rows']['offgrid']['cells']['room:1']['entries']);
        $this->assertCount(1, $grid['rows'][1]['cells']['other']['entries']);
        $this->assertTrue($grid['rows'][2]['cells']['room:3']['entries'][0]['moved']);
    }

    public function test_alur_isian_pilih_sel_konfirmasi_lalu_simpan(): void
    {
        $dosen = $this->dosen('SAT');
        $other = $this->application();
        $app = $this->application();
        $page = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)->set('date', self::DATE);
        $page->call('savePlacement', $other->id, 4, '1', ['guide1_id' => $dosen->id]);

        $page->call('selectApplication', $app->id)
            ->call('selectCell', 4, 'daring')
            ->set('placement.dosen.examiner1_id', (string) $dosen->id)
            ->assertSeeText('Tautan ujian daring')
            ->assertSeeText('Daring tanpa tautan')
            ->assertSeeText('SAT juga menguji')
            ->call('submitPlacement')
            ->assertSet('awaitingConfirmation', true)
            ->assertSeeText('Simpan meski bentrok');
        $this->assertNull($app->fresh()->plan_date);

        $page->call('submitPlacement', true)
            ->assertSet('awaitingConfirmation', false)
            ->assertSet('placement.application_id', null);

        $fresh = $app->fresh();
        $this->assertSame(4, (int) $fresh->plan_slot);
        $this->assertNull($fresh->plan_room);
        $this->assertSame($dosen->id, (int) $fresh->plan_examiner1_id);
    }

    public function test_status_kesegaran_segar_dan_usang(): void
    {
        app(SintesysSyncRecorder::class)->record(self::DATE, self::DATE);

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->assertSeeText('Data Sintesys ditarik');

        Carbon::setTestNow(now()->addDays(3));
        try {
            Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
                ->set('date', self::DATE)
                ->assertSeeText('Data Sintesys terakhir ditarik');
        } finally {
            Carbon::setTestNow();
        }
    }

    private function dosen(string $initial): User
    {
        return User::factory()->create(['initial' => $initial])->assignRole('dosen');
    }

    public function test_ekspor_menampilkan_teks_rencana_di_modal(): void
    {
        $app = $this->application(['plan_date' => self::DATE, 'plan_slot' => 1, 'plan_room' => '3']);

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->call('openExport')
            ->assertSet('exportText', app(\App\Services\Examination\ExamPlanExport::class)->text(self::DATE))
            ->assertSee('Salin untuk Sintesys')
            ->assertSee($app->student->name)
            ->call('closeExport')
            ->assertSet('exportText', '');
    }

    public function test_dosen_tidak_dapat_memanggil_ekspor(): void
    {
        $dosen = User::factory()->create()->assignRole('dosen');
        $this->application(['plan_date' => self::DATE, 'plan_slot' => 1]);

        $page = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class);
        $this->actingAs($dosen);

        $page->call('openExport')
            ->assertForbidden()
            ->assertSet('exportText', '');
    }

    public function test_rencana_di_daftar_punya_tautan_undangan_dan_ralat(): void
    {
        $withPhone = $this->application([
            'user_id' => User::factory()->create(['phone' => '0812-3456-7890'])->id,
            'plan_date' => self::DATE, 'plan_slot' => 1, 'plan_room' => '1',
        ]);
        $noPhone = $this->application([
            'user_id' => User::factory()->create(['phone' => null])->id,
            'plan_date' => self::DATE, 'plan_slot' => 2, 'plan_room' => '2',
        ]);
        $unplanned = $this->application();

        $data = \App\Support\ExamWhatsappMessageData::fromPlan($withPhone->fresh());
        $links = \App\Support\ExamRegistrationWhatsappLinks::class;

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->assertViewHas('waiting', function (array $waiting) use ($withPhone, $noPhone, $unplanned, $data, $links) {
                $byId = collect($waiting)->keyBy('id');

                return $byId[$withPhone->id]['inviteUrl'] === $links::inviteUrlFor($data)
                    && $byId[$withPhone->id]['ralatUrl'] === $links::ralatUrlFor($data)
                    && str_starts_with((string) $byId[$withPhone->id]['inviteUrl'], 'https://api.whatsapp.com/send/?phone=6281234567890&text=')
                    && $byId[$noPhone->id]['inviteUrl'] === null
                    && $byId[$noPhone->id]['ralatUrl'] === null
                    && $byId[$unplanned->id]['inviteUrl'] === null;
            })
            ->assertSeeHtml('aria-label="Undangan WhatsApp untuk '.e($withPhone->student->name).'"')
            ->assertSeeHtml('aria-label="Ralat WhatsApp untuk '.e($withPhone->student->name).'"')
            ->assertSee('Tanpa nomor WhatsApp');
    }

    public function test_salin_pesan_grup_dosen_menampilkan_rekap_di_modal(): void
    {
        $dosen = User::factory()->create(['initial' => 'SAT', 'name' => 'Dr. Satya Santika, M.Pd.'])->assignRole('dosen');
        $this->application(['plan_date' => self::DATE, 'plan_slot' => 1, 'plan_room' => '3', 'plan_examiner1_id' => $dosen->id]);
        $expected = app(\App\Services\Examination\LecturerExamAnnouncement::class)->text(self::DATE);

        Livewire::actingAs($this->dbs)->test(SchedulePlanner::class)
            ->set('date', self::DATE)
            ->assertSee('Salin pesan grup dosen')
            ->call('openLecturerAnnouncement')
            ->assertSet('exportText', $expected)
            ->assertSee('Pesan grup dosen')
            ->assertSee('@Satya Santika')
            ->call('closeExport')
            ->assertSet('exportText', '')
            ->call('openExport')
            ->assertSee('Salin untuk Sintesys');
    }

    public function test_dosen_tidak_dapat_memanggil_pesan_grup_dosen(): void
    {
        $dosen = User::factory()->create()->assignRole('dosen');
        $this->application(['plan_date' => self::DATE, 'plan_slot' => 1]);

        $page = Livewire::actingAs($this->dbs)->test(SchedulePlanner::class);
        $this->actingAs($dosen);

        $page->call('openLecturerAnnouncement')
            ->assertForbidden()
            ->assertSet('exportText', '');
    }

    private function application(array $attrs = []): ExamApplication
    {
        return ExamApplication::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'exam_type_id' => $this->type->id,
            'application_order' => 1,
        ], $attrs));
    }

    private function registration(array $attrs = []): ExamRegistration
    {
        return ExamRegistration::factory()->withoutSync()
            ->forStudent(User::factory()->create())->forExamType($this->type)
            ->create(array_merge([
                'exam_date' => self::DATE, 'exam_time' => '09:10:00', 'room' => '4',
                'examiner1_id' => null, 'examiner2_id' => null, 'examiner3_id' => null,
                'guide1_id' => null, 'guide2_id' => null, 'chief_id' => null,
            ], $attrs));
    }
}
