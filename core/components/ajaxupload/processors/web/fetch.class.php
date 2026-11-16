<?php
/**
 * Fetch uploaded files
 *
 * @package ajaxupload
 * @subpackage processors
 */

use TreehillStudio\AjaxUpload\FilePond\FilePond;
use TreehillStudio\AjaxUpload\FilePond\Helper\Transfer;
use TreehillStudio\AjaxUpload\Processors\FilePondProcessor;

class AjaxUploadFetchProcessor extends FilePondProcessor
{
    public function process()
    {
        // Stop here if no data supplied
        $url = $this->getProperty('url');
        if (empty($url)) {
            $this->filePondFailure();
        }

        // Check for denied file extensions (the filename is created like in FilePond::fetch)
        if ($this->isDeniedFilename(FilePond::restrict_filename(pathinfo($url)['basename'] ?? ''))) {
            $this->filePondFailure(self::ERROR_FILE_TYPE);
        }

        // Is this a valid url
        if (FilePond::is_url($url)) {
            $trace = self::traceAndValidateUrl($url, 5, $this->getUserAgent());
            if (empty($trace)) {
                $this->filePondFailure();
            }
            $url = $trace['url'];
            $resolveRule = $trace['resolve'];
        } else {
            $this->filePondFailure();
        }

        // Let's try to get the remote file content using the already-validated host:port:ip pin
        // and abort the download, when it exceeds the maximum file size
        $file = FilePond::fetch($url, $resolveRule, $this->getMaxFetchSize(), $this->getUserAgent());

        // Something went wrong
        if (!$file) {
            $this->filePondFailure();
        }

        // Remote file is too large
        if ($file['error'] === 413) {
            $this->filePondFailure(self::ERROR_FILE_SIZE, 413);
        }

        // Remote server returned invalid response
        if ($file['error'] !== 0) {
            $this->filePondFailure($file['error']);
        }

        // Check the denied file extensions again, the filename is taken from the url after the redirects
        if ($this->isDeniedFilename($file['name'])) {
            if (isset($file['tmp_name']) && is_file($file['tmp_name'])) {
                @unlink($file['tmp_name']);
            }
            $this->filePondFailure(self::ERROR_FILE_TYPE);
        }

        // Check for the MIME type of uploaded files
        $hasContent = (isset($file['tmp_name']) && is_file($file['tmp_name'])) || isset($file['content']);
        if ($hasContent) {
            if (isset($file['tmp_name']) && is_file($file['tmp_name'])) {
                $mimeType = $this->finfoMimeTypeDetector->detectMimeTypeFromFile($file['tmp_name']);
            } elseif (isset($file['content'])) {
                $mimeType = $this->finfoMimeTypeDetector->detectMimeTypeFromBuffer($file['content']);
            } else {

                $this->filePondFailure();
            }
            if (!$this->isValidMimeType($mimeType)) {
                if (isset($file['tmp_name']) && is_file($file['tmp_name'])) {
                    @unlink($file['tmp_name']);
                }
                $this->filePondFailure(self::ERROR_FILE_TYPE);
            }
            $size = (isset($file['tmp_name']) && is_file($file['tmp_name'])) ? filesize($file['tmp_name']) : strlen($file['content']);
            if (!$this->isValidFileSize($size)) {
                if (isset($file['tmp_name']) && is_file($file['tmp_name'])) {
                    @unlink($file['tmp_name']);
                }
                $this->filePondFailure(self::ERROR_FILE_SIZE, 413);
            }
        } elseif ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
            // No content and no HEAD request? That's invalid.
            $this->filePondFailure();
        }

        // If we only return headers we store the file in the transfer folder
        if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
            // Read the content before the temporary file is moved to the transfer folder
            if (!isset($file['content']) && isset($file['tmp_name']) && is_file($file['tmp_name'])) {
                $file['content'] = file_get_contents($file['tmp_name']);
            }
            // Deal with this file as if it's a file transfer, will return unique id to client
            $transfer = new Transfer();
            $transfer->restore($file);
            FilePond::store_transfer(TRANSFER_DIR, $transfer);

            // Send transfer id back to client
            header('X-Content-Transfer-Id: ' . $transfer->getId());
        }

        // Return the file to the client
        FilePond::echo_file($file);
        @session_write_close();
        exit;
    }

    /**
     * Trace a URL redirection chain and only follow it if each step is secure.
     * Protects against: Loopback, Private IPs, Link-Local IPs, and DNS Rebinding.
     *
     * @param string $url
     * @param int $maxRedirects
     * @param string $userAgent The User-Agent header of the requests
     * @return array|false
     */
    public static function traceAndValidateUrl(string $url, int $maxRedirects = 5, string $userAgent = '')
    {
        $currentUrl = $url;
        $redirectCount = 0;

        while ($redirectCount <= $maxRedirects) {
            $parts = parse_url($currentUrl);
            if (!$parts || !isset($parts['scheme']) || !isset($parts['host'])) {
                return false;
            }

            // Only allow HTTP and HTTPS
            $scheme = strtolower($parts['scheme']);
            if (!in_array($scheme, ['http', 'https'], true)) {
                return false;
            }

            // Remove IPv6 brackets
            $host = trim($parts['host'], '[]');
            $isIpHost = (bool)filter_var($host, FILTER_VALIDATE_IP);
            $isIpv6Host = (bool)filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
            $urlHost = $isIpv6Host ? '[' . $host . ']' : $host;

            // Get the port
            $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

            // DNS Resolution (Prevents DNS Rebinding by locking the resolved IP)
            $ip = self::resolveHost($host);
            if (!$ip) {
                return false;
            }

            // IP Security Inspections
            if (!self::isAllowedIp($ip)) {
                return false;
            }

            // Send HTTP request and use the CURLOPT_RESOLVE's pinning rule (not needed for IP hosts)
            $ch = curl_init();
            $requestUrl = $scheme . '://' . $urlHost . ':' . $port . ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
            $resolveRule = $isIpHost ? null : $host . ':' . $port . ':' . (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '[' . $ip . ']' : $ip);

            curl_setopt_array($ch, [
                CURLOPT_URL => $requestUrl,
                CURLOPT_RESOLVE => $resolveRule ? [$resolveRule] : [],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => true,
                CURLOPT_NOBODY => true, // HEAD request only (saves bandwidth)
                CURLOPT_FOLLOWLOCATION => false, // IMPORTANT: We handle redirects manually!
                CURLOPT_TIMEOUT => 4,
                CURLOPT_USERAGENT => $userAgent,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);

            // If the IP is IPv6, instruct cURL accordingly
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V6);
            }

            $response = curl_exec($ch);
            $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            unset($ch); // curl_close() is deprecated since PHP 8.5

            if ($response === false) {
                return false;
            }

            // Evaluate the HTTP status code
            if ($statusCode >= 300 && $statusCode < 400 && !empty($redirectUrl)) {
                // Resolve relative redirect paths (e.g., Location: /index.php)
                if (parse_url($redirectUrl, PHP_URL_HOST) === null) {
                    $redirectUrl = $scheme . '://' . $urlHost . ':' . $port . '/' . ltrim($redirectUrl, '/');
                }

                $currentUrl = $redirectUrl;
                $redirectCount++;
            } else {
                // No more redirects -> target reached safely!
                return ['url' => $currentUrl, 'resolve' => $resolveRule];
            }
        }

        // Too many redirects
        return false;
    }

    /**
     * Get the User-Agent header of the remote requests. Some servers (i.e. Wikimedia) reject requests without it,
     * cURL does not send one by default. Control characters in the site name could break the header.
     *
     * @return string
     */
    private function getUserAgent(): string
    {
        $siteName = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string)$this->modx->getOption('site_name')));
        return 'AjaxUpload' . (($siteName !== '') ? ' (' . $siteName . ')' : '');
    }

    /**
     * Get the maximum download size in bytes. That is the maxFileSize snippet property or, if it is not set, the
     * upload_max_filesize PHP setting, so that a remote download is never unlimited.
     *
     * @return int
     */
    private function getMaxFetchSize(): int
    {
        $maxFileSize = $this->ajaxupload->parseFileSize($this->uidConfig['maxFileSize'] ?? '');
        if ($maxFileSize > 0) {
            return $maxFileSize;
        }
        // PHP shorthand byte values (i.e. 8M) use 1024 as base
        $iniValue = trim((string)ini_get('upload_max_filesize'));
        if (!preg_match('/^(\d+)\s*([KMG]?)$/i', $iniValue, $matches)) {
            return 0;
        }
        $multipliers = ['' => 1, 'K' => 1024, 'M' => 1024 * 1024, 'G' => 1024 * 1024 * 1024];
        return (int)$matches[1] * $multipliers[strtoupper($matches[2])];
    }

    /**
     * Resolve a host to one IP address. IP hosts are returned unchanged.
     *
     * @param string $host
     * @return false|string
     */
    private static function resolveHost(string $host)
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }
        // gethostbyname returns the unchanged host on failure
        $ip = gethostbyname($host);
        if ($ip !== $host && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $ip;
        }
        // IPv6 only hosts
        $records = @dns_get_record($host, DNS_AAAA);
        if (!empty($records[0]['ipv6']) && filter_var($records[0]['ipv6'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return $records[0]['ipv6'];
        }
        return false;
    }

    /**
     * Check whether the IP address is a public IP address that can be fetched.
     *
     * @param string $ip
     * @return bool
     */
    private static function isAllowedIp(string $ip): bool
    {
        // Check IPv4-mapped/IPv4-compatible IPv6 addresses (::ffff:127.0.0.1, ::127.0.0.1) as IPv4
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($ip);
            if ($packed !== false && in_array(substr($packed, 0, 12), [str_repeat("\0", 10) . "\xff\xff", str_repeat("\0", 12)], true)) {
                $ip = inet_ntop(substr($packed, 12));
            }
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        return !self::isLoopbackIp($ip) &&
            !self::isLinkLocalIp($ip) &&
            !self::isPrivateIp($ip) &&
            !self::isReservedIp($ip) &&
            !self::isSharedAddressIp($ip);
    }

    private static function isReservedIp(string $ip): bool
    {
        // Contains 0.0.0.0/8, 240.0.0.0/4, ::/128, ::ffff:0:0/96 etc.
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE)) {
            return true;
        }
        // PHP 8.2+: Non globally routable ranges (RFC 6890)
        if (defined('FILTER_FLAG_GLOBAL_RANGE') && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return true;
        }
        return false;
    }

    private static function isSharedAddressIp(string $ip): bool
    {
        // Carrier-grade NAT range 100.64.0.0/10 (not covered by PHP < 8.2)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            return ($long & 0xFFC00000) === (ip2long('100.64.0.0') & 0xFFC00000);
        }
        return false;
    }

    private static function isLoopbackIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return strpos($ip, '127.') === 0;
        }
        return $ip === '::1' || $ip === '0000:0000:0000:0000:0000:0000:0000:0001';
    }

    private static function isLinkLocalIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return strpos($ip, '169.254.') === 0;
        }
        $hex = unpack('H*', inet_pton($ip));
        return $hex && in_array(substr($hex[1], 0, 3), ['fe8', 'fe9', 'fea', 'feb'], true);
    }

    private static function isPrivateIp(string $ip): bool
    {
        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE);
    }
}

return 'AjaxUploadFetchProcessor';
