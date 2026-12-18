<?php

namespace Tests\Feature;

use App\Models\ExamApplication;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\User;
use App\Services\Drive\DriveUploader;
use App\Services\Examination\ExamRegistrationSubmitter;
use App\Support\ExamRequirementCatalog;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Support\FakeDriveUploader;
use Tests\TestCase;

class ExamRegistrationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected User $mahasiswa;

    protected ExamType $sempro;

    protected FakeDriveUploader $drive;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        $this->mahasiswa = User::factory()->create(['username' => '202151001'])->assignRole('mahasiswa');
        $this->sempro = ExamType::where('code', 'sempro')->firstOrFail();
        $this->drive = new FakeDriveUploader;
        $this->app->instance(DriveUploader::class, $this->drive);
    }

    /** @return array<string, string> kode persyaratan => path */
    protected function allFiles(ExamType $type): array
    {
        $files = [];

        foreach (array_keys(ExamRequirementCatalog::for($type->code)) as $code) {
            $path = tempnam(sys_get_temp_dir(), 'reg');
            file_put_contents($path, '%PDF-1.4 '.$code);
            $files[$code] = $path;
        }

        return $files;
    }

    protected function submit(array $data = [], ?array $files = null, ?ExamType $type = null): ExamApplication
    {
        $type ??= $this->sempro;

        return app(ExamRegistrationSubmitter::class)->submit(
            $this->mahasiswa,
            $type,
            array_merge(['title' => 'Judul Proposal', 'ipk' => 3.5], $data),
            $files ?? $this->allFiles($type),
        );
    }

    public function test_pendaftaran_membuat_pendaftaran_dan_menyimpan_link_tiap_berkas(): void
    {
        $application = $this->submit();

        $this->assertSame($this->mahasiswa->id, $application->user_id);
        $this->assertSame(1, $application->application_order);
        $this->assertSame('Judul Proposal', $application->title);
        $this->assertSame('submitted', $application->status);
        $this->assertCount(4, $application->files);
        $this->assertCount(4, $this->drive->uploads);
        $this->assertSame('https://drive.google.com/file/d/fake-1/view', $application->files['exam_file']['url']);
        $this->assertSame('fake-2', $application->files['sk_pembimbing']['drive_file_id']);
    }

    public function test_pendaftaran_tidak_menyentuh_tabel_ujian(): void
    {
        $this->submit();

        $this->assertSame(0, ExamRegistration::count());
    }

    public function test_berkas_masuk_ke_folder_tahun_bulan_npm_dan_jenis_ujian_berurutan(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-16 10:00'));
        $this->submit();

        $this->assertSame(['2026-12', '202151001', 'sempro-1'], $this->drive->uploads[0]['folders']);
        $this->assertStringStartsWith('exam_file-202151001', $this->drive->uploads[0]['name']);
    }

    public function test_pendaftaran_ulang_setelah_ujian_terjadwal_mendapat_urutan_dua(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-16 10:00'));
        $this->submit();
        ExamRegistration::create([
            'exam_type_id' => $this->sempro->id,
            'registration_order' => 1,
            'user_id' => $this->mahasiswa->id,
            'exam_date' => '2026-12-20',
        ]);

        $second = $this->submit();

        $this->assertSame(2, $second->application_order);
        $this->assertSame(['2026-12', '202151001', 'sempro-2'], $this->drive->uploads[4]['folders']);
    }

    public function test_pendaftaran_sejenis_yang_belum_dijadwalkan_menolak_pendaftaran_baru(): void
    {
        $this->submit();

        try {
            $this->submit();
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('exam_type_id', $e->errors());
            $this->assertSame(1, ExamApplication::count());
            $this->assertCount(4, $this->drive->uploads);
        }
    }

    public function test_pendaftaran_yang_sudah_terhubung_ke_ujian_dianggap_terjadwal(): void
    {
        $first = $this->submit();
        $registration = ExamRegistration::create([
            'exam_type_id' => $this->sempro->id,
            'registration_order' => 1,
            'user_id' => $this->mahasiswa->id,
        ]);
        $first->update(['exam_registration_id' => $registration->id]);

        $this->assertTrue($first->fresh()->isScheduled());
        $this->assertSame(2, $this->submit()->application_order);
    }

    public function test_ujian_baru_otomatis_dihubungkan_dan_link_berkas_ujian_disalin(): void
    {
        $application = $this->submit();

        $registration = ExamRegistration::create([
            'exam_type_id' => $this->sempro->id,
            'registration_order' => 1,
            'user_id' => $this->mahasiswa->id,
            'exam_date' => '2026-12-20',
        ]);

        $application->refresh();
        $this->assertSame($registration->id, $application->exam_registration_id);
        $this->assertSame('scheduled', $application->status);
        $this->assertSame($application->files['exam_file']['url'], $registration->fresh()->exam_file);
    }

    public function test_link_berkas_ujian_yang_sudah_diisi_admin_tidak_ditimpa(): void
    {
        $this->submit();

        $registration = ExamRegistration::create([
            'exam_type_id' => $this->sempro->id,
            'registration_order' => 1,
            'user_id' => $this->mahasiswa->id,
            'exam_file' => 'https://example.test/manual',
        ]);

        $this->assertSame('https://example.test/manual', $registration->fresh()->exam_file);
    }

    public function test_ujian_jenis_lain_tidak_menghubungkan_pendaftaran(): void
    {
        $application = $this->submit();
        $semhas = ExamType::where('code', 'semhas')->firstOrFail();

        ExamRegistration::create([
            'exam_type_id' => $semhas->id,
            'registration_order' => 1,
            'user_id' => $this->mahasiswa->id,
        ]);

        $this->assertNull($application->fresh()->exam_registration_id);
        $this->assertFalse($application->fresh()->isScheduled());
    }

    public function test_dua_ujian_menghubungkan_pendaftaran_berurutan(): void
    {
        $first = $this->submit();
        $r1 = ExamRegistration::create(['exam_type_id' => $this->sempro->id, 'registration_order' => 1, 'user_id' => $this->mahasiswa->id]);
        $second = $this->submit();
        $r2 = ExamRegistration::create(['exam_type_id' => $this->sempro->id, 'registration_order' => 2, 'user_id' => $this->mahasiswa->id]);

        $this->assertSame($r1->id, $first->fresh()->exam_registration_id);
        $this->assertSame($r2->id, $second->fresh()->exam_registration_id);
    }

    public function test_berkas_wajib_yang_kosong_menolak_pendaftaran(): void
    {
        $files = $this->allFiles($this->sempro);
        unset($files['sk_pembimbing']);

        try {
            $this->submit([], $files);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException) {
            $this->assertSame(0, ExamApplication::count());
            $this->assertCount(0, $this->drive->uploads);
        }
    }

    public function test_unggahan_gagal_membatalkan_seluruh_pendaftaran(): void
    {
        $this->drive->failOnName = 'catatan_bimbingan-202151001.pdf';

        try {
            $this->submit();
            $this->fail('Seharusnya melempar.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bukti bimbingan', mb_strtolower($e->getMessage()));
        }

        $this->assertSame(0, ExamApplication::count());
    }

    public function test_semhas_mewajibkan_delapan_berkas_termasuk_naskah_jurnal_dan_kesiapan_coauthor(): void
    {
        $semhas = ExamType::where('code', 'semhas')->firstOrFail();

        $this->assertSame(
            ['sk_pembimbing', 'transkrip', 'surat_revisi_sempro', 'exam_file', 'surat_keaslian_skripsi', 'catatan_bimbingan', 'naskah_jurnal', 'surat_kesiapan_coauthor'],
            array_keys(ExamRequirementCatalog::for($semhas->code)),
        );
    }

    public function test_jenis_ujian_tanpa_persyaratan_ditolak(): void
    {
        $skripsi = ExamType::where('code', 'skripsi')->firstOrFail();

        $this->expectException(ValidationException::class);
        $this->submit([], [], $skripsi);
    }
}
