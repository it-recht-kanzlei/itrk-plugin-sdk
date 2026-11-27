<?php
/*
 * Please do NOT edit this class to ensure that the code remains executable.
 */

namespace ITRechtKanzlei\LegalText\Sdk;

use SimpleXMLElement;

/**
 * The result of an action, which is converted into the XML response (see __toString()).
 *
 * The response consists of the status, the information about the system (versions and meta
 * data) and the content of the result (see buildContent()). The information about the system
 * is only included if the request has been authenticated (see setResponseContext()).
 */
abstract class LTIResult {

    private $metaData = [];

    /** @var string */
    private $shopVersion = '';

    /** @var string */
    private $modulVersion = '';

    /** @var bool */
    private $authenticated = false;

    /**
     * Sets the information that LTI::handleRequest() knows about the request.
     *
     * @internal This method is called by LTI::handleRequest(). Do not call it yourself: The
     *           versions are taken from the constructor of LTI, and information about the system
     *           must only be included in responses to authenticated requests.
     * @param string $shopVersion
     * @param string $modulVersion
     * @param bool $authenticated True, if the request has been authenticated.
     * @return $this
     */
    public function setResponseContext(string $shopVersion, string $modulVersion, bool $authenticated): self {
        $this->shopVersion = $shopVersion;
        $this->modulVersion = $modulVersion;
        $this->authenticated = $authenticated;
        return $this;
    }

    protected static function sanitizeTagName(string $tagName): string {
        $tagName = preg_replace('/_{3,}/', '__', preg_replace('/[^a-zA-Z0-9_-]/', '__', $tagName));
        if (preg_match('/^([0-9-]|xml)/i', $tagName)) {
            $tagName = '_' . $tagName;
        }
        return $tagName;
    }

    private static function isArraySequential(array $a): bool {
        $i = 0;
        foreach ($a as $k => $void) {
            if ($k !== $i++) {
                return false;
            }
        }
        return true;
    }

    /**
     * Adds a child element containing the given value as text.
     * Use this method instead of SimpleXMLElement::addChild(), as addChild() does not
     * escape "&" and drops the value with a warning in that case.
     *
     * @param SimpleXMLElement $node
     * @param string $name
     * @param string|int|float|null $value
     * @return SimpleXMLElement The new child element
     */
    protected static function addTextChild(SimpleXMLElement $node, string $name, $value): SimpleXMLElement {
        if ($value === null) {
            return $node->addChild($name);
        }
        // Remove characters that are not allowed in XML 1.0: control characters as well as
        // U+FFFE and U+FFFF (EF BF BE / EF BF BF). Invalid UTF-8 sequences, e.g. surrogates,
        // are replaced by htmlspecialchars() (ENT_SUBSTITUTE).
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]|\xEF\xBF[\xBE\xBF]/', '', (string)$value);
        return $node->addChild($name, htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    protected function buildNode(SimpleXMLElement $node, string $key, $data): void {
        $key = self::sanitizeTagName($key);
        if (is_object($data) && method_exists($data, '__toString')) {
            $data = $data->__toString();
        }
        if (is_scalar($data) || is_null($data)) {
            self::addTextChild($node, $key, is_bool($data) ? ($data ? 'true' : 'false') : $data);
            return;
        }

        if (!is_array($data)) {
            // Ignore everything else.
            return;
        }

        $child = $node->addChild($key);

        if (self::isArraySequential($data)) {
            $subKey = substr($key, -1, 1) === 's' ? substr($key, 0, -1) : 'item';
            foreach ($data as $v) {
                $this->buildNode($child, $subKey, $v);
            }
        } else {
            foreach ($data as $k => $v) {
                $this->buildNode($child, $k, $v);
            }
        }
    }

    /**
     * @return string The status of the response: "success" or "error".
     */
    protected function getStatus(): string {
        return 'success';
    }

    /**
     * Adds the content of the result to the response. It is called after the status and the
     * information about the system have been added.
     *
     * @param SimpleXMLElement $xml The response.
     * @param bool $authenticated True, if the request has been authenticated. Information about
     *                            the system may only be added in this case.
     * @return void
     */
    protected function buildContent(SimpleXMLElement $xml, bool $authenticated): void {
    }

    /**
     * Creates the response: the status, the information about the system (only if the request
     * has been authenticated) and the content of the result.
     *
     * @return SimpleXMLElement
     */
    protected function buildXML(): SimpleXMLElement {
        $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8" standalone="yes"?><response></response>');
        $xml->addChild('status', $this->getStatus());

        // Do not disclose any information about the system to unauthenticated requests.
        if ($this->authenticated) {
            self::addTextChild($xml, 'meta_shopversion', $this->shopVersion);
            self::addTextChild($xml, 'meta_phpversion', phpversion());
            self::addTextChild($xml, 'meta_modulversion', $this->modulVersion);
            self::addTextChild($xml, 'meta_apiversion', LTI::SDK_VERSION);
            if (!empty($this->metaData)) {
                $this->buildNode($xml, 'meta_data', $this->metaData);
            }
        }

        $this->buildContent($xml, $this->authenticated);
        return $xml;
    }

    /**
     *You can use this method to add further information to the answer. If the information is important,
     * please contact the technical support of IT-Recht Kanzlei so that the data can be used accordingly.
     *
     * @param string $key
     * @param $data
     * @return $this
     */
    public function setMetaData(string $key, $data): self {
        $this->metaData[$key] = $data;
        return $this;
    }

    /**
     * Use this method to convert the result into an xml response in the expected format.
     *
     * @return string
     */
    public function __toString(): string {
        return $this->buildXML()->asXML();
    }

}
