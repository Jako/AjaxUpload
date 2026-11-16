<?php
/**
 * Load uploaded files
 *
 * @package ajaxupload
 * @subpackage processors
 */

use TreehillStudio\AjaxUpload\FilePond\FilePond;
use TreehillStudio\AjaxUpload\Processors\FilePondProcessor;

class AjaxUploadLoadProcessor extends FilePondProcessor
{
    public function process()
    {
        // Check the ref
        $ref = $this->getProperty('ref');
        if (empty($ref)) {
            $this->filePondFailure();
        }

        // Get and validate the file path for directory traversal
        $baseDir = realpath(UPLOAD_DIR);
        if ($baseDir === false) {
            $this->filePondFailure();
        }
        $baseDir = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $path = realpath($baseDir . FilePond::restrict_filename($ref));
        if ($path === false || strpos($path, $baseDir) !== 0 || !is_file($path)) {
            $this->filePondFailure('', 404);
        }

        // Return file
        FilePond::echo_file($path);
        @session_write_close();
        exit;
    }
}

return 'AjaxUploadLoadProcessor';
