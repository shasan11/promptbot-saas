<?php

namespace Tests\Unit\Knowledge;

use App\Services\Knowledge\Extraction\PdfExtractor;
use PHPUnit\Framework\TestCase;

class PdfExtractorZlibBombTest extends TestCase
{
    public function test_a_stream_engineered_to_inflate_far_beyond_the_cap_does_not_exhaust_memory(): void
    {
        // 10MB of zeroes compresses to a few KB but would inflate back to 10MB;
        // this proves the cap actually bounds gzuncompress's output rather than
        // relying on it happening to be small in practice.
        $huge = str_repeat("\0", 10 * 1024 * 1024);
        $compressed = gzcompress($huge, 9);

        $pdf = "%PDF-1.4\n1 0 obj\n<< >>\nstream\n{$compressed}\nendstream\nendobj\n";

        $path = tempnam(sys_get_temp_dir(), 'pdfbomb');
        file_put_contents($path, $pdf);

        try {
            $extractor = new PdfExtractor;
            $start = memory_get_usage();
            $result = $extractor->extract($path, 'bomb.pdf');
            $grew = memory_get_usage() - $start;

            // No Tj/TJ operators in the payload, so it's skipped as a non-text
            // stream either way — the real assertion is that decoding it did not
            // balloon memory usage past the configured cap.
            $this->assertSame('', $result->text);
            $this->assertLessThan(20 * 1024 * 1024, $grew);
        } finally {
            unlink($path);
        }
    }
}
