<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDriveUploader;

class FakeDriveUploaderMimeTest extends TestCase
{
    public function test_fake_records_mime_type(): void
    {
        $fake = new FakeDriveUploader;
        $docx = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

        $fake->upload('/tmp/a.docx', 'a.docx', ['Folder'], $docx);

        $this->assertSame($docx, $fake->uploads[0]['mime']);
        $this->assertSame('a.docx', $fake->uploads[0]['name']);
    }

    public function test_default_mime_is_pdf(): void
    {
        $fake = new FakeDriveUploader;

        $fake->upload('/tmp/a.pdf', 'a.pdf', ['Folder']);

        $this->assertSame('application/pdf', $fake->uploads[0]['mime']);
    }
}
