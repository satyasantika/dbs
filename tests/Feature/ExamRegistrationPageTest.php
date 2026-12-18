<?php

namespace Tests\Feature;

use App\Filament\Mahasiswa\Pages\RegistrasiUjian;
use App\Models\ExamApplication;
use App\Models\ExamType;
use App\Models\User;
use App\Services\Drive\DriveUploader;
use App\Support\ExamRequirementCatalog;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Support\FakeDriveUploader;
use Tests\TestCase;

class ExamRegistrationPageTest extends TestCase
{
    use RefreshDatabase;

    protected User $mahasiswa;

    protected FakeDriveUploader $drive;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        ExamType::query()->update(['active' => true]);
        $this->mahasiswa = User::factory()->create(['username' => '202151001'])->assignRole('mahasiswa');
        $this->drive = new FakeDriveUploader;
        $this->app->instance(DriveUploader::class, $this->drive);
        Filament::setCurrentPanel(Filament::getPanel('mahasiswa'));
        $this->actingAs($this->mahasiswa);
    }

    public function test_mahasiswa_bisa_membuka_halaman_pendaftaran(): void
    {
        Livewire::test(RegistrasiUjian::class)->assertSuccessful();
    }

    public function test_dosen_tidak_bisa_membuka_halaman_pendaftaran(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('dosen'));

        $this->assertFalse(RegistrasiUjian::canAccess());
    }

    public function test_jenis_ujian_skripsi_tidak_ditawarkan_karena_belum_ada_persyaratan(): void
    {
        $options = (new RegistrasiUjian)->examTypeOptions();

        $this->assertSame(['Ujian Proposal', 'Ujian Hasil Penelitian'], array_values($options));
    }

    public function test_pendaftaran_sempro_lengkap_tersimpan_dan_berkas_diunggah(): void
    {
        $sempro = ExamType::where('code', 'sempro')->firstOrFail();
        $data = [
            'exam_type_id' => $sempro->id,
            'title' => 'Judul Proposal Saya',
            'ipk' => '3.45',
            'phone' => '081234567890',
        ];

        foreach (array_keys(ExamRequirementCatalog::for('sempro')) as $code) {
            $data['files']['sempro'][$code] = UploadedFile::fake()->create($code.'.pdf', 100, 'application/pdf');
        }

        Livewire::test(RegistrasiUjian::class)
            ->fillForm($data)
            ->call('register')
            ->assertHasNoFormErrors();

        $application = ExamApplication::firstOrFail();
        $this->assertSame('Judul Proposal Saya', $application->title);
        $this->assertCount(4, $application->files);
        $this->assertCount(4, $this->drive->uploads);
        $this->assertSame('81234567890', $this->mahasiswa->fresh()->phone);
    }

    public function test_berkas_tidak_lengkap_tidak_membuat_pendaftaran(): void
    {
        $sempro = ExamType::where('code', 'sempro')->firstOrFail();

        Livewire::test(RegistrasiUjian::class)
            ->fillForm(['exam_type_id' => $sempro->id, 'title' => 'Judul', 'ipk' => '3.4', 'phone' => '081234567890'])
            ->call('register')
            ->assertHasFormErrors();

        $this->assertSame(0, ExamApplication::count());
    }
}
