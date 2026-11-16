<?php
/**
 * FormIt2AjaxUpload Hook
 *
 * @package ajaxupload
 * @subpackage snippet
 */

namespace TreehillStudio\AjaxUpload\Snippets;

use modMediaSource;
use TreehillStudio\AjaxUpload\FilePond\FilePond;
use TreehillStudio\AjaxUpload\FilePond\Helper\Transfer;
use xPDO;

class Formit2AjaxUploadHook extends AjaxUploadHook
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
            if (!$this->ajaxupload->prepareFilePond()) {
                $this->hook->addError($uid, $this->modx->lexicon('ajaxupload.cacheNotCreatable'));
                return false;
            }
            if (!count($_POST)) {
                $files = $this->getUidValues($uid) ?: [];
                $value = [];
                foreach ($files as $file) {
                    // The file has to be inside the target path
                    $filePath = $this->ajaxupload->getContainedFilePath($targetPath, $file);
                    if ($filePath !== false) {
                        $transfer = new Transfer();
                        $path = TRANSFER_DIR . DIRECTORY_SEPARATOR . $transfer->getId();
                        FilePond::create_secure_directory($path);
                        if (copy($filePath, $path . DIRECTORY_SEPARATOR . basename($filePath))) {
                            $value[] = $transfer->getId();
                        }
                    } else {
                        $this->hook->addError($uid, $this->modx->lexicon('ajaxupload.filledFileNotFound'));
                    }
                }

                // FormIt sets the fi. placeholders with the hook values
                $this->setUidValues($uid, $value);
            }
        }
        return true;
    }
}
