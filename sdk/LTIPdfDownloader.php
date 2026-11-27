<?php
/*
 * Please do NOT edit this class to ensure that the code remains executable.
 */

namespace ITRechtKanzlei\LegalText\Sdk;

/**
 * Downloads the PDF variant of a legal text (rechtstext_pdf_url).
 *
 * By default, the PDF file is only downloaded via HTTPS with a valid certificate from the
 * servers of IT-Recht Kanzlei (see ALLOWED_HOSTS). This prevents anyone who obtains the access
 * credentials of an interface from making the system send requests to other servers, e.g.
 * within its internal network.
 *
 * Test hosts (see LTI::addAllowedPdfHost()) may also be accessed via HTTP or via HTTPS with
 * an invalid certificate, and may be IP addresses.
 *
 * @internal This class is used by LTIPushData. Use LTIPushData::getPdf() to get the PDF file.
 */
class LTIPdfDownloader {
    /**
     * @var string[] Hosts the PDF variant of a legal text may be downloaded from.
     *               Subdomains are allowed as well. See LTI::addAllowedPdfHost().
     */
    public const ALLOWED_HOSTS = ['it-recht-kanzlei.de', 'itrk.legal'];

    /** @var int Maximum size of a downloaded PDF file in bytes. */
    private const MAX_SIZE = 20 * 1024 * 1024;

    /** @var int Timeout in seconds for establishing the connection. */
    private const CONNECT_TIMEOUT = 10;

    /** @var int Timeout in seconds for the download. */
    private const TIMEOUT = 30;

    /**
     * @var string Grammar of a download URL of IT-Recht Kanzlei: "https://", a host name of ASCII
     * letters, digits and hyphens (no empty labels, no percent-encoding, IDN only as punycode),
     * an optional port and an optional path, query or fragment of printable ASCII characters.
     * The grammar ensures that every URL parser determines the same host.
     */
    private const URL_PATTERN = '/^https:\/\/([a-z0-9-]+(?:\.[a-z0-9-]+)*\.?)(?::([0-9]{1,5}))?(?:[\/?#][\x21-\x7E]*)?$/iD';

    /** @var string[] Hosts allowed for testing purposes, see LTI::addAllowedPdfHost(). */
    private $testHosts;

    /**
     * @param string[] $testHosts Hosts allowed for testing purposes, see LTI::addAllowedPdfHost().
     */
    public function __construct(array $testHosts = []) {
        $this->testHosts = $testHosts;
    }

    /**
     * Normalizes a host name or IP address for comparison: lowercase, without the brackets
     * of an IPv6 address and without a trailing dot.
     *
     * @param string $host
     * @return string
     */
    private static function normalizeHost(string $host): string {
        return rtrim(trim(strtolower($host), '[]'), '.');
    }

    /**
     * Checks whether the host is one of the allowed hosts or a subdomain of it.
     * IP addresses have to match exactly.
     *
     * @param string $host Normalized host (see normalizeHost()).
     * @param string[] $allowedHosts
     * @return bool
     */
    private static function isHostAllowed(string $host, array $allowedHosts): bool {
        foreach ($allowedHosts as $allowedHost) {
            $allowedHost = self::normalizeHost($allowedHost);
            if ($allowedHost === '') {
                continue;
            }
            if ($host === $allowedHost) {
                return true;
            }
            if ((filter_var($allowedHost, FILTER_VALIDATE_IP) === false)
                && (substr($host, -strlen('.' . $allowedHost)) === '.' . $allowedHost)
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Checks the URL and determines whether it points to a test host.
     *
     * @param string $url
     * @return bool True if the URL points to a test host, false if it points to IT-Recht Kanzlei.
     * @throws \InvalidArgumentException If the PDF file may not be downloaded from the URL.
     */
    private function checkUrl(string $url): bool {
        // Whitespace, control characters, backslashes and user info ("@") are not allowed. URL
        // parsers interpret them differently, so the checked host could differ from the host
        // that is actually requested.
        if (preg_match('/[\x00-\x20\x7F\\\\@]/', $url)) {
            throw new \InvalidArgumentException('The URL is not valid.');
        }
        if (self::isAllowedDownloadUrl($url)) {
            return false;
        }
        if ($this->isTestHostUrl($url)) {
            return true;
        }
        throw new \InvalidArgumentException('The URL is not a valid HTTPS URL of IT-Recht Kanzlei.');
    }

    /**
     * Checks whether the URL is a download URL of IT-Recht Kanzlei: it has to match the grammar
     * (see URL_PATTERN), the host has to be one of ALLOWED_HOSTS or a subdomain of it and the
     * port, if any, has to be valid.
     *
     * @param string $url
     * @return bool
     */
    private static function isAllowedDownloadUrl(string $url): bool {
        if (!preg_match(self::URL_PATTERN, $url, $match)) {
            return false;
        }
        if (!self::isHostAllowed(self::normalizeHost($match[1]), self::ALLOWED_HOSTS)) {
            return false;
        }
        $port = isset($match[2]) ? $match[2] : '';
        return ($port === '') || (((int)$port >= 1) && ((int)$port <= 65535));
    }

    /**
     * Checks whether the URL points to one of the test hosts added via LTI::addAllowedPdfHost().
     * For test hosts, HTTP is allowed as well, so the URL is not checked against the grammar.
     *
     * @param string $url
     * @return bool
     */
    private function isTestHostUrl(string $url): bool {
        if ($this->testHosts === []) {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        return in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && self::isHostAllowed(self::normalizeHost($parts['host']), $this->testHosts);
    }

    /**
     * Checks whether the PDF file may be downloaded from the URL.
     *
     * @param string $url
     * @return void
     * @throws \InvalidArgumentException If the PDF file may not be downloaded from the URL.
     */
    public function validateUrl(string $url): void {
        $this->checkUrl($url);
    }

    /**
     * Downloads the PDF file and verifies its checksum.
     *
     * @param string $url
     * @param string|null $md5 The expected MD5 checksum, if available.
     * @return string The content of the downloaded file.
     * @throws \InvalidArgumentException If the PDF file may not be downloaded from the URL.
     * @throws \RuntimeException If the download fails or the checksum does not match.
     */
    public function download(string $url, ?string $md5 = null): string {
        $isTestHost = $this->checkUrl($url);
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('Extension cURL not available on host system.');
        }

        $result = '';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        if ($isTestHost) {
            // Test servers (see LTI::addAllowedPdfHost()) may use HTTP or an invalid certificate.
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        } else {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        // Redirects are not followed. The protocols are restricted anyway, just in case.
        curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::TIMEOUT);
        curl_setopt($ch, CURLOPT_AUTOREFERER, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, string $chunk) use (&$result): int {
            if (strlen($result) + strlen($chunk) > self::MAX_SIZE) {
                // Returning a different length aborts the transfer.
                return 0;
            }
            $result .= $chunk;
            return strlen($chunk);
        });
        curl_exec($ch);
        $error = null;
        if (($errNo = curl_errno($ch)) !== CURLE_OK) {
            $error = ($errNo === CURLE_WRITE_ERROR)
                ? sprintf('Unable to download PDF file. The file exceeds the maximum size of %d bytes.', self::MAX_SIZE)
                : sprintf('Unable to download PDF file. cURL error (%d): %s', $errNo, curl_error($ch));
        } elseif (($statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE)) !== 200) {
            $error = sprintf('Unable to download PDF file. HTTP status code: %d.', $statusCode);
        }
        (PHP_VERSION_ID < 80000) ? curl_close($ch) : null;

        if ($error !== null) {
            throw new \RuntimeException($error);
        }
        if (($md5 !== null) && !hash_equals(strtolower($md5), md5($result))) {
            throw new \RuntimeException('The checksum of the downloaded PDF file does not match.');
        }
        return $result;
    }
}
