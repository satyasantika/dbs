<?php

namespace Tests\Unit;

use App\Support\ThesisCheck\DriveLinks;
use PHPUnit\Framework\TestCase;

class DriveLinksTest extends TestCase
{
    public function test_preview_url(): void
    {
        $this->assertSame('https://drive.google.com/file/d/abc123/preview', DriveLinks::preview('abc123'));
    }

    public function test_download_url(): void
    {
        $this->assertSame('https://drive.google.com/uc?export=download&id=abc123', DriveLinks::download('abc123'));
    }

    public function test_id_is_url_encoded(): void
    {
        $this->assertSame('https://drive.google.com/file/d/a%2Fb%3Fc/preview', DriveLinks::preview('a/b?c'));
        $this->assertSame('https://drive.google.com/uc?export=download&id=a%2Fb%3Fc', DriveLinks::download('a/b?c'));
    }
}
