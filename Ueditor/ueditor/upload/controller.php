<?php
date_default_timezone_set("Asia/chongqing");
error_reporting(E_ERROR);
header("Content-Type: text/html; charset=utf-8");

if (!defined('__TYPECHO_ROOT_DIR__')) {
    $rootDir = dirname(__FILE__);
    while (!is_file($rootDir . '/config.inc.php')) {
        $parentDir = dirname($rootDir);
        if ($parentDir === $rootDir) {
            exit;
        }
        $rootDir = $parentDir;
    }
    require_once $rootDir . '/config.inc.php';
}

require_once __TYPECHO_ROOT_DIR__ . '/var/Typecho/Common.php';
require_once __TYPECHO_ROOT_DIR__ . '/var/Typecho/Request.php';
require_once __TYPECHO_ROOT_DIR__ . '/var/Widget/Upload.php';

if (!defined('__TYPECHO_ROOT_URL__')) {
    $scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '';
    $pluginDir = defined('__TYPECHO_PLUGIN_DIR__') ? __TYPECHO_PLUGIN_DIR__ : '/usr/plugins';
    $pluginPath = rtrim(str_replace('\\', '/', $pluginDir), '/') . '/Ueditor/ueditor/upload/controller.php';
    $pos = strpos($scriptName, $pluginPath);
    if ($pos !== false) {
        $basePath = rtrim(substr($scriptName, 0, $pos), '/');
        define('__TYPECHO_ROOT_URL__', \Typecho\Request::getInstance()->getUrlPrefix() . $basePath);
    }
}

Typecho_Widget::widget('Widget_Init');
Typecho_Widget::widget('Widget_User')->pass('contributor');
Helper::security()->protect();

$CONFIG = json_decode(preg_replace("/\/\*[\s\S]+?\*\//", "", file_get_contents(__DIR__ . '/config.json')), true);
$uploadDir = defined('__TYPECHO_UPLOAD_DIR__') ? __TYPECHO_UPLOAD_DIR__ : Widget_Upload::UPLOAD_DIR;
$uploadDir = '/' . trim($uploadDir, '/');
$pathFormat = $uploadDir . '/{yyyy}{mm}{dd}/{time}{rand:6}';
$CONFIG['imagePathFormat'] = $CONFIG['scrawlPathFormat'] = $CONFIG['snapscreenPathFormat'] = 
$CONFIG['catcherPathFormat'] = $CONFIG['videoPathFormat'] = $CONFIG['filePathFormat'] = $pathFormat;
$CONFIG['imageManagerListPath'] = $CONFIG['fileManagerListPath'] = $uploadDir;

$action = isset($_GET['action']) ? $_GET['action'] : '';

switch ($action) {
    case 'config':
        $result =  json_encode($CONFIG);
        break;

    /* 上传图片 */
    case 'uploadimage':
    /* 上传涂鸦 */
    case 'uploadscrawl':
    /* 上传视频 */
    case 'uploadvideo':
    /* 上传文件 */
    case 'uploadfile':
        $result = include(__DIR__ . '/action_upload.php');
        break;

    /* 列出图片 */
    case 'listimage':
        $result = include(__DIR__ . '/action_list.php');
        break;
    /* 列出文件 */
    case 'listfile':
        $result = include(__DIR__ . '/action_list.php');
        break;

    /* 抓取远程文件 */
    case 'catchimage':
        $result = include(__DIR__ . '/action_crawler.php');
        break;

    default:
        $result = json_encode(array(
            'state'=> '请求地址出错'
        ));
        break;
}

/* 输出结果 */
if (isset($_GET["callback"])) {
    if (preg_match("/^[\w_]+$/", $_GET["callback"])) {
        echo htmlspecialchars($_GET["callback"]) . '(' . $result . ')';
    } else {
        echo json_encode(array(
            'state'=> 'callback参数不合法'
        ));
    }
} else {
    echo $result;
}