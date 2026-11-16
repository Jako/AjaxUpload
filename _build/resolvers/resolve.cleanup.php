<?php
/**
 * Resolve cleanup
 *
 * @package ajaxupload
 * @subpackage build
 *
 * @var array $options
 * @var xPDOTransport $transport
 */

/** @var modX $modx */
$modx = $transport->xpdo;

$success = true;

if (!function_exists('recursiveRemoveFolder')) {
    function recursiveRemoveFolder($dir)
    {
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            (is_dir("$dir/$file")) ? recursiveRemoveFolder($dir . '/' . $file) : unlink($dir . '/' . $file);
        }
        return rmdir($dir);
    }
}

if (!function_exists('cleanupFolders')) {
    function cleanupFolders($modx, $corePath, $assetsPath, $cleanup, $package, $version)
    {
        $paths = [
            'core' => $corePath,
            'assets' => $assetsPath,
        ];
        $countFiles = 0;
        $countFolders = 0;
        foreach ($cleanup as $folder => $files) {
            foreach ($files as $file) {
                $legacyFile = $paths[$folder] . $file;
                if (file_exists($legacyFile)) {
                    if (is_dir($legacyFile)) {
                        recursiveRemoveFolder($legacyFile);
                        $countFolders++;
                    } else {
                        unlink($legacyFile);
                        $countFiles++;
                    }
                }
            }
        }
        if ($countFolders || $countFiles) {
            $modx->log(xPDO::LOG_LEVEL_INFO, 'Removed ' . $countFiles . ' legacy files and ' . $countFolders . ' legacy folders before ' . $package . ' ' . $version . '.');
        }
    }
}

if (!function_exists('cleanupMenu')) {
    function cleanupMenu($modx, $namespace, $newAction)
    {
        /** @var modAction[] $actions */
        $actions = $modx->getIterator('modAction', [
            'namespace:=' => $namespace,
            'controller' => 'index'
        ]);
        foreach ($actions as $action) {
            /** @var modMenu $menu */
            $menu = $modx->getObject('modMenu', $action->get('id'));
            if ($menu) {
                $menu->set('action', $newAction);
                $menu->save();
            }
            $action->remove();
        }
    }
}

if (!function_exists('cleanupPluginEvents')) {
    function cleanupPluginEvents($modx, $plugin, $events)
    {
        foreach ($events as $event) {
            $c = $modx->newQuery('modPluginEvent');
            $c->leftJoin('modPlugin', 'Plugin', [
                'modPluginEvent.pluginid = Plugin.id'
            ]);
            $c->where([
                'event' => $event,
                'Plugin.name' => $plugin
            ]);
            /** @var modPluginEvent $pluginEvent */
            $pluginEvent = $modx->getObject('modPluginEvent', $c);
            if ($pluginEvent) {
                $pluginEvent->remove();
                $modx->log(xPDO::LOG_LEVEL_INFO, 'Removed ' . $event . ' from ' . $plugin . ' plugin.');
            }
        }
    }
}

switch ($options[xPDOTransport::PACKAGE_ACTION]) {
    case xPDOTransport::ACTION_INSTALL:
    case xPDOTransport::ACTION_UPGRADE:
        $c = $modx->newQuery('transport.modTransportPackage');
        $c->where([
            'workspace' => 1,
            "(SELECT
            `signature`
            FROM {$modx->getTableName('transport.modTransportPackage')} AS `latestPackage`
            WHERE `latestPackage`.`package_name` = `modTransportPackage`.`package_name`
            ORDER BY
                `latestPackage`.`version_major` DESC,
                `latestPackage`.`version_minor` DESC,
                `latestPackage`.`version_patch` DESC,
                IF(`release` = '' OR `release` = 'ga' OR `release` = 'pl','z',`release`) DESC,
                `latestPackage`.`release_index` DESC
                LIMIT 1,1) = `modTransportPackage`.`signature`",
        ]);
        $c->where([
            'modTransportPackage.signature:LIKE' => $options['namespace'] . '-%',
            'modTransportPackage.installed:IS NOT' => null
        ]);
        $c->limit(1);

        /** @var modTransportPackage $oldPackage */
        $oldPackage = $modx->getObject('transport.modTransportPackage', $c);
        $corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
        $assetsPath = $modx->getOption('assets_path', null, MODX_ASSETS_PATH);

        if ($oldPackage && $oldPackage->compareVersion('1.6.0', '>')) {
            $cleanup = [
                'core' => [
                    'components/ajaxupload/templates'
                ]
            ];
            cleanupFolders($modx, $corePath, $assetsPath, $cleanup, 'AjaxUpload', '1.6.0');
        }
        if ($oldPackage && $oldPackage->compareVersion('2.0.0', '>')) {
            $cleanup = [
                'assets' => [
                    'components/ajaxupload/images',
                ],
                'core' => [
                    'components/ajaxupload/elements/chunks/image.chunk.html',
                    'components/ajaxupload/model/fileuploader',
                    'components/ajaxupload/processors/web/upload.class.php',
                ]
            ];
            cleanupFolders($modx, $corePath, $assetsPath, $cleanup, 'AjaxUpload', '2.0.0');
        }
        if ($oldPackage && $oldPackage->compareVersion('2.2.0', '>')) {
            // The cache moved from the web accessible assets folder to the ajaxupload.cache_path system setting
            // (default: {core_path}cache/ajaxupload/). The old cache folder only contains temporary uploads.
            // It is not removed, if the system setting still points to it.
            $legacyCachePath = $assetsPath . 'components/ajaxupload/cache';
            $cachePath = str_replace(
                ['{core_path}', '{base_path}', '{assets_path}'],
                [$corePath, $modx->getOption('base_path', null, MODX_BASE_PATH), $assetsPath],
                (string)$modx->getOption('ajaxupload.cache_path', null, '')
            );
            if ($cachePath !== '' && strpos($cachePath, '/') !== 0 && !preg_match('/^[A-Za-z]:[\\\\\/]/', $cachePath)) {
                // A relative path is relative to the MODX assets path (like in AjaxUpload::relativeToAbsolutePath)
                $cachePath = $assetsPath . $cachePath;
            }
            if (rtrim($cachePath, '/\\') !== rtrim($legacyCachePath, '/\\')) {
                $cleanup = [
                    'assets' => [
                        'components/ajaxupload/cache',
                    ]
                ];
                cleanupFolders($modx, $corePath, $assetsPath, $cleanup, 'AjaxUpload', '2.2.0');
            }
        }

        $success = true;
        break;
    case xPDOTransport::ACTION_UNINSTALL:
        $success = true;
        break;
}
return $success;
