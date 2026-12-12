<?php
/**
 * 解析收录插件的 Typecho 适配版本，生成 VER.json
 *
 * 用法: php VER-UPDATE.php
 * 数据源: 本仓库目录内的插件源码与 ZIP_CDN 加速包内的主文件，全程离线读取
 * 判定次序: @since 注解 -> 1.x 语义化 @dependence 注解 -> 主文件语法 -> 默认 1.1
 * 键规则: name 与 author 取表格显示文字，多作者以下划线连接，与 ZIP_CDN 包名及 TeStore 的作者拆分一致
 */

const VER_FILE = __DIR__ . '/VER.json';
const TMP_DIR = __DIR__ . '/TMP';

/**
 * 解析收录表格, 返回条目的显示名、作者键与名称链接
 *
 * @param string $file 表格文件
 * @return array
 */
function tableEntries(string $file): array
{
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    $entries = array();
    $inTable = false;
    foreach ((array)$lines as $line) {
        if (str_contains($line, ':----')) {
            $inTable = true;
            continue;
        }
        if (!$inTable) {
            continue;
        }
        $trim = trim($line);
        if ($trim === '' || str_starts_with($trim, '#')) {
            $inTable = false;
            continue;
        }
        $metas = explode(' | ', trim($line, ' |'));
        if (count($metas) < 5) {
            continue;
        }
        $nameMeta = $metas[0];
        preg_match('/(?<=\[)[^\]]*/', $nameMeta, $name);
        preg_match('/(?<=\()[^)]*/', $nameMeta, $link);
        $name = trim(html_entity_decode($name ? $name[0] : $nameMeta));
        if ($name === '') {
            continue;
        }
        $entries[] = array(
            'name' => $name,
            'author' => authorKey($metas[3]),
            'link' => $link ? trim($link[0]) : ''
        );
    }
    return $entries;
}

/**
 * 表格作者栏转为下划线连接的作者键, 写法与 AUTO-UPDATE.php 拼接 zip 名时一致
 *
 * @param string $authorMeta 作者栏原文
 * @return string
 */
function authorKey(string $authorMeta): string
{
    $code = html_entity_decode(trim($authorMeta));
    preg_match('/[\t ]*(,|&|，)[ \t]*/', $code, $separators);
    $names = array();
    if ($separators) {
        foreach (explode($separators[0], $code) as $author) {
            preg_match('/(?<=\[)[^\]]*/', $author, $authorName);
            $names[] = trim($authorName ? $authorName[0] : $author);
        }
    } else {
        preg_match('/(?<=\[)[^\]]*/', $code, $authorName);
        $names[] = trim($authorName ? $authorName[0] : $code);
    }
    return str_replace(
        array(':', '"', '/', '\\', '|', '?', '*', "\r", "\n"),
        '',
        preg_replace('/[\t ]*(,|&|，)[ \t]*/', '_', implode(',', $names))
    );
}

/**
 * 列出目录内全部文件
 *
 * @param string $folder 插件目录
 * @return array
 */
function folderRoutes(string $folder): array
{
    $routes = array();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder)) as $file) {
        if (!$file->isDir()) {
            $routes[] = $file->getRealPath();
        }
    }
    return $routes;
}

/**
 * 定位插件主文件, 次序同 AUTO-UPDATE.php 的 pluginRoute()
 *
 * @param array $routes 文件路径列表
 * @param string $name 插件名
 * @return int|string|null 命中路径在列表中的键, 空值表示未定位
 */
function locateMain(array $routes, string $name)
{
    $hit = null;
    $maxPriority = 0;
    foreach ($routes as $index => $route) {
        $route = str_replace('\\', '/', (string)$route);
        $priority = (str_contains($route, '/.git/') || str_contains($route, '/.github/')) ? 0 : match (true) {
            stripos($route, $name . '/Plugin.php') !== false => 4, //带路径目录型优先
            str_contains($route, $name . '/' . $name . '.php') => 3,
            stripos($route, 'Plugin.php') !== false => 2,
            str_contains($route, $name . '.php') => 1,
            default => 0
        };
        if ($priority > $maxPriority) {
            $maxPriority = $priority;
            $hit = $index;
            if ($priority == 4) {
                break;
            }
        }
    }
    return $hit;
}

/**
 * 读取条目对应的插件主文件源码
 *
 * @param array $entry 表格条目
 * @return array 源码与来源标记(folder / zip), 定位失败时源码为空串
 */
function pluginCode(array $entry): array
{
    $link = $entry['link'];

    //名称链接指向本仓库的目录或单文件插件
    if ($link !== '' && !preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $link)) {
        $path = __DIR__ . '/' . preg_replace('#^(\./)+#', '', $link);
        if (is_file($path)) {
            return array((string)file_get_contents($path), 'folder');
        }
        if (is_dir($path)) {
            $routes = folderRoutes($path);
            $hit = locateMain($routes, basename($path));
            return array($hit === null ? '' : (string)file_get_contents($routes[$hit]), 'folder');
        }
    }

    //ZIP_CDN 加速包
    $cdn = __DIR__ . '/ZIP_CDN/' . $entry['name'] . '_' . $entry['author'] . '.zip';
    if (!is_file($cdn)) {
        return array('', 'zip');
    }
    $zip = new ZipArchive();
    if ($zip->open($cdn) !== true) {
        return array('', 'zip');
    }
    $routes = array();
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $routes[] = $zip->getNameIndex($i);
    }
    $hit = locateMain($routes, $entry['name']);
    $code = $hit === null ? '' : (string)$zip->getFromIndex($hit);
    $zip->close();
    return array($code, 'zip');
}

/**
 * 读取主文件的注解与语法特征
 *
 * @param string $code 主文件源码
 * @return array
 */
function readMarks(string $code): array
{
    $marks = array(
        'since' => '',
        'dependence' => '',
        'namespaced' => false,
        'newInterface' => false
    );
    $tokens = token_get_all($code);
    $count = count($tokens);
    $docRead = false;
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (!is_array($token)) {
            continue;
        }
        switch ($token[0]) {
            case T_DOC_COMMENT:
                //与核心 parseInfo() 一致, 只读取首个文档注释
                if ($docRead) {
                    break;
                }
                $docRead = true;
                foreach (preg_split('/(\r|\n)/', $token[1]) as $line) {
                    $line = trim($line);
                    if (!empty($line) && '*' == $line[0]) {
                        $line = trim(substr($line, 1));
                        if (!empty($line) && '@' == $line[0]) {
                            $args = explode(' ', trim(substr($line, 1)));
                            $key = array_shift($args);
                            if ('since' == $key || 'dependence' == $key) {
                                $marks[$key] = trim(implode(' ', $args));
                            }
                        }
                    }
                }
                break;
            case T_NAMESPACE:
                if ($marks['namespaced']) {
                    break;
                }
                $namespace = '';
                for ($j = $i + 1; $j < $count && $tokens[$j] !== ';' && $tokens[$j] !== '{'; $j++) {
                    if (is_array($tokens[$j]) && in_array($tokens[$j][0], array(T_STRING, T_NAME_QUALIFIED, T_NS_SEPARATOR), true)) {
                        $namespace .= $tokens[$j][1];
                    }
                }
                $marks['namespaced'] = str_starts_with($namespace, 'TypechoPlugin');
                break;
            case T_IMPLEMENTS:
                //逐个读取接口名, 命名空间的 PluginInterface 自 1.2 起提供
                $interfaces = array('');
                for ($j = $i + 1; $j < $count && $tokens[$j] !== '{'; $j++) {
                    if ($tokens[$j] === ',') {
                        $interfaces[] = '';
                    } elseif (is_array($tokens[$j]) && in_array($tokens[$j][0], array(T_STRING, T_NAME_QUALIFIED, T_NS_SEPARATOR), true)) {
                        $interfaces[array_key_last($interfaces)] .= $tokens[$j][1];
                    }
                }
                foreach ($interfaces as $interface) {
                    if ('PluginInterface' == basename(str_replace('\\', '/', trim($interface)))) {
                        $marks['newInterface'] = true;
                    }
                }
                break;
        }
    }
    return $marks;
}

/**
 * 注解取值转为小版本段
 *
 * @param string $value 注解取值
 * @param boolean $legacy 旧日期式 build 号视为无约束
 * @return string 形如 1.2, 空串表示无可用取值
 */
function versionLevel(string $value, bool $legacy = false): string
{
    //1.1 以日期作 build 号(如 14.5.26-*), 此类取值任何 1.x 都满足
    if (!preg_match('/^v?(\d+)\.(\d+)/', trim($value), $matches) || ($legacy && $matches[1] > 1)) {
        return '';
    }
    return $matches[1] . '.' . $matches[2];
}

/**
 * 按注解优先、语法次之的次序判定适配版本
 *
 * @param array $marks 主文件特征
 * @return array
 */
function classify(array $marks): array
{
    $result = array('level' => '1.1', 'by' => 'default');
    $declared = versionLevel($marks['since']);
    $basis = 'since';
    if ($declared === '') {
        $declared = versionLevel($marks['dependence'], true);
        $basis = 'dependence';
    }
    if ($declared !== '') {
        $result['by'] = $basis;
        $result['declared'] = $marks[$basis];
        if (version_compare($declared, $result['level'], '>')) {
            $result['level'] = $declared;
        }
    }

    //命名空间写法与新接口自 1.2 起可用
    if (($marks['namespaced'] || $marks['newInterface']) && version_compare($result['level'], '1.2', '<')) {
        $result = array('level' => '1.2', 'by' => 'syntax');
    }
    return $result;
}

$started = microtime(true);
$log = array();

@mkdir(TMP_DIR, 0777, true);

//收录表格条目: 外部登记表在前, 社区目录表在后
$entries = array_merge(
    tableEntries(__DIR__ . '/TESTORE.md'),
    tableEntries(__DIR__ . '/README.md')
);
$log[] = '收录条目: ' . count($entries) . ' 条';

$vers = array();
$sources = array('folder' => 0, 'zip' => 0);
$bases = array();
$levels = array();
$missing = array();
foreach ($entries as $entry) {
    $key = $entry['name'] . '_' . $entry['author'];
    if (isset($vers[$key])) {
        $log[] = 'Warning: "' . $key . '" 收录重复, 仅保留首条';
        continue;
    }
    list($code, $source) = pluginCode($entry);
    if ($code === '') {
        $missing[] = $key;
        continue;
    }
    $sources[$source]++;
    $item = array('name' => $entry['name'], 'author' => $entry['author']) + classify(readMarks($code));
    $vers[$key] = $item;
    $levels[$item['level']] = ($levels[$item['level']] ?? 0) + 1;
    $bases[$item['by']] = ($bases[$item['by']] ?? 0) + 1;
}

ksort($vers, SORT_STRING | SORT_FLAG_CASE);
file_put_contents(VER_FILE, json_encode(array_values($vers), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");

ksort($levels);
ksort($bases);
$log[] = '源码来源: 目录 ' . $sources['folder'] . ' 条, 加速包 ' . $sources['zip'] . ' 条, 未定位 ' . count($missing) . ' 条';
foreach ($missing as $miss) {
    $log[] = 'Warning: "' . $miss . '" 未定位到主文件';
}
foreach ($levels as $level => $total) {
    $log[] = '适配版本 ' . $level . ': ' . $total . ' 条';
}
foreach ($bases as $basis => $total) {
    $log[] = '判定依据 ' . $basis . ': ' . $total . ' 条';
}
$log[] = 'VER.json 更新完成: ' . count($vers) . ' 条';
$log[] = '耗时: ' . round(microtime(true) - $started, 2) . ' 秒';

file_put_contents(TMP_DIR . '/ver.log', implode("\n", $log) . "\n");
echo implode("\n", $log) . "\n";
