<?php

namespace ITRechtKanzlei\LegalText\Sdk\Tests;

use ITRechtKanzlei\LegalText\Sdk\LTI;
use PHPUnit\Framework\TestCase;

abstract class LTITestCase extends TestCase {
    protected const PDF_URL = 'https://www.it-recht-kanzlei.de/PDFs/dummy.pdf';
    protected const PDF_MD5 = 'bffb5f7a2efc71b23165974d6351e617';

    /** @var TestHandler */
    protected $handler;

    /** @var string[] Passed to LTI::addAllowedPdfHost(). */
    protected $additionalPdfHosts = [];

    protected function setUp(): void {
        $this->handler = new TestHandler();
        $this->additionalPdfHosts = [];
    }

    /**
     * @param array<string,string|null> $overrides Elements to replace. null removes the element.
     * @return array<string,string>
     */
    protected static function pushElements(array $overrides = []): array {
        $elements = array_replace([
            'api_version'                                      => '1.0',
            'user_auth_token'                                  => TestHandler::TOKEN,
            'action'                                           => 'push',
            'rechtstext_type'                                  => 'agb',
            'rechtstext_title'                                 => 'AGB & Kundeninformationen',
            'rechtstext_country'                               => 'DE',
            'rechtstext_language'                              => 'de',
            'rechtstext_language_iso639_2b'                    => 'ger',
            'rechtstext_text'                                  => 'Preise < 50 Euro',
            'rechtstext_html'                                  => '<h1>AGB</h1><p>Text</p>',
            'rechtstext_pdf'                                   => base64_encode('%PDF-1.4 test'),
            'rechtstext_pdf_url'                               => self::PDF_URL,
            'rechtstext_pdf_md5hash'                           => self::PDF_MD5,
            'rechtstext_pdf_filenamebase_suggestion'           => 'agb',
            'rechtstext_pdf_localized_filenamebase_suggestion' => 'allgemeine-geschaeftsbedingungen',
        ], $overrides);
        return array_filter($elements, function ($value) {
            return $value !== null;
        });
    }

    /**
     * @param array<string,string> $elements
     * @return string
     */
    protected static function buildXml(array $elements): string {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><api>';
        foreach ($elements as $name => $value) {
            $xml .= sprintf('<%1$s>%2$s</%1$s>', $name, htmlspecialchars($value, ENT_XML1, 'UTF-8'));
        }
        return $xml . '</api>';
    }

    /**
     * Sends the request and returns the parsed response.
     *
     * @param string $xml
     * @return \SimpleXMLElement
     */
    protected function request(string $xml): \SimpleXMLElement {
        $lti = new LTI($this->handler, '6.1', '2.0');
        foreach ($this->additionalPdfHosts as $host) {
            $lti->addAllowedPdfHost($host);
        }
        $response = (string)$lti->handleRequest($xml);
        $parsed = simplexml_load_string($response);
        $this->assertInstanceOf(\SimpleXMLElement::class, $parsed, 'Invalid response: ' . $response);
        return $parsed;
    }

    /**
     * @param array<string,string|null> $overrides
     * @return \SimpleXMLElement
     */
    protected function push(array $overrides = []): \SimpleXMLElement {
        return $this->request(self::buildXml(self::pushElements($overrides)));
    }

    protected function assertSuccess(\SimpleXMLElement $response, string $message = ''): void {
        $this->assertSame('success', (string)$response->status, trim($message . ' ' . $response->error_message));
    }

    protected function assertError(\SimpleXMLElement $response, int $code, string $message = ''): void {
        $this->assertSame('error', (string)$response->status, $message);
        $this->assertSame((string)$code, (string)$response->error, trim($message . ' ' . $response->error_message));
    }
}
