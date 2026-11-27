<?php

namespace ITRechtKanzlei\LegalText\Sdk\Tests;

use ITRechtKanzlei\LegalText\Sdk\LTIAccountListResult;

class LTIAccountListResultTest extends LTITestCase {

    private function requestAccountList(LTIAccountListResult $accountList): \SimpleXMLElement {
        $this->handler->accountList = $accountList;
        $response = $this->request(self::buildXml(self::pushElements(['action' => 'getaccountlist'])));
        $this->assertSuccess($response);
        return $response;
    }

    public function testAccounts(): void {
        $response = $this->requestAccountList(
            (new LTIAccountListResult())
                ->addAccount('1', 'Shop DE', ['de', 'en'], ['DE', 'AT'])
                ->addAccount('2', 'Shop FR', ['fr'])
        );

        $this->assertCount(2, $response->account);
        $this->assertSame('1', (string)$response->account[0]->accountid);
        $this->assertSame('Shop DE', (string)$response->account[0]->accountname);
        $this->assertSame(['de', 'en'], array_map('strval', iterator_to_array($response->account[0]->locales->locale, false)));
        $this->assertSame(['DE', 'AT'], array_map('strval', iterator_to_array($response->account[0]->countries->country, false)));
        $this->assertSame('2', (string)$response->account[1]->accountid);
        $this->assertFalse(isset($response->account[1]->countries));
    }

    public function testAdditionalData(): void {
        $response = $this->requestAccountList(
            (new LTIAccountListResult())
                // As used by the Shopware 6 plugin.
                ->addAccount('1', 'Storefront', ['de'], ['DE'], [
                    'salesCannelTypeId' => '8a243080f92e4c719546314b577cf82b',
                ])
                ->addAccount('2', 'Headless', ['de'], ['DE'], [
                    'type'     => 'headless',
                    'active'   => true,
                    'priority' => 2,
                    'domains'  => ['https://example.com', 'https://example.org'],
                    'settings' => ['currency' => 'EUR', 'note' => 'A & B <C>'],
                ])
                ->addAccount('3', 'Without additional data', ['de'])
        );

        $storefront = $response->account[0];
        $this->assertSame('8a243080f92e4c719546314b577cf82b', (string)$storefront->additionaldata->salesCannelTypeId);

        $headless = $response->account[1]->additionaldata;
        $this->assertSame('headless', (string)$headless->type);
        $this->assertSame('true', (string)$headless->active);
        $this->assertSame('2', (string)$headless->priority);
        // Lists are converted into one element per value. The name of the element is the
        // singular of the list name ("domains" => "domain").
        $this->assertSame(
            ['https://example.com', 'https://example.org'],
            array_map('strval', iterator_to_array($headless->domains->domain, false))
        );
        $this->assertSame('EUR', (string)$headless->settings->currency);
        $this->assertSame('A & B <C>', (string)$headless->settings->note);

        $this->assertFalse(isset($response->account[2]->additionaldata));
    }

    public function testAdditionalDataIsHiddenWithoutAuthentication(): void {
        $this->handler->accountList = (new LTIAccountListResult())
            ->addAccount('1', 'Storefront', ['de'], ['DE'], ['salesCannelTypeId' => 'abc']);
        $response = $this->request(self::buildXml(self::pushElements([
            'action'          => 'getaccountlist',
            'user_auth_token' => 'invalid',
        ])));
        $this->assertSame('error', (string)$response->status);
        $this->assertFalse(isset($response->account));
    }
}
