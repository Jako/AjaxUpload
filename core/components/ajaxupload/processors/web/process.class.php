<?php
/**
 * Process uploaded files
 *
 * @package ajaxupload
 * @subpackage processors
 */

use TreehillStudio\AjaxUpload\FilePond\FilePond;
use TreehillStudio\AjaxUpload\FilePond\Helper\Transfer;
use TreehillStudio\AjaxUpload\Processors\FilePondProcessor;

class AjaxUploadProcessProcessor extends FilePondProcessor
{
    public function process()
    {
        // Check the post
        $post = FilePond::get_post($this->uid);
        if (!$post) {
            $this->filePondFailure();
        }

        $transfer = new Transfer();
        $transfer->populate($this->uid);
        $files = $transfer->getFiles();

        // Something went wrong, most likely a field name mismatch
        if ($files !== null && count($files) === 0) {
            $this->filePondFailure();
        }

        if ($files === null) {
            // Chunked upload start, FilePond sends the total file size in the Upload-Length header
            $length = $_SERVER['HTTP_UPLOAD_LENGTH'] ?? null;
            if ($length !== null && (!ctype_digit((string)$length) || !$this->isValidFileSize((int)$length))) {
                $this->filePondFailure(self::ERROR_FILE_SIZE, 413);
            }
        } else {
            foreach ($files as $file) {
                if (!$this->isValidFileType($file)) {
                    $this->filePondFailure(self::ERROR_FILE_TYPE);
                }
                if (!$this->isValidFileSize(filesize($file['tmp_name']))) {
                    $this->filePondFailure(self::ERROR_FILE_SIZE, 413);
                }
            }
        }

        // Store data
        FilePond::store_transfer(TRANSFER_DIR, $transfer);

        // Return uploaded file server id
        $this->filePondSuccess($transfer->getId(), 201);
    }
}

return 'AjaxUploadProcessProcessor';
