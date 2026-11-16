<?php
/**
 * AjaxUpload2FormIt Hook
 *
 * @package ajaxupload
 * @subpackage snippet
 */

namespace TreehillStudio\AjaxUpload\Snippets;

use modMediaSource;
use TreehillStudio\AjaxUpload\FilePond\FilePond;
use TreehillStudio\AjaxUpload\FilePond\Helper\Transfer;
use xPDO;

class AjaxUpload2FormitHook extends AjaxUploadHook
{
    /**
     * Get default snippet properties.
     *
     * @return array
     */
    public function getDefaultProperties()
    {
        return [
            'debug::bool' => $this->modx->getOption('ajaxupload.debug', null, false),
            'uid::explodeSeparatedUid' => '',
            'target' => '',
            'fieldformat' => 'csv',
            'cacheExpires::int' => $this->modx->getOption('ajaxupload.cache_expires', null, '4'),
            'allowOverwrite::bool' => true,
            'sanitizeFilename::bool' => false,
            'targetMediasource::int' => 0,
        ];
    }

    /**
     * Execute the hook and return success.
     *
     * @return bool
     * @throws /Exception
     */
    public function execute()
    {
        if (!$this->ajaxupload->initialize($this->getProperties())) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'Could not initialize AjaxUpload class.', '', 'AjaxUpload');
            return false;
        }
        if (empty($this->getProperty('uid'))) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'Missing parameter ajaxuploadUid.', '', 'AjaxUpload2Formit');
            return false;
        }
        if ($this->getProperty('targetMediasource')) {
            /** @var modMediaSource $source */
            $source = $this->modx->getObject('sources.modMediaSource', $this->getProperty('targetMediasource'));
            $source->initialize();
            $targetPath = $source->getBasePath();
        } else {
            $targetPath = $this->modx->getOption('assets_path');
        }
        foreach ($this->getProperty('uid') as $uid) {
            if (empty($this->getProperty('target'))) {
                $this->hook->addError($uid, $this->modx->lexicon('ajaxupload.missingParameterAjaxuploadTarget'));
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'Missing parameter ajaxuploadTarget.', '', 'AjaxUpload2Formit');
                return false;
            }
            if (!$this->ajaxupload->prepareFilePond()) {
                $this->hook->addError($uid, $this->modx->lexicon('ajaxupload.cacheNotCreatable'));
                return false;
            }
            if (!file_exists($targetPath . $this->getProperty('target'))) {
                if (!$this->modx->cacheManager->writeTree($targetPath . $this->getProperty('target'))) {
                    $this->hook->addError($uid, $this->modx->lexicon('ajaxupload.targetNotCreatable'));
                    $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'Could not create the target folder!', '', 'AjaxUpload');
                }
            }

            $ids = $this->hook->getValue($uid);
            $ids = (!is_array($ids) || isset($ids['name'])) ? [] : array_values(array_filter($ids));

            // Check the maxFiles property of the AjaxUpload snippet for this upload queue
            $resourceId = ($this->modx->resource) ? $this->modx->resource->get('id') : 0;
            $uidConfig = $this->ajaxupload->getUidConfig(md5($uid . $resourceId));
            $maxFiles = intval($uidConfig['maxFiles'] ?? 0);
            if ($maxFiles > 0 && count($ids) > $maxFiles) {
                $this->hook->addError($uid, $this->modx->lexicon('ajaxupload.maxFilesExceeded', ['maxFiles' => $maxFiles]));
                return false;
            }

            $filenames = [];
            $moved = [];
            $transferIds = [];
            $expiredIds = [];
            $failed = false;
            $target = rtrim($targetPath . $this->getProperty('target'), '/');
            foreach ($ids as $id) {
                // create transfer wrapper around upload
                /** @var Transfer $transfer */
                $transfer = FilePond::get_transfer(TRANSFER_DIR, $id);

                // invalid transfer id
                if (!$transfer) continue;

                // The transfer contains no file, it was removed by the cache cleanup after the expire time
                // (or the upload was not completed). Don't silently submit the form without this upload.
                $files = $transfer->getFiles();
                if (empty($files)) {
                    $expiredIds[] = $id;
                    continue;
                }
                $transferIds[] = $id;

                // move files
                if ($files) {
                    foreach ($files as $file) {
                        // Sanitize the filename before moving, so that the overwrite check uses the final filename
                        if ($this->getProperty('sanitizeFilename')) {
                            $pathinfo = pathinfo($file['name']);
                            $newFilename = $this->modx->filterPathSegment($pathinfo['filename'] ?? '');
                            $newExtension = $this->modx->filterPathSegment($pathinfo['extension'] ?? '');
                            $file['name'] = (($newFilename !== '') ? $newFilename : '_') . (($newExtension !== '') ? '.' . $newExtension : '');
                        }
                        // Never move a file with a denied extension to the target
                        if ($this->ajaxupload->isDeniedFilename($file['name'], $uidConfig['deniedExtensions'] ?? null)) {
                            $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'The file ' . $file['name'] . ' has a denied extension and was not moved to the target.', '', 'AjaxUpload2Formit');
                            continue;
                        }
                        // The file is never renamed to get a unique filename
                        $originalName = $file['name'];
                        $reserved = false;
                        $exists = false;
                        if (!$this->getProperty('allowOverwrite')) {
                            // Don't overwrite an existing file and don't rename the uploaded file
                            $file['name'] = $this->reserveFilename($target, $file['name']);
                            $reserved = ($file['name'] !== false);
                            $exists = (!$reserved && file_exists($target . DIRECTORY_SEPARATOR . $originalName));
                        }
                        // With allowOverwrite, an existing file is silently overwritten. That is also the case
                        // for files with the same filename in this form submission, the last one is saved.
                        $filename = ($file['name'] !== false) ? FilePond::move_file($file, $target, false, true) : false;
                        if ($filename) {
                            $moved[] = ['from' => $file['tmp_name'], 'to' => $filename];
                            $relativeFilename = $this->ajaxupload->relativePath($targetPath, $filename);
                            if (!in_array($relativeFilename, $filenames, true)) {
                                $filenames[] = $relativeFilename;
                            }
                        } else {
                            if ($reserved) {
                                // Remove the reserved empty file
                                @unlink($target . DIRECTORY_SEPARATOR . $file['name']);
                            }
                            if ($exists) {
                                $this->hook->addError($uid, $this->modx->lexicon('ajaxupload.fileExists', ['filename' => $originalName]));
                            } else {
                                $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'The file ' . $originalName . ' could not be saved in ' . $target . '.', '', 'AjaxUpload2Formit');
                                $this->hook->addError($uid, $this->modx->lexicon('ajaxupload.fileNotSaved', ['filename' => $originalName]));
                            }
                            $failed = true;
                            break 2;
                        }
                    }
                }
            }

            if (!$failed && $expiredIds) {
                // Remove the expired uploads from the upload queue, so that only the existing uploads are restored,
                // when the form is displayed again, and ask the visitor to upload the expired files again
                $this->hook->setValue($uid, array_values(array_diff($ids, $expiredIds)));
                $this->hook->addError($uid, $this->modx->lexicon('ajaxupload.uploadExpired'));
                $failed = true;
            }

            if ($failed) {
                // Move the already saved files back into their transfer folders, so that no upload is lost
                // and the upload queue can be restored, when the form is displayed again
                foreach (array_reverse($moved) as $file) {
                    @rename($file['to'], $file['from']);
                }
                return false;
            }

            // remove transfer directories
            foreach ($transferIds as $id) {
                FilePond::remove_transfer_directory(TRANSFER_DIR, $id);
            }

            $this->setUidValues($uid, $filenames);
        }
        return true;
    }

    /**
     * Reserve a filename in the target folder by creating an empty file with it. The file is created exclusively,
     * so that simultaneous requests can't reserve the same filename and an existing file is never overwritten.
     *
     * @param string $target
     * @param string $filename
     * @return false|string The reserved filename or false, if the file exists or could not be created
     */
    private function reserveFilename(string $target, string $filename)
    {
        $handle = @fopen($target . DIRECTORY_SEPARATOR . $filename, 'x');
        if ($handle === false) {
            return false;
        }
        fclose($handle);
        return $filename;
    }
}
