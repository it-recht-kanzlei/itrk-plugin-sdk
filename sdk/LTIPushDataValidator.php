<?php
/*
 * Please do NOT edit this class to ensure that the code remains executable.
 */

namespace ITRechtKanzlei\LegalText\Sdk;

/**
 * Validates the XML document of a push request. In the event of an error, an LTIError
 * with the corresponding error code is thrown.
 *
 * @internal This class is used by LTIPushData.
 */
class LTIPushDataValidator {
    /** @var \SimpleXMLElement */
    private $xmlData;

    /** @var LTIPdfDownloader */
    private $pdfDownloader;

    /**
     * @param \SimpleXMLElement $xmlData
     * @param LTIPdfDownloader $pdfDownloader Used to check the URL of the PDF file.
     */
    public function __construct(\SimpleXMLElement $xmlData, LTIPdfDownloader $pdfDownloader) {
        $this->xmlData = $xmlData;
        $this->pdfDownloader = $pdfDownloader;
    }

    /**
     * Validates the xml document. In the event of an error, an LTIError is thrown.
     *
     * The element user_account_id is not validated here, as it is only required by multishop
     * systems (see LTIPushData::getMultiShopId()).
     *
     * @return void
     * @throws LTIError
     */
    public function validate(): void {
        $this->validateXmlElement('rechtstext_type', LTIError::INVALID_DOCUMENT_TYPE, LTIPushData::ALLOWED_DOCUMENT_TYPES);
        $this->validateXmlElementSingleLineText('rechtstext_title', LTIError::INVALID_DOCUMENT_TITLE);
        $this->validateXmlElementPattern('rechtstext_language', LTIError::INVALID_DOCUMENT_LANGUAGE, '/^[a-z]{2}$/D');
        $this->validateXmlElementPattern('rechtstext_language_iso639_2b', LTIError::INVALID_DOCUMENT_LANGUAGE, '/^[a-z]{3}$/D');
        $this->validateXmlElementPattern('rechtstext_country', LTIError::INVALID_DOCUMENT_COUNTRY, '/^[A-Z]{2}$/D');
        $this->validateXmlElementPlainText('rechtstext_text', LTIError::INVALID_DOCUMENT_TEXT);
        $this->validateXmlElementHtml('rechtstext_html', LTIError::INVALID_DOCUMENT_HTML);

        // PDF elements may be optional.
        if ($this->hasXmlElement('rechtstext_pdf') || $this->hasXmlElement('rechtstext_pdf_url')) {
            // The base64 representation may not always be included.
            if ($this->hasXmlElement('rechtstext_pdf')) {
                $this->validateXmlElementBase64('rechtstext_pdf', LTIError::INVALID_DOCUMENT_PDF);
                // The PDF is taken from rechtstext_pdf and never downloaded (see LTIPushData::getPdf()),
                // so the restrictions for the download do not apply to the URL.
                $this->validateXmlElementUrl('rechtstext_pdf_url', LTIError::INVALID_DOCUMENT_PDF);
            } else {
                $this->validateXmlElementPdfUrl('rechtstext_pdf_url', LTIError::INVALID_DOCUMENT_PDF);
            }
            $this->validateXmlElementPattern('rechtstext_pdf_md5hash', LTIError::INVALID_DOCUMENT_PDF, '/^[a-f0-9]{32}$/Di');
            $this->validateXmlElementFileName(
                'rechtstext_pdf_localized_filenamebase_suggestion',
                LTIError::INVALID_FILE_NAME
            );
            $this->validateXmlElementFileName(
                'rechtstext_pdf_filenamebase_suggestion',
                LTIError::INVALID_DOCUMENT_PDF_FILENAMEBASE_SUGGESTION
            );
        }
    }

    /**
     * @param string $name Element to check
     * @param int $errorCode Error code to be thrown in case of an invalid item.
     * @param array|null $allowedValues List of expected values. If no list is specified,
     *                                  the value is only checked for not empty.
     * @return void
     * @throws LTIError
     */
    private function validateXmlElement(string $name, int $errorCode, array $allowedValues = []): void {
        if (!isset($this->xmlData->$name)) {
            throw new LTIError($name . ' is not set.', $errorCode);
        }
        $value = (string)$this->xmlData->$name;
        // Do not use empty(), as "0" is a valid value.
        if ($value === '') {
            throw new LTIError($name . ' may not be empty.', $errorCode);
        }
        if (!empty($allowedValues) && !in_array($value, $allowedValues, true)) {
            throw new LTIError($name . ' contains an invalid value.', $errorCode);
        }
    }

    /**
     * @param string $name Element to check
     * @return bool True if the element exists and is not empty.
     */
    private function hasXmlElement(string $name): bool {
        return isset($this->xmlData->$name) && ((string)$this->xmlData->$name !== '');
    }

    /**
     * Checks that the element matches the regular expression.
     * The element has to exist and may not be empty (see validateXmlElement()).
     *
     * @param string $name Element to check
     * @param int $errorCode Error code to be thrown in case of an invalid item.
     * @param string $pattern Regular expression the value has to match. Use the modifier D,
     *                        otherwise $ also matches before a trailing line break.
     * @return void
     * @throws LTIError
     */
    private function validateXmlElementPattern(string $name, int $errorCode, string $pattern): void {
        $this->validateXmlElement($name, $errorCode);
        if (!preg_match($pattern, (string)$this->xmlData->$name)) {
            throw new LTIError($name . ' contains an invalid value.', $errorCode);
        }
    }

    /**
     * Checks that the element contains plain text only, i.e. no HTML tags,
     * comments or processing instructions and no control characters.
     * The element has to exist and may not be empty (see validateXmlElement()).
     *
     * @param string $name Element to check
     * @param int $errorCode Error code to be thrown in case of an invalid item.
     * @return void
     * @throws LTIError
     */
    private function validateXmlElementPlainText(string $name, int $errorCode): void {
        $this->validateXmlElement($name, $errorCode);
        $value = (string)$this->xmlData->$name;
        if (preg_match('/<[a-z\/!?]/i', $value)) {
            throw new LTIError($name . ' may not contain HTML.', $errorCode);
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new LTIError($name . ' contains invalid characters.', $errorCode);
        }
    }

    /**
     * Checks that the element contains a single line of plain text (see validateXmlElementPlainText()).
     * Line breaks and tabs are not allowed, as such a text may be used e.g. as subject of an email.
     * Unicode characters that change the text direction are not allowed either, as they can be
     * used to disguise the text.
     * The element has to exist and may not be empty (see validateXmlElement()).
     *
     * @param string $name Element to check
     * @param int $errorCode Error code to be thrown in case of an invalid item.
     * @return void
     * @throws LTIError
     */
    private function validateXmlElementSingleLineText(string $name, int $errorCode): void {
        $this->validateXmlElementPlainText($name, $errorCode);
        if (preg_match('/[\r\n\t\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', (string)$this->xmlData->$name)) {
            throw new LTIError($name . ' may only contain a single line of text.', $errorCode);
        }
    }

    /**
     * Checks that the element contains a suggestion for a file name without extension.
     * Only letters, digits, spaces, hyphens and underscores are allowed, and the first
     * character has to be a letter or digit. Dots are not allowed at all, so the name can
     * neither contain a file extension (e.g. ".php"), nor a hidden file (e.g. ".htaccess")
     * or a path (e.g. "..").
     * The element has to exist and may not be empty (see validateXmlElement()).
     *
     * @param string $name Element to check
     * @param int $errorCode Error code to be thrown in case of an invalid item.
     * @return void
     * @throws LTIError
     */
    private function validateXmlElementFileName(string $name, int $errorCode): void {
        $this->validateXmlElement($name, $errorCode);
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} _-]*$/uD', (string)$this->xmlData->$name)) {
            throw new LTIError(
                $name . ' contains invalid characters. Only letters, digits, spaces, hyphens and underscores are allowed.',
                $errorCode
            );
        }
    }

    /**
     * Checks that the element contains base64 encoded data. Whitespace (e.g. line breaks
     * after every 76 characters) is ignored. The data is not decoded, as checking the
     * alphabet, the padding and the length already ensures that it can be decoded.
     * The element has to exist and may not be empty (see validateXmlElement()).
     *
     * @param string $name Element to check
     * @param int $errorCode Error code to be thrown in case of an invalid item.
     * @return void
     * @throws LTIError
     */
    private function validateXmlElementBase64(string $name, int $errorCode): void {
        $this->validateXmlElement($name, $errorCode);
        $value = preg_replace('/\s+/', '', (string)$this->xmlData->$name);
        if (!preg_match('/^[A-Za-z0-9+\/]*={0,2}$/D', $value) || (strlen($value) % 4 !== 0)) {
            throw new LTIError($name . ' is not base64 encoded.', $errorCode);
        }
    }

    /**
     * Checks that the element contains an HTTP or HTTPS URL. The host is not checked, as the
     * URL is not used for a download. The check is a plausibility check only: "http://" or
     * "https://" followed by a host, no whitespace, control characters or backslashes.
     * The element has to exist and may not be empty (see validateXmlElement()).
     *
     * @param string $name Element to check
     * @param int $errorCode Error code to be thrown in case of an invalid item.
     * @return void
     * @throws LTIError
     */
    private function validateXmlElementUrl(string $name, int $errorCode): void {
        $this->validateXmlElement($name, $errorCode);
        $url = (string)$this->xmlData->$name;
        if (!preg_match('/^https?:\/\/[^\/?#]/i', $url) || preg_match('/[\x00-\x20\x7F\\\\]/', $url)) {
            throw new LTIError($name . ' is not a valid URL.', $errorCode);
        }
    }

    /**
     * Checks that the element contains a URL the PDF file may be downloaded from
     * (see LTIPdfDownloader).
     * The element has to exist and may not be empty (see validateXmlElement()).
     *
     * @param string $name Element to check
     * @param int $errorCode Error code to be thrown in case of an invalid item.
     * @return void
     * @throws LTIError
     */
    private function validateXmlElementPdfUrl(string $name, int $errorCode): void {
        $this->validateXmlElement($name, $errorCode);
        try {
            $this->pdfDownloader->validateUrl((string)$this->xmlData->$name);
        } catch (\InvalidArgumentException $e) {
            throw new LTIError($name . ' is invalid: ' . $e->getMessage(), $errorCode);
        }
    }

    /**
     * Checks that the element contains basic HTML only (see LTIHtmlValidator).
     * The element has to exist and may not be empty (see validateXmlElement()).
     *
     * @param string $name Element to check
     * @param int $errorCode Error code to be thrown in case of an invalid item.
     * @return void
     * @throws LTIError
     */
    private function validateXmlElementHtml(string $name, int $errorCode): void {
        $this->validateXmlElement($name, $errorCode);
        try {
            LTIHtmlValidator::validate((string)$this->xmlData->$name);
        } catch (\InvalidArgumentException $e) {
            throw new LTIError($name . ' is invalid: ' . $e->getMessage(), $errorCode);
        }
    }
}
