<?php

namespace TreehillStudio\AjaxUpload\FilePond;

use Exception;
use TreehillStudio\AjaxUpload\FilePond\Helper\Post;
use TreehillStudio\AjaxUpload\FilePond\Helper\Transfer;

class FilePond
{
    /**
     * The name of the variants subfolder inside a transfer folder
     */
    const TRANSFER_VARIANTS_DIR = 'variants';

    /**
     * @param string $url
     * @param string|null $resolveRule Optional "host:port:ip" pin, so this final download
     *   reuses the already-validated IP instead of doing its own, separate DNS lookup
     * @param int $maxFileSize Maximum download size in bytes, 0 for no limit. A larger download is aborted
     *   and an array with the error 413 is returned.
     * @param string $userAgent The User-Agent header of the request. Some servers (i.e. Wikimedia) reject requests
     *   without it, cURL does not send one by default.
     * @return array|false
     */
    public static function fetch(string $url, ?string $resolveRule = null, int $maxFileSize = 0, string $userAgent = '')
    {
        try {
            // Create temp file
            $out = tmpfile();

            // Go!
            $ch = curl_init(str_replace(' ', '%20', $url));
            curl_setopt($ch, CURLOPT_FILE, $out);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // the redirect chain has to be checked outside
            curl_setopt($ch, CURLOPT_TIMEOUT, 50);
            if ($userAgent !== '') {
                curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
            }
            if ($resolveRule) {
                curl_setopt($ch, CURLOPT_RESOLVE, [$resolveRule]);
            }
            if ($maxFileSize > 0) {
                // Abort early, if the server sends a larger Content-Length
                curl_setopt($ch, CURLOPT_MAXFILESIZE, $maxFileSize);
                // Abort during the download, if the server sends no or a wrong Content-Length
                curl_setopt($ch, CURLOPT_NOPROGRESS, false);
                curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, function ($ch, $downloadSize, $downloaded) use ($maxFileSize) {
                    return ($downloaded > $maxFileSize) ? 1 : 0;
                });
            }

            if (!curl_exec($ch)) {
                $errno = curl_errno($ch);
                if (in_array($errno, [CURLE_FILESIZE_EXCEEDED, CURLE_ABORTED_BY_CALLBACK], true)) {
                    unset($ch); // curl_close() is deprecated since PHP 8.5
                    fclose($out);
                    return ['error' => 413];
                }
                throw new Exception(curl_error($ch), $errno);
            }

            $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $length = curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            unset($ch); // curl_close() is deprecated since PHP 8.5

            return [
                'tmp_name' => stream_get_meta_data($out)['uri'],
                'name' => self::restrict_filename(pathinfo($url)['basename']),
                'type' => $type,
                'length' => $length,
                'error' => $code >= 200 && $code < 300 ? 0 : $code,
                'ref' => $out, // Need this so the file is not automatically removed
            ];
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * @param string $filename
     * @return string
     */
    public static function sanitize_filename(string $filename): string
    {
        $info = pathinfo(self::trim_filename($filename));
        $name = self::sanitize_filename_part($info['filename'] ?? '');
        $extension = self::sanitize_filename_part($info['extension'] ?? '');
        return self::trim_filename((strlen($name) > 0 ? $name : '_') . (strlen($extension) > 0 ? '.' . $extension : '')) ?: '_';
    }

    /**
     * Remove trailing dots and whitespace from a filename. Windows removes them anyway, so that i.e. "image.php."
     * would become "image.php" and the real file extension would be hidden from an extension check.
     *
     * @param string $filename
     * @return string
     */
    public static function trim_filename(string $filename): string
    {
        return rtrim($filename, ". \t\n\r\0\x0B");
    }

    /**
     * @param $str
     * @return array|string|string[]|null
     */
    public static function sanitize_filename_part($str)
    {
        return preg_replace('/[^a-zA-Z0-9\-_.\s]/', '', $str);
    }

    /**
     * @param string $filename
     * @return string
     */
    public static function restrict_filename(string $filename): string
    {
        $info = pathinfo(self::trim_filename($filename));
        $name = self::restrict_filename_part($info['filename'] ?? '');
        $extension = self::restrict_filename_part($info['extension'] ?? '');
        // Trim again, the removed characters could leave trailing dots or whitespace, i.e. "image.php .%"
        return self::trim_filename((strlen($name) > 0 ? $name : '_') . (strlen($extension) > 0 ? '.' . $extension : '')) ?: '_';
    }

    /**
     * @param $str
     * @return array|string|string[]|null
     */
    public static function restrict_filename_part($str)
    {
        return preg_replace('/[\0\x0B\t\n\r\f\a&=+%#<>~`@?\[\]{}|^\'\"\\\\\/]/', '', $str);
    }

    /**
     * @param string $path
     * @return void
     */
    public static function remove_directory(string $path)
    {
        if (!is_dir($path)) {
            return;
        }
        // scandir instead of glob with GLOB_BRACE, that is not available on all systems (i.e. Alpine Linux)
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $file) {
            $file = $path . DIRECTORY_SEPARATOR . $file;
            if (is_file($file) || is_link($file)) {
                @unlink($file);
            }
        }
        @rmdir($path);
    }

    /**
     * @param string $path
     * @param string $id
     * @return void
     */
    public static function remove_transfer_directory(string $path, string $id)
    {
        // Don't remove anything if the transfer id is not valid (just a security precaution)
        if (!self::is_valid_transfer_id($id)) {
            return;
        }

        self::remove_directory($path . DIRECTORY_SEPARATOR . $id . DIRECTORY_SEPARATOR . self::TRANSFER_VARIANTS_DIR);
        self::remove_directory($path . DIRECTORY_SEPARATOR . $id);
    }

    /**
     * @param string $path
     * @return bool
     */
    public static function create_directory(string $path): bool
    {
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
            return true;
        }
        return false;
    }

    /**
     * @param string $path
     * @return void
     */
    public static function secure_directory(string $path)
    {
        $content = '# Don\'t list directory contents
IndexIgnore *
# Disable script execution
AddHandler cgi-script .php .pl .jsp .asp .sh .cgi
Options -ExecCGI -Indexes';
        file_put_contents($path . DIRECTORY_SEPARATOR . '.htaccess', $content);
    }

    /**
     * @param string $path
     * @return void
     */
    public static function create_secure_directory(string $path)
    {
        $created = self::create_directory($path);
        if ($created) {
            self::secure_directory($path);
        }
    }

    /**
     * @param string $path
     * @param string $data
     * @param string $filename
     * @return void
     */
    public static function write_file(string $path, string $data, string $filename)
    {
        $handle = fopen($path . DIRECTORY_SEPARATOR . $filename, 'w');
        fwrite($handle, $data);
        fclose($handle);
    }

    /**
     * @param string $str
     * @return bool
     */
    public static function is_url(string $str): bool
    {
        if (!filter_var($str, FILTER_VALIDATE_URL)) return false;
        return in_array(parse_url($str, PHP_URL_SCHEME), ['http', 'https', 'ftp']);
    }

    /**
     * @param array|string $file
     * @return void
     */
    public static function echo_file($file)
    {
        // Read file object
        if (is_string($file)) {
            $file = self::read_file($file);
        }

        // Something went wrong while reading the file
        if (!$file) {
            http_response_code(500);
            return;
        }

        $content = $file['content'] ?? self::read_file_contents($file['tmp_name'] ?? '');
        if ($content === false) {
            http_response_code(500);
            return;
        }

        // Allow to read Content Disposition (so we can read the file name on the client side)
        header('Access-Control-Expose-Headers: Content-Disposition, Content-Length, X-Content-Transfer-Id');
        // The file is served from the site domain. Never use a content type sent by a remote server or the client,
        // never let the browser sniff or render the content (i.e. HTML or SVG) to prevent cross-site scripting.
        header('Content-Type: ' . self::detect_mime_type($content));
        header('Content-Length: ' . strlen($content));
        header('Content-Disposition: ' . self::content_disposition(self::restrict_filename($file['name'] ?? 'file')));
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: default-src \'none\'; sandbox');

        echo $content;
    }

    /**
     * Create the Content-Disposition header value. A filename with non-ASCII characters (i.e. Größe.jpg) is sent
     * additionally as UTF-8 encoded filename* parameter (RFC 5987), because the header is read as ISO-8859-1 by the
     * browser. FilePond prefers the filename* parameter and decodes it with decodeURI.
     *
     * @param string $filename A filename restricted with FilePond::restrict_filename
     * @return string
     */
    public static function content_disposition(string $filename): string
    {
        if (!preg_match('/[^\x20-\x7E]/', $filename)) {
            return 'attachment; filename="' . $filename . '"';
        }
        // ASCII fallback for clients that don't support the filename* parameter
        $fallback = preg_replace('/[^\x20-\x7E]+/', '_', $filename);
        // Encode only non-ASCII characters, control characters, space and %, so that decodeURI restores the filename
        $encoded = preg_replace_callback('/[^\x21-\x24\x26-\x7E]/', function ($matches) {
            return rawurlencode($matches[0]);
        }, $filename);
        return 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . $encoded;
    }

    /**
     * Detect the MIME type of the file content
     *
     * @param string $content
     * @return string
     */
    public static function detect_mime_type(string $content): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $type = $finfo->buffer($content);
        return (is_string($type) && $type !== '') ? $type : 'application/octet-stream';
    }

    /**
     * @param string $filename
     * @return false|mixed
     */
    public static function read_file_contents(string $filename)
    {
        if (!$filename) return false;
        $file = self::read_file($filename);
        if (!$file) return false;
        return $file['content'];
    }

    /**
     * @param string $filename
     * @return array|false
     */
    public static function read_file(string $filename)
    {
        if (!is_file($filename) || !is_readable($filename)) return false;
        // file_get_contents also works with empty files (fread with length 0 throws a ValueError)
        $content = file_get_contents($filename);
        if ($content === false) return false;
        return [
            'tmp_name' => $filename,
            'name' => basename($filename),
            'content' => $content,
            'type' => mime_content_type($filename),
            'length' => filesize($filename),
            'error' => 0
        ];
    }

    /**
     * @param array $file
     * @param string $path
     * @param bool $sanitize
     * @param bool $overwrite
     * @return false|string
     */
    public static function move_temp_file(array $file, string $path, bool $sanitize = true, bool $overwrite = true)
    {
        $filename = self::restrict_filename($file['name']);
        $filename = ($sanitize) ? self::sanitize_filename($filename) : $filename;
        if (!$overwrite && file_exists($path . DIRECTORY_SEPARATOR . $filename)) {
            return false;
        }
        $filepath = $path . DIRECTORY_SEPARATOR . $filename;
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            return $filepath;
        } else {
            return false;
        }

    }

    /**
     * @param array $file
     * @param string $path
     * @param bool $sanitize
     * @param bool $overwrite
     * @return false|string
     */
    public static function move_file(array $file, string $path, bool $sanitize = true, bool $overwrite = true)
    {
        $filename = ($sanitize) ? self::sanitize_filename($file['name']) : $file['name'];
        if (!$overwrite && file_exists($path . DIRECTORY_SEPARATOR . $filename)) {
            return false;
        }
        if (is_uploaded_file($file['tmp_name'])) {
            return self::move_temp_file($file, $path, $sanitize, $overwrite);
        }
        $filepath = $path . DIRECTORY_SEPARATOR . $filename;
        // The caller handles and logs a failed move
        if (@rename($file['tmp_name'], $filepath)) {
            return $filepath;
        } else {
            return false;
        }
    }

    /**
     * @param string $path
     * @param Transfer $transfer
     * @return void
     */
    public static function store_transfer(string $path, Transfer $transfer)
    {
        // Create transfer directory
        $path = $path . DIRECTORY_SEPARATOR . $transfer->getId();
        self::create_secure_directory($path);

        // Store metadata
        if ($transfer->getMetadata()) {
            self::write_file($path, @json_encode($transfer->getMetadata()), METADATA_FILENAME);
        }

        // Store main file if set (if not set, we expect to receive chunks in the near future)
        $files = $transfer->getFiles();

        if ($files === null) return;
        $file = $files[0];
        self::move_file($file, $path, false);

        // Store variants
        if (count($transfer->getFiles()) > 1) {

            $files = array_slice($files, 1);
            $variants = $path . DIRECTORY_SEPARATOR . self::TRANSFER_VARIANTS_DIR;
            self::create_secure_directory($variants);

            foreach ($files as $file) {
                self::move_file($file, $variants, false);
            }
        }
    }

    /**
     * @param string $path
     * @param string $pattern
     * @return array
     */
    public static function get_files(string $path, string $pattern): array
    {
        $results = [];
        $files = glob($path . DIRECTORY_SEPARATOR . $pattern) ?: [];
        foreach ($files as $file) {
            // Skip folders, i.e. the variants folder inside a transfer folder
            if (!is_file($file)) {
                continue;
            }
            $results[] = self::create_file_object($file);
        }
        return $results;
    }

    /**
     * @param string $path
     * @param string $pattern
     * @return mixed|null
     */
    public static function get_file(string $path, string $pattern)
    {
        $result = self::get_files($path, $pattern);
        if (count($result) > 0) {
            return $result[0];
        }
        return null;
    }

    /**
     * @param string $filename
     * @return array
     */
    public static function create_file_object(string $filename): array
    {
        return [
            'tmp_name' => $filename,
            'name' => basename($filename),
            'type' => mime_content_type($filename),
            'length' => filesize($filename),
            'error' => 0
        ];
    }

    /**
     * @param string $id
     * @return false|int
     */
    public static function is_valid_transfer_id(string $id)
    {
        return preg_match('/^[0-9a-fA-F]{32}$/', $id);
    }

    /**
     * @param string $path
     * @param string $id
     * @return false|Transfer
     */
    public static function get_transfer(string $path, string $id)
    {
        if (!self::is_valid_transfer_id($id)) {
            return false;
        }

        $transfer = new Transfer($id);
        $path = $path . DIRECTORY_SEPARATOR . $id;
        // The pattern * does not match dot files like .htaccess, .metadata or the .patch.* chunks
        $file = self::get_file($path, '*');
        $metadata = self::get_file($path, METADATA_FILENAME);
        $variants = self::get_files($path . DIRECTORY_SEPARATOR . self::TRANSFER_VARIANTS_DIR, '*');
        $transfer->restore($file, $variants, [], $metadata);

        return $transfer;
    }

    /**
     * @param string $entry
     * @return false|Post
     */
    public static function get_post(string $entry)
    {
        if (isset($_FILES[$entry])) {
            return new Post($entry);
        } elseif (isset($_POST[$entry])) {
            return new Post($entry);
        }
        return false;
    }
}
