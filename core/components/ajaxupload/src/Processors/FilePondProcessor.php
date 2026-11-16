<?php
/**
 * Abstract processor
 *
 * @package ajaxupload
 * @subpackage processors
 */

namespace TreehillStudio\AjaxUpload\Processors;

use League\MimeTypeDetection\FinfoMimeTypeDetector;
use TreehillStudio\AjaxUpload\FilePond\FilePond;
use xPDO;

/**
 * Class Processor
 */
abstract class FilePondProcessor extends Processor
{
    /**
     * Error codes in the response body of a failed request. The script chunk shows the according FilePond label
     * in the language of the snippet, the connector does not know that language.
     */
    const ERROR_FILE_TYPE = 'fileType';
    const ERROR_FILE_SIZE = 'fileSize';

    /**
     * @var string $uid
     */
    protected string $uid;

    /**
     * @var array|null
     */
    protected ?array $uidConfig;

    /**
     * @var FinfoMimeTypeDetector
     */
    protected FinfoMimeTypeDetector $finfoMimeTypeDetector;

    /**
     * {@inheritDoc}
     * @return mixed
     */
    abstract public function process();

    /**
     * @return bool
     */
    public function initialize(): bool
    {
        $uid = $this->getProperty('uid');
        if (empty($uid)) {
            $this->filePondFailure();
        }

        $this->uid = preg_replace($this->ajaxupload->getOption('uidExcludePattern'), '', $uid);
        if (!$this->ajaxupload->prepareFilePond()) {
            $this->filePondFailure();
        }

        $this->uidConfig = $this->ajaxupload->getUidConfig($this->getProperty('token'));
        if (!$this->uidConfig) {
            $this->filePondFailure();
        }
        if ($this->uidConfig['uid'] !== $this->uid) {
            $this->filePondFailure();
        }

        $this->finfoMimeTypeDetector = new FinfoMimeTypeDetector();

        return parent::initialize();
    }

    /**
     * Return a failure message from the processor.
     * @param string $msg
     * @param int $code
     * @return never-returns
     */
    public function filePondFailure(string $msg = '', int $code = 400)
    {
        header('Content-Type: text/plain');
        http_response_code($code);
        echo $msg;
        @session_write_close();
        exit();
    }

    /**
     * Return a success message from the processor.
     * @param string $msg
     * @param int $code
     * @return never-returns
     */
    public function filePondSuccess(string $msg = '', int $code = 200)
    {
        header('Content-Type: text/plain');
        http_response_code($code);
        echo $msg;
        @session_write_close();
        exit();
    }

    /**
     * Check wether the file type is valid
     *
     * @param $file
     * @return bool
     */
    protected function isValidFileType($file): bool
    {
        $mimeType = $this->finfoMimeTypeDetector->detectMimeTypeFromFile($file['tmp_name']);
        if (!$this->isValidMimeType($mimeType)) {
            return false;
        }
        // Check the extensions of the filename as it is stored (FilePond::move_temp_file restricts the filename)
        if ($this->isDeniedFilename(FilePond::restrict_filename((string)($file['name'] ?? '')))) {
            return false;
        }
        return true;
    }

    /**
     * Check whether the MIME type is valid
     *
     * @param $mimeType
     * @return bool
     */
    protected function isValidMimeType($mimeType): bool
    {
        if (empty($this->uidConfig['acceptedFileTypes'])) {
            return true;
        }
        if (!is_string($mimeType) || $mimeType === '') {
            return false;
        }
        foreach ($this->uidConfig['acceptedFileTypes'] as $type) {
            $type = trim($type);
            if (substr($type, -2) === '/*') {
                // Wildcard type, i.e. image/* matches all MIME types starting with image/
                if (strpos($mimeType, substr($type, 0, -1)) === 0) {
                    return true;
                }
            } elseif ($mimeType === $type) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check whether the file extension or an inner extension of the filename is denied
     *
     * @param string $filename
     * @return bool
     */
    protected function isDeniedFilename(string $filename): bool
    {
        // The deniedExtensions snippet property replaces the denied extensions system setting
        return $this->ajaxupload->isDeniedFilename($filename, $this->uidConfig['deniedExtensions'] ?? null);
    }

    /**
     * Check whether the file size does not exceed the maxFileSize snippet property
     *
     * @param int|float $size
     * @return bool
     */
    protected function isValidFileSize($size): bool
    {
        $maxFileSize = $this->ajaxupload->parseFileSize($this->uidConfig['maxFileSize'] ?? '');
        if ($maxFileSize <= 0) {
            return true;
        }
        return $size <= $maxFileSize;
    }
}
