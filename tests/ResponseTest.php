<?php

namespace ITRechtKanzlei\LegalText\Sdk\Tests;

use ITRechtKanzlei\LegalText\Sdk\LTIAccountListResult;
use ITRechtKanzlei\LegalText\Sdk\LTIError;
use ITRechtKanzlei\LegalText\Sdk\LTI;
use ITRechtKanzlei\LegalText\Sdk\LTIPushResult;
use ITRechtKanzlei\LegalText\Sdk\LTIResult;
use ITRechtKanzlei\LegalText\Sdk\LTIVersionResult;
use ITRechtKanzlei\LegalText\Sdk\Tests\TestHandler;

class ResponseTest extends LTITestCase {

    private function assertNoSystemInformation(\SimpleXMLElement $response): void {
        foreach ($response->children() as $child) {
            $this->assertContains(
                $child->getName(),
                ['status', 'error', 'error_message'],
                'Unexpected element in unauthenticated response: ' . $child->getName()
            );
        }
    }

    public function testAuthenticatedResponseContainsMetaData(): void {
        $response = $this->push();
        $this->assertSuccess($response);
        $this->assertSame('6.1', (string)$response->meta_shopversion);
        $this->assertSame('2.0', (string)$response->meta_modulversion);
    }

    public function testAuthenticatedErrorContainsMetaData(): void {
        $response = $this->push(['rechtstext_country' => 'de']);
        $this->assertError($response, LTIError::INVALID_DOCUMENT_COUNTRY);
        $this->assertSame('6.1', (string)$response->meta_shopversion);
    }

    public function testFailedAuthenticationHidesMetaData(): void {
        $cases = [
            'invalid token' => self::buildXml(self::pushElements(['user_auth_token' => 'invalid'])),
            'no credentials' => self::buildXml(self::pushElements(['user_auth_token' => null])),
            'no api version' => self::buildXml(self::pushElements(['api_version' => null])),
            'invalid xml' => '<api>',
        ];
        foreach ($cases as $name => $xml) {
            $response = $this->request($xml);
            $this->assertSame('error', (string)$response->status, $name);
            $this->assertNoSystemInformation($response);
        }
    }

    public function testUnexpectedExceptionBeforeAuthenticationHidesMessage(): void {
        $this->handler->preHandleException = new \RuntimeException('SQLSTATE[HY000] Access denied for user shop@10.0.0.5', 1045);
        $response = $this->push();
        $this->assertError($response, LTIError::UNKNOWN_ERROR);
        $this->assertStringNotContainsString('SQLSTATE', (string)$response->error_message);
        $this->assertNoSystemInformation($response);
    }

    public function testLtiErrorBeforeAuthenticationShowsMessage(): void {
        $this->handler->preHandleException = new LTIError('Plugin is not configured.', LTIError::CONFIGURATION_INCOMPLETE);
        $response = $this->push();
        $this->assertError($response, LTIError::CONFIGURATION_INCOMPLETE);
        $this->assertSame('Plugin is not configured.', (string)$response->error_message);
        $this->assertNoSystemInformation($response);
    }

    public function testResultWithoutAuthenticationHidesMetaData(): void {
        $result = new LTIPushResult('https://example.com/agb');
        $result->setMetaData('foo', 'bar');
        $response = simplexml_load_string((string)$result);
        $this->assertSame('success', (string)$response->status);
        $this->assertFalse(isset($response->meta_shopversion));
        $this->assertFalse(isset($response->meta_data));
    }

    public function testValuesAreEscaped(): void {
        $accountList = (new LTIAccountListResult())->addAccount('1', 'Müller & Söhne <GmbH>', ['de']);
        $accountList->setMetaData('info', 'A & B');
        $this->handler->accountList = $accountList;

        $response = $this->request(self::buildXml(self::pushElements(['action' => 'getaccountlist'])));
        $this->assertSuccess($response);
        $this->assertSame('Müller & Söhne <GmbH>', (string)$response->account->accountname);
        $this->assertSame('A & B', (string)$response->meta_data->info);

        $this->handler->pushException = new LTIError('Fehler bei A & B', LTIError::SAVE_DOCUMENT_ERROR);
        $response = $this->push();
        $this->assertError($response, LTIError::SAVE_DOCUMENT_ERROR);
        $this->assertSame('Fehler bei A & B', (string)$response->error_message);
    }

    public function testHandleRequestReturnsResultOfHandler(): void {
        $lti = new LTI($this->handler, '6.1', '2.0');
        $result = $lti->handleRequest(self::buildXml(self::pushElements()));
        // Plugins check the type of the result, e.g. to send it as XML.
        $this->assertInstanceOf(LTIResult::class, $result);
        // The result of the handler is returned, as in previous versions of the SDK.
        $this->assertInstanceOf(LTIPushResult::class, $result);

        // Meta data may also be added after the request has been handled.
        $result->setMetaData('log_id', '42');
        $response = simplexml_load_string((string)$result);
        $this->assertSuccess($response);
        $this->assertSame('42', (string)$response->meta_data->log_id);
    }

    public function testVersionsAreSetByLti(): void {
        $handler = new class extends TestHandler {
            public function handleActionGetVersion(): LTIVersionResult {
                $result = new LTIVersionResult();
                $result->addPluginInfo('other-plugin', '1.0');
                $result->setMetaData('foo', 'bar');
                return $result;
            }
        };
        $xml = self::buildXml(self::pushElements(['action' => 'getversion']));
        $response = simplexml_load_string((string)(new LTI($handler, '6.1', '2.0'))->handleRequest($xml));
        $this->assertSuccess($response);
        $this->assertSame('6.1', (string)$response->meta_shopversion);
        $this->assertSame('2.0', (string)$response->meta_modulversion);
        $this->assertSame('bar', (string)$response->meta_data->foo);
        $this->assertSame('other-plugin', (string)$response->meta_system_plugins->plugin->name);
    }

    public function testDeprecatedIncludeApacheModules(): void {
        $handler = new class extends TestHandler {
            public function handleActionGetVersion(): LTIVersionResult {
                return (new LTIVersionResult())->includeApacheModules(true);
            }
        };
        $xml = self::buildXml(self::pushElements(['action' => 'getversion']));
        $response = simplexml_load_string((string)(new LTI($handler, '6.1', '2.0'))->handleRequest($xml));
        $this->assertSuccess($response);
        $this->assertFalse(isset($response->meta_apache_modules));
    }

    public function testFailingErrorCallbackDoesNotPreventResponse(): void {
        $lti = (new LTI($this->handler, '6.1', '2.0'))->setErrorCallback(function () {
            throw new \RuntimeException('Logging failed.');
        });
        $response = simplexml_load_string((string)$lti->handleRequest('<api>'));
        $this->assertError($response, LTIError::PARSING_ERROR);
    }

    public function testDoctypeIsRejected(): void {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<!DOCTYPE api [<!ENTITY title "AGB">]>'
            . substr(self::buildXml(self::pushElements(['rechtstext_title' => 'x'])), strlen('<?xml version="1.0" encoding="UTF-8"?>'));
        $xml = str_replace('<rechtstext_title>x</rechtstext_title>', '<rechtstext_title>&title;</rechtstext_title>', $xml);
        $this->assertError($this->request($xml), LTIError::PARSING_ERROR);
        $this->assertNull($this->handler->pushData);
    }

    public function testNonUtf8DocumentIsRejected(): void {
        $utf8 = self::buildXml(self::pushElements());
        $cases = [
            'utf-16'            => mb_convert_encoding(str_replace('UTF-8', 'UTF-16', $utf8), 'UTF-16'),
            'iso-8859-1'        => str_replace('UTF-8', 'ISO-8859-1', $utf8),
            'invalid utf-8'     => str_replace('Kundeninformationen', "Kunden\xE4", $utf8),
        ];
        foreach ($cases as $name => $xml) {
            $this->assertError($this->request($xml), LTIError::PARSING_ERROR, $name);
        }
        $this->assertNull($this->handler->pushData);
    }

    public function testParsingErrorIsReported(): void {
        // E.g. a request that has been cut off due to the maximum POST size.
        $xml = substr(self::buildXml(self::pushElements()), 0, 120);
        $response = $this->request($xml);
        $this->assertError($response, LTIError::PARSING_ERROR);
        $this->assertMatchesRegularExpression(
            '/^Error parsing xml value: .+ \\(line \\d+, column \\d+\\)\\.$/',
            (string)$response->error_message
        );
        $this->assertNoSystemInformation($response);

        $response = $this->request('<api><action>push</rechtstext_type></api>');
        $this->assertError($response, LTIError::PARSING_ERROR);
        $this->assertStringContainsString('action', (string)$response->error_message);
        $this->assertStringContainsString('rechtstext_type', (string)$response->error_message);
    }

    public function testLongParsingErrorIsShortened(): void {
        $name = str_repeat('ä', 500);
        $response = $this->request('<api><' . $name . '>x</b></api>');
        $this->assertError($response, LTIError::PARSING_ERROR);
        $message = (string)$response->error_message;
        $this->assertStringContainsString('...', $message);
        $this->assertLessThan(300, mb_strlen($message));
        $this->assertSame(1, preg_match('//u', $message), 'The message is not valid UTF-8.');
    }

    public function testLibxmlErrorHandlingIsRestored(): void {
        $previous = libxml_use_internal_errors(false);
        try {
            $this->assertError($this->request('<api>'), LTIError::PARSING_ERROR);
            $this->assertFalse(libxml_use_internal_errors(), 'libxml_use_internal_errors() has not been restored.');
            $this->assertSame([], libxml_get_errors(), 'libxml errors have not been cleared.');
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    public function testApiVersion(): void {
        foreach (['1.0', '1.1', '1.0.0', '1.99', '1.10.3', '01.0', '1.0.0.1'] as $version) {
            $this->assertSuccess($this->push(['api_version' => $version]), $version);
        }
        $invalid = ['1', '0.9', '0', '2', '2.0', '10.0', '11.0', '1.0a', '1.0-beta', 'v1.0', '1.0 ', ' 1.0', '1..0', '1.', '.1', '1,0', "1.0\n"];
        foreach ($invalid as $version) {
            $this->assertError($this->push(['api_version' => $version]), LTIError::INVALID_API_VERSION, json_encode($version));
        }
    }

    public function testOtherRootElementIsRejected(): void {
        $xml = str_replace(['<api>', '</api>'], ['<request>', '</request>'], self::buildXml(self::pushElements()));
        $this->assertError($this->request($xml), LTIError::PARSING_ERROR);
        $this->assertNull($this->handler->pushData);
    }

    public function testCharactersNotAllowedInXmlAreRemoved(): void {
        $this->handler->pushException = new LTIError("A\x01B\u{FFFE}C\u{FFFF}D\xED\xA0\x80E", LTIError::SAVE_DOCUMENT_ERROR);
        $response = $this->push();
        $this->assertError($response, LTIError::SAVE_DOCUMENT_ERROR);
        $this->assertSame("ABCD\u{FFFD}E", (string)$response->error_message);
    }

    public function testUtf8DocumentWithBomIsAccepted(): void {
        $this->assertSuccess($this->request("\xEF\xBB\xBF" . self::buildXml(self::pushElements())));
        // Whitespace after the byte order mark is removed as well.
        $this->assertSuccess($this->request("\xEF\xBB\xBF \n" . self::buildXml(self::pushElements())));
    }
}
