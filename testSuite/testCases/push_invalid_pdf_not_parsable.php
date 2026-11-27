<?php
return new class($options) extends \PluginSDKTestSuite\UnitTest {

    public function getTestName(): string
    {
        return 'Push invalid pdf not parsable';
    }

    public function getRequestXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<api>
  <api_version>1.0</api_version>
  <rechtstext_pdf_filenamebase_suggestion>datenschutz</rechtstext_pdf_filenamebase_suggestion>
  <rechtstext_pdf_localized_filenamebase_suggestion>datenschutzerklaerung</rechtstext_pdf_localized_filenamebase_suggestion>
  <user_auth_token>TEST_TOKEN</user_auth_token>
  <rechtstext_type>datenschutz</rechtstext_type>
  <rechtstext_pdf_url>https://www.it-recht-kanzlei.de/PDFs/dummy.pdf</rechtstext_pdf_url>
  <rechtstext_pdf_md5hash>bffb5f7a2efc71b23165974d6351e617</rechtstext_pdf_md5hash>
  <rechtstext_pdf>WRONG_PDF</rechtstext_pdf>
  <rechtstext_title>Datenschutzerklärung</rechtstext_title>
  <user_account_id>123</user_account_id>
  <rechtstext_country>DE</rechtstext_country>
  <rechtstext_language>de</rechtstext_language>
  <rechtstext_language_iso639_2b>ger</rechtstext_language_iso639_2b>
  <action>push</action>
  <rechtstext_text>Beispielrechtstext</rechtstext_text>
  <rechtstext_html>HTML Beispieltext</rechtstext_html>
</api>
';
    }

    public function isMultiShopTest(): bool
    {
        return false;
    }

    public function getResult(): array
    {
        return array (
          'status' => 'error',
          'error' => '7',
        );
    }
};
