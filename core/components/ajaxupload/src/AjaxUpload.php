<?php
/**
 * AjaxUpload
 *
 * Copyright 2013-2026 by Thomas Jakobi <office@treehillstudio.com>
 *
 * @package ajaxupload
 * @subpackage classfile
 */

namespace TreehillStudio\AjaxUpload;

use modLexicon;
use modX;
use TreehillStudio\AjaxUpload\FilePond\FilePond;
use TreehillStudio\AjaxUpload\Helper\Parse;
use xPDO;

/**
 * class AjaxUpload
 */
class AjaxUpload
{
    /**
     * A reference to the modX instance
     * @var modX $modx
     */
    public modX $modx;

    /**
     * The namespace
     * @var string $namespace
     */
    public $namespace = 'ajaxupload';

    /**
     * The package name
     * @var string $packageName
     */
    public $packageName = 'AjaxUpload';

    /**
     * The version
     * @var string $version
     */
    public $version = '2.2.0';

    /**
     * The file extensions that are always denied, regardless of the
     * denied_extensions system setting or the deniedExtensions snippet property
     * @var string[]
     */
    const DENIED_EXTENSIONS = [
        'php', 'pht', 'phtm', 'phtml', 'phar', 'phpt', 'pgif', 'phps', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php16', 'inc',
        'asp', 'aspx', 'cer', 'asa',
        'pl', 'pm', 'cgi', 'lib',
        'jsp', 'jspx', 'jsw', 'jsv', 'jspf',
    ];

    /**
     * The file extensions of script files, that are executed by common web server configurations. A filename is
     * denied, if one of its inner extensions is in this list, i.e. "image.php.jpg". The list contains only
     * extensions that are executed as script, so that filenames like "report.inc.pdf" are not denied.
     * @var string[]
     */
    const EXECUTABLE_EXTENSIONS = [
        'php', 'pht', 'phtm', 'phtml', 'phar', 'phpt', 'pgif', 'phps', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php16',
        'asp', 'aspx',
        'jsp', 'jspx', 'jsw', 'jsv', 'jspf',
        'cgi',
    ];

    /**
     * The default cache path, used if the ajaxupload.cache_path system setting is empty
     * @var string
     */
    const DEFAULT_CACHE_PATH = '{core_path}cache/ajaxupload/';

    /**
     * The class options
     * @var array $options
     */
    public $options = [];

    /**
     * An array of debug information
     * @var array $debug
     */
    public $debug;

    /**
     * @var Parse $parse
     */
    public $parse = null;

    /**
     * AjaxUpload constructor
     *
     * @param modX $modx A reference to the modX instance.
     * @param array $options An array of options. Optional.
     */
    public function __construct(modX &$modx, $options = [])
    {
        $this->modx =& $modx;

        $corePath = $this->getOption('core_path', $options, $this->modx->getOption('core_path', null, MODX_CORE_PATH) . 'components/' . $this->namespace . '/');
        $assetsPath = $this->getOption('assets_path', $options, $this->modx->getOption('assets_path', null, MODX_ASSETS_PATH) . 'components/' . $this->namespace . '/');
        $assetsUrl = $this->getOption('assets_url', $options, $this->modx->getOption('assets_url', null, MODX_ASSETS_URL) . 'components/' . $this->namespace . '/');
        // The cache path contains the not yet saved uploads, it should not be accessible by the web server
        $cachePath = $this->getOption('cache_path', $options, '');
        $cachePath = rtrim($this->relativeToAbsolutePath(($cachePath !== '' && $cachePath !== null) ? $cachePath : self::DEFAULT_CACHE_PATH), '/\\') . '/';
        $modxversion = $this->modx->getVersionData();

        // Load some default paths for easier management
        $this->options = array_merge([
            'namespace' => $this->namespace,
            'version' => $this->version,
            'corePath' => $corePath,
            'modelPath' => $corePath . 'model/',
            'vendorPath' => $corePath . 'vendor/',
            'chunksPath' => $corePath . 'elements/chunks/',
            'pagesPath' => $corePath . 'elements/pages/',
            'snippetsPath' => $corePath . 'elements/snippets/',
            'pluginsPath' => $corePath . 'elements/plugins/',
            'controllersPath' => $corePath . 'controllers/',
            'processorsPath' => $corePath . 'processors/',
            'templatesPath' => $corePath . 'templates/',
            'assetsPath' => $assetsPath,
            'assetsUrl' => $assetsUrl,
            'jsUrl' => $assetsUrl . 'js/',
            'cssUrl' => $assetsUrl . 'css/',
            'imagesUrl' => $assetsUrl . 'images/',
            'connectorUrl' => $assetsUrl . 'connector.php',
            'cachePath' => $cachePath,
        ], $options);

        $lexicon = $this->modx->getService('lexicon', modLexicon::class);
        $lexicon->load($this->namespace . ':default');

        $this->packageName = $this->modx->lexicon('ajaxupload');

        // Add default options
        $resourceId = ($this->modx->resource) ? $this->modx->resource->get('id') : 0;
        $uidExcludePattern = $this->getOption('uid_exclude_pattern', $options, '/[^a-z0-9]/');
        $this->options = array_merge($this->options, [
            'debug' => $this->getBooleanOption('debug', $options, false),
            'modxversion' => $modxversion['version'],
            'cacheExpires' => intval($this->getOption('cache_expires', $options, 4)),
            'uid' => preg_replace($uidExcludePattern, '', $this->getOption('uid', $options, md5($this->modx->getOption('site_url') . '-' . $resourceId))),
            'uidExcludePattern' => $uidExcludePattern,
            'newFilePermissions' => $this->modx->getOption('new_file_permissions', $options, '0644'),
            'newFolderPermissions' => $this->modx->getOption('new_folder_permissions', $options, '0755'),
            'deniedExtensions' => $this->getExplodeSeparatedOption('denied_extensions', $options, implode(',', self::DENIED_EXTENSIONS)),
        ]);
        $this->debug = [];

        if (!isset($_SESSION['ajaxupload'])) {
            $_SESSION['ajaxupload'] = [];
        }

        $this->parse = new Parse($this->modx);
    }

    /**
     * Get a local configuration option or a namespaced system setting by key.
     *
     * @param string $key The option key to search for.
     * @param array $options An array of options that override local options.
     * @param mixed $default The default value returned if the option is not found locally or as a
     * namespaced system setting; by default this value is null.
     * @return mixed The option value or the default value specified.
     */
    public function getOption($key, $options = [], $default = null)
    {
        $option = $default;
        if (!empty($key) && is_string($key)) {
            if ($options != null && array_key_exists($key, $options)) {
                $option = $options[$key];
            } elseif (array_key_exists($key, $this->options)) {
                $option = $this->options[$key];
            } elseif (array_key_exists("$this->namespace.$key", $this->modx->config)) {
                $option = $this->modx->getOption("$this->namespace.$key");
            }
        }
        return $option;
    }

    /**
     * Get Boolean Option
     *
     * @param string $key
     * @param array $options
     * @param mixed $default
     * @return bool
     */
    public function getBooleanOption($key, $options = [], $default = null)
    {
        $option = $this->getOption($key, $options, $default);
        return ($option === 'true' || $option === true || $option === '1' || $option === 1);
    }

    /**
     * Get Exploded Separated Option.
     *
     * @param string $key
     * @param array $options
     * @param mixed $default
     * @return array
     */
    protected function getExplodeSeparatedOption($key, $options = [], $default = null)
    {
        $option = $this->getOption($key, $options, $default);
        return (is_string($option) && $option !== '') ? array_map('trim', explode(',', $option)) : [];
    }


    /**
     * Load all class files and init defaults.
     *
     * @param array $properties properties to override the default config (if set)
     * @return boolean success state of initialization
     */
    public function initialize($properties = [])
    {
        // Override uid with properties;
        $this->options['uid'] = $this->getOption('uid', $properties, $this->options['uid']);

        if (!empty($properties)) {
            $acceptedFileTypes = $this->modx->getOption('acceptedFileTypes', $properties, 'image/jpeg,image/gif,image/png,image/webp');
            $acceptedFileTypes = (!is_array($acceptedFileTypes)) ? explode(',', $acceptedFileTypes) : $acceptedFileTypes;
            $this->options = array_merge($this->options, [
                'debug' => $this->getBooleanOption('debug', $properties, false),
                'cacheExpires' => intval($this->getOption('cacheExpires', $properties, 4)),
                'acceptedFileTypes' => $acceptedFileTypes,
                'maxFiles' => intval($this->modx->getOption('maxFiles', $properties, 3)),
                'maxFileSize' => $this->modx->getOption('maxFileSize', $properties, '8MB'),
                'addJscript' => $this->getBooleanOption('addJscript', $properties, true),
                'addCss' => $this->getBooleanOption('addCss', $properties, true),
            ]);
        }
        if (!@is_dir($this->getOption('cachePath'))) {
            $this->createCachePath($this->getOption('cachePath'));
        }
        if ($this->getOption('uid')) {
            $this->createCachePath($this->getOption('cachePath') . 'tmp');
            $this->clearCachePath($this->getOption('cachePath') . 'tmp/', $this->getOption('cacheExpires'));
            FilePond::secure_directory($this->getOption('cachePath') . 'tmp/');
            $this->createCachePath($this->getOption('cachePath') . 'uploads');
            $this->clearCachePath($this->getOption('cachePath') . 'uploads/', $this->getOption('cacheExpires'));
            FilePond::secure_directory($this->getOption('cachePath') . 'uploads/');
            $this->createCachePath($this->getOption('cachePath') . 'variants');
            $this->clearCachePath($this->getOption('cachePath') . 'variants/', $this->getOption('cacheExpires'));
            FilePond::secure_directory($this->getOption('cachePath') . 'variants/');
        }
        return true;
    }

    /**
     * @return bool
     */
    public function prepareFilePond()
    {
        // Prepare FilePond constants
        if (!defined('TRANSFER_DIR')) {
            define('TRANSFER_DIR', $this->getOption('cachePath') . 'tmp');
        }
        if (!defined('UPLOAD_DIR')) {
            define('UPLOAD_DIR', $this->getOption('cachePath') . 'uploads');
        }
        if (!defined('VARIANTS_DIR')) {
            define('VARIANTS_DIR', $this->getOption('cachePath') . 'variants');
        }
        if (!defined('METADATA_FILENAME')) {
            define('METADATA_FILENAME', '.metadata');
        }

        $success = $this->createCachePath($this->getOption('cachePath') . 'tmp');
        $success = $success && $this->createCachePath($this->getOption('cachePath') . 'uploads');
        $success = $success && $this->createCachePath($this->getOption('cachePath') . 'variants');
        if (!$success) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'Could not create the cache path.', '', 'AjaxUpload');
        }
        return $success;
    }

    /**
     * Convert a path to an absolute path. The path can be absolute (i.e. /var/www/... or C:\...), contain the
     * placeholders {core_path}, {base_path} or {assets_path} or is relative to the MODX assets path.
     *
     * @param string $path
     * @return string
     */
    public function relativeToAbsolutePath($path)
    {
        if (strpos($path, '/') === 0 || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            return $path;
        } elseif (preg_match('/\{(core|base|assets)_path}/', $path)) {
            return str_replace(array(
                '{core_path}',
                '{base_path}',
                '{assets_path}',
            ), array(
                $this->modx->getOption('core_path', null, MODX_CORE_PATH),
                $this->modx->getOption('base_path', null, MODX_BASE_PATH),
                $this->modx->getOption('assets_path', null, MODX_ASSETS_PATH),
            ), $path);
        } else {
            return $this->modx->getOption('assets_path', null, MODX_ASSETS_PATH) . $path;
        }
    }

    /**
     * Get the relative path between two paths
     *
     * @param string $from
     * @param string $to
     * @param string $separator
     * @return string
     */
    public function relativePath($from, $to, $separator = DIRECTORY_SEPARATOR)
    {
        $from = str_replace(array('/', '\\'), $separator, $from);
        $to = str_replace(array('/', '\\'), $separator, $to);

        $arFrom = explode($separator, rtrim($from, $separator));
        $arTo = explode($separator, rtrim($to, $separator));
        while (count($arFrom) && count($arTo) && ($arFrom[0] == $arTo[0])) {
            array_shift($arFrom);
            array_shift($arTo);
        }

        return str_pad('', count($arFrom) * 3, '..' . $separator) . implode($separator, $arTo);
    }

    /**
     * Recursive clear all files and folders in cache older than specified hours.
     *
     * @param string $path Specified hours
     * @param int $hours Specified hours
     * @return void
     */
    public function clearCachePath($path, $hours = 4)
    {
        $cache = opendir($path);
        if ($cache === false) {
            return;
        }
        $limit = time() - $hours * 60 * 60;
        while (($file = readdir($cache)) !== false) {
            // Skip current and parent directory files
            if ($file === '.' || $file === '..') {
                continue;
            }
            // Recursive clear the folders inside
            if (is_dir($path . $file)) {
                $folder = $path . $file . '/';
                $this->clearCachePath($folder, $hours);
                // Remove the folder, if it only contains the .htaccess file and is older than specified hours.
                // The age is taken from the .htaccess file, that is created with the folder, because the folder
                // modification time is changed by removing the files inside.
                $remaining = array_diff(scandir($folder) ?: [], ['.', '..', '.htaccess']);
                $created = is_file($folder . '.htaccess') ? filemtime($folder . '.htaccess') : filemtime($folder);
                if (count($remaining) === 0 && $created < $limit) {
                    @unlink($folder . '.htaccess');
                    @rmdir($path . $file);
                }
                continue;
            }
            // Clear files older than specified hours
            $filelastmodified = filemtime($path . $file);

            if (($filelastmodified < $limit) && is_file($path . $file) && $file !== '.htaccess') {
                @unlink($path . $file);
            }
        }
        closedir($cache);
    }

    /**
     * Check whether the extension of a filename is denied
     *
     * @param string $filename
     * @param array|string|null $deniedExtensions The denied extensions of the upload queue
     * (the deniedExtensions snippet property). If null, the denied_extensions system setting is used.
     * The extensions in self::DENIED_EXTENSIONS are always denied.
     * @return bool
     */
    public function isDeniedFilename($filename, $deniedExtensions = null)
    {
        if ($deniedExtensions === null) {
            $deniedExtensions = $this->getOption('deniedExtensions');
        }
        $deniedExtensions = is_array($deniedExtensions) ? $deniedExtensions : explode(',', (string)$deniedExtensions);
        $deniedExtensions = array_merge(self::DENIED_EXTENSIONS, $deniedExtensions);
        $deniedExtensions = array_filter(array_map(function ($extension) {
            return strtolower(trim($extension));
        }, $deniedExtensions));
        // Remove trailing dots and whitespace like FilePond::trim_filename, i.e. "image.php." has the extension php
        $filename = rtrim((string)$filename, ". \t\n\r\0\x0B");
        $fileExtension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (in_array($fileExtension, $deniedExtensions, true)) {
            return true;
        }
        // Check the inner extensions of a filename with multiple extensions, i.e. "image.php.jpg". Some web server
        // configurations (i.e. Apache with AddHandler) execute such a file as script.
        $parts = explode('.', basename($filename));
        if (count($parts) > 2) {
            foreach (array_slice($parts, 1, -1) as $part) {
                if (in_array(strtolower(trim($part)), self::EXECUTABLE_EXTENSIONS, true)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Get the real path of a file inside a base path. Prevents directory traversal.
     *
     * @param string $basePath
     * @param string $file The file path relative to the base path
     * @return false|string The real path of the file or false, if the file does not exist or is outside the base path
     */
    public function getContainedFilePath($basePath, $file)
    {
        $basePath = realpath((string)$basePath);
        if ($basePath === false) {
            return false;
        }
        $basePath = rtrim($basePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $file = ltrim(trim((string)$file), '/\\');
        if ($file === '') {
            return false;
        }
        $path = realpath($basePath . $file);
        if ($path === false || strpos($path, $basePath) !== 0 || !is_file($path)) {
            return false;
        }
        return $path;
    }

    /**
     * Get the cached upload queue configuration by the token
     *
     * @param string $token
     * @return array|null
     */
    public function getUidConfig($token)
    {
        $token = preg_replace('/[^0-9a-f]/', '', (string)$token);
        if ($token === '') {
            return null;
        }
        $config = $this->modx->cacheManager->get('ajaxupload_' . $token, $this->getUidConfigCacheOptions());
        return (is_array($config)) ? $config : null;
    }

    /**
     * Store the upload queue configuration by the token, if it has changed
     *
     * @param string $token
     * @param array $config
     * @return void
     */
    public function setUidConfig($token, array $config)
    {
        $token = preg_replace('/[^0-9a-f]/', '', (string)$token);
        if ($token === '' || $this->getUidConfig($token) === $config) {
            return;
        }
        $this->modx->cacheManager->set('ajaxupload_' . $token, $config, 0, $this->getUidConfigCacheOptions());
    }

    /**
     * The upload queue configurations are stored in an own cache partition. The resource cache partition is
     * cleared by each saved resource, that would break the uploads in all opened upload forms.
     *
     * @return array
     */
    protected function getUidConfigCacheOptions()
    {
        return [
            xPDO::OPT_CACHE_KEY => $this->modx->getOption('cache_ajaxupload_key', null, 'ajaxupload'),
            xPDO::OPT_CACHE_HANDLER => $this->modx->getOption('cache_ajaxupload_handler', null, $this->modx->getOption(xPDO::OPT_CACHE_HANDLER)),
        ];
    }

    /**
     * Convert a FilePond file size value (i.e. 8MB, 500KB or a number of bytes) to bytes.
     * FilePond uses 1000 as file size base.
     *
     * @param mixed $value
     * @return int 0 if the value is empty or can't be parsed
     */
    public function parseFileSize($value)
    {
        if (is_int($value) || is_float($value)) {
            return (int)$value;
        }
        if (!is_string($value) || !preg_match('/^\s*(\d+(?:\.\d+)?)\s*(B|KB|MB|GB)?\s*$/i', $value, $matches)) {
            return 0;
        }
        $units = ['B' => 1, 'KB' => 1000, 'MB' => 1000 * 1000, 'GB' => 1000 * 1000 * 1000];
        $unit = strtoupper($matches[2] ?? 'B') ?: 'B';
        return (int)round((float)$matches[1] * $units[$unit]);
    }

    /**
     * @param string $path The created path
     * @return bool
     */
    public function createCachePath($path)
    {
        if (!$this->modx->cacheManager->writeTree($path, ['new_folder_permissions' => $this->getOption('newFolderPermissions')])) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'Could not create the cache path "' . $path . '".', '', 'AjaxUpload');
            return false;
        }
        return true;
    }
}
