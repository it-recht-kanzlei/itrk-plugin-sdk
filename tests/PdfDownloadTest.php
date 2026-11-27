<?php

namespace ITRechtKanzlei\LegalText\Sdk\Tests;

use ITRechtKanzlei\LegalText\Sdk\LTIError;

/**
 * Downloads PDF files from a local test server (PHP built-in web server).
 */
class PdfDownloadTest extends LTITestCase {
    private const PDF_CONTENT = "%PDF-1.4\ntest";

    /** @var resource|null */
    private static $server = null;

    /** @var string */
    private static $documentRoot = '';

    /** @var string */
    private static $baseUrl = '';

    public static function setUpBeforeClass(): void {
        if (!function_exists('curl_init') || !function_exists('proc_open')) {
            return;
        }
        self::$documentRoot = sys_get_temp_dir() . '/itrk-sdk-test-' . getmypid();
        @mkdir(self::$documentRoot);
        file_put_contents(self::$documentRoot . '/agb.pdf', self::PDF_CONTENT);
        file_put_contents(self::$documentRoot . '/invalid.pdf', 'no pdf');

        $port = random_int(20000, 40000);
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', self::$documentRoot],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes
        );
        self::$baseUrl = 'http://127.0.0.1:' . $port;

        // Wait until the server accepts connections.
        for ($i = 0; $i < 50; $i++) {
            $connection = @fsockopen('127.0.0.1', $port);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(100000);
        }
    }

    public static function tearDownAfterClass(): void {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        foreach (glob(self::$documentRoot . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir(self::$documentRoot)) {
            rmdir(self::$documentRoot);
        }
    }

    protected function setUp(): void {
        parent::setUp();
        if (!is_resource(self::$server)) {
            $this->markTestSkipped('The local test server could not be started.');
        }
    }

    /**
     * @param string $file
     * @param string $md5
     * @return string The downloaded PDF
     * @throws LTIError
     */
    private function download(string $file, string $md5): string {
        $this->additionalPdfHosts = ['127.0.0.1'];
        $this->assertSuccess($this->push([
            'rechtstext_pdf'         => null,
            'rechtstext_pdf_url'     => self::$baseUrl . '/' . $file,
            'rechtstext_pdf_md5hash' => $md5,
        ]));
        return $this->handler->pushData->getPdf();
    }

    private function assertDownloadFails(string $file, string $md5, string $message): void {
        try {
            $this->download($file, $md5);
            $this->fail('The download has not failed.');
        } catch (LTIError $e) {
            $this->assertSame(LTIError::INVALID_DOCUMENT_PDF, $e->getCode());
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function testDownloadFromTestHostViaHttp(): void {
        $this->assertSame(self::PDF_CONTENT, $this->download('agb.pdf', md5(self::PDF_CONTENT)));
    }

    public function testDownloadedPdfIsKept(): void {
        $this->assertSame(self::PDF_CONTENT, $this->download('agb.pdf', md5(self::PDF_CONTENT)));
        // The file is not available anymore, so a second download would fail.
        rename(self::$documentRoot . '/agb.pdf', self::$documentRoot . '/agb.pdf.bak');
        try {
            $this->assertSame(self::PDF_CONTENT, $this->handler->pushData->getPdf());
        } finally {
            rename(self::$documentRoot . '/agb.pdf.bak', self::$documentRoot . '/agb.pdf');
        }
    }

    public function testChecksumMismatch(): void {
        $this->assertDownloadFails('agb.pdf', md5('other'), 'checksum');
    }

    public function testMissingFile(): void {
        $this->assertDownloadFails('missing.pdf', md5(self::PDF_CONTENT), 'HTTP status code: 404');
    }

    public function testInvalidPdf(): void {
        $this->assertDownloadFails('invalid.pdf', md5('no pdf'), 'Content of PDF file is invalid');
    }

    public function testHostIsNotAllowedWithoutAddAllowedPdfHost(): void {
        $response = $this->push([
            'rechtstext_pdf'     => null,
            'rechtstext_pdf_url' => self::$baseUrl . '/agb.pdf',
        ]);
        $this->assertError($response, LTIError::INVALID_DOCUMENT_PDF);
        $this->assertNull($this->handler->pushData);
    }
}
