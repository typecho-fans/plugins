<?php
/** 
 * @author DEFE
 * @link http://defe.me
 */
class UploadPlugin_Action extends Typecho_Widget implements Widget_Interface_Do
{
    const MAX_REMOTE_SIZE = 104857600;

    private $_file;

    /**
     * 转义提示文本中的动态内容
     * @param mixed $value 待转义内容
     * @return string
     */
    private function escapeHtml($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * 校验插件或模板名称
     * @param mixed $name 名称
     * @return boolean
     */
    private function isValidName($name)
    {
        if (!is_string($name) || $name === '' || $name === '.' || $name === '..') {
            return false;
        }

        if (strpos($name, "\0") !== false) {
            return false;
        }

        return (bool) preg_match('/^[\p{L}\p{N}_][\p{L}\p{N}._-]*$/u', $name);
    }

    /**
     * 判断路径是否位于指定目录内
     * @param string $path 路径
     * @param string $root 根目录
     * @return boolean
     */
    private function isPathInside($path, $root)
    {
        if (!is_string($path) || !is_string($root) || $path === '' || $root === '') {
            return false;
        }

        $prefix = rtrim($root, '/\\') . DIRECTORY_SEPARATOR;
        if ('\\' === DIRECTORY_SEPARATOR) {
            return stripos($path, $prefix) === 0;
        }

        return strpos($path, $prefix) === 0;
    }

    /**
     * 判断插件是否处于启用状态
     * @param string $pluginName 插件名称
     * @return boolean
     */
    private function isPluginActivated($pluginName)
    {
        $plugins = Helper::options()->plugins;

        return is_array($plugins)
            && isset($plugins['activated'])
            && is_array($plugins['activated'])
            && array_key_exists($pluginName, $plugins['activated']);
    }

    /**
     * 删除插件
     * @param mixed $plugName 待删除的插件名称
     * @access public
     * @return void
     */
    public function del($plugName)
    {
        $this->widget('Widget_User')->pass('administrator');

        $name = is_string($plugName) ? $plugName : '';
        $displayName = $this->escapeHtml($name);

        if (!$this->isValidName($name)) {
            $this->widget('Widget_Notice')->set(_t('插件未找到！'), NULL, 'notice');
            return;
        }

        $root = realpath(__TYPECHO_ROOT_DIR__ . __TYPECHO_PLUGIN_DIR__);
        if (false === $root || !is_dir($root)) {
            $this->widget('Widget_Notice')->set(_t('插件主目录未找到：' . $displayName . '删除失败'), NULL, 'error');
            return;
        }

        if (!is_writable($root)) {
            $this->widget('Widget_Notice')->set(_t('插件主目录缺少写权限：' . $displayName . '删除失败'), NULL, 'error');
            return;
        }

        $target = $root . DIRECTORY_SEPARATOR . $name;

        if (is_dir($target)) {
            $realTarget = realpath($target);
            if (false === $realTarget || $realTarget === $root || !$this->isPathInside($realTarget, $root)) {
                $this->widget('Widget_Notice')->set(_t('插件路径无效：' . $displayName . '删除失败'), NULL, 'error');
                return;
            }

            if ($this->isPluginActivated($name)) {
                $this->widget('Widget_Notice')->set(_t('插件：' . $displayName . '处于启用状态，请先禁用后再删除'), NULL, 'error');
                return;
            }

            if ($this->delTree($target)) {
                $this->widget('Widget_Notice')->set(_t('成功删除插件：' . $displayName), NULL, 'success');
            } else {
                $this->widget('Widget_Notice')->set(_t('插件：' . $displayName . '删除失败'), NULL, 'error');
            }
            return;
        }

        $file = $root . DIRECTORY_SEPARATOR . $name . '.php';
        if (is_file($file)) {
            $realFile = realpath($file);
            if (false === $realFile || $realFile === $root || !$this->isPathInside($realFile, $root)) {
                $this->widget('Widget_Notice')->set(_t('插件路径无效：' . $displayName . '删除失败'), NULL, 'error');
                return;
            }

            if ($this->isPluginActivated($name)) {
                $this->widget('Widget_Notice')->set(_t('插件：' . $displayName . '处于启用状态，请先禁用后再删除'), NULL, 'error');
                return;
            }

            if (@unlink($file)) {
                $this->widget('Widget_Notice')->set(_t('成功删除插件：' . $displayName), NULL, 'success');
            } else {
                $this->widget('Widget_Notice')->set(_t('插件：' . $displayName . '删除失败'), NULL, 'error');
            }
            return;
        }

        $this->widget('Widget_Notice')->set(_t('插件未找到！'), NULL, 'notice');
    }

    /**
     * 删除模板
     * @param mixed $themeName 待删除的模板名称
     * @access public
     * @return void
     */
    public function delTheme($themeName)
    {
        $this->widget('Widget_User')->pass('administrator');

        $name = is_string($themeName) ? $themeName : '';
        $displayName = $this->escapeHtml($name);

        if (!$this->isValidName($name)) {
            $this->widget('Widget_Notice')->set(_t('模板名称无效'), NULL, 'notice');
            return;
        }

        if (Helper::options()->theme === $name) {
            $this->widget('Widget_Notice')->set(_t('模板：' . $displayName . '属于当前启用模板，请先切换后再删除'), NULL, 'error');
            return;
        }

        $root = realpath(__TYPECHO_ROOT_DIR__ . __TYPECHO_THEME_DIR__);
        if (false === $root || !is_dir($root)) {
            $this->widget('Widget_Notice')->set(_t('themes主目录未找到：' . $displayName . '删除失败'), NULL, 'error');
            return;
        }

        if (!is_writable($root)) {
            $this->widget('Widget_Notice')->set(_t('themes主目录缺少写权限：' . $displayName . '删除失败'), NULL, 'error');
            return;
        }

        $target = $root . DIRECTORY_SEPARATOR . $name;
        if (!is_dir($target)) {
            $this->widget('Widget_Notice')->set(_t('未发现' . $displayName . '模板！'), NULL, 'notice');
            return;
        }

        $realTarget = realpath($target);
        if (false === $realTarget
            || $realTarget === $root
            || basename($realTarget) !== $name
            || !$this->isPathInside($realTarget, $root)
            || realpath(dirname($target)) !== $root) {
            $this->widget('Widget_Notice')->set(_t('模板路径无效：' . $displayName . '删除失败'), NULL, 'error');
            return;
        }

        if ($this->delTree($target)) {
            $this->widget('Widget_Notice')->set(_t('成功删除模板：' . $displayName), NULL, 'success');
        } else {
            $this->widget('Widget_Notice')->set(_t('模板：' . $displayName . '删除失败'), NULL, 'error');
        }
    }
    
    /**
     * 删除目录
     * @param string $dir 待删除的绝对路径
     * @access private
     * @return boolean
     */
    private function delTree($dir)
    {
        if (is_link($dir) || is_file($dir)) {
            return @unlink($dir);
        }

        if (!is_dir($dir)) {
            return false;
        }

        $dh = @opendir($dir);
        if (false === $dh) {
            return false;
        }

        $result = true;
        while (false !== ($entry = readdir($dh))) {
            if ('.' === $entry || '..' === $entry) {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($path) || is_file($path)) {
                if (!@unlink($path)) {
                    $result = false;
                }
            } elseif (is_dir($path)) {
                if (!$this->delTree($path)) {
                    $result = false;
                }
            } elseif (!@unlink($path)) {
                $result = false;
            }
        }
        closedir($dh);

        if (!$result) {
            return false;
        }

        return @rmdir($dir);
    }

    /**
     * 校验目标地址是否属于公网范围
     * @param string $ip IP 地址
     * @return boolean
     */
    private function isPublicIp($ip)
    {
        if (!is_string($ip) || false === filter_var($ip, FILTER_VALIDATE_IP)) {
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
            return false;
        }

        $blocked = 4 === strlen($packed) ? array(
            '0.0.0.0/8',
            '10.0.0.0/8',
            '100.64.0.0/10',
            '127.0.0.0/8',
            '169.254.0.0/16',
            '172.16.0.0/12',
            '192.0.0.0/24',
            '192.0.2.0/24',
            '192.88.99.0/24',
            '192.168.0.0/16',
            '198.18.0.0/15',
            '198.51.100.0/24',
            '203.0.113.0/24',
            '224.0.0.0/4',
            '240.0.0.0/4'
        ) : array(
            '::/96',
            '::ffff:0:0/96',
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
            if ($this->matchCidr($packed, $network, (int) $prefix)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 匹配二进制地址与 CIDR 网段
     * @param string $packed 二进制地址
     * @param string $network 网段地址
     * @param integer $prefix 前缀长度
     * @return boolean
     */
    private function matchCidr($packed, $network, $prefix)
    {
        $networkPacked = @inet_pton($network);
        if (false === $networkPacked || strlen($networkPacked) !== strlen($packed)) {
            return false;
        }

        $fullBytes = (int) ($prefix / 8);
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
     * 解析主机地址
     * @param string $host 主机名或 IP 地址
     * @return array
     */
    private function resolveHost($host)
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return array($host);
        }

        $addresses = array();
        $ipv4 = @gethostbynamel($host);
        if (is_array($ipv4)) {
            $addresses = array_merge($addresses, $ipv4);
        }

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (!empty($record['ip'])) {
                        $addresses[] = $record['ip'];
                    }
                    if (!empty($record['ipv6'])) {
                        $addresses[] = $record['ipv6'];
                    }
                }
            }
        }

        return array_values(array_unique($addresses));
    }

    /**
     * 校验远程安装地址
     * @param string $url 地址
     * @return array|boolean
     */
    private function validateRemoteUrl($url)
    {
        if (!is_string($url)) {
            return false;
        }

        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return false;
        }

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

        if (isset($parts['port']) && ((int) $parts['port'] < 1 || (int) $parts['port'] > 65535)) {
            return false;
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === '') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!$this->isPublicIp($host)) {
                return false;
            }

            return array('host' => $host, 'ips' => array($host), 'parts' => $parts);
        }

        if (preg_match('/^[0-9.]+$/', $host) || preg_match('/^0x[0-9a-f]+$/i', $host)) {
            return false;
        }

        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $host)) {
            return false;
        }

        $addresses = $this->resolveHost($host);
        if (empty($addresses)) {
            return false;
        }

        foreach ($addresses as $ip) {
            if (!$this->isPublicIp($ip)) {
                return false;
            }
        }

        return array('host' => $host, 'ips' => $addresses, 'parts' => $parts);
    }

    /**
     * 打开远程连接
     * @param array $info 校验后的地址信息
     * @return array|boolean
     */
    private function openRemoteStream($info)
    {
        $parts = $info['parts'];
        $scheme = strtolower($parts['scheme']);
        $host = $info['host'];
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        $path = isset($parts['path']) && '' !== $parts['path'] ? $parts['path'] : '/';
        if (isset($parts['query'])) {
            $path .= '?' . $parts['query'];
        }
        if ('' === $path || '/' !== $path[0]) {
            $path = '/' . ltrim($path, '/');
        }

        $hostHeader = false !== strpos($host, ':') ? '[' . $host . ']' : $host;
        if (null !== $port) {
            $hostHeader .= ':' . $port;
        }

        $context = stream_context_create(array(
            'http' => array(
                'method' => 'GET',
                'header' => "Host: " . $hostHeader . "\r\n" .
                            "User-Agent: Typecho-UploadPlugin\r\n" .
                            "Accept: */*\r\n",
                'follow_location' => 0,
                'max_redirects' => 0,
                'ignore_errors' => true,
                'timeout' => 30
            ),
            'ssl' => array(
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'peer_name' => $host,
                'SNI_enabled' => true
            )
        ));

        foreach ($info['ips'] as $ip) {
            $urlHost = false !== strpos($ip, ':') ? '[' . $ip . ']' : $ip;
            $requestUrl = $scheme . '://' . $urlHost . (null !== $port ? ':' . $port : '') . $path;
            $stream = @fopen($requestUrl, 'rb', false, $context);
            if (false === $stream) {
                continue;
            }

            $meta = stream_get_meta_data($stream);
            $headers = isset($meta['wrapper_data']) && is_array($meta['wrapper_data']) ? $meta['wrapper_data'] : array();
            $status = 0;
            $location = '';

            foreach ($headers as $header) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $header, $matches)) {
                    $status = (int) $matches[1];
                    $location = '';
                } elseif (0 === stripos($header, 'Location:')) {
                    $location = trim(substr($header, 9));
                }
            }

            return array('stream' => $stream, 'status' => $status, 'location' => $location);
        }

        return false;
    }

    /**
     * 解析重定向目标地址
     * @param string $base 当前地址
     * @param string $location 重定向地址
     * @return string|boolean
     */
    private function resolveRedirectUrl($base, $location)
    {
        $location = trim($location);
        if ($location === '' || preg_match('/[\x00-\x1F\x7F]/', $location)) {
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
        $authority = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $path = isset($parts['path']) && '' !== $parts['path'] ? $parts['path'] : '/';

        if (0 === strpos($location, '//')) {
            return $scheme . ':' . $location;
        }

        if ('/' === $location[0]) {
            return $scheme . '://' . $authority . $location;
        }

        if ('?' === $location[0]) {
            return $scheme . '://' . $authority . $path . $location;
        }

        $slash = strrpos($path, '/');
        $dir = false === $slash ? '/' : substr($path, 0, $slash + 1);
        return $scheme . '://' . $authority . $dir . $location;
    }

    /**
     * 将远程流写入临时文件
     * @param resource $stream 输入流
     * @param string $file 目标文件
     * @return boolean
     */
    private function writeStreamToFile($stream, $file)
    {
        $out = @fopen($file, 'wb');
        if (false === $out) {
            fclose($stream);
            return false;
        }

        $total = 0;
        $ok = true;

        while (!feof($stream)) {
            $chunk = fread($stream, 8192);
            if (false === $chunk) {
                $ok = false;
                break;
            }

            if ('' === $chunk) {
                $meta = stream_get_meta_data($stream);
                if (!empty($meta['timed_out'])) {
                    $ok = false;
                }
                break;
            }

            $total += strlen($chunk);
            if ($total > self::MAX_REMOTE_SIZE) {
                $ok = false;
                break;
            }

            $written = fwrite($out, $chunk);
            if (false === $written || $written !== strlen($chunk)) {
                $ok = false;
                break;
            }
        }

        fclose($stream);
        if (!fclose($out)) {
            $ok = false;
        }

        return $ok;
    }

    /**
     * 下载远程压缩包到临时文件
     * @param string $url 远程地址
     * @return string|boolean
     */
    private function downloadRemoteFile($url)
    {
        $url = trim((string) $url);
        $redirects = 0;

        while (true) {
            $info = $this->validateRemoteUrl($url);
            if (false === $info) {
                return false;
            }

            $response = $this->openRemoteStream($info);
            if (false === $response) {
                return false;
            }

            $status = $response['status'];
            $location = $response['location'];

            if ($status >= 300 && $status < 400 && '' !== $location) {
                fclose($response['stream']);
                if ($redirects >= 3) {
                    return false;
                }

                $nextUrl = $this->resolveRedirectUrl($url, $location);
                if (false === $nextUrl) {
                    return false;
                }

                $url = $nextUrl;
                $redirects++;
                continue;
            }

            if ($status < 200 || $status >= 300) {
                fclose($response['stream']);
                return false;
            }

            $tempFile = tempnam(sys_get_temp_dir(), 'uploadplugin');
            if (false === $tempFile) {
                fclose($response['stream']);
                return false;
            }

            if (!$this->writeStreamToFile($response['stream'], $tempFile)) {
                @unlink($tempFile);
                return false;
            }

            return $tempFile;
        }
    }

    /**
     * 清理临时文件
     * @return void
     */
    private function cleanupFile()
    {
        if (!empty($this->_file) && (is_file($this->_file) || is_link($this->_file))) {
            @unlink($this->_file);
        }
        $this->_file = null;
    }

    /**
     * 上传处理功能
     */
    public function upload($filead)
    {
        $this->_file = null;
        $up = true;
        $originalName = '';

        if ('1' === $filead) {
            if (!isset($_FILES['file'])
                || !is_array($_FILES['file'])
                || !isset($_FILES['file']['name'], $_FILES['file']['tmp_name'], $_FILES['file']['error'])
                || !is_string($_FILES['file']['name'])
                || !is_string($_FILES['file']['tmp_name'])
                || 0 !== $_FILES['file']['error']
                || !is_uploaded_file($_FILES['file']['tmp_name'])) {
                echo '<script>alert("上传失败！")</script>';
                exit(0);
            }

            $this->_file = $_FILES['file']['tmp_name'];
            $originalName = $_FILES['file']['name'];
        } elseif (is_string($filead) && '' !== $filead) {
            $up = false;
            $remoteUrl = trim($filead);
            $this->_file = $this->downloadRemoteFile($remoteUrl);
            if (false === $this->_file) {
                $this->_file = null;
                $this->showMsg('获取远程文件失败。', FALSE, TRUE);
            }

            $urlPath = parse_url($remoteUrl, PHP_URL_PATH);
            $originalName = is_string($urlPath) && '' !== $urlPath ? basename(rawurldecode($urlPath)) : '';

            if (!$this->isZip($this->_file)) {
                $this->showMsg('取得的文件类型非 zip 压缩包', FALSE, TRUE);
            }
        } else {
            $this->widget('Widget_Archive@404', 'type=404')->render();
            exit;
        }

        $path = '';
        $upType = '插件';
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive;
        } else {
            $this->showMsg("服务器缺少 php ZipArchive 类", $up);
            $this->cleanupFile();
            return;
        }

        if ($zip->open($this->_file) === TRUE) {
            //单文件插件
            if ($zip->numFiles === 1) {
                $contents = $zip->getFromIndex(0);
                if ($this->isPlugin($contents)) $path = '.' . __TYPECHO_PLUGIN_DIR__ . '/';
            } else {
                //多文件插件，搜索Plugin.php文件路径，获取插件信息
                $index = $zip->locateName('Plugin.php', ZIPARCHIVE::FL_NOCASE | ZIPARCHIVE::FL_NODIR);
                if ($index || 0 === $index) {
                    $dirs = count(explode('/', $zip->getNameIndex($index)));
                    if ($dirs > 2) {
                        $this->showMsg('压缩路径太深，无法正常安装', $up, TRUE);
                    }
                    $contents = $zip->getFromIndex($index);
                    $name = $this->isPlugin($contents);
                    if ($name) {
                        if (2 == $dirs) {
                            $path = '.' . __TYPECHO_PLUGIN_DIR__ . '/';
                        } else {
                            $path = '.' . __TYPECHO_PLUGIN_DIR__ . '/' . $name . '/';
                        }
                    }
                } else {
                    //非插件文件时，按模板搜索判断
                    $index = $zip->locateName('index.php', ZIPARCHIVE::FL_NOCASE | ZIPARCHIVE::FL_NODIR);
                    if ($index || 0 === $index) {
                        $upType = '外观';
                        $dirs = count(explode('/', $zip->getNameIndex($index)));
                        if ($dirs > 2) {
                            $this->showMsg('压缩路径太深，无法正常安装', $up, TRUE);
                        }
                        $contents = $zip->getFromIndex($index);
                        if ($this->isTheme($contents)) {
                            if (2 == $dirs) {
                                $path = '.' . __TYPECHO_THEME_DIR__ . '/';
                            } else {
                                $name = basename($originalName, '.zip');
                                if ('' === $name || '.' === $name || '..' === $name) {
                                    $name = 'theme_' . uniqid();
                                }
                                $path = '.' . __TYPECHO_THEME_DIR__ . '/' . $name . '/';
                            }
                        }
                    }
                }
            }
            if ($path !== '') {
                if ($zip->extractTo($path)) {
                    $zip->close();
                    $this->showMsg("安装成功，请到 控制台-->" . $upType . " 中激活使用。", $up, TRUE);
                } else {
                    $this->showMsg("解压失败,请确认" . $upType . "目录是否有写权限。", $up);
                }
            } else {
                $this->showMsg('上传的文件非 Typecho 插件或模板', $up);
            }
        } else {
            $this->showMsg('无法打开压缩包，请检查压缩包是否损坏。', $up);
        }
        $this->cleanupFile();
    }

    public function showMsg($str, $up = True, $exit = FALSE)
    {
        if ($up && !$exit) {
            //echo("<script>parent.fileUploadError('" . $this->request->_id . "','" . $str . "');</script>"); 
            $this->widget('Widget_Notice')->set(_t($str), NULL, 'error');
        }
        if ($up && $exit) {
            $this->cleanupFile();
            //exit("<script>parent.fileUploadComplete('" . $this->request->_id . "','typecho','" . $str . "');</script>"); 
            $this->widget('Widget_Notice')->set(_t($str), NULL, 'success');
        }
        if (!$up && $exit) {
            $this->cleanupFile();
            exit($str);
        }
        if (!$up && !$exit) echo($str);
    }

    /**
     * 判断上传文件是否为插件
     * @param type $contents
     * @return boolean
     */
    public function isPlugin($contents)
    {
        $info = $this->parseInfo($contents);
        if ($info['description'] !== "" && $info['name'] !== "" && !empty($info['version']) && !empty($info['author'])) {
            return $info['name'];
        } else {
            return FALSE;
        }
    }

    /**
     * 判断上传文件是否为模板
     * @param type $contents
     * @return boolean
     */
    public function isTheme($contents)
    {
        $info = $this->parseInfo($contents);
        if ($info['title'] !== "" && !empty($info['version']) && !empty($info['author'])) {
            return TRUE;
        } else {
            return FALSE;
        }
    }
    
    /**
     * 
     * @param type $file
     * @return boolean
     */
    public function isZip($file)
    {
        $file = @fopen($file, "rb");
        if (false === $file) {
            return FALSE;
        }

        $bin = fread($file, 15);
        fclose($file);
        if (false === $bin) {
            return FALSE;
        }

        $blen = strlen(pack("H*", "504B0304")); //得到文件头标记字节数
        $tbin = substr($bin, 0, intval($blen)); ///需要比较文件头长度

        $upack = unpack("H*", $tbin);
        if (strtolower("504B0304") == strtolower(array_shift($upack))) {
            return TRUE;
        } else {
            return FALSE;
        }
    }

    //解析Plugin.php文件
    public function parseInfo($pluginFile)
    {
        $tokens = token_get_all($pluginFile);
        $isDoc = false;
        $isClass = false;

        /** 初始信息 */
        $info = array(
            'name'              => '',
            'description'       => '',
            'title'             => '',
            'author'            => '',
            'homepage'          => '',
            'version'           => '',
            'dependence'        => '',
        );

        $map = array(
            'package'   =>  'title',
            'author'    =>  'author',
            'link'      =>  'homepage',
            'dependence'=>  'dependence',
            'version'   =>  'version'
        );

        foreach ($tokens as $token) {
            /** 获取doc comment */
            if (!$isDoc && is_array($token) && T_DOC_COMMENT == $token[0]) {

                /** 分行读取 */
                $described = false;
                $lines = preg_split("(\r|\n)", $token[1]);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (!empty($line) && '*' == $line[0]) {
                        $line = trim(substr($line, 1));
                        if (!$described && !empty($line) && '@' == $line[0]) {
                            $described = true;
                        }

                        if (!$described && !empty($line)) {
                            $info['description'] .= $line . "\n";
                        } else if ($described && !empty($line) && '@' == $line[0]) {
                            $info['description'] = trim($info['description']);
                            $line = trim(substr($line, 1));
                            $args = explode(' ', $line);
                            $key = array_shift($args);

                            if (isset($map[$key])) {
                                $info[$map[$key]] = trim(implode(' ', $args));
                            }
                        }
                    }
                }

                $isDoc = true;
            }

            if (!$isClass && is_array($token) && T_CLASS == $token[0]) {
                $isClass = true;
            }
            if ($isClass && is_array($token) && T_STRING == $token[0]) {
                $name = explode('_', $token[1]);
                $info['name'] = $name[0];
                break;
            }
        }
        return $info;
    }

    public function action()
    {
        $this->widget('Widget_User')->pass('administrator');

        if (!$this->request->isPost()) {
            throw new Typecho_Widget_Exception(_t('请求方式错误'), 405);
        }

        Helper::security()->protect();

        $this->on($this->request->is('del'))->del($this->request->del);
        $this->on($this->request->is('delTheme'))->delTheme($this->request->delTheme);
        $this->on($this->request->is('upload'))->upload($this->request->upload);
        $this->response->goBack();
    }

}
?>
