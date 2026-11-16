<?php
/**
 * AjaxUpload Snippet
 *
 * @package ajaxupload
 * @subpackage snippet
 */

namespace TreehillStudio\AjaxUpload\Snippets;

use modMediaSource;
use TreehillStudio\AjaxUpload\FilePond\FilePond;
use TreehillStudio\AjaxUpload\FilePond\Helper\Post;
use TreehillStudio\AjaxUpload\FilePond\Helper\Transfer;
use xPDO;

class AjaxUploadSnippet extends Snippet
{
    /**
     * Get default snippet properties.
     *
     * @return array
     */
    public function getDefaultProperties()
    {
        $resourceId = ($this->modx->resource) ? $this->modx->resource->get('id') : 0;
        return [
            'debug' => $this->modx->getOption('ajaxupload.debug', null, false),
            'uid::uid' => md5($this->modx->getOption('site_url') . '-' . $resourceId),
            'placeholderPrefix' => 'fi.',
            'fieldformat' => 'csv',
            'value' => '',
            'addCss::bool' => true,
            'addJscript::bool' => true,
            'scriptTpl' => 'tplAjaxuploadScript',
            'uploadSectionTpl' => 'tplAjaxuploadUploadSection',
            'acceptedFileTypes::allowEmpty::explodeSeparated' => 'image/jpeg,image/gif,image/png,image/webp',
            'deniedExtensions::allowEmpty::explodeSeparated' => implode(',', $this->ajaxupload->getOption('deniedExtensions')),
            'maxFiles' => 3,
            'maxFileSize' => "8MB",
            'showCredits::bool' => true,
            'targetMediasource::int' => 0,
        ];
    }

    /**
     * Execute the snippet and return the result.
     *
     * @return string
     * @throws /Exception
     */
    public function execute()
    {
        $debug = $this->getProperty('debug');

        if (!$this->ajaxupload->initialize($this->getProperties())) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'Could not initialize AjaxUpload class.', '', 'AjaxUpload');
            if ($debug) {
                return 'Could not load initialize AjaxUpload class.';
            } else {
                return '';
            }
        }

        return $this->output() . $this->debugOutput();
    }

    /**
     * Output the form inputs.
     *
     * @access public
     * @return string The output
     */
    public function output()
    {
        $assetsUrl = $this->ajaxupload->getOption('assetsUrl');
        $jsUrl = $this->ajaxupload->getOption('jsUrl') . 'web/';
        $cssUrl = $this->ajaxupload->getOption('cssUrl') . 'web/';
        $cssSourceUrl = $assetsUrl . '../../../source/css/web/';
        $nodeUrl = $assetsUrl . '../../../node_modules/';

        if ($this->ajaxupload->getOption('addCss')) {
            if ($this->ajaxupload->getOption('debug') && ($assetsUrl != MODX_ASSETS_URL . 'components/' . $this->ajaxupload->namespace . '/')) {
                $this->modx->regClientCSS($cssSourceUrl . 'ajaxupload.css?v=' . $this->ajaxupload->version);
            } else {
                $this->modx->regClientCSS($cssUrl . 'ajaxupload.min.css?v=' . $this->ajaxupload->version);
            }
        }
        if ($this->ajaxupload->getOption('addJscript')) {
            if ($this->ajaxupload->getOption('debug') && ($assetsUrl != MODX_ASSETS_URL . 'components/' . $this->ajaxupload->namespace . '/')) {
                $this->modx->regClientScript($nodeUrl . 'filepond-plugin-file-validate-type/dist/filepond-plugin-file-validate-type.js?v=' . $this->ajaxupload->version);
                $this->modx->regClientScript($nodeUrl . 'filepond-plugin-file-validate-size/dist/filepond-plugin-file-validate-size.js?v=' . $this->ajaxupload->version);
                $this->modx->regClientScript($nodeUrl . 'filepond-plugin-image-preview/dist/filepond-plugin-image-preview.js?v=' . $this->ajaxupload->version);
                $this->modx->regClientScript($nodeUrl . 'filepond/dist/filepond.js?v=' . $this->ajaxupload->version);
            } else {
                $this->modx->regClientScript($jsUrl . 'ajaxupload.min.js?v=' . $this->ajaxupload->version);
            }
        }

        $value = $this->getProperty('value');
        if ($value) {
            if (!$this->ajaxupload->prepareFilePond()) {
                return $this->modx->lexicon('ajaxupload.cacheNotCreatable');
            }

            $files = explode(',', $value);
            $ids = [];
            if ($this->getProperty('targetMediasource')) {
                /** @var modMediaSource $source */
                $source = $this->modx->getObject('sources.modMediaSource', $this->getProperty('targetMediasource'));
                $source->initialize();
                $targetPath = $source->getBasePath();
            } else {
                $targetPath = $this->modx->getOption('assets_path');
            }
            foreach ($files as $file) {
                // The file has to be inside the target path
                $filePath = $this->ajaxupload->getContainedFilePath($targetPath, $file);
                if ($filePath !== false) {
                    $transfer = new Transfer();
                    $path = TRANSFER_DIR . DIRECTORY_SEPARATOR . $transfer->getId();
                    FilePond::create_secure_directory($path);
                    if (copy($filePath, $path . DIRECTORY_SEPARATOR . basename($filePath))) {
                        $ids[] = $transfer->getId();
                    }
                }
            }
            $value = json_encode($ids);
            $this->properties['fieldformat'] = 'json';
        } else {
            $value = $this->modx->getPlaceholder($this->getProperty('placeholderPrefix') . $this->getProperty('uid'));
        }

        $resourceId = ($this->modx->resource) ? $this->modx->resource->get('id') : 0;
        $this->properties['token'] = md5($this->getProperty('uid') . $resourceId);
        // Store the current upload queue configuration, so that changed snippet properties are used by the processors
        // immediately. The cache is only written, if the configuration has changed.
        $this->ajaxupload->setUidConfig($this->properties['token'], [
            'uid' => $this->getProperty('uid'),
            'acceptedFileTypes' => $this->getProperty('acceptedFileTypes'),
            'deniedExtensions' => $this->getProperty('deniedExtensions'),
            'maxFiles' => $this->getProperty('maxFiles'),
            'maxFileSize' => $this->getProperty('maxFileSize'),
        ]);

        if (count($_POST)) {
            // The form field is posted as JSON by FilePond and when the validation is failing this format is used in the placeholder
            $this->properties['fieldformat'] = 'json';
        }
        if (!is_array($value)) {
            switch ($this->getProperty('fieldformat')) {
                case 'json' :
                    $value = (is_string($value) && $value !== '') ? json_decode($value, true) : [];
                    break;
                case 'csv':
                default :
                    $value = (is_string($value) && $value !== '') ? explode(',', $value) : [];
                    break;
            }
        }

        $files = [];
        if ($value && is_array($value) && !Post::is_associative_array($value) && $this->ajaxupload->prepareFilePond()) {
            foreach ($value as $v) {
                // The upload queue contains only transfer ids. The value could be posted by the visitor.
                if (!is_string($v) || !FilePond::is_valid_transfer_id($v)) {
                    continue;
                }
                // Skip transfers without a file. They were saved by the AjaxUpload2Formit hook before a later hook
                // failed or they were removed after the expire time. FilePond would show an error for them.
                $transfer = FilePond::get_transfer(TRANSFER_DIR, $v);
                if (!$transfer || empty($transfer->getFiles())) {
                    continue;
                }
                $files[] = [
                    'source' => $v,
                    'options' => ['type' => 'limbo']
                ];
            }
        }

        $properties = $this->ajaxupload->options;
        $properties['name'] = $properties['uid'] . '[]';
        $properties['credits'] = $this->getProperty('showCredits') ? $this->jsonForScript(['https://pqina.nl/', 'Powered by PQINA']) : '[]';
        $properties['acceptedFileTypes'] = $this->jsonForScript(array_values((array)$this->getProperty('acceptedFileTypes')));
        $properties['token'] = $this->properties['token'];
        $properties['files'] = $this->jsonForScript($files);
        $properties['labels'] = $this->jsonForScript($this->getLabels());
        // FilePond shows no message, when more files than maxFiles are selected. The script chunk shows this one.
        $properties['maxFilesExceeded'] = $this->jsonForScript($this->modx->lexicon('ajaxupload.maxFilesExceeded', [
            'maxFiles' => (int)$this->ajaxupload->getOption('maxFiles'),
        ]));
        // The script chunk blocks the form submission, while a file is uploading
        $properties['uploadInProgress'] = $this->jsonForScript($this->modx->lexicon('ajaxupload.uploadInProgress'));

        $this->modx->regClientScript($this->ajaxupload->parse->getChunk($this->getProperty('scriptTpl'), $properties), true);
        return $this->ajaxupload->parse->getChunk($this->getProperty('uploadSectionTpl'), $properties);
    }

    /**
     * Encode a value as JSON, that can be safely used inside an inline script element: <, >, &, ' and " are escaped,
     * so that a value can't close the script element or a string.
     *
     * @param mixed $value
     * @return string
     */
    private function jsonForScript($value): string
    {
        $json = json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return ($json !== false) ? $json : 'null';
    }

    /**
     * Get the FilePond labels from the ajaxupload:web lexicon topic.
     * The lexicon keys are written out, so that the lexicon check of Git Package Management finds them.
     *
     * @return array
     */
    private function getLabels(): array
    {
        $this->modx->lexicon->load('ajaxupload:web');
        return [
            'labelIdle' => $this->modx->lexicon('ajaxupload.labelIdle'),
            'labelInvalidField' => $this->modx->lexicon('ajaxupload.labelInvalidField'),
            'labelFileWaitingForSize' => $this->modx->lexicon('ajaxupload.labelFileWaitingForSize'),
            'labelFileSizeNotAvailable' => $this->modx->lexicon('ajaxupload.labelFileSizeNotAvailable'),
            'labelFileLoading' => $this->modx->lexicon('ajaxupload.labelFileLoading'),
            'labelFileLoadError' => $this->modx->lexicon('ajaxupload.labelFileLoadError'),
            'labelFileProcessing' => $this->modx->lexicon('ajaxupload.labelFileProcessing'),
            'labelFileProcessingComplete' => $this->modx->lexicon('ajaxupload.labelFileProcessingComplete'),
            'labelFileProcessingAborted' => $this->modx->lexicon('ajaxupload.labelFileProcessingAborted'),
            'labelFileProcessingError' => $this->modx->lexicon('ajaxupload.labelFileProcessingError'),
            'labelFileProcessingRevertError' => $this->modx->lexicon('ajaxupload.labelFileProcessingRevertError'),
            'labelFileRemoveError' => $this->modx->lexicon('ajaxupload.labelFileRemoveError'),
            'labelTapToCancel' => $this->modx->lexicon('ajaxupload.labelTapToCancel'),
            'labelTapToRetry' => $this->modx->lexicon('ajaxupload.labelTapToRetry'),
            'labelTapToUndo' => $this->modx->lexicon('ajaxupload.labelTapToUndo'),
            'labelButtonRemoveItem' => $this->modx->lexicon('ajaxupload.labelButtonRemoveItem'),
            'labelButtonAbortItemLoad' => $this->modx->lexicon('ajaxupload.labelButtonAbortItemLoad'),
            'labelButtonRetryItemLoad' => $this->modx->lexicon('ajaxupload.labelButtonRetryItemLoad'),
            'labelButtonAbortItemProcessing' => $this->modx->lexicon('ajaxupload.labelButtonAbortItemProcessing'),
            'labelButtonUndoItemProcessing' => $this->modx->lexicon('ajaxupload.labelButtonUndoItemProcessing'),
            'labelButtonRetryItemProcessing' => $this->modx->lexicon('ajaxupload.labelButtonRetryItemProcessing'),
            'labelButtonProcessItem' => $this->modx->lexicon('ajaxupload.labelButtonProcessItem'),
            'labelMaxFileSizeExceeded' => $this->modx->lexicon('ajaxupload.labelMaxFileSizeExceeded'),
            'labelMaxFileSize' => $this->modx->lexicon('ajaxupload.labelMaxFileSize'),
            'labelMaxTotalFileSizeExceeded' => $this->modx->lexicon('ajaxupload.labelMaxTotalFileSizeExceeded'),
            'labelMaxTotalFileSize' => $this->modx->lexicon('ajaxupload.labelMaxTotalFileSize'),
            'labelFileTypeNotAllowed' => $this->modx->lexicon('ajaxupload.labelFileTypeNotAllowed'),
            'fileValidateTypeLabelExpectedTypes' => $this->modx->lexicon('ajaxupload.fileValidateTypeLabelExpectedTypes'),
            'imageValidateSizeLabelFormatError' => $this->modx->lexicon('ajaxupload.imageValidateSizeLabelFormatError'),
            'imageValidateSizeLabelImageSizeTooSmall' => $this->modx->lexicon('ajaxupload.imageValidateSizeLabelImageSizeTooSmall'),
            'imageValidateSizeLabelImageSizeTooBig' => $this->modx->lexicon('ajaxupload.imageValidateSizeLabelImageSizeTooBig'),
            'imageValidateSizeLabelExpectedMinSize' => $this->modx->lexicon('ajaxupload.imageValidateSizeLabelExpectedMinSize'),
            'imageValidateSizeLabelExpectedMaxSize' => $this->modx->lexicon('ajaxupload.imageValidateSizeLabelExpectedMaxSize'),
            'imageValidateSizeLabelImageResolutionTooLow' => $this->modx->lexicon('ajaxupload.imageValidateSizeLabelImageResolutionTooLow'),
            'imageValidateSizeLabelImageResolutionTooHigh' => $this->modx->lexicon('ajaxupload.imageValidateSizeLabelImageResolutionTooHigh'),
            'imageValidateSizeLabelExpectedMinResolution' => $this->modx->lexicon('ajaxupload.imageValidateSizeLabelExpectedMinResolution'),
            'imageValidateSizeLabelExpectedMaxResolution' => $this->modx->lexicon('ajaxupload.imageValidateSizeLabelExpectedMaxResolution'),
        ];
    }

    /**
     * Output debug information.
     *
     * @access public
     * @return string The debug output
     */
    public function debugOutput()
    {
        return implode('<br/>', $this->ajaxupload->debug);
    }
}
