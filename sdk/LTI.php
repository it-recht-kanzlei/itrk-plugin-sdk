<?php
/*
 * Please do NOT edit this class to ensure that the code remains executable.
 */
namespace ITRechtKanzlei\LegalText\Sdk;

class LTI {
    public const SDK_VERSION = '1.4.0';

    private $ltiHandler;
    private $shopVersion;
    private $modulVersion;
    private $errorCallback = null;
    private $includeErrorStackTrace = false;
    private $additionalPdfHosts = [];

    /**
     * @param LTIHandler $ltiHandler Your implementation of the LTIHandler
     * @param string $shopVersion
     * @param string $modulVersion
     */
    public function __construct(LTIHandler $ltiHandler, string $shopVersion, string $modulVersion) {
        $this->ltiHandler = $ltiHandler;
        $this->shopVersion = $shopVersion;
        $this->modulVersion = $modulVersion;
    }

    /**
     * @return string
     */
    public function getSdkVersion(): string {
        return self::SDK_VERSION;
    }

    /**
     * You can define a callback that is executed if an exception is thrown during the
     * processing of the XML request.
     * This allows you to log unexpected errors, for example. However, the exception
     * cannot be suppressed or replaced.
     *
     * @param callable|null $errorCallback
     * @return $this
     */
    public function setErrorCallback(?callable $errorCallback): self {
        $this->errorCallback = $errorCallback;
        return $this;
    }

    /**
     * Enable this option to include a stack trace in the error result.
     * Mainly used for debugging purposes.
     *
     * @param bool $includeErrorStackTrace
     * @return $this
     */
    public function setIncludeErrorStackTrace(bool $includeErrorStackTrace): self {
        $this->includeErrorStackTrace = $includeErrorStackTrace;
        return $this;
    }

    /**
     * !!! FOR DEVELOPMENT ONLY - NEVER USE THIS METHOD IN A PRODUCTION SYSTEM !!!
     *
     * By default, the PDF variant of a legal text is only downloaded via HTTPS with a valid
     * certificate from the servers of IT-Recht Kanzlei (see LTIPdfDownloader::ALLOWED_HOSTS).
     * Use this method to allow your own test server, e.g. "test.example.com", "localhost"
     * or "192.168.0.10". Subdomains of a host name are allowed as well, IP addresses have
     * to match exactly.
     *
     * For these hosts, the security checks of the download are relaxed: The PDF file may be
     * downloaded via HTTP or via HTTPS with an invalid certificate (e.g. self-signed).
     *
     * The URL of the PDF file is part of the request. Anyone who obtains the access credentials
     * of your interface could make your system send requests to the allowed hosts. In a
     * production system, this may expose internal services or allow manipulated downloads.
     * Therefore, never call this method in the production version of your plugin, not even
     * depending on a setting.
     *
     * @param string $host The host name or IP address of your test server.
     * @return $this
     */
    public function addAllowedPdfHost(string $host): self {
        $this->additionalPdfHosts[] = $host;
        return $this;
    }

    /**
     * Processes the received XML file. This function will call the corresponding handler
     * methods of your LTIHandler class. Use the __toString() method of LTIResult to generate
     * the expected XML response.
     *
     * @param string|null $xml
     * @return LTIResult The result of your LTIHandler or an LTIErrorResult.
     */
    public function handleRequest(?string $xml): LTIResult {
        $authenticated = false;
        try {
            $this->ltiHandler->preHandleRequest();
            $xmlData = $this->parseRequest($xml);
            $this->checkApiVersion($xmlData);
            $this->authenticate($xmlData);
            $authenticated = true;

            return $this->executeAction($xmlData)
                ->setResponseContext($this->shopVersion, $this->modulVersion, true);

        } catch (\Throwable $e) {
            $this->callErrorCallback($e);
            return (new LTIErrorResult($e, $this->includeErrorStackTrace))
                ->setResponseContext($this->shopVersion, $this->modulVersion, $authenticated);
        }
    }

    /**
     * @param string|null $xml
     * @return \SimpleXMLElement
     * @throws LTIError
     */
    private function parseRequest(?string $xml): \SimpleXMLElement {
        // Remove the UTF-8 byte order mark first, so that whitespace after it is trimmed as well.
        if (($xml !== null) && (strncmp($xml, "\xEF\xBB\xBF", 3) === 0)) {
            $xml = substr($xml, 3);
        }
        if (($xml === null) || (($xml = trim($xml)) === '')) {
            throw new LTIError('No XML data provided.', LTIError::PARSING_ERROR);
        }
        if (!function_exists('simplexml_load_string')) {
            throw new LTIError('Extension SimpleXML not available on host system.', LTIError::PARSING_ERROR);
        }
        return self::parseXml($xml);
    }

    /**
     * @param \SimpleXMLElement $xmlData
     * @return void
     * @throws LTIError
     */
    private function checkApiVersion(\SimpleXMLElement $xmlData): void {
        $apiVersion = (string)$xmlData->api_version;
        if ($apiVersion === '') {
            throw new LTIError('No API version has been provided.', LTIError::INVALID_API_VERSION);
        }
        // All versions 1.x are supported: at least two numeric components, the first one has to be 1.
        if (!preg_match('/^([0-9]+)(\.[0-9]+)+$/D', $apiVersion, $match) || ((int)$match[1] !== 1)) {
            throw new LTIError('The API version is not supported.', LTIError::INVALID_API_VERSION);
        }
    }

    /**
     * Checks the credentials using your LTIHandler. A token is preferred over username and password.
     *
     * @param \SimpleXMLElement $xmlData
     * @return void
     * @throws LTIError If the credentials are missing or invalid.
     */
    private function authenticate(\SimpleXMLElement $xmlData): void {
        $token = (string)$xmlData->user_auth_token;
        $username = (string)$xmlData->user_username;
        $password = (string)$xmlData->user_password;

        if ($token !== '') {
            if (!$this->ltiHandler->isTokenValid($token)) {
                throw new LTIError('Invalid authentication token.', LTIError::INVALID_AUTH_TOKEN);
            }
        } elseif (($username !== '') && ($password !== '')) {
            if (!$this->ltiHandler->validateUserPass($username, $password)) {
                throw new LTIError('Invalid username and password.', LTIError::INVALID_AUTH_TOKEN);
            }
        } else {
            throw new LTIError('Missing authentication credentials.', LTIError::INVALID_AUTH_TOKEN);
        }
    }

    /**
     * Executes the requested action using your LTIHandler.
     *
     * @param \SimpleXMLElement $xmlData
     * @return LTIResult
     * @throws \Throwable
     */
    private function executeAction(\SimpleXMLElement $xmlData): LTIResult {
        $action = strtolower((string)$xmlData->action);
        switch ($action) {
            case '':
                throw new LTIError('Missing action.', LTIError::INVALID_ACTION);
            case 'push':
                $data = new LTIPushData($xmlData, new LTIPdfDownloader($this->additionalPdfHosts));
                if (($data->getCountry() === 'XX') && ($data->getLanguageIso639_1() === 'xx')) {
                    // Legacy credentials verification.
                    throw new LTIError('Credentials OK', LTIError::VALID_AUTH_TOKEN);
                }
                return $this->ltiHandler->handleActionPush($data);
            case 'getaccountlist':
                return $this->ltiHandler->handleActionGetAccountList();
            case 'getversion':
                return $this->ltiHandler->handleActionGetVersion();
            default:
                throw new LTIError('Invalid action sent: ' . $action, LTIError::INVALID_ACTION);
        }
    }

    /**
     * @param \Throwable $e
     * @return void
     */
    private function callErrorCallback(\Throwable $e): void {
        if (!is_callable($this->errorCallback)) {
            return;
        }
        try {
            call_user_func($this->errorCallback, $e);
        } catch (\Throwable $callbackError) {
            // An error in the callback must not prevent the error response.
        }
    }

    /**
     * Parses the received XML document.
     *
     * Document type definitions are not part of the LTI XML specification. They are rejected,
     * as they can be used to load external resources (XXE) or to exhaust the memory by
     * recursively expanding entities. To make sure that the check for a DOCTYPE cannot be
     * circumvented by another character encoding, only UTF-8 encoded documents are accepted.
     *
     * @param string $xml
     * @return \SimpleXMLElement
     * @throws LTIError
     */
    private static function parseXml(string $xml): \SimpleXMLElement {
        if (strpos($xml, "\0") !== false
            || !preg_match('//u', $xml)
            || preg_match('/^<\?xml[^>]*\bencoding\s*=\s*["\'](?!utf-?8["\'])/i', $xml)
        ) {
            throw new LTIError('The XML document has to be UTF-8 encoded.', LTIError::PARSING_ERROR);
        }
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new LTIError('Document type definitions are not allowed.', LTIError::PARSING_ERROR);
        }

        // Collect parsing errors instead of emitting warnings. The previous state is restored
        // afterwards, as it is a global setting that affects the rest of the application.
        $useInternalErrors = libxml_use_internal_errors(true);
        // Remove errors of the rest of the application, so only errors of this document are reported.
        libxml_clear_errors();
        $disableEntityLoader = (PHP_VERSION_ID < 80000);
        if ($disableEntityLoader) {
            // Deprecated as of PHP 8.0, where external entities are not loaded by default.
            $entityLoaderDisabled = libxml_disable_entity_loader(true);
        }
        $xmlData = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        if ($disableEntityLoader) {
            libxml_disable_entity_loader($entityLoaderDisabled);
        }
        $error = self::getFirstXmlError();
        // The collected errors would otherwise accumulate in long-running processes.
        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);

        if ($xmlData === false) {
            $message = 'Error parsing xml value.';
            if ($error !== null) {
                $message = sprintf(
                    'Error parsing xml value: %s (line %d, column %d).',
                    $error['message'],
                    $error['line'],
                    $error['column']
                );
            }
            throw new LTIError($message, LTIError::PARSING_ERROR);
        }
        if ($xmlData->getName() !== 'api') {
            throw new LTIError('The root element has to be "api".', LTIError::PARSING_ERROR);
        }
        return $xmlData;
    }

    /**
     * Returns the first error that occurred while parsing the XML document. Warnings are only
     * returned if there is no error, as the first error usually describes the actual problem.
     *
     * The message only describes the received document. It is safe to return it to the sender,
     * as document type definitions (which could include local files) are rejected beforehand.
     * It is shortened, as a large invalid document may result in long messages.
     *
     * @return array|null ['message' => string, 'line' => int, 'column' => int] or null if there is no error.
     */
    private static function getFirstXmlError(): ?array {
        $first = null;
        foreach (libxml_get_errors() as $error) {
            if ($error->level >= LIBXML_ERR_ERROR) {
                $first = $error;
                break;
            }
            if ($first === null) {
                $first = $error;
            }
        }
        if ($first === null) {
            return null;
        }

        $message = trim($first->message);
        // Shorten by characters, not bytes, to keep the message valid UTF-8.
        if (preg_match('/^.{201}/su', $message)) {
            $message = preg_replace('/^(.{200}).*$/su', '$1', $message) . '...';
        }
        return [
            'message' => $message,
            'line'    => $first->line,
            'column'  => $first->column,
        ];
    }

    /**
     * Helper method for generating a token. The token is used to authenticate
     * the IT Recht Kanzlei Push Service to your system.
     * Once the token has been generated, it should be saved in your system and
     * displayed to the client. The client then inserts the token when setting
     * up the interface in the client portal.
     * @see LTIHandler::isTokenValid()
     *
     * @param int $length The length of the token
     * @param string|null $alphabet A list of characters the token is composed of.
     * @return string A token
     */
    public static function generateToken(int $length = 32, ?string $alphabet = null): string {
        if (!$alphabet) {
            $alphabet = implode(range('a', 'z')).implode(range('A', 'Z')).implode(range(0, 9));
        }
        $alphabetLength = strlen($alphabet) - 1;
        $token = '';
        for ($i = 0; $i < $length; ++$i) {
            $token .= substr($alphabet, random_int(0, $alphabetLength), 1);
        }
        return $token;
    }
}
