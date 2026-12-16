<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

class TeStore_Action extends Typecho_Widget
{
    private $options;
    private $settings;
    private $security;
    private $user;
    private $useCurl;
    private $pluginRoot;
    private $upgradeSettings;

    /**
     * 构造函数与初始化
     *
     * @access public
     * @param Typecho_Request $request
     * @param Typecho_Response $response
     * @param mixed $params
     */
    public function __construct($request, $response, $params = NULL)
    {
        parent::__construct($request, $response, $params);

        $this->options = $this->widget('Widget_Options');
        $this->settings = $this->options->plugin('TeStore');
        $this->security = $this->widget('Widget_Security');
        $this->user = $this->widget('Widget_User');
        $this->useCurl = $this->settings->curl;
        $this->pluginRoot = __TYPECHO_ROOT_DIR__ . __TYPECHO_PLUGIN_DIR__;
    }

    /**
     * 获取已启用插件名称
     *
     * @access public
     * @return array
     */
    public function getActivePlugins()
    {
        $activatedPlugins = Typecho_Plugin::export();
        return array_keys($activatedPlugins['activated']);
    }

    /**
     * 获取已安装插件信息
     *
     * @access private
     * @param string $name 插件名称
     * @return array
     */
    private function getLocalInfos($name)
    {
        $infos = array();
        if (!$this->isValidPluginName($name)) {
            return $infos;
        }
        try {
            $pluginDir = $this->getPluginPath($name);
        } catch (Typecho_Widget_Exception $e) {
            return $infos;
        }
        $pluginFile = is_dir($pluginDir) ? $pluginDir . '/Plugin.php' : $pluginDir . '.php';
        if (is_file($pluginFile)) {
            $parse = Typecho_Plugin::parseInfo($pluginFile);
            $infos = array(strip_tags($parse['author']), strip_tags($parse['version'])); //兼容 html 混写
        }
        return $infos;
    }

    private function isValidPluginName($name)
    {
        return is_string($name) && preg_match('/\A[A-Za-z_][A-Za-z0-9_-]*\z/', $name);
    }

    private function requireContainedPath($path, $root)
    {
        $root = realpath($root);
        $ancestor = $path;
        while (!file_exists($ancestor) && !is_link($ancestor)) {
            $parent = dirname($ancestor);
            if ($parent === $ancestor) {
                break;
            }
            $ancestor = $parent;
        }
        $resolved = realpath($ancestor);
        if ($root === false || $resolved === false) {
            throw new Typecho_Widget_Exception(_t('请检查插件目录路径'), 400);
        }
        $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $resolved = rtrim(str_replace('\\', '/', $resolved), '/') . '/';
        if (DIRECTORY_SEPARATOR === '\\') {
            $root = strtolower($root);
            $resolved = strtolower($resolved);
        }
        if (strpos($resolved, $root) !== 0 || preg_match('#(^|/)\.\.(/|$)#', str_replace('\\', '/', $path))) {
            throw new Typecho_Widget_Exception(_t('操作路径须位于插件目录内'), 400);
        }
        return $path;
    }

    private function getPluginPath($name)
    {
        if (!$this->isValidPluginName($name)) {
            throw new Typecho_Widget_Exception(_t('插件名称须由字母、数字、下划线或连字符组成，并以字母或下划线开头'), 400);
        }
        $path = $this->pluginRoot . '/' . $name;
        $this->requireContainedPath($path . '.php', $this->pluginRoot);
        return $this->requireContainedPath($path, $this->pluginRoot);
    }

    /**
     * 读取并整理插件信息
     *
     * @access public
     * @return array
     */
    public function getPluginData()
    {
        $pluginInfo = array();
        $cacheDir = $this->pluginRoot . '/TeStore/data/';
        $cacheFile = $cacheDir . 'list.json';
        $cacheTime = $this->settings->cache_time;

        //读取缓存文件
        if ($cacheTime && is_file($cacheFile) && (time() - filemtime($cacheFile)) <= $cacheTime * 3600) {
            $data = file_get_contents($cacheFile);
            $pluginInfo = Json::decode($data, true);
            //读取表格地址
        } else {
            $html = '';
            $pages = array_filter(preg_split('/(\r|\n|\r\n)/', strip_tags($this->settings->source)));
            foreach ($pages as $page) {
                $page = trim($page);
                if ($page) {
                    $sourceHtml = $this->fetchSource($page);
                    if ($sourceHtml !== false) {
                        $html .= $sourceHtml;
                    }
                }
            }


            //解析表格内容
            if ($html) {
                $dom = new DOMDocument('1.0', 'utf-8');
                $html = function_exists('mb_encode_numericentity') ? mb_encode_numericentity($html, array(0x80, 0x10FFFF, 0, 0x1FFFFF), 'UTF-8') : $html;
                @$dom->loadHTML($html);
                $trs = $dom->getElementsByTagName('tr');
                $tdVal = '';
                $texts = array();
                $tds = array();
                $a = (object)array();
                $href = '';
                $urls = array();
                foreach ($trs as $trKey => $trVal) {
                    if ($trVal->parentNode->tagName == 'tbody') {
                        //获取 td 纯文本
                        foreach ($trVal->childNodes as $tdKey => $td) {
                            $tdVal = $td->nodeValue;
                            if ($tdVal) {
                                $texts[$trKey][] = htmlspecialchars(trim($tdVal));
                            }
                        }
                        $tds = $trs->item($trKey)->getElementsByTagName('td');
                        $rowUrls = array(); // 每行单独收集 URL
                        //获取 td 元数据
                        foreach ($tds as $tdKey => $tdVal) {
                            if ($tdKey !== 1 && $tdKey !== 2) {
                                $a = $tds->item($tdKey)->getElementsByTagName('a');
                                $href = $a->item(0) ? $a->item(0)->getAttribute('href') : '';
                                if ($tdKey == 3) {
                                    $href = $this->getCellHtml($dom, $tds->item($tdKey));
                                }
                                $rowUrls[] = trim($href);
                            }
                        }
                        // 确保每行都有 3 个 URL 元素，不足的补空字符串
                        while (count($rowUrls) < 3) {
                            $rowUrls[] = '';
                        }
                        // 只取前 3 个元素，防止多余
                        $rowUrls = array_slice($rowUrls, 0, 3);
                        $urls = array_merge($urls, $rowUrls);
                    }
                }
                $texts = array_values($texts);
                $urls = array_chunk($urls, 3);

                //合并关联键名
                $keys = array('pluginName', 'desc', 'version', 'mark', 'pluginUrl', 'authorHtml', 'zipFile');
                $names = array();
                $vals = array();
                $datas = array();
                $i = 0;
                foreach ($texts as $key => $val) {
                    $names[] = isset($val[0]) ? $val[0] : $val[1]; //fix for PHP 7.0+
                    $vals = array_values(array_filter($val));
                    // 表格有 5 列：[0:名称，1:简介，2:版本，3:作者，4:zip 标记]
                    // 需要保留：[0:名称，1:简介，2:版本，4:zip 标记]，删除 3:作者
                    // array_filter 后重新索引，所以作者在索引 3 的位置
                    if (isset($vals[3])) {
                        unset($vals[3]); //去除作者栏 text
                        $vals = array_values($vals); //重新索引，确保连续
                    }
                    $datas[] = array_combine($keys, array_merge($vals, $urls[$key]));
                }
                //按插件名排序
                array_multisort($names, SORT_ASC, $datas);

                $pluginInfo = $datas;
            }

            //生成缓存文件
            if ($pluginInfo && $cacheTime) {
                if (!is_dir($cacheDir)) {
                    $this->makedir($cacheDir);
                }
                file_put_contents($cacheFile, Json::encode($pluginInfo));
            }
        }

        return $pluginInfo;
    }

    /**
     * 读取并整理主题信息
     *
     * @access public
     * @return array
     */
    public function getThemeData()
    {
        $themeInfo = array();
        $cacheDir = $this->pluginRoot . '/TeStore/data/';
        $cacheFile = $cacheDir . 'themes.json';
        $cacheTime = $this->settings->cache_time;
        $sourceUrl = 'https://raw.githubusercontent.com/typecho-fans/themes/master/README.md';

        //读取缓存文件
        if ($cacheTime && is_file($cacheFile) && (time() - filemtime($cacheFile)) <= $cacheTime * 3600) {
            $data = file_get_contents($cacheFile);
            $themeInfo = Json::decode($data, true);
        } else {
            $html = $this->fetchSource($sourceUrl);

            //解析表格内容
            if ($html) {
                $dom = new DOMDocument('1.0', 'utf-8');
                $html = function_exists('mb_encode_numericentity') ? mb_encode_numericentity($html, array(0x80, 0x10FFFF, 0, 0x1FFFFF), 'UTF-8') : $html;
                @$dom->loadHTML($html);
                $trs = $dom->getElementsByTagName('tr');
                $themes = array();
                foreach ($trs as $trVal) {
                    if ($trVal->parentNode->tagName != 'tbody') {
                        continue;
                    }
                    $tds = $trVal->getElementsByTagName('td');
                    if ($tds->length < 5) {
                        continue;
                    }
                    //获取名称链接与 zip 标记
                    $nameLinks = $tds->item(0)->getElementsByTagName('a');
                    $nameHref = $nameLinks->item(0) ? trim($nameLinks->item(0)->getAttribute('href')) : '';
                    $zipLinks = $tds->item(4)->getElementsByTagName('a');
                    $zipFile = $zipLinks->item(0) ? trim($zipLinks->item(0)->getAttribute('href')) : '';
                    //空链接条目按空地址处理, 避免解析器把空href回填成目录页地址
                    if ($zipFile && (false !== stripos($zipFile, 'typecho-fans/themes/master/README')
                        || rtrim($zipFile, '/') == rtrim($sourceUrl, '/'))) {
                        $zipFile = '';
                    }
                    $theme = array(
                        'themeName' => htmlspecialchars(trim($tds->item(0)->nodeValue)),
                        'desc'      => htmlspecialchars(trim($tds->item(1)->nodeValue)),
                        'version'   => htmlspecialchars(trim($tds->item(2)->nodeValue)),
                        'authorHtml'=> $this->getCellHtml($dom, $tds->item(3)),
                        'mark'      => htmlspecialchars(trim($tds->item(4)->nodeValue)),
                        'themeDir'  => '',
                        'repoPath'  => '',
                        'themeUrl'  => '',
                        'zipFile'   => htmlspecialchars($zipFile)
                    );
                    //名称链接解析: 完整GitHub地址指向独立仓库, 其余按主题集内目录处理
                    if (preg_match('~^https?://github\.com/([^/]+)/([^/]+?)(?:\.git)?/?($|\?|#)~i', $nameHref, $matches)) {
                        $theme['repoPath'] = $matches[1] . '/' . $matches[2];
                        $theme['themeDir'] = rawurldecode($matches[2]);
                        $theme['themeUrl'] = htmlspecialchars($nameHref);
                    } elseif ($nameHref && strpos($nameHref, '//') !== 0) {
                        $theme['themeDir'] = basename(trim(rawurldecode($nameHref), '/'));
                        $theme['themeUrl'] = htmlspecialchars('https://github.com/typecho-fans/themes/tree/master/' . $theme['themeDir']);
                    }
                    if ($theme['themeDir'] && $theme['themeDir'] !== '.' && $theme['themeDir'] !== '..') {
                        $themes[] = $theme;
                    }
                }
                $themeInfo = $themes;
            }

            //生成缓存文件
            if ($themeInfo && $cacheTime) {
                if (!is_dir($cacheDir)) {
                    $this->makedir($cacheDir);
                }
                file_put_contents($cacheFile, Json::encode($themeInfo));
            }
        }

        return $themeInfo;
    }

    /**
     * 获取本地已装主题目录名
     *
     * @access public
     * @return array
     */
    public function getLocalThemes()
    {
        $themes = array();
        $dirs = glob($this->getThemeRoot() . '/*', GLOB_ONLYDIR);
        if ($dirs) {
            foreach ($dirs as $dir) {
                $themes[] = basename($dir);
            }
        }
        return $themes;
    }

    /**
     * 读取热门资源统计榜单
     *
     * @access public
     * @return array
     */
    public function getHotData()
    {
        $hotInfo = array();
        $cacheDir = $this->pluginRoot . '/TeStore/data/';
        $cacheFile = $cacheDir . 'hot.json';
        $cacheTime = $this->settings->cache_time;

        //读取缓存文件
        if ($cacheTime && is_file($cacheFile) && (time() - filemtime($cacheFile)) <= $cacheTime * 3600) {
            $data = file_get_contents($cacheFile);
            $hotInfo = Json::decode($data, true);
        } else {
            //缓存失效时才解析数据地址, 有效期内保持零联网
            $sourceUrl = $this->getSourceDataUrl('hot');
            foreach ($this->getDownloadCandidates($sourceUrl) as $candidate) {
                $content = $this->httpGet($candidate);
                if ($content === false) {
                    continue;
                }
                $decoded = Json::decode($content, true);
                if (is_array($decoded) && $decoded) {
                    $hotInfo = $decoded;
                    break;
                }
            }

            //生成缓存文件
            if ($hotInfo && $cacheTime) {
                if (!is_dir($cacheDir)) {
                    $this->makedir($cacheDir);
                }
                file_put_contents($cacheFile, Json::encode($hotInfo));
            }
        }

        return is_array($hotInfo) ? $hotInfo : array();
    }

    /**
     * 读取插件适配版本数据, 以 名称_作者 对应到要求的最低 Typecho 版本
     *
     * @access public
     * @return array
     */
    public function getVerData()
    {
        $verInfo = array();
        $cacheDir = $this->pluginRoot . '/TeStore/data/';
        $cacheFile = $cacheDir . 'ver.json';
        $cacheTime = $this->settings->cache_time;

        //读取缓存文件
        if ($cacheTime && is_file($cacheFile) && (time() - filemtime($cacheFile)) <= $cacheTime * 3600) {
            $data = file_get_contents($cacheFile);
            $verInfo = Json::decode($data, true);
        } else {
            //缓存失效时才解析数据地址, 有效期内保持零联网
            $sourceUrl = $this->getSourceDataUrl('ver');
            foreach ($this->getDownloadCandidates($sourceUrl) as $candidate) {
                $content = $this->httpGet($candidate);
                if ($content === false) {
                    continue;
                }
                $decoded = Json::decode($content, true);
                if (is_array($decoded) && $decoded) {
                    $verInfo = $decoded;
                    break;
                }
            }

            //生成缓存文件
            if ($verInfo && $cacheTime) {
                if (!is_dir($cacheDir)) {
                    $this->makedir($cacheDir);
                }
                file_put_contents($cacheFile, Json::encode($verInfo));
            }
        }

        return is_array($verInfo) ? $verInfo : array();
    }

    /**
     * 从插件信息来源页面的标记解析数据文件地址, 页面内以相对路径标记
     * 形如 <!-- TeStore:ver VER.json -->, 取第一个带标记的来源页面
     * github 页面转为 raw 原文读取, 原文保留标记原样
     *
     * @access private
     * @param string $name 标记名称, 对应数据仓库内的同名大写 json 文件
     * @return string
     */
    private function getSourceDataUrl($name)
    {
        $pages = array_filter(preg_split('/(\r|\n|\r\n)/', strip_tags($this->settings->source)));
        foreach ($pages as $page) {
            $page = trim($page);
            //github 渲染页内的标记为转义形态, 读取 raw 原文按原样匹配
            $rawPage = $this->getRawUrl($page);
            foreach ($this->getDownloadCandidates($rawPage) as $candidate) {
                $content = $this->httpGet($candidate);
                if ($content !== false && preg_match('/<!--\s*TeStore:' . preg_quote($name, '/') . '\s+(\S+)\s*-->/', $content, $matches)) {
                    return $this->resolveSourceUrl($page, $matches[1]);
                }
            }
        }

        return 'https://raw.githubusercontent.com/typecho-fans/plugins/master/' . strtoupper($name) . '.json';
    }

    /**
     * 将标记中的路径对应到来源页面所在目录, github 页面地址转为 raw 地址
     *
     * @access private
     * @param string $page 来源页面地址
     * @param string $path 标记中的路径
     * @return string
     */
    private function resolveSourceUrl($page, $path)
    {
        $url = preg_match('#^https?://#i', $path) ? $path : substr($page, 0, strrpos($page, '/') + 1) . $path;
        return $this->getRawUrl($url);
    }

    /**
     * github 页面地址转为 raw 原文地址, 直达文件以省去跳转
     *
     * @access private
     * @param string $url github 页面或 raw 跳转地址
     * @return string
     */
    private function getRawUrl($url)
    {
        return preg_replace('#^https?://github\.com/([^/]+/[^/]+/)(?:blob|raw)/#i', 'https://raw.githubusercontent.com/$1', $url);
    }

    /**
     * 输出插件列表页面
     *
     * @access private
     * @return void
     */
    public function market()
    {
        //禁止非管理员访问
        $this->user->pass('administrator');

        @set_time_limit(0); //列表加载需逐个读取远程信息源, 主机允许时解除执行限时
        include_once 'views/market.php';
    }

    /**
     * 准备 TeStore 自身升级，由临时助手接管后续请求。
     */
    public function prepareUpgrade()
    {
        $this->security->protect();
        $this->user->pass('administrator');
        if ($this->request->checkUpdater) {
            $this->response->throwJson(array('ok' => in_array('TeStoreUpdater', $this->getActivePlugins())));
            return;
        }
        try {
            $upgrade = null;
            foreach ($this->getPluginData() as $item) {
                if ($item['pluginName'] === 'TeStore') {
                    $upgrade = $item;
                    break;
                }
            }
            $local = $this->getLocalInfos('TeStore');
            if (!$upgrade || !version_compare($upgrade['version'], $local[1], '>')) {
                throw new Exception(_t('当前信息源中尚无新版 TeStore，请刷新列表后重试'));
            }
            $directory = $this->pluginRoot . '/TeStoreUpdater';
            if (file_exists($directory)) {
                throw new Exception(_t('TeStoreUpdater 目录已存在，请先处理上次升级材料'));
            }
            if (!mkdir($directory)) {
                throw new Exception(_t('创建升级助手目录失败'));
            }
            if (!copy(__DIR__ . '/updater.txt', $directory . '/Plugin.php')) {
                throw new Exception(_t('生成升级助手失败'));
            }

            $urls = array();
            $mirror = $this->getMirrorConfig();
            if ($mirror['type']) {
                $authors = preg_split('/(,|&)/', htmlspecialchars_decode(strip_tags($upgrade['authorHtml'])));
                $cdn = $this->ZIP_CDN('TeStore', implode('_', array_map('trim', $authors)));
                if ($cdn) {
                    $urls[] = $cdn;
                }
            }
            $urls[] = $upgrade['zipFile'];
            $invalidZip = false;
            $zip = $this->downloadZip($urls, $directory . '/package.zip', $invalidZip);
            if (!$zip) {
                throw new Exception($invalidZip ? _t('升级压缩包校验错误') : _t('升级压缩包下载失败'));
            }
            // 将解压范围限制在助手目录中。
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = str_replace('\\', '/', $zip->getNameIndex($index));
                if (preg_match('#(^/|^[A-Za-z]:|(^|/)\.\.(/|$))#', $name)) {
                    $zip->close();
                    throw new Exception(_t('升级压缩包包含越界路径'));
                }
            }
            $extracted = $directory . '/extracted';
            if (!mkdir($extracted) || !$zip->extractTo($extracted)) {
                $zip->close();
                throw new Exception(_t('解压升级包失败'));
            }
            $zip->close();
            $source = '';
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extracted, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getFilename() === 'Plugin.php') {
                    $info = Typecho_Plugin::parseInfo($file->getPathname());
                    if ($info['title'] === 'TeStore' && version_compare($info['version'], $local[1], '>')) {
                        $source = dirname($file->getPathname());
                        break;
                    }
                }
            }
            if (!$source || !is_file($source . '/Action.php') || !is_file($source . '/market.php')) {
                throw new Exception(_t('升级包中缺少新版 TeStore 文件'));
            }
            $db = Typecho_Db::get();
            $record = $db->fetchRow($db->select('value')->from('table.options')
                ->where('name = ?', 'plugin:TeStore')->where('user = ?', 0));
            if (!$record) {
                throw new Exception(_t('读取 TeStore 设置失败'));
            }
            require_once $directory . '/Plugin.php';
            TeStoreUpdater_Plugin::decodeSettings($record['value']);
            $prepared = array(
                'value' => $record['value'],
                'directory' => ltrim(str_replace('\\', '/', substr($source, strlen($extracted))), '/')
            );
            $settingsFile = "<?php\nif (!defined('__TYPECHO_ROOT_DIR__')) exit;\nreturn " . var_export($prepared, true) . ";\n";
            if (file_put_contents($directory . '/settings.php', $settingsFile) === false) {
                throw new Exception(_t('保存 TeStore 设置备份失败'));
            }
            $result = array(
                'ok' => 1,
                'msg' => _t('升级材料已准备完成，正在启用升级助手'),
                'activateUrl' => $this->security->getTokenUrl(Typecho_Common::url('action/plugins-edit?activate=TeStoreUpdater', $this->options->index), $this->request->getReferer()),
                'checkUrl' => $this->security->getTokenUrl(Typecho_Common::url(__TYPECHO_ADMIN_DIR__ . 'te-store/install?plugin=TeStore&checkUpdater=1', $this->options->index), $this->request->getReferer()),
                'pluginsUrl' => Typecho_Common::url('plugins.php', $this->options->adminUrl),
                'redirect' => Typecho_Common::url('action/testore-updater?step=deactivate', $this->options->index)
            );
        } catch (Exception $e) {
            $result = array('ok' => 0, 'msg' => $e->getMessage());
        }
        $this->response->throwJson($result);
    }

    /**
     * 执行安装插件步骤
     *
     * @access public
     * @return void
     */
    public function install()
    {
        $this->security->protect();
        //禁止非管理员访问
        $this->user->pass('administrator');

        $plugin = $this->request->plugin;
        if (!$this->isValidPluginName($plugin)) {
            $result = array('status' => false, 'error' => _t('插件名称格式无效'));
            if ($this->request->isAjax()) {
                $this->response->throwJson(array('ok' => 0, 'msg' => $result['error']));
            }
            $this->widget('Widget_Notice')->set($result['error'], 'error');
            $this->response->goBack();
            return;
        }
        $pluginDir = $this->getPluginPath($plugin);
        if ($plugin === 'TeStore') {
            $this->prepareUpgrade();
            return;
        }
        if ($this->request->restore) {
            $this->finishUpgrade($plugin);
            return;
        }
        $author = $this->request->author;
        $zip = $this->request->zip;
        $upgrading = false;
        $result = array(
            'status' => false,
            'error' => _t('没有找到插件文件')
        );

        if ($zip) {
            //检测是否已启用, 已启用的插件按升级流程处理
            $activated = $this->getActivePlugins();
            $upgrading = !empty($activated) && in_array($plugin, $activated);
            $tempDir = $this->requireContainedPath($this->pluginRoot . '/TeStore/.tmp', $this->pluginRoot);
            $tempFile = $this->requireContainedPath($tempDir . '/' . $plugin . '.zip', $tempDir);
            if (is_dir($tempDir)) {
                @$this->delTree($tempDir, true); //清理临时目录
            } else {
                $this->makedir($tempDir); //创建临时目录
            }
            $zipUrls = array();
            $mirror = $this->getMirrorConfig();
            if ($mirror['type']) {
                $cdn = $this->ZIP_CDN($plugin, $author);
                if ($cdn) {
                    $zipUrls[] = $cdn;
                }
            }
            $zipUrls[] = $zip;

            //下载至临时目录并校验压缩包
            $invalidZip = false;
            $phpZip = $this->downloadZip($zipUrls, $tempFile, $invalidZip);
            if (!$phpZip) {
                $result['error'] = $invalidZip ? _t('压缩包校验错误') : _t('下载压缩包出错');
            } else {
                //解压至临时目录
                for ($index = 0; $index < $phpZip->numFiles; $index++) {
                    $entry = str_replace('\\', '/', $phpZip->getNameIndex($index));
                    $isSymlink = false;
                    if (method_exists($phpZip, 'getExternalAttributesIndex')) {
                        $opsys = 0;
                        $attributes = 0;
                        if ($phpZip->getExternalAttributesIndex($index, $opsys, $attributes)
                            && defined('ZipArchive::OPSYS_UNIX')
                            && $opsys === ZipArchive::OPSYS_UNIX
                            && (($attributes >> 16) & 0170000) === 0120000) {
                            $isSymlink = true;
                        }
                    }
                    if ($isSymlink || preg_match('#(^/|^[A-Za-z]:|(^|/)\.\.(/|$))#', $entry)) {
                        $phpZip->close();
                        @unlink($tempFile);
                        throw new Typecho_Widget_Exception(_t('压缩包包含越界路径'), 400);
                    }
                }
                if (!$phpZip->extractTo($tempDir)) {
                    $error = error_get_last();
                    $result['error'] = $error['message'];
                    $phpZip->close();
                    @unlink($tempFile);
                } else {
                    $phpZip->close();
                    @unlink($tempFile); //删除已解压包

                    //遍历各文件层级
                    $tmpRoutes = array();
                    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tempDir)) as $fileName) {
                        if (!is_dir($fileName)) {
                            $tmpRoutes[] = $fileName;
                        }
                    }

                    //定位 Plugin.php
                    $trueDir = '';
                    $parentDir = '';
                    foreach ($tmpRoutes as $tmpRoute) {
                        if (!strcasecmp(basename($tmpRoute), 'Plugin.php')) {
                            $trueDir = dirname($tmpRoute);
                            $parentDir = dirname($trueDir);
                        }
                    }

                    //处理目录型插件
                    if ($trueDir) {
                        $pluginDir = $this->getPluginPath($plugin);
                        //升级已启用插件: 存下原有设置并停用, 新版文件就位后在后续请求中启用
                        if ($upgrading) {
                            $this->deactivateForUpgrade($plugin);
                        }
                        if (is_dir($pluginDir)) {
                            @$this->delTree($pluginDir, true); //清理旧版残留
                        }
                        foreach ($tmpRoutes as $tmpRoute) {
                            //按文件路径创建目录
                            $fileDir = $parentDir == $tempDir ? $tempDir : $parentDir;
                            $normalizedRoute = str_replace('\\', '/', $tmpRoute);
                            $normalizedTrueDir = rtrim(str_replace('\\', '/', $trueDir), '/') . '/';
                            $normalizedFileDir = rtrim(str_replace('\\', '/', $fileDir), '/') . '/';
                            $relativePath = strpos($normalizedRoute, $normalizedTrueDir) === 0
                                ? substr($normalizedRoute, strlen($normalizedTrueDir))
                                : substr($normalizedRoute, strlen($normalizedFileDir));
                            $tarRoute = $this->requireContainedPath($pluginDir . '/' . $relativePath, $this->pluginRoot);
                            $tarDir = dirname($tarRoute);
                            if (!is_dir($tarDir)) {
                                $this->makedir($tarDir);
                            }
                            //移动文件到各层目录
                            if (!rename($tmpRoute, $tarRoute)) {
                                $error = error_get_last();
                                $result['error'] = $error['message'];
                            }
                            //清除新版文件的字节码缓存, 紧随其后的启用请求才会载入新版代码
                            $this->invalidateCache($tarRoute);
                        }
                        $result['status'] = true;

                        //处理单文件型插件
                    } elseif (count($tmpRoutes) <= 2) {
                        foreach ($tmpRoutes as $tmpRoute) {
                            $name = basename($tmpRoute);
                            if ($name == $plugin . '.php') {
                                if ($upgrading) {
                                    $this->deactivateForUpgrade($plugin);
                                }
                                //移动文件到根目录
                                $targetFile = $this->requireContainedPath($this->pluginRoot . '/' . $name, $this->pluginRoot);
                                if (!rename($tmpRoute, $targetFile)) {
                                    $result['error'] = _t('移动文件出错');
                                } else {
                                    $result['status'] = true;
                                }
                                $this->invalidateCache($this->pluginRoot . '/' . $name);
                            }
                        }
                    }

                    //清空临时目录
                    @$this->delTree($tempDir, true);
                    //升级已启用插件: 原有设置留给启用新版后的写回步骤
                    if ($upgrading && $this->upgradeSettings !== null) {
                        $settingsFile = $this->requireContainedPath($tempDir . '/' . $plugin . '-settings.php', $tempDir);
                        file_put_contents($settingsFile, "<?php\nif (!defined('__TYPECHO_ROOT_DIR__')) exit;\nreturn " . var_export($this->upgradeSettings, true) . ";\n");
                    }
                }
            }
        }

        //返回提示信息: ajax 回执走JSON, 前端JS呈现, 免跳转刷新
        if ($this->request->isAjax()) {
            //升级已启用插件: 前端依次请求原生启用与设置写回
            if ($result['status'] && $upgrading) {
                //令牌按来路地址计算, 与原生提交校验一致
                $token = $this->security->getToken($this->request->getReferer());
                $this->response->throwJson(array(
                    'ok' => 1,
                    'activateUrl' => Typecho_Common::url('action/plugins-edit?activate=' . $plugin . '&_=' . $token, $this->options->index),
                    'restoreUrl' => Typecho_Common::url(__TYPECHO_ADMIN_DIR__ . 'te-store/install?plugin=' . $plugin . '&restore=1&_=' . $token, $this->options->index)
                ));
            }
            $this->response->throwJson($result['status']
                ? array('ok' => 1, 'msg' => _t('安装插件 %s 成功, 可前往插件管理启用', $plugin))
                : array('ok' => 0, 'msg' => _t('安装插件 %s 失败: %s', $plugin, $result['error'])));
        }
        if ($result['status']) {
            $this->widget('Widget_Notice')->highlight('plugin-' . $plugin);
            $this->widget('Widget_Notice')->set(_t('安装插件 %s 成功, 可以在下方启用', $plugin), 'success');
            $this->response->redirect($this->options->adminUrl . 'plugins.php#plugin-' . end($activated));
        } else {
            $this->widget('Widget_Notice')->set(_t('安装插件 %s 失败: %s', $plugin, $result['error']), 'error');
            $this->response->goBack();
        }
    }

    /**
     * 升级已启用插件前的停用: 先读取原有设置, 再停用插件
     *
     * @access private
     * @param string $name 插件名称
     * @return void
     */
    private function deactivateForUpgrade($name)
    {
        $db = Typecho_Db::get();
        $record = $db->fetchRow($db->select('value')->from('table.options')
            ->where('name = ?', 'plugin:' . $name)->where('user = ?', 0));
        $this->upgradeSettings = $record ? $record['value'] : null;
        Helper::removePlugin($name);
    }

    /**
     * 升级已启用插件的收尾: 确认新版已启用, 并写回原有设置
     *
     * @access private
     * @param string $name 插件名称
     * @return void
     */
    private function finishUpgrade($name)
    {
        try {
            if (!in_array($name, $this->getActivePlugins())) {
                throw new Exception(_t('新版 %s 启用未完成，请前往插件管理页手动启用并检查插件设置', $name));
            }
            if (!$this->isValidPluginName($name)) {
                throw new Typecho_Widget_Exception(_t('插件名称格式无效'), 400);
            }
            $tempDir = $this->pluginRoot . '/TeStore/.tmp';
            $file = $this->requireContainedPath($tempDir . '/' . $name . '-settings.php', $tempDir);
            if (is_file($file)) {
                $settings = $this->decodeSettings(include $file);
                //原有设置覆盖同名的默认值, 新版新增的字段沿用默认值
                if ($settings) {
                    Helper::configPlugin($name, $settings);
                }
                @unlink($file);
            }
            $result = array('ok' => 1, 'msg' => _t('升级插件 %s 成功，原有设置已写回', $name));
        } catch (Exception $e) {
            $result = array('ok' => 0, 'msg' => $e->getMessage());
        }
        $this->response->throwJson($result);
    }

    /**
     * 读取 Typecho 的 JSON 或 PHP 序列化配置
     *
     * @access private
     * @param string $value 配置原始值
     * @return array
     */
    private function decodeSettings($value)
    {
        $settings = json_decode($value, true);
        if (!is_array($settings)) {
            $settings = @unserialize($value);
        }
        return is_array($settings) ? $settings : array();
    }

    /**
     * 清除文件的字节码缓存, 保证后续请求载入的是新文件
     *
     * @access private
     * @param string $file 文件路径
     * @return void
     */
    private function invalidateCache($file)
    {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    /**
     * 执行卸载插件步骤
     *
     * @access public
     * @return void
     */
    public function uninstall()
    {
        $this->security->protect();
        //禁止非管理员访问
        $this->user->pass('administrator');

        $plugin = $this->request->plugin;
        $result = array(
            'status' => false,
            'error' => _t('移除文件出错')
        );

        $pluginDir = $this->getPluginPath($plugin);
        if ($this->getLocalInfos($plugin)) {
            $activated = $this->getActivePlugins();
            //已启用则自动禁用
            if (!empty($activated) && in_array($plugin, $activated)) {
                Helper::removePlugin($plugin);
            }

            //清空目录型插件
            if (is_dir($pluginDir)) {
                if (!@$this->delTree($pluginDir)) {
                    $error = error_get_last();
                    $result['error'] = $error['message'];
                } else {
                    $result['status'] = true;
                }
                //删除单文件插件
            } else {
                @unlink($pluginDir . '.php');
                $result['status'] = true;
            }
        }

        //返回提示信息: ajax 回执走JSON, 前端JS呈现, 免跳转刷新
        if ($this->request->isAjax()) {
            $this->response->throwJson($result['status']
                ? array('ok' => 1, 'msg' => _t('删除插件 %s 成功', $plugin))
                : array('ok' => 0, 'msg' => _t('删除插件 %s 失败: %s', $plugin, $result['error'])));
        }
        if ($result['status']) {
            $this->widget('Widget_Notice')->set(_t('删除插件 %s 成功', $plugin), 'success');
        } else {
            $this->widget('Widget_Notice')->set(_t('删除插件 %s 失败: %s', $plugin, $result['error']), 'error');
        }
        $this->response->goBack();
    }

    /**
     * 执行安装主题步骤
     *
     * @access public
     * @return void
     */
    public function installTheme()
    {
        $this->security->protect();
        //禁止非管理员访问
        $this->user->pass('administrator');

        $themeDir = trim($this->request->get('theme'));
        $theme = NULL;

        //仅接受主题目录数据中的条目标识
        foreach ($this->getThemeData() as $themeInfo) {
            if ($themeInfo['themeDir'] == $themeDir) {
                $theme = $themeInfo;
                break;
            }
        }

        if (NULL == $theme) {
            //ajax 回执走JSON, 前端JS呈现
            if ($this->request->isAjax()) {
                $this->response->throwJson(array('ok' => 0, 'msg' => _t('未找到主题 %s 的目录信息', $themeDir)));
            }
            $this->widget('Widget_Notice')->set(_t('未找到主题 %s 的目录信息', $themeDir), 'error');
            $this->response->goBack();
        }

        $targetDir = $this->getThemeRoot() . '/' . $theme['themeDir'];

        //目标目录已存在时保留原文件
        if (is_dir($targetDir)) {
            //ajax 回执走JSON, 前端JS呈现
            if ($this->request->isAjax()) {
                $this->response->throwJson(array('ok' => 0, 'msg' => _t('主题 %s 已存在, 已保留原文件', $theme['themeName'])));
            }
            $this->widget('Widget_Notice')->set(_t('主题 %s 已存在, 已保留原文件', $theme['themeName']), 'notice');
            $this->response->goBack();
        }

        //组装下载地址: zip 链接优先, 其后独立仓库与主题集归档
        $zipUrls = array();
        if ($theme['zipFile']) {
            $zipUrls[] = $theme['zipFile'];
        }
        if ($theme['repoPath']) {
            $zipUrls[] = 'https://github.com/' . $theme['repoPath'] . '/archive/HEAD.zip';
            $zipUrls[] = 'https://github.com/' . $theme['repoPath'] . '/archive/refs/heads/master.zip';
            $zipUrls[] = 'https://github.com/' . $theme['repoPath'] . '/archive/refs/heads/main.zip';
        } else {
            $zipUrls[] = 'https://github.com/typecho-fans/themes/archive/refs/heads/master.zip';
        }

        $tempDir = $this->pluginRoot . '/TeStore/.tmp';
        $tempFile = $tempDir . '/theme-' . $theme['themeDir'] . '.zip';
        if (is_dir($tempDir)) {
            @$this->delTree($tempDir, true); //清理临时目录
        } else {
            $this->makedir($tempDir); //创建临时目录
        }

        $invalidZip = false;
        $result = false;
        $error = '';

        //下载至临时目录并校验压缩包
        $phpZip = $this->downloadZip($zipUrls, $tempFile, $invalidZip);
        if (!$phpZip) {
            $error = $invalidZip ? _t('压缩包校验错误') : _t('下载压缩包出错');
        } else {
            //定位归档内的主题根目录
            $prefix = $this->getThemeArchiveRoot($phpZip, $theme['themeDir']);
            if (NULL === $prefix) {
                $error = _t('归档内未找到主题入口文件');
            } elseif (!$this->extractTheme($phpZip, $prefix, $targetDir)) {
                $error = _t('解压文件出错');
            } else {
                $result = is_file($targetDir . '/index.php');
                if (!$result) {
                    $error = _t('主题入口文件缺失');
                }
            }
            $phpZip->close();
            @unlink($tempFile); //删除已解压包
        }

        //失败时清理半成品目录
        if (!$result && is_dir($targetDir)) {
            $this->delTree($targetDir);
        }

        //返回提示信息: ajax 回执走JSON, 前端JS呈现, 免跳转刷新
        if ($this->request->isAjax()) {
            $this->response->throwJson($result
                ? array('ok' => 1, 'msg' => _t('下载主题 %s 成功, 可前往 控制台 → 外观 启用', $theme['themeName']))
                : array('ok' => 0, 'msg' => _t('下载主题 %s 失败: %s', $theme['themeName'], $error)));
        }
        if ($result) {
            $this->widget('Widget_Notice')->set(_t('下载主题 %s 成功, 可前往 控制台 → 外观 启用', $theme['themeName']), 'success');
        } else {
            $this->widget('Widget_Notice')->set(_t('下载主题 %s 失败: %s', $theme['themeName'], $error), 'error');
        }
        $this->response->goBack();
    }

    /**
     * 检测可加速 zip 地址
     *
     * @access public
     * @param string $name 插件名称
     * @param string $author 作者名称
     * @return string
     */
    public function ZIP_CDN($name = '', $author = '')
    {
        $datas = array();
        $cacheDir = $this->pluginRoot . '/TeStore/data/';
        $cacheFile = $cacheDir . 'zip_cdn.json';
        $failureCacheFile = rtrim(sys_get_temp_dir(), '/\\') . '/testore_zip_cdn_'
            . md5($cacheFile) . '.failed';
        $cacheTime = $this->settings->cache_time;
        $cacheData = false;

        if (is_file($cacheFile)) {
            $cacheData = file_get_contents($cacheFile);
        }

        // 缓存有效时不发起远程请求。
        if ($cacheTime && $cacheData !== false && (time() - filemtime($cacheFile)) <= $cacheTime * 3600) {
            $decoded = Json::decode($cacheData, true);
            $datas = is_array($decoded) ? $decoded : array();
        } else {
            $failureCached = is_file($failureCacheFile)
                && (time() - filemtime($failureCacheFile)) <= 300;
            $data = false;

            if (!$failureCached) {
                $indexUrl = 'https://raw.githubusercontent.com/typecho-fans/plugins/master/ZIP_CDN.json';
                foreach ($this->getDownloadCandidates($indexUrl) as $candidate) {
                    $content = $this->httpGet($candidate);
                    if ($content === false) {
                        continue;
                    }
                    $decoded = Json::decode($content, true);
                    if (is_array($decoded) && $decoded) {
                        $data = $content;
                        $datas = $decoded;
                        break;
                    }
                }
            }

            if ($data !== false) {
                if ($cacheTime) {
                    if (!is_dir($cacheDir)) {
                        $this->makedir($cacheDir);
                    }
                    file_put_contents($cacheFile, $data);
                }
                @unlink($failureCacheFile);
            } else {
                // 刷新失败时继续使用旧缓存，并短暂记录失败以避免连续超时。
                if ($cacheData !== false) {
                    $decoded = Json::decode($cacheData, true);
                    $datas = is_array($decoded) ? $decoded : array();
                }
                @touch($failureCacheFile);
            }
        }

        $exactZip = '';
        $fallbackZip = '';
        if ($name && $author) {
            foreach ($datas as $data) {
                if (!isset($data['name']) || empty($data['download_url'])) {
                    continue;
                }
                if ($data['name'] == $name . '_' . $author . '.zip') {
                    $exactZip = $data['download_url'];
                    break;
                }
                if ($data['name'] == $name . '.zip') {
                    $fallbackZip = $data['download_url'];
                }
            }
        }

        return $exactZip ? $exactZip : $fallbackZip;
    }

    private function sanitizeUrl($url)
    {
        $url = trim((string)$url);
        if (!preg_match('~\Ahttps?://~i', $url) || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return '';
        }
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }

    private function sanitizeAuthorHtml($html)
    {
        if (trim($html) === '') {
            return '';
        }
        $dom = new DOMDocument('1.0', 'utf-8');
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        $body = $dom->getElementsByTagName('body')->item(0);
        return $body ? $this->renderAuthorNodes($body) : '';
    }

    private function renderAuthorNodes($node)
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $html .= htmlspecialchars($child->nodeValue, ENT_QUOTES, 'UTF-8');
            } elseif ($child->nodeType === XML_ELEMENT_NODE) {
                $tag = strtolower($child->nodeName);
                if (in_array($tag, array('script', 'style', 'iframe', 'object', 'template', 'svg', 'math'))) {
                    continue;
                }
                $text = $this->renderAuthorNodes($child);
                $href = $tag === 'a' ? $this->sanitizeUrl($child->getAttribute('href')) : '';
                $html .= $href ? '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8')
                    . '" target="_blank" rel="external noopener noreferrer">' . $text . '</a>' : $text;
            }
        }
        return $html;
    }

    /**
     * 获取单元格内HTML内容
     *
     * @access private
     * @param DOMDocument $dom 文档对象
     * @param DOMElement $td 单元格
     * @return string
     */
    private function getCellHtml($dom, $td)
    {
        $innerHTML = '';
        foreach ($td->childNodes as $child) {
            if ($child->nodeType == XML_ELEMENT_NODE) {
                $innerHTML .= $dom->saveHTML($child);
            } else if ($child->nodeType == XML_TEXT_NODE) {
                $innerHTML .= htmlspecialchars($child->nodeValue, ENT_QUOTES, 'UTF-8');
            }
        }
        return $this->sanitizeAuthorHtml(trim($innerHTML));
    }

    /**
     * 获取当前主题根目录
     *
     * @access private
     * @return string
     */
    private function getThemeRoot()
    {
        return __TYPECHO_ROOT_DIR__ . (defined('__TYPECHO_THEME_DIR__') ? __TYPECHO_THEME_DIR__ : '/usr/themes');
    }

    /**
     * 定位归档内的主题根目录前缀
     *
     * @access private
     * @param ZipArchive $phpZip 压缩包对象
     * @param string $themeDir 主题目录名
     * @return string|NULL
     */
    private function getThemeArchiveRoot($phpZip, $themeDir)
    {
        $matchedRoots = array();
        $otherRoots = array();
        $numFiles = $phpZip->numFiles;
        for ($i = 0; $i < $numFiles; $i++) {
            $entry = str_replace('\\', '/', $phpZip->getNameIndex($i));
            if ($entry === false || $entry === '') {
                continue;
            }
            $entry = rtrim($entry, '/');
            $segments = explode('/', $entry);
            if (end($segments) !== 'index.php') {
                continue;
            }
            //剔除归档外层包装目录: 含主题目录段时截到该段, 其余取入口文件所在目录
            array_pop($segments);
            $dirIndex = -1;
            $segmentCount = count($segments);
            for ($j = 0; $j < $segmentCount; $j++) {
                if ($segments[$j] == $themeDir) {
                    $dirIndex = $j;
                }
            }
            if ($dirIndex >= 0) {
                $matchedRoots[] = implode('/', array_slice($segments, 0, $dirIndex + 1));
            } else {
                $otherRoots[] = implode('/', $segments);
            }
        }

        if ($matchedRoots) {
            usort($matchedRoots, array($this, 'compareStrlen'));
            return $matchedRoots[0] . '/';
        }
        if ($otherRoots) {
            usort($otherRoots, array($this, 'compareStrlen'));
            return $otherRoots[0] . '/';
        }
        return NULL;
    }

    /**
     * 按字符串长度升序排序
     *
     * @access private
     * @param string $a 比较项
     * @param string $b 比较项
     * @return integer
     */
    private function compareStrlen($a, $b)
    {
        return strlen($a) - strlen($b);
    }

    /**
     * 解压主题文件至目标目录
     *
     * @access private
     * @param ZipArchive $phpZip 压缩包对象
     * @param string $prefix 主题根目录前缀
     * @param string $targetDir 目标目录
     * @return boolean
     */
    private function extractTheme($phpZip, $prefix, $targetDir)
    {
        $numFiles = $phpZip->numFiles;
        for ($i = 0; $i < $numFiles; $i++) {
            $entry = str_replace('\\', '/', $phpZip->getNameIndex($i));
            if ($entry === false || $entry === '') {
                continue;
            }
            if (strpos($entry . '/', $prefix) !== 0) {
                continue;
            }
            //归一化路径段, 剔除多余的.与..
            $segments = array();
            foreach (explode('/', trim($entry, '/')) as $segment) {
                if ($segment === '' || $segment === '.') {
                    continue;
                }
                if ($segment === '..') {
                    array_pop($segments);
                } else {
                    $segments[] = $segment;
                }
            }
            if (!$segments) {
                continue;
            }
            //按前缀截取主题内相对路径
            $relative = implode('/', array_slice($segments, substr_count($prefix, '/')));
            if ('' === $relative) {
                continue;
            }
            $destination = $targetDir . '/' . $relative;

            if (substr($entry, -1) == '/') {
                if (!is_dir($destination)) {
                    $this->makedir($destination);
                }
                continue;
            }
            if (!is_dir(dirname($destination))) {
                $this->makedir(dirname($destination));
            }
            $stream = $phpZip->getStream($phpZip->getNameIndex($i));
            if (!$stream) {
                return false;
            }
            $fp = @fopen($destination, 'wb');
            if (!$fp) {
                fclose($stream);
                return false;
            }
            while (!feof($stream)) {
                fwrite($fp, fread($stream, 8192));
            }
            fclose($fp);
            fclose($stream);
        }
        return true;
    }

    /**
     * 判断是否启用了镜像
     *
     * @access public
     * @return boolean
     */
    public function isMirrorEnabled()
    {
        $mirror = $this->getMirrorConfig();
        return $mirror['type'] !== '' && $mirror['endpoint'] !== '';
    }

    /**
     * 读取新镜像配置并兼容旧 proxy 字段
     *
     * @access private
     * @return array
     */
    private function getMirrorConfig()
    {
        $type = '';
        $endpoint = '';

        if (isset($this->settings->mirror_type) || isset($this->settings->mirror_endpoint)
            || isset($this->settings->mirror_custom)) {
            $type = $this->settings->mirror_type;
            $selected = isset($this->settings->mirror_endpoint) ? $this->settings->mirror_endpoint : '';
            if ($selected === 'custom') {
                $endpoint = isset($this->settings->mirror_custom) ? trim($this->settings->mirror_custom) : '';
            } else {
                $endpoint = $selected;
            }
        } elseif (isset($this->settings->proxy) && $this->settings->proxy) {
            if ($this->settings->proxy === 'cdn.jsdelivr.net/gh') {
                $type = 'cdn';
                $endpoint = 'https://cdn.jsdelivr.net';
            } elseif ($this->settings->proxy === 'jsd.onmicrosoft.cn/gh') {
                $type = 'cdn';
                $endpoint = 'https://cdn.jsdmirror.cn';
            } else {
                $type = 'proxy';
                $endpoint = $this->settings->proxy;
            }
        }

        $endpoint = rtrim($endpoint, '/');
        if ($type === 'cdn' && substr($endpoint, -3) === '/gh') {
            $endpoint = substr($endpoint, 0, -3);
        }

        $parts = $endpoint ? @parse_url($endpoint) : false;
        if (($type !== 'cdn' && $type !== 'proxy') || !$parts
            || !isset($parts['scheme']) || strtolower($parts['scheme']) !== 'https'
            || empty($parts['host']) || isset($parts['query']) || isset($parts['fragment'])
            || isset($parts['user']) || isset($parts['pass'])) {
            $type = '';
            $endpoint = '';
        }

        return array('type' => $type, 'endpoint' => $endpoint);
    }

    /**
     * 生成镜像地址和原地址候选列表
     *
     * @access private
     * @param string $url 原地址
     * @return array
     */
    private function getDownloadCandidates($url)
    {
        $candidates = array();
        $mirrorUrl = $this->buildMirrorUrl($url);
        if ($mirrorUrl && $mirrorUrl !== $url) {
            $candidates[] = $mirrorUrl;
        }
        $candidates[] = $url;
        return array_values(array_unique($candidates));
    }

    /**
     * 根据镜像类型转换地址
     *
     * @access private
     * @param string $url 原地址
     * @return string
     */
    private function buildMirrorUrl($url)
    {
        $mirror = $this->getMirrorConfig();
        if (!$mirror['type'] || !preg_match('#^https?://#i', $url)) {
            return $url;
        }

        if ($mirror['type'] === 'proxy') {
            $prefix = $mirror['endpoint'] . '/';
            return strpos($url, $prefix) === 0 ? $url : $prefix . $url;
        }

        $path = '';
        if (preg_match('#^https?://raw\.githubusercontent\.com/([^/]+)/([^/]+)/refs/(?:heads|tags)/([^/]+)/(.*)$#i', $url, $matches)) {
            $path = $matches[1] . '/' . $matches[2] . '@' . $matches[3] . '/' . $matches[4];
        } elseif (preg_match('#^https?://raw\.githubusercontent\.com/([^/]+)/([^/]+)/([^/]+)/(.*)$#i', $url, $matches)) {
            $path = $matches[1] . '/' . $matches[2] . '@' . $matches[3] . '/' . $matches[4];
        } elseif (preg_match('#^https?://github\.com/([^/]+)/([^/]+)/(?:blob|raw)/([^/]+)/(.*)$#i', $url, $matches)) {
            $path = $matches[1] . '/' . $matches[2] . '@' . $matches[3] . '/' . $matches[4];
        }

        return $path ? $mirror['endpoint'] . '/gh/' . $path : $url;
    }

    /**
     * 下载并验证插件信息源
     *
     * @access private
     * @param string $url 信息源地址
     * @return string|boolean
     */
    private function fetchSource($url)
    {
        foreach ($this->getDownloadCandidates($url) as $candidate) {
            $content = $this->httpGet($candidate);
            if ($content === false) {
                continue;
            }
            if (stripos($content, '<table') === false) {
                $content = htmlspecialchars_decode(Markdown::convert($content));
            }
            if ($this->hasPluginTable($content)) {
                return $content;
            }
        }
        return false;
    }

    /**
     * 判断内容是否包含可解析的插件表格
     *
     * @access private
     * @param string $html 页面内容
     * @return boolean
     */
    private function hasPluginTable($html)
    {
        $dom = new DOMDocument('1.0', 'utf-8');
        $document = function_exists('mb_encode_numericentity') ? mb_encode_numericentity($html, array(0x80, 0x10FFFF, 0, 0x1FFFFF), 'UTF-8') : $html;
        if (!@$dom->loadHTML($document)) {
            return false;
        }
        foreach ($dom->getElementsByTagName('tr') as $row) {
            $headers = $row->getElementsByTagName('th');
            if ($headers->length >= 5) {
                $headerText = '';
                foreach ($headers as $header) {
                    $headerText .= ' ' . trim($header->nodeValue);
                }
                if (strpos($headerText, '名称') !== false && strpos($headerText, '简介') !== false
                    && strpos($headerText, '版本') !== false && strpos($headerText, '作者') !== false
                    && stripos($headerText, 'zip') !== false) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * 下载并验证 ZIP，镜像失败时回退原地址
     *
     * @access private
     * @param array $urls 下载地址
     * @param string $tempFile 临时文件
     * @param boolean $invalidZip 是否收到无效压缩包
     * @return ZipArchive|boolean
     */
    private function downloadZip($urls, $tempFile, &$invalidZip)
    {
        $invalidZip = false;
        $candidates = array();
        foreach ($urls as $url) {
            $candidates = array_merge($candidates, $this->getDownloadCandidates($url));
        }
        foreach (array_values(array_unique($candidates)) as $candidate) {
            $zipFile = $this->httpGet($candidate);
            if ($zipFile === false || @file_put_contents($tempFile, $zipFile) === false) {
                @unlink($tempFile);
                continue;
            }

            $phpZip = new ZipArchive();
            if ($phpZip->open($tempFile, ZipArchive::CHECKCONS) === true) {
                return $phpZip;
            }
            $invalidZip = true;
            @unlink($tempFile);
        }
        return false;
    }

    /**
     * 获取远程内容并检查 HTTP 状态
     *
     * @access private
     * @param string $url 请求地址
     * @param array $headers 请求头
     * @return string|boolean
     */
    private function httpGet($url, $headers = array())
    {
        if (!preg_match('#^https?://#i', $url)) {
            return false;
        }
        if ($this->useCurl) {
            return $this->curlGet($url, $headers);
        }

        $options = array(
            'http' => array(
                'timeout' => 20,
                'ignore_errors' => true,
                'follow_location' => 1,
                'max_redirects' => 5
            )
        );
        if ($headers) {
            $options['http']['header'] = implode("\r\n", $headers);
        }
        $content = @file_get_contents($url, false, stream_context_create($options));
        $status = 0;
        if (isset($http_response_header)) {
            foreach ($http_response_header as $header) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $header, $matches)) {
                    $status = (int)$matches[1];
                }
            }
        }
        return $content !== false && $content !== '' && $status >= 200 && $status < 400 ? $content : false;
    }

    /**
     * 递归创建本地目录
     *
     * @access private
     * @param string $path 目录路径
     * @return boolean
     */
    private function makedir($path)
    {
        $path = preg_replace('/\\\+/', '/', $path);
        $current = rtrim($path, '/');
        $last = $current;

        while (!is_dir($current) && false !== strpos($path, '/')) {
            $last = $current;
            $current = dirname($current);
        }
        if ($last == $current) {
            return true;
        }
        if (!@mkdir($last)) {
            return false;
        }

        $stat = @stat($last);
        $perms = $stat['mode'] & 0007777;
        @chmod($last, $perms);

        return $this->makedir($path);
    }

    /**
     * 清空目录内文件
     *
     * @access private
     * @param string $folder 目录路径
     * @param boolean $keep 保留目录
     * @return boolean
     */
    private function delTree($folder, $keep = false)
    {
        $files = array_diff(scandir($folder), array('.', '..'));
        foreach ($files as $file) {
            $path = $folder . '/' . $file;
            is_dir($path) ? $this->delTree($path) : unlink($path);
        }
        return $keep ? true : rmdir($folder);
    }

    /**
     * 使用 cURL 方法下载
     *
     * @access private
     * @return string
     */
    private function curlGet($url, $headers = array())
    {
        $curl = curl_init();

        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_HEADER, 0);
        if (!ini_get('safe_mode') && !ini_get('open_basedir')) {
            curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
            curl_setopt($curl, CURLOPT_MAXREDIRS, 5);
        }
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 1);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_CAINFO, $this->pluginRoot . '/TeStore/data/cacert.pem'); //证书识别库
        curl_setopt($curl, CURLOPT_TIMEOUT, 30); //设 30 秒超时
        if ($headers) {
            curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        }
        curl_setopt($curl, CURLOPT_URL, $url);

        $result = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        return $result !== false && $result !== '' && $status >= 200 && $status < 400 ? $result : false;
    }

}
