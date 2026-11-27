<?php
return new class($options) extends \PluginSDKTestSuite\UnitTest {

    public function getTestName(): string
    {
        return 'Push valid';
    }

    public function getRequestXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<api>
  <api_version>1.0</api_version>
  <rechtstext_pdf_filenamebase_suggestion>datenschutz</rechtstext_pdf_filenamebase_suggestion>
  <rechtstext_pdf_localized_filenamebase_suggestion>datenschutzerklaerung</rechtstext_pdf_localized_filenamebase_suggestion>
  <user_auth_token>TEST_TOKEN</user_auth_token>
  <user_account_id>123</user_account_id>
  <rechtstext_type>datenschutz</rechtstext_type>
  <rechtstext_pdf_url>https://www.it-recht-kanzlei.de/PDFs/dummy.pdf</rechtstext_pdf_url>
  <rechtstext_pdf_md5hash>bffb5f7a2efc71b23165974d6351e617</rechtstext_pdf_md5hash>
  <rechtstext_pdf>JVBERi0xLjMKMyAwIG9iago8PC9UeXBlIC9QYWdlCi9QYXJlbnQgMSAwIFIKL1Jlc291cmNlcyAyIDAgUgovQ29udGVudHMgNCAwIFI+PgplbmRvYmoKNCAwIG9iago8PC9GaWx0ZXIgL0ZsYXRlRGVjb2RlIC9MZW5ndGggMzI2Pj4Kc3RyZWFtCnictZJBTsMwEEX3nOIvQaKOnTRJwxIVJGAF9QWSZkpMg1NsV0GcnQVOCG2DhFQJ2Izk8cz/b8YOcXvCWZyiPbmUCK4FBGecQ65wJXepZJ96AWdZFPk4nSXoajnMI3xlGrGUI00yxhPIEqeSrCub9faZtDuDfPLtuN9pirGmyJJRHGlOvU/Wa85zC2UdSOm95M/9IowZjw8F8I0kPJJEhDMmxKHSH4wX8oiFsxHe6t2gVIQHWlbOOnp1hMWy0sp1p7omlGRwIyd9Ae5y/VaTYr/br4hZ9um/aOrakcbCI3gMSxbzYUaQqfL+ssoLH3M9APm38GUHwPYcLelykLFqWR3zVgML9z+L9yyFn5m8DXolUt66IGdIFX4DTbeGr7vtZtMY9w+bSdKERaKnqZzb2IsgaNuWKTcxnclkPZiUFOx9PgCA7OEtCmVuZHN0cmVhbQplbmRvYmoKMSAwIG9iago8PC9UeXBlIC9QYWdlcwovS2lkcyBbMyAwIFIgXQovQ291bnQgMQovTWVkaWFCb3ggWzAgMCA1OTUuMjggODQxLjg5XQo+PgplbmRvYmoKNSAwIG9iago8PC9UeXBlIC9Gb250Ci9CYXNlRm9udCAvSGVsdmV0aWNhCi9TdWJ0eXBlIC9UeXBlMQovRW5jb2RpbmcgL1dpbkFuc2lFbmNvZGluZwo+PgplbmRvYmoKNiAwIG9iago8PC9UeXBlIC9Gb250Ci9CYXNlRm9udCAvSGVsdmV0aWNhLUJvbGQKL1N1YnR5cGUgL1R5cGUxCi9FbmNvZGluZyAvV2luQW5zaUVuY29kaW5nCj4+CmVuZG9iagoyIDAgb2JqCjw8Ci9Qcm9jU2V0IFsvUERGIC9UZXh0IC9JbWFnZUIgL0ltYWdlQyAvSW1hZ2VJXQovRm9udCA8PAovRjEgNSAwIFIKL0YyIDYgMCBSCj4+Ci9YT2JqZWN0IDw8Cj4+Cj4+CmVuZG9iago3IDAgb2JqCjw8Ci9Qcm9kdWNlciAodEZQREYgMS4yNCkKPj4KZW5kb2JqCjggMCBvYmoKPDwKL1R5cGUgL0NhdGFsb2cKL1BhZ2VzIDEgMCBSCj4+CmVuZG9iagp4cmVmCjAgOQowMDAwMDAwMDAwIDY1NTM1IGYgCjAwMDAwMDA0ODMgMDAwMDAgbiAKMDAwMDAwMDc2NyAwMDAwMCBuIAowMDAwMDAwMDA5IDAwMDAwIG4gCjAwMDAwMDAwODcgMDAwMDAgbiAKMDAwMDAwMDU3MCAwMDAwMCBuIAowMDAwMDAwNjY2IDAwMDAwIG4gCjAwMDAwMDA4ODEgMDAwMDAgbiAKMDAwMDAwMDkyNSAwMDAwMCBuIAp0cmFpbGVyCjw8Ci9TaXplIDkKL1Jvb3QgOCAwIFIKL0luZm8gNyAwIFIKPj4Kc3RhcnR4cmVmCjk3NAolJUVPRgo=</rechtstext_pdf>
  <rechtstext_title>Datenschutzerklärung</rechtstext_title>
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
          'status' => 'success',
        );
    }
};
