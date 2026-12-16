<?php

/**
 * Created by JetBrains PhpStorm.
 * User: taoqili
 * Date: 12-7-18
 * Time: 上午11: 32
 * UEditor编辑器通用上传类
 */
class Uploader
{
    private $fileField; //文件域名
    private $file; //文件上传对象
    private $base64; //文件上传对象
    private $config; //配置信息
    private $oriName; //原始文件名
    private $fileName; //新文件名
    private $fullName; //完整文件名,即从当前配置目录开始的URL
    private $filePath; //完整文件名,即从当前配置目录开始的URL
    private $fileSize; //文件大小
    private $fileType; //文件类型
    private $type; //上传类型
    private $stateInfo; //上传状态信息,
    private $stateMap = array( //上传状态映射表，国际化用户需考虑此处数据的国际化
        "SUCCESS", //上传成功标记，在UEditor中内不可改变，否则flash判断会出错
        "文件大小超出 upload_max_filesize 限制",
        "文件大小超出 MAX_FILE_SIZE 限制",
        "文件未被完整上传",
        "没有文件被上传",
        "上传文件为空",
        "ERROR_TMP_FILE" => "临时文件错误",
        "ERROR_TMP_FILE_NOT_FOUND" => "找不到临时文件",
        "ERROR_SIZE_EXCEED" => "文件大小超出网站限制",
        "ERROR_TYPE_NOT_ALLOWED" => "文件类型不允许",
        "ERROR_CREATE_DIR" => "目录创建失败",
        "ERROR_DIR_NOT_WRITEABLE" => "目录没有写权限",
        "ERROR_FILE_MOVE" => "文件保存时出错",
        "ERROR_FILE_NOT_FOUND" => "找不到上传文件",
        "ERROR_WRITE_CONTENT" => "写入文件内容错误",
        "ERROR_UNKNOWN" => "未知错误",
        "ERROR_DEAD_LINK" => "链接不可用",
        "ERROR_HTTP_LINK" => "链接不是http链接",
        "ERROR_HTTP_CONTENTTYPE" => "链接contentType不正确"
    );

    /**
     * 构造函数
     * @param string $fileField 表单名称
     * @param array $config 配置项
     * @param bool $base64 是否解析base64编码，可省略。若开启，则$fileField代表的是base64编码的字符串表单名
     */
    public function __construct($fileField, $config, $type = "upload")
    {
        $this->fileField = $fileField;
        $this->config = $config;
        $this->type = $type;
        if ($type == "remote") {
            $this->saveRemote();
        } else if($type == "base64") {
            $this->upBase64();
        } else {
            $this->upFile();
        }

        $this->stateMap['ERROR_TYPE_NOT_ALLOWED'] = iconv('UTF-8', 'UTF-8', $this->stateMap['ERROR_TYPE_NOT_ALLOWED']);
    }

    /**
     * 上传文件的主处理方法
     * @return mixed
     */
    private function upFile()
    {
        $file = $this->file = $_FILES[$this->fileField];
        if (!$file) {
            $this->stateInfo = $this->getStateInfo("ERROR_FILE_NOT_FOUND");
            return;
        }
        if ($this->file['error']) {
            $this->stateInfo = $this->getStateInfo($file['error']);
            return;
        } else if (!file_exists($file['tmp_name'])) {
            $this->stateInfo = $this->getStateInfo("ERROR_TMP_FILE_NOT_FOUND");
            return;
        } else if (!is_uploaded_file($file['tmp_name'])) {
            $this->stateInfo = $this->getStateInfo("ERROR_TMPFILE");
            return;
        }

        $this->oriName = $file['name'];
        $this->fileSize = $file['size'];
        $this->fileType = $this->getFileExt();
        $this->fullName = $this->getFullName();
        $this->filePath = $this->getFilePath();
        $this->fileName = $this->getFileName();
        $dirname = dirname($this->filePath);

        //检查文件大小是否超出限制
        if (!$this->checkSize()) {
            $this->stateInfo = $this->getStateInfo("ERROR_SIZE_EXCEED");
            return;
        }

        //检查是否不允许的文件格式
        if (!$this->checkType()) {
            $this->stateInfo = $this->getStateInfo("ERROR_TYPE_NOT_ALLOWED");
            return;
        }

        //创建目录失败
        if (!file_exists($dirname) && !mkdir($dirname, 0777, true)) {
            $this->stateInfo = $this->getStateInfo("ERROR_CREATE_DIR");
            return;
        } else if (!is_writeable($dirname)) {
            $this->stateInfo = $this->getStateInfo("ERROR_DIR_NOT_WRITEABLE");
            return;
        }

        //移动文件
        if (!(move_uploaded_file($file["tmp_name"], $this->filePath) && file_exists($this->filePath))) { //移动失败
            $this->stateInfo = $this->getStateInfo("ERROR_FILE_MOVE");
        } else { //移动成功
            $this->stateInfo = $this->stateMap[0];
        }
    }

    /**
     * 处理base64编码的图片上传
     * @return mixed
     */
    private function upBase64()
    {
        $base64Data = $_POST[$this->fileField];
        $img = base64_decode($base64Data);

        $this->oriName = $this->config['oriName'];
        $this->fileSize = strlen($img);
        $this->fileType = $this->getFileExt();
        $this->fullName = $this->getFullName();
        $this->filePath = $this->getFilePath();
        $this->fileName = $this->getFileName();
        $dirname = dirname($this->filePath);

        //检查文件大小是否超出限制
        if (!$this->checkSize()) {
            $this->stateInfo = $this->getStateInfo("ERROR_SIZE_EXCEED");
            return;
        }

        //创建目录失败
        if (!file_exists($dirname) && !mkdir($dirname, 0777, true)) {
            $this->stateInfo = $this->getStateInfo("ERROR_CREATE_DIR");
            return;
        } else if (!is_writeable($dirname)) {
            $this->stateInfo = $this->getStateInfo("ERROR_DIR_NOT_WRITEABLE");
            return;
        }

        //移动文件
        if (!(file_put_contents($this->filePath, $img) && file_exists($this->filePath))) { //移动失败
            $this->stateInfo = $this->getStateInfo("ERROR_WRITE_CONTENT");
        } else { //移动成功
            $this->stateInfo = $this->stateMap[0];
        }

    }

    /**
     * 拉取远程图片
     * @return mixed
     */
    private function saveRemote()
    {
        $imgUrl = trim((string)$this->fileField);
        $maxRedirects = 3;
        $img = '';

        for ($redirect = 0; $redirect <= $maxRedirects; $redirect++) {
            if (!$this->isSafeRemoteUrl($imgUrl)) {
                $this->stateInfo = $this->getStateInfo("ERROR_HTTP_LINK");
                return;
            }

            $context = stream_context_create(
                array('http' => array(
                    'method' => 'GET',
                    'follow_location' => 0,
                    'max_redirects' => 1,
                    'ignore_errors' => true,
                    'timeout' => 10,
                    'header' => "User-Agent: UEditor\r\nAccept: image/*\r\n"
                ))
            );

            $fp = @fopen($imgUrl, 'rb', false, $context);
            if (!$fp) {
                $this->stateInfo = $this->getStateInfo("ERROR_DEAD_LINK");
                return;
            }

            $meta = stream_get_meta_data($fp);
            $headers = isset($meta['wrapper_data']) && is_array($meta['wrapper_data']) ? $meta['wrapper_data'] : array();
            $status = 0;
            $location = '';
            $contentType = '';
            $contentLength = null;

            foreach ($headers as $header) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $header, $matches)) {
                    $status = (int)$matches[1];
                    $location = '';
                    $contentType = '';
                    $contentLength = null;
                } else if (stripos($header, 'Location:') === 0) {
                    $location = trim(substr($header, 9));
                } else if (stripos($header, 'Content-Type:') === 0) {
                    $contentType = trim(substr($header, 13));
                } else if (stripos($header, 'Content-Length:') === 0) {
                    $contentLength = (int)trim(substr($header, 15));
                }
            }

            if ($status >= 300 && $status < 400 && $location !== '') {
                fclose($fp);
                if ($redirect >= $maxRedirects) {
                    $this->stateInfo = $this->getStateInfo("ERROR_DEAD_LINK");
                    return;
                }
                $imgUrl = $this->resolveRemoteUrl($imgUrl, $location);
                if (false === $imgUrl) {
                    $this->stateInfo = $this->getStateInfo("ERROR_HTTP_LINK");
                    return;
                }
                continue;
            }

            if ($status < 200 || $status >= 300) {
                fclose($fp);
                $this->stateInfo = $this->getStateInfo("ERROR_DEAD_LINK");
                return;
            }

            $path = parse_url($imgUrl, PHP_URL_PATH);
            $fileType = $path ? strtolower((string)strrchr($path, '.')) : '';
            if (!$fileType || !in_array($fileType, $this->config['allowFiles'])) {
                fclose($fp);
                $this->stateInfo = $this->getStateInfo("ERROR_HTTP_CONTENTTYPE");
                return;
            }

            if (stripos($contentType, 'image/') !== 0) {
                fclose($fp);
                $this->stateInfo = $this->getStateInfo("ERROR_HTTP_CONTENTTYPE");
                return;
            }

            $maxSize = (int)$this->config['maxSize'];
            if (null !== $contentLength && $contentLength > $maxSize) {
                fclose($fp);
                $this->stateInfo = $this->getStateInfo("ERROR_SIZE_EXCEED");
                return;
            }

            $img = '';
            while (!feof($fp)) {
                $chunk = fread($fp, 8192);
                if (false === $chunk) {
                    fclose($fp);
                    $this->stateInfo = $this->getStateInfo("ERROR_DEAD_LINK");
                    return;
                }
                if ('' === $chunk) {
                    if (feof($fp)) {
                        break;
                    }
                    fclose($fp);
                    $this->stateInfo = $this->getStateInfo("ERROR_DEAD_LINK");
                    return;
                }
                $img .= $chunk;
                if (strlen($img) > $maxSize) {
                    fclose($fp);
                    $this->stateInfo = $this->getStateInfo("ERROR_SIZE_EXCEED");
                    return;
                }
            }
            fclose($fp);
            break;
        }

        if ('' === $img) {
            $this->stateInfo = $this->getStateInfo("ERROR_DEAD_LINK");
            return;
        }

        $path = parse_url($imgUrl, PHP_URL_PATH);
        $this->oriName = $path ? basename($path) : "";
        $this->fileSize = strlen($img);
        $this->fileType = $this->getFileExt();
        $this->fullName = $this->getFullName();
        $this->filePath = $this->getFilePath();
        $this->fileName = $this->getFileName();
        $dirname = dirname($this->filePath);

        //检查文件大小是否超出限制
        if (!$this->checkSize()) {
            $this->stateInfo = $this->getStateInfo("ERROR_SIZE_EXCEED");
            return;
        }

        //创建目录失败
        if (!file_exists($dirname) && !mkdir($dirname, 0777, true)) {
            $this->stateInfo = $this->getStateInfo("ERROR_CREATE_DIR");
            return;
        } else if (!is_writeable($dirname)) {
            $this->stateInfo = $this->getStateInfo("ERROR_DIR_NOT_WRITEABLE");
            return;
        }

        //移动文件
        if (!(file_put_contents($this->filePath, $img) && file_exists($this->filePath))) { //移动失败
            $this->stateInfo = $this->getStateInfo("ERROR_WRITE_CONTENT");
        } else { //移动成功
            $this->stateInfo = $this->stateMap[0];
        }

    }

    /**
     * 校验远程地址协议与主机地址
     * @param string $url
     * @return bool
     */
    private function isSafeRemoteUrl($url)
    {
        $parts = @parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);
        if ('http' !== $scheme && 'https' !== $scheme) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ('' === $host) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $this->isPublicIp($host);
        }

        if (preg_match('/^[0-9.]+$/', $host) || preg_match('/^0x[0-9a-f]+$/i', $host)) {
            return false;
        }

        if (!preg_match('/^[a-z0-9.-]+$/', $host)) {
            return false;
        }

        $addresses = array();
        $ipv4 = gethostbynamel($host);
        if (is_array($ipv4)) {
            $addresses = $ipv4;
        }

        if (function_exists('dns_get_record')) {
            $ipv6 = @dns_get_record($host, DNS_AAAA);
            if (is_array($ipv6)) {
                foreach ($ipv6 as $record) {
                    if (!empty($record['ipv6'])) {
                        $addresses[] = $record['ipv6'];
                    }
                }
            }
        }

        if (empty($addresses)) {
            return false;
        }

        foreach ($addresses as $ip) {
            if (!$this->isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 校验目标地址属于公网范围
     * @param string $ip
     * @return bool
     */
    private function isPublicIp($ip)
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        if (false === filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        $packed = @inet_pton($ip);
        if (false === $packed) {
            return false;
        }

        if (16 === strlen($packed) && substr($packed, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
            $mappedIp = inet_ntop(substr($packed, 12));
            return false !== $mappedIp && $this->isPublicIp($mappedIp);
        }

        $blocked = 4 === strlen($packed) ? array(
            '0.0.0.0/8',
            '100.64.0.0/10',
            '192.0.0.0/24',
            '192.0.2.0/24',
            '198.18.0.0/15',
            '198.51.100.0/24',
            '203.0.113.0/24',
            '224.0.0.0/4'
        ) : array(
            '::/128',
            '::1/128',
            '64:ff9b::/96',
            '100::/64',
            '2001::/23',
            '2001:db8::/32',
            '2002::/16',
            'fc00::/7',
            'fec0::/10',
            'fe80::/10',
            'ff00::/8'
        );

        foreach ($blocked as $cidr) {
            list($network, $prefix) = explode('/', $cidr);
            if ($this->matchCidr($packed, $network, (int)$prefix)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 匹配二进制地址与 CIDR 网段
     * @param string $packed
     * @param string $network
     * @param int $prefix
     * @return bool
     */
    private function matchCidr($packed, $network, $prefix)
    {
        $networkPacked = @inet_pton($network);
        if (false === $networkPacked || strlen($networkPacked) !== strlen($packed)) {
            return false;
        }

        $fullBytes = (int)($prefix / 8);
        $remainingBits = $prefix % 8;
        if ($fullBytes > 0 && substr($packed, 0, $fullBytes) !== substr($networkPacked, 0, $fullBytes)) {
            return false;
        }

        if (0 === $remainingBits) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;
        return (ord($packed[$fullBytes]) & $mask) === (ord($networkPacked[$fullBytes]) & $mask);
    }

    /**
     * 解析重定向目标地址
     * @param string $base
     * @param string $location
     * @return string|false
     */
    private function resolveRemoteUrl($base, $location)
    {
        $location = trim($location);
        if ('' === $location) {
            return false;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return $location;
        }

        $parts = @parse_url($base);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $scheme = $parts['scheme'];
        if (0 === strpos($location, '//')) {
            return $scheme . ':' . $location;
        }

        $authority = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $path = isset($parts['path']) ? $parts['path'] : '/';

        if (0 === strpos($location, '/')) {
            return $scheme . '://' . $authority . $location;
        }

        if (0 === strpos($location, '?')) {
            return $scheme . '://' . $authority . $path . $location;
        }

        $slash = strrpos($path, '/');
        $dir = false === $slash ? '/' : substr($path, 0, $slash + 1);
        return $scheme . '://' . $authority . $dir . $location;
    }

    /**
     * 上传错误检查
     * @param $errCode
     * @return string
     */
    private function getStateInfo($errCode)
    {
        return !$this->stateMap[$errCode] ? $this->stateMap["ERROR_UNKNOWN"] : $this->stateMap[$errCode];
    }

    /**
     * 获取文件扩展名
     * @return string
     */
    private function getFileExt()
    {
        return strtolower(strrchr($this->oriName, '.'));
    }

    /**
     * 重命名文件
     * @return string
     */
    private function getFullName()
    {
        //替换日期事件
        $t = time();
        $d = explode('-', date("Y-y-m-d-H-i-s"));
        $format = $this->config["pathFormat"];
        $format = str_replace("{yyyy}", $d[0], $format);
        $format = str_replace("{yy}", $d[1], $format);
        $format = str_replace("{mm}", $d[2], $format);
        $format = str_replace("{dd}", $d[3], $format);
        $format = str_replace("{hh}", $d[4], $format);
        $format = str_replace("{ii}", $d[5], $format);
        $format = str_replace("{ss}", $d[6], $format);
        $format = str_replace("{time}", $t, $format);

        //过滤文件名的非法自负,并替换文件名
        $oriName = substr($this->oriName, 0, strrpos($this->oriName, '.'));
        $oriName = preg_replace("/[\|\?\"\<\>\/\*\\\\]+/", '', $oriName);
        $format = str_replace("{filename}", $oriName, $format);

        //替换随机字符串
        $randNum = rand(1, 10000000000) . rand(1, 10000000000);
        if (preg_match("/\{rand\:([\d]*)\}/i", $format, $matches)) {
            $format = preg_replace("/\{rand\:[\d]*\}/i", substr($randNum, 0, $matches[1]), $format);
        }

        $ext = $this->getFileExt();
        return $format . $ext;
    }

    /**
     * 获取文件名
     * @return string
     */
    private function getFileName () {
        return substr($this->filePath, strrpos($this->filePath, '/') + 1);
    }

    /**
     * 获取文件完整路径
     * @return string
     */
    private function getFilePath()
    {
        $fullname = $this->fullName;
        $rootPath = $_SERVER['DOCUMENT_ROOT'];

        if (substr($fullname, 0, 1) != '/') {
            $fullname = '/' . $fullname;
        }

        return $rootPath . $fullname;
    }

    /**
     * 文件类型检测
     * @return bool
     */
    private function checkType()
    {
        return in_array($this->getFileExt(), $this->config["allowFiles"]);
    }

    /**
     * 文件大小检测
     * @return bool
     */
    private function  checkSize()
    {
        return $this->fileSize <= ($this->config["maxSize"]);
    }

    /**
     * 获取当前上传成功文件的各项信息
     * @return array
     */
    public function getFileInfo()
    {
        return array(
            "state" => $this->stateInfo,
            "url" => $this->fullName,
            "title" => $this->fileName,
            "original" => $this->oriName,
            "type" => $this->fileType,
            "size" => $this->fileSize
        );
    }

}