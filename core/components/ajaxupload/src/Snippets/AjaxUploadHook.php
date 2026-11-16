<?php
/**
 * Abstract AjaxUpload Hook
 *
 * @package ajaxupload
 * @subpackage snippet
 */

namespace TreehillStudio\AjaxUpload\Snippets;

use xPDO;

/**
 * Class Hook
 */
abstract class AjaxUploadHook extends Hook
{
    /**
     * Get uid values
     *
     * @param string $uid
     * @return array
     */
    protected function getUidValues($uid)
    {
        $value = $this->hook->getValue($uid);
        if (is_array($value)) {
            // The raw posted field value contains the transfer ids of the not yet saved uploads. The AjaxUpload2Formit
            // hook has to be the first AjaxUpload hook after a POST, it replaces the transfer ids with the saved files.
            $hookName = preg_replace('/Hook$/', '', (new \ReflectionClass($this))->getShortName());
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'The ' . $hookName . ' hook runs before the AjaxUpload2Formit hook. The AjaxUpload2Formit hook has to be the first AjaxUpload hook in the FormIt hooks property.', '', 'AjaxUpload');
            $values = [];
        } else {
            switch ($this->getProperty('fieldformat')) {
                case 'json' :
                    $values = (is_string($value) && $value !== '') ? json_decode($value, true) : [];
                    break;
                case 'csv':
                default :
                    $values = (is_string($value) && $value !== '') ? explode(',', $value) : [];
                    break;
            }
        }
        // Only keep non-empty strings
        return is_array($values) ? array_values(array_filter($values, function ($v) {
            return is_string($v) && trim($v) !== '';
        })) : [];
    }

    /**
     * Set uid values
     *
     * @param string $uid
     * @param array $values
     */
    protected function setUidValues($uid, $values)
    {
        switch ($this->getProperty('fieldformat')) {
            case 'json' :
                $values = json_encode($values, JSON_UNESCAPED_SLASHES);
                break;
            case 'csv':
            default :
                $values = implode(',', $values);
                break;
        }
        $this->hook->setValue($uid, $values);
    }
}
