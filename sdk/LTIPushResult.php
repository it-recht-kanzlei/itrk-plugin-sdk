<?php
/*
 * Please do NOT edit this class to ensure that the code remains executable.
 */

namespace ITRechtKanzlei\LegalText\Sdk;

use SimpleXMLElement;

class LTIPushResult extends LTIResult {
    private $targetUrl;

    public function __construct(?string $targetUrl = null) {
        $this->targetUrl = $targetUrl;
    }

    protected function buildContent(SimpleXMLElement $simpleXml, bool $authenticated): void {
        if (!empty($this->targetUrl)) {
            self::addTextChild($simpleXml, 'target_url', $this->targetUrl);
        }
    }
}
