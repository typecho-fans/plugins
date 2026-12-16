<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$fileInfo = isset($_FILES['upfile']) ? Widget_Upload::uploadHandle($_FILES['upfile']) : false;
if (!$fileInfo || empty($fileInfo['path'])) {
    return json_encode(array(
        "state" => "上传失败"
    ));
}

$retInfo = array(
    "state" => "SUCCESS",
    "url" => Typecho_Request::getInstance()->getUrlPrefix() . $fileInfo['path'],
    "title" => $fileInfo['path'],
    "original" => $fileInfo['name'],
    "type" => $fileInfo['type'],
    "size" => $fileInfo['size'],
);
 
return json_encode($retInfo);
