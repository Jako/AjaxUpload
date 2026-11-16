<?php
/**
 * Load uploaded files
 *
 * @package ajaxupload
 * @subpackage processors
 */

use TreehillStudio\AjaxUpload\FilePond\FilePond;
use TreehillStudio\AjaxUpload\Processors\FilePondProcessor;

class AjaxUploadPatchProcessor extends FilePondProcessor
{
    public function process()
    {
        $id = $this->getProperty('id');
        if (empty($id) || !FilePond::is_valid_transfer_id($id)) {
            $this->filePondFailure();
        }

        // Location of patch files
        $dir = TRANSFER_DIR . DIRECTORY_SEPARATOR . $id . DIRECTORY_SEPARATOR;

        // Exit if is get
        if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
            // Collect the chunk sizes by their offsets, sorted numerically (glob sorts as strings)
            $chunks = [];
            foreach (glob($dir . '.patch.*') ?: [] as $filename) {
                $offset = substr($filename, strrpos($filename, '.patch.') + strlen('.patch.'));
                $chunks[(int)$offset] = filesize($filename);
            }
            ksort($chunks, SORT_NUMERIC);

            // The upload can resume at the end of the contiguous chunks from offset 0
            $last_offset = 0;
            foreach ($chunks as $offset => $size) {
                if ($offset !== $last_offset) {
                    break;
                }
                $last_offset = $offset + $size;
            }

            // Return offset
            header('Upload-Offset: ' . $last_offset);
            $this->filePondSuccess();
        }

        // Get patch data
        $offset = (string)($_SERVER['HTTP_UPLOAD_OFFSET'] ?? '');
        $length = (string)($_SERVER['HTTP_UPLOAD_LENGTH'] ?? '');
        $uploadName = (string)($_SERVER['HTTP_UPLOAD_NAME'] ?? '');

        // Should be non-negative integer values and a filename, else exit
        if (!ctype_digit($offset) || !ctype_digit($length) || $uploadName === '') {
            $this->filePondFailure();
        }

        // Check the total file size before writing the chunk
        if (!$this->isValidFileSize((int)$length)) {
            $this->filePondFailure(self::ERROR_FILE_SIZE, 413);
        }

        // FilePond sends the filename unencoded in the Upload-Name header. Browsers send it as UTF-8, but a
        // header value encoded as ISO-8859-1 (i.e. Größe.jpg) is converted to UTF-8 to be on the safe side.
        if (!preg_match('//u', $uploadName)) {
            if (function_exists('mb_convert_encoding')) {
                $uploadName = mb_convert_encoding($uploadName, 'UTF-8', 'ISO-8859-1');
            } elseif (function_exists('iconv')) {
                $uploadName = (string)iconv('ISO-8859-1', 'UTF-8', $uploadName);
            }
        }

        // Get sanitized name
        $name = FilePond::restrict_filename($uploadName);

        // Check whether the file extension is denied
        if ($this->isDeniedFilename($name)) {
            $this->filePondFailure(self::ERROR_FILE_TYPE);
        }

        // Write patch file for this request
        file_put_contents($dir . '.patch.' . $offset, fopen('php://input', 'r'));

        // Calculate total size of patches
        $size = 0;
        $patch = glob($dir . '.patch.*');
        foreach ($patch as $filename) {
            $size += filesize($filename);
        }

        // The chunks must not exceed the announced (and checked) file size
        if ($size > $length) {
            foreach ($patch as $filename) {
                @unlink($filename);
            }
            $this->filePondFailure(self::ERROR_FILE_SIZE, 413);
        }

        // If total size equals length of file we have gathered all patch files
        if ($size == $length) {

            // Create output file
            $file_handle = fopen($dir . $name, 'w');

            // Write patches to file
            foreach ($patch as $filename) {

                // Get offset from filename
                list($dir, $offset) = explode('.patch.', $filename, 2);

                // Read patch and close
                $patch_handle = fopen($filename, 'r');
                $patch_contents = fread($patch_handle, filesize($filename));
                fclose($patch_handle);

                // Apply patch
                fseek($file_handle, $offset);
                fwrite($file_handle, $patch_contents);
            }

            // Remove patches
            foreach ($patch as $filename) {
                unlink($filename);
            }

            // Done with file
            fclose($file_handle);

            // Check whether the MIME type is valid
            $mimeType = $this->finfoMimeTypeDetector->detectMimeTypeFromFile($dir . $name);
            if (!$this->isValidMimeType($mimeType)) {
                unlink($dir . $name);
                $this->filePondFailure(self::ERROR_FILE_TYPE);
            }
        }

        $this->filePondSuccess('', 204);
    }
}

return 'AjaxUploadPatchProcessor';
