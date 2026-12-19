<?php

namespace Tests\Feature;

use App\Models\SintesysSyncDate;
use App\Services\Examination\SintesysSyncRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SintesysSyncRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_membuat_baris_untuk_setiap_tanggal_dalam_rentang(): void
    {
        (new SintesysSyncRecorder)->record('2026-12-01', '2026-12-03');

        $this->assertSame(3, SintesysSyncDate::count());
        $this->assertNotNull((new SintesysSyncRecorder)->syncedAt('2026-12-02'));
    }

    public function test_is_fresh_benar_lalu_salah_setelah_25_jam_dan_salah_bila_tak_pernah_dicatat(): void
    {
        $recorder = new SintesysSyncRecorder;
        $recorder->record('2026-12-01', '2026-12-03');

        $this->assertTrue($recorder->isFresh('2026-12-01'));
        $this->assertFalse($recorder->isFresh('2026-12-10'));
        $this->assertNull($recorder->syncedAt('2026-12-10'));

        $this->travel(25)->hours();

        $this->assertFalse($recorder->isFresh('2026-12-01'));
    }

    public function test_record_kedua_memperbarui_tanpa_menambah_baris(): void
    {
        $recorder = new SintesysSyncRecorder;
        $recorder->record('2026-12-01', '2026-12-03');
        $this->travel(25)->hours();
        $recorder->record('2026-12-01', '2026-12-03');

        $this->assertSame(3, SintesysSyncDate::count());
        $this->assertTrue($recorder->isFresh('2026-12-01'));
    }
}
