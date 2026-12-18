<?php

namespace Tests\Unit;

use App\Support\FilePreview;
use PHPUnit\Framework\TestCase;

class FilePreviewTest extends TestCase
{
    public function test_images_and_pdfs_get_a_preview_type_and_other_files_do_not(): void
    {
        $this->assertSame('image', FilePreview::type('receipts/bill.JPG'));
        $this->assertSame('pdf', FilePreview::type('http://localhost/storage/po/client-po.pdf?v=2'));
        $this->assertNull(FilePreview::type('documents/boq.xlsx'));
        $this->assertNull(FilePreview::type(null));
    }
}
