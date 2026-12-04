<?php
/**
 * 汇总各仓库 Releases 资产下载量，生成热门资源榜单 HOT.json
 *
 * 用法: php HOT-UPDATE.php <GITHUB_TOKEN>
 * 数据源: typecho-fans/plugins 与 typecho-fans/themes 的 Releases 资产下载计数，
 * zip 资产按下载地址映射到条目, 同名不同源的条目各自成档, 插件与主题统一排名输出。
 * 计数合并策略: 与旧榜单逐条取较大值，规避 release 覆盖重传造成的计数清零。
 */

const API_BASE = 'https://api.github.com/repos/typecho-fans/';
const RAW_BASE = 'https://raw.githubusercontent.com/typecho-fans/';
const HOT_FILE = __DIR__ . '/HOT.json';
const TMP_DIR = __DIR__ . '/TMP';

$started = microtime(true);

/**
 * 拉取接口数据并解码
 *
 * @param string $url 接口地址
 * @param string $token 访问令牌
 * @return array|false
 */
function apiFetch(string $url, string $token = ''): array|false
{
    $headers = array('User-Agent: typecho-fans-hot-updater', 'Accept: application/vnd.github+json');
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30
    ));
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $data = $code == 200 && is_string($res) ? json_decode($res, true) : false;
    return is_array($data) ? $data : false;
}

/**
 * 拉取原始文本
 *
 * @param string $url 文件地址
 * @return string|false
 */
function rawFetch(string $url): string|false
{
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERAGENT => 'typecho-fans-hot-updater',
        CURLOPT_TIMEOUT => 30
    ));
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return $code == 200 && is_string($res) && $res ? $res : false;
}

/**
 * 分页读取仓库全部 Releases
 *
 * @param string $repo 仓库名
 * @param string $token 访问令牌
 * @return array
 */
function repoReleases(string $repo, string $token): array
{
    $releases = array();
    for ($page = 1; $page <= 10; $page++) {
        $data = apiFetch(API_BASE . $repo . '/releases?per_page=100&page=' . $page, $token);
        if (!$data) {
            break;
        }
        $releases = array_merge($releases, $data);
        if (count($data) < 100) {
            break;
        }
    }
    return $releases;
}

/**
 * 解析收录表格, 返回名称、类型与 zip 地址列表
 *
 * @param string $file 表格文件
 * @param string $type 条目类型
 * @return array
 */
function tableEntries(string $file, string $type): array
{
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    $entries = array();
    $inTable = false;
    foreach ((array) $lines as $line) {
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
        preg_match('/(?<=\[)[^\]]*/', $metas[0], $name);
        preg_match_all('/(?<=\()[^)]*/', $metas[4], $links);
        $zip = $links ? trim(end($links[0])) : '';
        if ($name && $zip) {
            $entries[] = array('name' => $name[0], 'type' => $type, 'zip' => $zip);
        }
    }
    return $entries;
}

/**
 * 从 release 下载地址解析仓库名与资产文件名
 *
 * @param string $zip 下载地址
 * @return array
 */
function zipAsset(string $zip): array
{
    if (str_contains($zip, 'typecho-fans/plugins/releases/download/')) {
        $repo = 'plugins';
    } elseif (str_contains($zip, 'typecho-fans/themes/releases/download/')) {
        $repo = 'themes';
    } else {
        return array();
    }
    return array('repo' => $repo, 'asset' => basename(parse_url($zip, PHP_URL_PATH)));
}

$token = $argv[1] ?? '';
$log = array();

//主题索引取自 themes 仓库 README, 落盘 TMP 目录供表格解析
@mkdir(TMP_DIR, 0777, true);
$themesReadme = rawFetch(RAW_BASE . 'themes/master/README.md');
if ($themesReadme) {
    file_put_contents(TMP_DIR . '/themes-README.md', $themesReadme);
} else {
    $log[] = '主题索引读取失败, 沿用本地 TMP/themes-README.md';
}

//收录表格条目: 插件取本仓库双表, 主题取 TMP 内索引
$entries = array_merge(
    tableEntries(__DIR__ . '/TESTORE.md', 'plugin'),
    tableEntries(__DIR__ . '/README.md', 'plugin'),
    tableEntries(TMP_DIR . '/themes-README.md', 'theme')
);
$log[] = '收录条目: ' . count($entries) . ' 条';

//汇总各仓库资产下载计数
$counts = array();
foreach (array('plugins', 'themes') as $repo) {
    $releases = repoReleases($repo, $token);
    $log[] = $repo . ' releases: ' . count($releases) . ' 个';
    foreach ($releases as $release) {
        foreach ($release['assets'] ?? array() as $asset) {
            $name = (string) ($asset['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $counts[$repo][$name] = ($counts[$repo][$name] ?? 0) + (int) ($asset['download_count'] ?? 0);
        }
    }
}

//映射资产计数到条目: 按下载地址聚合, 同名不同作者或跨类型的条目各自成档
$hots = array();
foreach ($entries as $entry) {
    $parts = zipAsset($entry['zip']);
    if (!$parts || !isset($counts[$parts['repo']][$parts['asset']])) {
        continue;
    }
    $key = strtolower($entry['zip']);
    $hots[$key] ??= array(
        'name' => $entry['name'],
        'type' => $entry['type'],
        'zip' => $entry['zip'],
        'downloads' => 0
    );
    $hots[$key]['downloads'] += $counts[$parts['repo']][$parts['asset']];
}

//与旧榜单合并取较大值: 新键按下载地址, 旧格式条目按名称加类型匹配, 兜底键额外生成
$byNameType = array();
foreach ($hots as $key => $hot) {
    $byNameType[strtolower($hot['name']).'|'.$hot['type']] = $key;
}
$prev = is_file(HOT_FILE) ? json_decode((string) file_get_contents(HOT_FILE), true) : array();
foreach ((array) $prev as $item) {
    if (!is_array($item)) {
        continue;
    }
    $zipKey = strtolower(trim((string) ($item['zip'] ?? '')));
    $nameKey = strtolower((string) ($item['name'] ?? '')).'|'.(string) ($item['type'] ?? '');
    $key = '';
    if ($zipKey !== '' && isset($hots[$zipKey])) {
        $key = $zipKey;
    } elseif (isset($byNameType[$nameKey])) {
        $key = $byNameType[$nameKey];
    }
    if ($key) {
        $hots[$key]['downloads'] = max($hots[$key]['downloads'], (int) ($item['downloads'] ?? 0));
    }
}

//降序输出
$hots = array_values(array_filter($hots, fn(array $hot): bool => $hot['downloads'] > 0));
usort($hots, fn(array $a, array $b): int => $b['downloads'] <=> $a['downloads']);
file_put_contents(HOT_FILE, json_encode($hots, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");

$log[] = 'HOT.json 更新完成: ' . count($hots) . ' 条';
foreach (array_slice($hots, 0, 10) as $i => $hot) {
    $log[] = ($i + 1) . ". {$hot['name']} ({$hot['type']}) {$hot['downloads']}";
}
$log[] = '耗时: ' . round(microtime(true) - $started, 2) . ' 秒';

file_put_contents(TMP_DIR . '/hot.log', implode("\n", $log) . "\n");
echo implode("\n", $log) . "\n";
