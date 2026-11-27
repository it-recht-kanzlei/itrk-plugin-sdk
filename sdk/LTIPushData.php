<?php
/*
 * Please do NOT edit this class to ensure that the code remains executable.
 */

namespace ITRechtKanzlei\LegalText\Sdk;

/**
 * Represents a legal text document.update.
 */
class LTIPushData {
    private const API_VERSION = '1';

    /** @var string Legal text type: Legal Notice */
    public const DOCTYPE_IMPRINT              = 'impressum';

    /** @var string Legal text type: General Terms and Conditions */
    public const DOCTYPE_TERMS_AND_CONDITIONS = 'agb';

    /** @deprecated */
    public const DOCTYPE_CAMCELLATION_POLICY  = 'widerruf';

    /** @var string Legal text type: Cancellation Policy */
    public const DOCTYPE_CANCELLATION_POLICY  = 'widerruf';

    /** @var string Legal text type: Data Protection Policy */
    public const DOCTYPE_PRIVACY_POLICY       = 'datenschutz';

    /** @var string[] List of all currently supported legal text types. */
    public const ALLOWED_DOCUMENT_TYPES = [
        self::DOCTYPE_IMPRINT,
        self::DOCTYPE_TERMS_AND_CONDITIONS,
        self::DOCTYPE_CANCELLATION_POLICY,
        self::DOCTYPE_PRIVACY_POLICY
    ];

    /**
     * @var string[] List of legal text types that should be sent to the buyer as part of an
     *               order confirmation email (ideally as a PDF).
     */
    public const DOCTYPES_TO_MAIL = [
        self::DOCTYPE_TERMS_AND_CONDITIONS,
        self::DOCTYPE_CANCELLATION_POLICY
    ];

    /** @var \SimpleXMLElement */
    private $xmlData;

    /** @var LTIPdfDownloader */
    private $pdfDownloader;

    /** @var string|null Null, if user_account_id is not set. */
    private $multiShopId;

    /** @var string */
    private $type;

    /** @var string */
    private $title;

    /** @var string */
    private $languageIso639_1;

    /** @var string */
    private $languageIso639_2b;

    /** @var string */
    private $country;

    /** @var string */
    private $textHtml;

    /** @var string */
    private $text;

    /** @var string Base64 encoded PDF, empty if not transferred. */
    private $pdfBase64;

    /** @var string Empty if not transferred. */
    private $pdfUrl;

    /** @var string Empty if not transferred. */
    private $pdfMd5;

    /** @var string|null Null, if rechtstext_pdf_filenamebase_suggestion is not set. */
    private $fileName;

    /** @var string */
    private $localizedFileName;

    /** @var string|null The PDF file, once it has been decoded or downloaded. */
    private $pdf = null;

    /**
     * Validates the push request and provides its data.
     *
     * @param \SimpleXMLElement $xmlData
     * @param LTIPdfDownloader|null $pdfDownloader Used to check the URL of the PDF file and to
     *                                            download it. By default, PDF files are only
     *                                            downloaded from IT-Recht Kanzlei.
     * @throws LTIError
     */
    public function __construct(\SimpleXMLElement $xmlData, ?LTIPdfDownloader $pdfDownloader = null) {
        $this->pdfDownloader = $pdfDownloader ?? new LTIPdfDownloader();
        (new LTIPushDataValidator($xmlData, $this->pdfDownloader))->validate();

        // The values are copied, so changes to the XML (see getXml()) do not affect them.
        $this->xmlData = $xmlData;
        $this->multiShopId = isset($xmlData->user_account_id) ? (string)$xmlData->user_account_id : null;
        $this->type = (string)$xmlData->rechtstext_type;
        $this->title = (string)$xmlData->rechtstext_title;
        $this->languageIso639_1 = (string)$xmlData->rechtstext_language;
        $this->languageIso639_2b = (string)$xmlData->rechtstext_language_iso639_2b;
        $this->country = (string)$xmlData->rechtstext_country;
        $this->textHtml = (string)$xmlData->rechtstext_html;
        $this->text = (string)$xmlData->rechtstext_text;

        $this->pdfBase64 = (string)$xmlData->rechtstext_pdf;
        $this->pdfUrl = (string)$xmlData->rechtstext_pdf_url;
        $this->pdfMd5 = (string)$xmlData->rechtstext_pdf_md5hash;
        $this->fileName = isset($xmlData->rechtstext_pdf_filenamebase_suggestion)
            ? (string)$xmlData->rechtstext_pdf_filenamebase_suggestion
            : null;
        $this->localizedFileName = (string)$xmlData->rechtstext_pdf_localized_filenamebase_suggestion;
    }

    /**
     * This method is only relevant for multishop systems. It returns the multishop
     * identifier selected by the user in the client portal. Use this identifier to
     * determine in which sales channel the legal text should be stored.
     *
     * The identifier may be any string. It is not validated by the SDK, so make sure
     * to escape it accordingly before using it (e.g. in database queries or file paths).
     *
     * @return string
     * @throws LTIError
     */
    public function getMultiShopId(): string {
        // Only check this element if it is explicitly requested.
        // The implementations that are not multishop-capable do not require this parameter to be set.
        if ($this->multiShopId === null) {
            throw new LTIError('user_account_id is not set.', LTIError::INVALID_USER_ACCOUNT_ID);
        }
        // Do not use empty(), as "0" is a valid value.
        if ($this->multiShopId === '') {
            throw new LTIError('user_account_id may not be empty.', LTIError::INVALID_USER_ACCOUNT_ID);
        }
        return $this->multiShopId;
    }

    /**
     * Type of legal text transferred
     *   - impressum = legal notice
     *   - agb = general terms and conditions
     *   - datenschutz = privacy policy
     *   - widerruf = cancellation policy
     *
     * @return string
     */
    public function getType(): string {
        return $this->type;
    }

    /**
     * Returns the title of the transferred legal text in the original language.
     *
     * @return string
     */
    public function getTitle(): string {
        return $this->title;
    }

    /**
     * Language of the legal text in ISO 639-1 standard, e.g. “de” for German.
     *
     * @return string
     */
    public function getLanguageIso639_1(): string {
        return $this->languageIso639_1;
    }

    /**
     * Language of the legal text in ISO 639-2 bibliographic code (B code) standard,
     * e.g. “ger” for German.
     *
     * @return string
     */
    public function getLanguageIso639_2b(): string {
        return $this->languageIso639_2b;
    }

    /**
     * ISO 3166-1-alpha-2, Country, e.g. “DE” for Germany. Is transmitted uppercase.
     * Corresponds to the jurisdiction of the legal text.
     *
     * @return string
     */
    public function getCountry(): string {
        return $this->country;
    }

    /**
     * Combined representation of language and country.
     * Attention: It should not be understood in the context of a real locale, as a legal
     * text can also be written in a language that is not spoken in the country (jurisdiction),
     * such as en_DE.
     *
     * @deprecated
     * @return string
     */
    public function getLocale(): string {
        return $this->getLanguageIso639_1().'_'.$this->getCountry();
    }

    /**
     * The legal text in the HTML variant. The HTML contains basic formatting elements only.
     *
     * @return string
     */
    public function getTextHtml(): string {
        return $this->textHtml;
    }

    /**
     * The legal text in the plain text variant.
     *
     * @return string
     */
    public function getText(): string {
        return $this->text;
    }

    /**
     * Returns true if a PDF variant was also transferred for the legal text.
     * Please note that only in this case will all PDF-specific methods return non-empty results.
     *
     * @return bool
     */
    public function hasPdf(): bool {
        return ($this->pdfBase64 !== '') || ($this->pdfUrl !== '');
    }

    /**
     * Suggestion for the file name of the PDF document in the language of the legal text.
     * The suggestion does not contain a file extension, please append ".pdf" yourself.
     * It consists of letters, digits, spaces, hyphens and underscores only.
     *
     * @return string
     */
    public function getLocalizedFileName(): string {
        if ($this->hasPdf()) {
            return $this->localizedFileName;
        }
        return '';
    }

    /**
     * Suggestion for the file name of the PDF document. It is no longer recommended to use
     * this element as a suggestion.
     * The suggestion does not contain a file extension, please append ".pdf" yourself.
     *
     * @deprecated Use getLocalizedFileName() instead.
     * @return string
     */
    public function getFileName(): string {
        if ($this->fileName !== null) {
            return $this->fileName;
        }
        return $this->getLocalizedFileName();
    }

    /**
     * The legal text in the PDF variant. If the PDF file is not part of the request, it is
     * downloaded from rechtstext_pdf_url. The PDF file is kept, so it is only downloaded once.
     *
     * @return string
     * @throws LTIError
     */
    public function getPdf(): string {
        if ($this->pdf !== null) {
            return $this->pdf;
        }
        if (!$this->hasPdf()) {
            throw new LTIError('No pdf available!', LTIError::INVALID_DOCUMENT_PDF);
        }

        if ($this->pdfBase64 !== '') {
            // Whitespace (e.g. line breaks) is ignored by base64_decode().
            $pdf = base64_decode($this->pdfBase64, true);
        } else {
            try {
                $pdf = $this->pdfDownloader->download($this->pdfUrl, $this->pdfMd5);
            } catch (\InvalidArgumentException | \RuntimeException $e) {
                throw new LTIError($e->getMessage(), LTIError::INVALID_DOCUMENT_PDF);
            }
        }

        if (!is_string($pdf) || (substr($pdf, 0, 4) !== '%PDF')) {
            throw new LTIError('Content of PDF file is invalid.', LTIError::INVALID_DOCUMENT_PDF);
        }

        $this->pdf = $pdf;
        return $this->pdf;
    }

    /**
     * Returns the parsed XML document of the push request.
     *
     * IT-Recht Kanzlei may transfer additional elements for individual partners, which are not
     * known to the SDK. Use this method to access them. Please note that the SDK does not
     * validate these elements, so you have to validate them yourself.
     *
     * For all elements known to the SDK, please use the dedicated getters. They return the
     * validated values, even if the returned XML document is changed.
     *
     * @return \SimpleXMLElement
     */
    public function getXml(): \SimpleXMLElement {
        return $this->xmlData;
    }
}
