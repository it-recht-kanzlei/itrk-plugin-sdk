<?php

namespace ITRechtKanzlei\LegalText\Sdk\Tests;

use ITRechtKanzlei\LegalText\Sdk\LTIError;
use ITRechtKanzlei\LegalText\Sdk\LTIPushData;

class PushDataValidationTest extends LTITestCase {

    public function testValidPush(): void {
        $this->assertSuccess($this->push());
        $this->assertSame('AGB & Kundeninformationen', $this->handler->pushData->getTitle());
        $this->assertSame('%PDF-1.4 test', $this->handler->pushData->getPdf());
    }

    public function testValidPushWithChunkedBase64Pdf(): void {
        $this->assertSuccess($this->push([
            'rechtstext_pdf'         => chunk_split(base64_encode(str_repeat('%PDF-1.4 abc', 50)), 76),
            'rechtstext_pdf_md5hash' => md5(str_repeat('%PDF-1.4 abc', 50)),
        ]));
        $this->assertSame(str_repeat('%PDF-1.4 abc', 50), $this->handler->pushData->getPdf());
    }

    public function testValidImprintWithoutPdf(): void {
        $this->assertSuccess($this->push([
            'rechtstext_type'                                  => 'impressum',
            'rechtstext_pdf'                                   => null,
            'rechtstext_pdf_url'                               => null,
            'rechtstext_pdf_md5hash'                           => null,
            'rechtstext_pdf_filenamebase_suggestion'           => null,
            'rechtstext_pdf_localized_filenamebase_suggestion' => null,
        ]));
        $this->assertFalse($this->handler->pushData->hasPdf());
    }

    public function testInvalidValues(): void {
        $cases = [
            ['rechtstext_type', 'foo', LTIError::INVALID_DOCUMENT_TYPE],
            ['rechtstext_title', 'AGB <b>fett</b>', LTIError::INVALID_DOCUMENT_TITLE],
            ['rechtstext_title', "AGB\r\nBcc: alle@example.com", LTIError::INVALID_DOCUMENT_TITLE],
            ['rechtstext_title', "AGB\nTeil 2", LTIError::INVALID_DOCUMENT_TITLE],
            ['rechtstext_title', "AGB\tTeil 2", LTIError::INVALID_DOCUMENT_TITLE],
            ['rechtstext_title', "AGB \u{202E}bga", LTIError::INVALID_DOCUMENT_TITLE],
            ['rechtstext_language', 'DE', LTIError::INVALID_DOCUMENT_LANGUAGE],
            ['rechtstext_language', 'deu', LTIError::INVALID_DOCUMENT_LANGUAGE],
            ['rechtstext_language', "de\n", LTIError::INVALID_DOCUMENT_LANGUAGE],
            ['rechtstext_language_iso639_2b', "ger\n", LTIError::INVALID_DOCUMENT_LANGUAGE],
            ['rechtstext_country', "DE\n", LTIError::INVALID_DOCUMENT_COUNTRY],
            ['rechtstext_pdf_md5hash', md5('x') . "\n", LTIError::INVALID_DOCUMENT_PDF],
            ['rechtstext_language_iso639_2b', 'ge', LTIError::INVALID_DOCUMENT_LANGUAGE],
            ['rechtstext_language_iso639_2b', 'GER', LTIError::INVALID_DOCUMENT_LANGUAGE],
            ['rechtstext_country', 'de', LTIError::INVALID_DOCUMENT_COUNTRY],
            ['rechtstext_country', 'D1', LTIError::INVALID_DOCUMENT_COUNTRY],
            ['rechtstext_text', 'Text <script>alert(1)</script>', LTIError::INVALID_DOCUMENT_TEXT],
            ['rechtstext_text', 'Text <!-- Kommentar -->', LTIError::INVALID_DOCUMENT_TEXT],
            ['rechtstext_pdf', '%PDF-1.4 <x>', LTIError::INVALID_DOCUMENT_PDF],
            ['rechtstext_pdf', 'abc', LTIError::INVALID_DOCUMENT_PDF],
            ['rechtstext_pdf_url', 'file:///etc/passwd', LTIError::INVALID_DOCUMENT_PDF],
            ['rechtstext_pdf_url', 'kein link', LTIError::INVALID_DOCUMENT_PDF],
            ['rechtstext_pdf_url', 'ftp://www.it-recht-kanzlei.de/agb.pdf', LTIError::INVALID_DOCUMENT_PDF],
            ['rechtstext_pdf_md5hash', 'xyz', LTIError::INVALID_DOCUMENT_PDF],
            ['rechtstext_pdf_localized_filenamebase_suggestion', '<img src=x onerror=alert(1)>', LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', '../../evil', LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', 'a\\b', LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', 'shell.php', LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', 'agb.pdf', LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', '.htaccess', LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', '..', LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', '-rf', LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', ' agb', LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', "agb\u{202E}fdp", LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_localized_filenamebase_suggestion', "agb\u{200B}", LTIError::INVALID_FILE_NAME],
            ['rechtstext_pdf_filenamebase_suggestion', 'agb.pdf', LTIError::INVALID_DOCUMENT_PDF_FILENAMEBASE_SUGGESTION],
            ['rechtstext_pdf_filenamebase_suggestion', 'a<svg>', LTIError::INVALID_DOCUMENT_PDF_FILENAMEBASE_SUGGESTION],
        ];
        foreach ($cases as [$element, $value, $code]) {
            $this->assertError($this->push([$element => $value]), $code, $element . ' = ' . $value);
        }
    }

    public function testMissingElements(): void {
        $cases = [
            'rechtstext_type'                                  => LTIError::INVALID_DOCUMENT_TYPE,
            'rechtstext_title'                                 => LTIError::INVALID_DOCUMENT_TITLE,
            'rechtstext_language'                              => LTIError::INVALID_DOCUMENT_LANGUAGE,
            'rechtstext_language_iso639_2b'                    => LTIError::INVALID_DOCUMENT_LANGUAGE,
            'rechtstext_country'                               => LTIError::INVALID_DOCUMENT_COUNTRY,
            'rechtstext_text'                                  => LTIError::INVALID_DOCUMENT_TEXT,
            'rechtstext_html'                                  => LTIError::INVALID_DOCUMENT_HTML,
            'rechtstext_pdf_url'                               => LTIError::INVALID_DOCUMENT_PDF,
            'rechtstext_pdf_md5hash'                           => LTIError::INVALID_DOCUMENT_PDF,
            'rechtstext_pdf_filenamebase_suggestion'           => LTIError::INVALID_DOCUMENT_PDF_FILENAMEBASE_SUGGESTION,
            'rechtstext_pdf_localized_filenamebase_suggestion' => LTIError::INVALID_FILE_NAME,
        ];
        foreach ($cases as $element => $code) {
            $this->assertError($this->push([$element => null]), $code, $element);
        }
    }

    public function testValidTitlesAndFileNames(): void {
        $cases = [
            ['rechtstext_title', 'Conditions générales de vente'],
            ['rechtstext_title', 'AGB & Kundeninformationen (Stand 2026)'],
            ['rechtstext_pdf_localized_filenamebase_suggestion', 'widerrufsbelehrung'],
            ['rechtstext_pdf_localized_filenamebase_suggestion', 'datenschutzerklärung'],
            ['rechtstext_pdf_localized_filenamebase_suggestion', 'AGB 2026_de-DE'],
            ['rechtstext_pdf_filenamebase_suggestion', 'widerruf'],
        ];
        foreach ($cases as [$element, $value]) {
            $this->assertSuccess($this->push([$element => $value]), $element . ' = ' . $value);
        }
    }

    public function testGetXml(): void {
        $this->assertSuccess($this->push(['partner_specific_element' => 'value']));
        $pushData = $this->handler->pushData;
        $this->assertSame('value', (string)$pushData->getXml()->partner_specific_element);

        // Changes to the XML document do not affect the validated values.
        $pushData->getXml()->rechtstext_title = '<script>alert(1)</script>';
        $pushData->getXml()->rechtstext_pdf_localized_filenamebase_suggestion = 'shell.php';
        $this->assertSame('AGB & Kundeninformationen', $pushData->getTitle());
        $this->assertSame('allgemeine-geschaeftsbedingungen', $pushData->getLocalizedFileName());
    }

    public function testConstructorWithoutPdfDownloader(): void {
        $xml = simplexml_load_string(self::buildXml(self::pushElements()));
        $this->assertSame('agb', (new LTIPushData($xml))->getType());

        // Without an LTIPdfDownloader, only the hosts of IT-Recht Kanzlei are allowed.
        $xml = simplexml_load_string(self::buildXml(self::pushElements([
            'rechtstext_pdf'     => null,
            'rechtstext_pdf_url' => 'http://127.0.0.1/agb.pdf',
        ])));
        try {
            new LTIPushData($xml);
            $this->fail('The test host has not been rejected.');
        } catch (LTIError $e) {
            $this->assertSame(LTIError::INVALID_DOCUMENT_PDF, $e->getCode());
        }
    }

    public function testHtml(): void {
        $html = '<h1>AGB</h1><p class="x">Text &amp; mehr</p>';
        $this->assertSuccess($this->push(['rechtstext_html' => $html]));
        $this->assertSame($html, $this->handler->pushData->getTextHtml());

        $response = $this->push(['rechtstext_html' => '<p onclick="x">Text</p>']);
        $this->assertError($response, LTIError::INVALID_DOCUMENT_HTML);
        $this->assertSame(
            'rechtstext_html is invalid: The attribute "onclick" is not allowed in element "p".',
            (string)$response->error_message
        );
    }

    public function testMultiShopId(): void {
        foreach (['0', 'shop-1', 'Müller & Söhne'] as $id) {
            $this->assertSuccess($this->push(['user_account_id' => $id]), $id);
            $this->assertSame($id, $this->handler->pushData->getMultiShopId());
        }

        $this->assertSuccess($this->push());
        try {
            $this->handler->pushData->getMultiShopId();
            $this->fail('Missing user_account_id has not been rejected.');
        } catch (LTIError $e) {
            $this->assertSame(LTIError::INVALID_USER_ACCOUNT_ID, $e->getCode());
        }
    }

    public function testPdfHosts(): void {
        $allowed = [
            'https://www.it-recht-kanzlei.de/PDFs/dummy.pdf',
            'https://it-recht-kanzlei.de/agb.pdf',
            'https://cdn.itrk.legal/agb.pdf',
            'https://itrk.legal/agb.pdf',
            'https://WWW.IT-RECHT-KANZLEI.DE./agb.pdf',
            'https://itrk.legal:8443/agb.pdf?v=1#x',
            'https://xn--bcher-kva.itrk.legal/agb%20neu.pdf',
        ];
        foreach ($allowed as $url) {
            $this->assertSuccess($this->push(['rechtstext_pdf' => null, 'rechtstext_pdf_url' => $url]), $url);
        }

        $this->handler->pushData = null;
        $forbidden = [
            'https://example.com/agb.pdf',
            'https://10.0.0.5:8443/agb.pdf',
            'https://localhost/agb.pdf',
            'https://evil-it-recht-kanzlei.de/agb.pdf',
            'https://it-recht-kanzlei.de.example.com/agb.pdf',
            'https://www.it-recht-kanzlei.de@example.com/agb.pdf',
            'https://itrk.legal.example.com/agb.pdf',
            // User info and backslashes are not allowed, independent of the host.
            'https://user:pw@itrk.legal/agb.pdf',
            'https://itrk.legal:443@evil.com/agb.pdf',
            'https://evil.com#@itrk.legal',
            'https://itrk.legal\\@evil.com/',
            'https://itrk.legal\\agb.pdf',
            'https://itrk%2Elegal/agb.pdf',
            // Fixed grammar: no percent-encoding or empty labels in the host, no IDN, ASCII only.
            'https://foo%41.itrk.legal/agb.pdf',
            'https://.itrk.legal/agb.pdf',
            'https://www..itrk.legal/agb.pdf',
            'https://itrk.legal../agb.pdf',
            'https://bücher.itrk.legal/agb.pdf',
            "https://itrk.legal/\u{3000}agb.pdf",
            'https://itrk.legal:99999/agb.pdf',
            'https://itrk.legal:0/agb.pdf',
            'https://itrk.legal:/agb.pdf',
            'https:itrk.legal/agb.pdf',
            'https:///itrk.legal/agb.pdf',
        ];
        foreach ($forbidden as $url) {
            $this->assertError($this->push(['rechtstext_pdf' => null, 'rechtstext_pdf_url' => $url]), LTIError::INVALID_DOCUMENT_PDF, $url);
        }
        $this->assertNull($this->handler->pushData);
    }

    public function testPdfUrlIsNotRestrictedIfPdfIsIncluded(): void {
        // The PDF is taken from rechtstext_pdf, so the URL is never used for a download.
        foreach (['https://www.it-recht-kanzlei.ld/agb.pdf', 'http://10.0.0.5/agb.pdf'] as $url) {
            $this->assertSuccess($this->push(['rechtstext_pdf_url' => $url]), $url);
            $this->assertSame('%PDF-1.4 test', $this->handler->pushData->getPdf());
        }

        // It has to be a valid URL, nevertheless.
        foreach (['kein link', 'file:///etc/passwd', 'ftp://www.it-recht-kanzlei.de/agb.pdf', 'https:///agb.pdf', 'https://a b/agb.pdf', 'https://x\\y/agb.pdf', "https://x/\n"] as $url) {
            $this->assertError($this->push(['rechtstext_pdf_url' => $url]), LTIError::INVALID_DOCUMENT_PDF, $url);
        }
        $this->assertError($this->push(['rechtstext_pdf_url' => null]), LTIError::INVALID_DOCUMENT_PDF);
    }

    public function testAdditionalPdfHost(): void {
        $this->additionalPdfHosts = ['', 'test.example.com', '192.168.0.10', '[::1]', 'my_service'];
        $allowed = [
            'https://test.example.com/agb.pdf',
            'http://test.example.com/agb.pdf',
            'https://sub.test.example.com/agb.pdf',
            'http://192.168.0.10:8080/agb.pdf',
            'http://[::1]:8080/agb.pdf',
            'http://my_service/agb.pdf',
            self::PDF_URL,
        ];
        foreach ($allowed as $url) {
            $this->assertSuccess($this->push(['rechtstext_pdf' => null, 'rechtstext_pdf_url' => $url]), $url);
        }

        $forbidden = [
            'https://example.com/agb.pdf',
            'ftp://test.example.com/agb.pdf',
            'http://192.168.0.11/agb.pdf',
            'http://1.192.168.0.10/agb.pdf',
            // The hosts of IT-Recht Kanzlei always require HTTPS.
            'http://www.it-recht-kanzlei.de/PDFs/dummy.pdf',
        ];
        foreach ($forbidden as $url) {
            $this->assertError($this->push(['rechtstext_pdf' => null, 'rechtstext_pdf_url' => $url]), LTIError::INVALID_DOCUMENT_PDF, $url);
        }
    }

    public function testInvalidPdfUrlIsNotDownloaded(): void {
        $this->assertError(
            $this->push(['rechtstext_pdf' => null, 'rechtstext_pdf_url' => 'ftp://example.com/agb.pdf']),
            LTIError::INVALID_DOCUMENT_PDF
        );
        $this->assertNull($this->handler->pushData);
    }

    public function testLegacyCredentialsCheck(): void {
        $response = $this->push([
            'rechtstext_country'            => 'XX',
            'rechtstext_language'           => 'xx',
            'rechtstext_language_iso639_2b' => 'xxx',
        ]);
        $this->assertError($response, LTIError::VALID_AUTH_TOKEN);
        $this->assertNull($this->handler->pushData);
    }
}
