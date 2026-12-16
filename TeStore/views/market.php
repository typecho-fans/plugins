<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$storeUrl = Typecho_Common::url(__TYPECHO_ADMIN_DIR__.'te-store/',$this->options->index);
$keywords = isset($this->request->keywords) ? (string)$this->request->keywords : "";
$group = isset($this->request->group) ? (string)$this->request->group : "";
$page = isset($this->request->page) ? (string)$this->request->page : "";
$tab = isset($this->request->tab) ? $this->request->tab : '';
if ($group=='uninstalled') {
	$group = 'plugin';
} elseif (!$group && $tab=='plugins') {
	$group = 'plugin';
} elseif (!$group && $tab=='themes') {
	$group = 'theme';
}
//样式偏好优先，旧样式参数作为初始值
$styleParam = isset($this->request->style) ? $this->request->style : '';
$cookieStyle = isset($_COOKIE['testore_style']) ? $_COOKIE['testore_style'] : '';
$style = ($cookieStyle=='table' || $cookieStyle=='cards') ? $cookieStyle : ($styleParam=='table' ? 'table' : 'cards');
define('TYPEHO_ADMIN_PATH',__TYPECHO_ROOT_DIR__.__TYPECHO_ADMIN_DIR__);

$isTable = ($style=='table');
$toggleStyle = $isTable ? 'cards' : 'table';
$toggleLabel = $isTable ? _t('切换为卡片样式') : _t('切换为表格样式');

//两种布局共用资源列表
if ($this->request->is('action=loadhome')) {
	$this->security->protect();

	$pluginData = $this->getPluginData();
	$themeData = $this->getThemeData();
	$hotData = $this->getHotData();
	$verData = $this->getVerData();
		$installedThemes = $this->getLocalThemes();
		$activatedPlugins = $this->getActivePlugins();

	//适配版本索引: 名称加作者键对应到插件要求的最低 Typecho 版本
	$verByKey = array();
	foreach ($verData as $ver) {
		if (!is_array($ver) || !isset($ver['name'],$ver['author'],$ver['level'])) {
			continue;
		}
		$level = (string)$ver['level'];
		if (preg_match('/\A\d+\.\d+(?:\.\d+)?\z/', $level)) {
			$verByKey[html_entity_decode($ver['name'], ENT_QUOTES, 'UTF-8').'_'.$ver['author']] = $level;
		}
	}

	//热门榜单索引: zip 地址优先, 名称加类型兜底, 忽略大小写建立名次与下载量映射
	$hotByZip = array();
	$hotByKey = array();
	$rank = 0;
	foreach ($hotData as $hot) {
		if (!is_array($hot) || !isset($hot['name']) || $hot['name']==='') {
			continue;
		}
		$entry = array(
			'rank' => $rank,
			'downloads' => isset($hot['downloads']) ? (int)$hot['downloads'] : 0
		);
		$zipKey = strtolower(trim((string)(isset($hot['zip']) ? $hot['zip'] : '')));
		if ($zipKey !== '' && !isset($hotByZip[$zipKey])) {
			$hotByZip[$zipKey] = $entry;
		}
		$nameKey = strtolower($hot['name']).'|'.(string)(isset($hot['type']) ? $hot['type'] : '');
		if (!isset($hotByKey[$nameKey])) {
			$hotByKey[$nameKey] = $entry;
		}
		$rank++;
	}

	//统一整理插件与主题数据
	$items = array();
	foreach ($pluginData as $plugin) {
		foreach (array('pluginName','desc','version','pluginUrl','zipFile') as $field) {
			$plugin[$field] = html_entity_decode($plugin[$field], ENT_QUOTES, 'UTF-8');
		}
		$author = html_entity_decode(strip_tags($plugin['authorHtml']), ENT_QUOTES, 'UTF-8');
		$infos = $this->getLocalInfos($plugin['pluginName']);
		$installed = $infos && $infos[0]==$author;
		//作者键: 多作者按下划线连接, 与加速包名及适配版本数据一致
		$authors = preg_split('/(,|&)/',$author);
		foreach ($authors as $key=>$val) {
			$authors[$key] = trim($val);
		}
		$authorKey = implode('_',$authors);
		$items[] = array(
			'type' => 'plugin',
			'name' => $plugin['pluginName'],
			'desc' => $plugin['desc'],
			'version' => $plugin['version'],
			'authorHtml' => $plugin['authorHtml'],
			'author' => $author,
			'authorKey' => $authorKey,
			'require' => isset($verByKey[$plugin['pluginName'].'_'.$authorKey]) ? $verByKey[$plugin['pluginName'].'_'.$authorKey] : '',
			'mark' => $plugin['mark'],
			'docUrl' => $plugin['pluginUrl'],
			'zipFile' => $plugin['zipFile'],
			'themeDir' => '',
			'repoPath' => '',
			'installed' => $installed,
			'active' => in_array($plugin['pluginName'], $activatedPlugins),
			'localVersion' => $infos ? $infos[1] : '',
			'update' => $installed && ($plugin['pluginName']==='TeStore' ? version_compare($plugin['version'], $infos[1], '>') : $infos[1]<$plugin['version'])
		);
	}
	foreach ($themeData as $theme) {
		foreach (array('themeName','desc','version','themeUrl','zipFile') as $field) {
			$theme[$field] = html_entity_decode($theme[$field], ENT_QUOTES, 'UTF-8');
		}
		$author = html_entity_decode(strip_tags($theme['authorHtml']), ENT_QUOTES, 'UTF-8');
		$items[] = array(
			'type' => 'theme',
			'name' => $theme['themeName'],
			'desc' => $theme['desc'],
			'version' => $theme['version'],
			'authorHtml' => $theme['authorHtml'],
			'author' => $author,
			'require' => '',
			'mark' => $theme['mark'],
			'docUrl' => $theme['themeUrl'],
			'zipFile' => $theme['zipFile'],
			'themeDir' => $theme['themeDir'],
			'repoPath' => $theme['repoPath'],
			'installed' => in_array($theme['themeDir'],$installedThemes),
			'update' => false
		);
	}

	//关键词筛选
	$filtered = array();
	foreach ($items as $item) {
		if (!$keywords || false!==stripos($item['name'],$keywords) || false!==stripos($item['desc'],$keywords) || false!==stripos($item['author'],$keywords)) {
			$filtered[] = $item;
		}
	}

	//类型与已安装筛选
	if ($group=='plugin' || $group=='theme' || $group=='installed') {
		$grouped = array();
		foreach ($filtered as $item) {
			if ($group=='plugin' && $item['type']=='plugin') {
				$grouped[] = $item;
			} elseif ($group=='theme' && $item['type']=='theme') {
				$grouped[] = $item;
			} elseif ($group=='installed' && $item['installed']) {
				$grouped[] = $item;
			}
		}
		$filtered = $grouped;
	}

	//热门推荐区: 榜单名次排序取前八, 仅在无筛选条件时展示
	$hotItems = array();
	if (!$keywords && !$group) {
		$matched = array();
		foreach ($items as $item) {
			$hot = null;
			$zipKey = strtolower(trim((string)(isset($item['zipFile']) ? $item['zipFile'] : '')));
			if ($zipKey !== '' && isset($hotByZip[$zipKey])) {
				$hot = $hotByZip[$zipKey];
			} else {
				$nameKey = strtolower($item['name']).'|'.$item['type'];
				$hot = isset($hotByKey[$nameKey]) ? $hotByKey[$nameKey] : null;
			}
			if ($hot) {
				$item['downloads'] = $hot['downloads'];
				$item['rank'] = $hot['rank'];
				$matched[] = $item;
			}
		}
		usort($matched, function($a,$b){ return $a['rank'] - $b['rank']; });
		$hotItems = array_slice($matched, 0, 8);
	}

	//资源标记和操作在两种布局中共用
	$renderItem = function($item) use ($storeUrl,$isTable) {
		$name = htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8');
		$desc = htmlspecialchars($item['desc'], ENT_QUOTES, 'UTF-8');
		$authorHtml = $this->sanitizeAuthorHtml($item['authorHtml']);
		$mark = $item['mark'];
		$isTheme = ($item['type']=='theme');
		$id = htmlspecialchars($isTheme ? 'theme-'.$item['themeDir'] : 'plugin-'.$item['name'], ENT_QUOTES, 'UTF-8');
		//当前 Typecho 版本低于插件要求: 标记并停用安装与升级
		$require = $item['require'] && version_compare(Typecho_Common::VERSION,$item['require'],'<');
		$typeBadge = $isTheme ? _t('主题') : _t('插件');
		//文档链接
		if ($isTheme) {
			$url = $item['docUrl'] ? $item['docUrl'] : '#';
			$tefans = $item['repoPath'] ? false : true;
		} else {
			$url = $item['docUrl'];
			$tefans = in_array($mark,array('Download','N/A','Special'));
			$url = $url ? ($tefans ? (strpos($url,'typecho-fans') ? 'https://github.com'.$url : 'https://github.com/typecho-fans/plugins/blob/master/'.$url) : $url) : '#';
		}
		$url = $this->sanitizeUrl($url);
		$url = $url ? $url : '#';
		$badge = '<span class="testore-type testore-type-'.($isTheme ? 'theme' : 'plugin').'">'.$typeBadge.'</span>';
		$hot = '';
		if (isset($item['downloads']) && $item['downloads']) {
			$hot = '<span class="testore-hot" title="'._t('历史下载量').'">&#8681; '.number_format($item['downloads']).'</span>';
		}
		//版本要求徽标: 与类型徽标同系列, 悬停显示当前 Typecho 版本
		$requireBadge = '';
		if ($require) {
				$requireBadge = '<span class="testore-require" title="'.htmlspecialchars(_t('当前 Typecho %s，需 %s+ 方可安装',Typecho_Common::VERSION,$item['require']), ENT_QUOTES, 'UTF-8').'">'.htmlspecialchars(_t('需 Typecho %s+',$item['require']), ENT_QUOTES, 'UTF-8').'</span>';
		}
			$title = '<a rel="external noopener" href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'" title="'.htmlspecialchars(_t('点击查看详情'), ENT_QUOTES, 'UTF-8').'"'.($url!=='#' ? ' target="_blank"' : '').'>'.$name.'</a>';
		if ($tefans) {
			$title .= ' <a href="http://typecho-fans.github.io" title="'._t('Typecho-Fans社区维护版').'" target="_blank"><img src="'.htmlspecialchars(Typecho_Common::url('TeStore/views/tf.svg',$this->options->pluginUrl), ENT_QUOTES, 'UTF-8').'" alt="typecho-fans"/></a>';
		}
		if ($mark=='N/A' || $mark=='不可用') {
			$title .= ' <img src="'.htmlspecialchars(Typecho_Common::url('TeStore/views/na.svg',$this->options->pluginUrl), ENT_QUOTES, 'UTF-8').'" title="'._t('已失效或版本过旧').'" alt="n/a"/>';
		} elseif ($mark=='Special' || $mark=='特殊') {
			$title .= ' <img src="'.htmlspecialchars(Typecho_Common::url('TeStore/views/sp.svg',$this->options->pluginUrl), ENT_QUOTES, 'UTF-8').'" title="'._t('安装用法特殊请先阅读文档').'" alt="special"/>';
			if ($isTheme) {
				$title .= ' <span class="warning">'._t('需配套插件').'</span>';
			}
		}
		$actions = '';
		if ($isTheme) {
			if ($item['installed']) {
				$actions .= '<button type="button" class="btn btn-xs" disabled="disabled">'._t('已安装').'</button>';
			} else {
					$actions .= '<form id="operation" action="'.htmlspecialchars($storeUrl.'theme-install?theme='.rawurlencode($item['themeDir']), ENT_QUOTES, 'UTF-8').'" method="post" enctype="application/x-www-form-urlencoded">';
				$actions .= '<button type="submit" class="btn btn-xs primary" data-name="'.$name.'" data-kind="'._t('主题').'">'._t('安装').'</button></form>';
			}
		} else {
			$uninstall = $item['installed'] && !$item['update'];
			if (!$uninstall && $require) {
				//表格布局操作栏空间有限, 以徽标代替置灰按钮
					$actions .= $isTable ? $requireBadge : '<button type="button" class="btn btn-xs" disabled="disabled">'.htmlspecialchars(_t('需 Typecho %s+',$item['require']), ENT_QUOTES, 'UTF-8').'</button>';
			} else {
					$installQuery = 'plugin='.rawurlencode($item['name']).'&author='.rawurlencode($item['authorKey']).'&zip='.rawurlencode($item['zipFile']);
					$actionUrl = $storeUrl.($uninstall ? 'uninstall?plugin='.rawurlencode($item['name']) : 'install?'.$installQuery);
					$actions .= '<form id="operation" action="'.htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8').'" method="post" enctype="application/x-www-form-urlencoded"'.($uninstall ? ' data-install="'.htmlspecialchars($storeUrl.'install?'.$installQuery, ENT_QUOTES, 'UTF-8').'"' : '').'>';
				$actions .= '<button type="submit" class="btn btn-xs '.($uninstall ? 'btn-warn' : ($item['update'] ? 'testore-btn-update' : 'primary')).'" data-name="'.$name.'"'.($item['update'] && $item['active'] ? ' data-active="1"' : '').'>'.($uninstall ? _t('删除') : ($item['update'] ? _t('升级') : _t('安装'))).'</button></form>';
			}
		}
			$version = htmlspecialchars($item['version'] ? $item['version'] : '--', ENT_QUOTES, 'UTF-8');
		//新版本图标: 跟在版本号后面, 悬停显示市场版本与本地版本
			$updateIcon = $item['update'] ? ' <img class="testore-update" src="'.htmlspecialchars(Typecho_Common::url('TeStore/views/up.svg',$this->options->pluginUrl), ENT_QUOTES, 'UTF-8').'" title="'.htmlspecialchars(_t('有新版本 %s（当前 %s）',$item['version'],$item['localVersion']), ENT_QUOTES, 'UTF-8').'" alt="update"/>' : '';
		if ($isTable) {
			return '<tr id="'.$id.'">'
				.'<td class="testore-table-name">'.$title.($hot ? ' '.$hot : '').'</td><td class="testore-table-type">'.$badge.'</td><td class="testore-table-description">'.$desc.'</td>'
				.'<td class="testore-table-version">'.$version.$updateIcon.'</td><td class="testore-table-author">'.$authorHtml.'</td><td class="testore-table-actions">'.$actions.'</td></tr>';
		}
		return '<div class="testore-card" id="'.$id.'">'
			.'<div class="testore-card-head">'.$badge.$hot.$requireBadge.'</div>'
			.'<h3 class="testore-card-name">'.$title.'</h3>'
			.'<p class="testore-card-desc">'.$desc.'</p>'
			.'<div class="testore-card-meta"><span>'._t('版本').' '.$version.$updateIcon.'</span><span class="testore-card-author">'.$authorHtml.'</span></div>'
			.'<div class="testore-card-actions">'.$actions.'</div></div>';
	};

	$renderList = function($items) use ($isTable,$renderItem) {
		if ($isTable) { ?>
			<div class="typecho-table-wrap">
				<table class="typecho-list-table">
					<thead><tr>
						<th class="testore-table-name"><?php _e('名称 (文档链接)'); ?></th>
						<th class="testore-table-type"><?php _e('类型'); ?></th>
						<th class="testore-table-description"><?php _e('简介'); ?></th>
						<th class="testore-table-version"><?php _e('版本'); ?></th>
						<th class="testore-table-author"><?php _e('作者 (主页)'); ?></th>
						<th class="testore-table-actions"><?php _e('操作'); ?></th>
					</tr></thead>
					<tbody><?php foreach ($items as $item) echo $renderItem($item); ?></tbody>
				</table>
			</div>
		<?php } else { ?>
			<div class="testore-cards">
				<?php foreach ($items as $item) echo $renderItem($item); ?>
			</div>
		<?php }
	};

	//处理分页
	$chunked = array_chunk($filtered,20);
		$pageIndex = $page && isset($chunked[(int)$page-1]) ? (int)$page-1 : 0;
		$nav = $filtered ? new Typecho_Widget_Helper_PageNavigator_Box(count($filtered),$pageIndex+1,20,
			$storeUrl.'market?'.($keywords ? 'keywords='.rawurlencode($keywords).'&' : '').($group ? 'group='.rawurlencode($group).'&' : '').'page={page}') : NULL;
?>
				<div class="typecho-list-operate clearfix" style="margin-top:<?php echo version_compare(Typecho_Common::VERSION,'1.3','>=') ? '1.5em' : '0'; ?>;">
					<ul class="typecho-option-tabs fix">
						<li<?php if (!$group) : ?> class="current"<?php endif; ?>><a href="<?php echo htmlspecialchars($storeUrl.'market', ENT_QUOTES, 'UTF-8'); ?>"><?php _e('全部'); ?></a></li>
						<li<?php if ($group=='plugin') : ?> class="current"<?php endif; ?>><a href="<?php echo htmlspecialchars($storeUrl.'market?group=plugin', ENT_QUOTES, 'UTF-8'); ?>"><?php _e('插件'); ?></a></li>
						<li<?php if ($group=='theme') : ?> class="current"<?php endif; ?>><a href="<?php echo htmlspecialchars($storeUrl.'market?group=theme', ENT_QUOTES, 'UTF-8'); ?>"><?php _e('主题'); ?></a></li>
						<li<?php if ($group=='installed') : ?> class="current"<?php endif; ?>><a href="<?php echo htmlspecialchars($storeUrl.'market?group=installed', ENT_QUOTES, 'UTF-8'); ?>"><?php _e('已安装'); ?></a></li>
					</ul>
					<form method="get" class="search" role="search">
						<?php if ($keywords) : ?>
						<a href="<?php echo htmlspecialchars($storeUrl.'market'.($group ? '?group='.rawurlencode($group) : ''), ENT_QUOTES, 'UTF-8'); ?>"><?php _e('&laquo; 取消筛选'); ?></a>
						<?php endif; ?>
						<button type="button" class="testore-style-toggle" data-style="<?php echo $toggleStyle; ?>"><?php echo $toggleLabel; ?></button>
						<input type="text" class="text-s" placeholder="<?php _e('搜索插件、主题或作者'); ?>" value="<?php echo htmlspecialchars($keywords, ENT_QUOTES, 'UTF-8'); ?>" name="keywords" />
						<input type="hidden" value="<?php echo htmlspecialchars($group, ENT_QUOTES, 'UTF-8'); ?>" name="group" />
						<button type="submit" class="btn btn-s"><?php _e('筛选'); ?></button>
					</form>
				</div>

				<?php if ($hotItems) : ?>
				<h3 class="testore-section-title"><?php _e('热门推荐'); ?></h3>
				<?php $renderList($hotItems); ?>
				<h3 class="testore-section-title"><?php _e('全部资源'); ?></h3>
				<?php endif; ?>
				<?php if ($chunked) :
					$renderList($chunked[$pageIndex]);
				elseif ($keywords || $group) : ?>
				<p class="list-notice testore-empty"><?php _e('没有找到符合要求的资源。'); ?></p>
				<?php else : ?>
				<p class="list-notice testore-empty"><?php _e('未成功读取资源信息，请检查%s来源设置%s后重试。','<a href="'.$this->options->adminUrl .'options-plugin.php?config=TeStore">','</a>'); ?></p>
				<?php endif; ?>

				<?php if ($chunked) : ?>
				<div class="typecho-list-operate clearfix">
					<div class="operate">
						<?php if ($group!='theme') : ?>
						<a rel="external noopener" class="tflink" href="https://github.com/typecho-fans/plugins/blob/master/TESTORE.md" target="_blank"><?php _e('我要添加插件信息'); ?> <i class="i-exlink"></i></a>
						<?php endif; ?>
						<?php if ($group!='plugin') : ?>
						<a rel="external noopener" class="tflink" href="https://github.com/typecho-fans/themes/blob/master/README.md" target="_blank"><?php _e('我要添加主题信息'); ?> <i class="i-exlink"></i></a>
						<?php endif; ?>
					</div>
					<ul class="typecho-pager">
						<?php $nav->render('&laquo;','&raquo;'); ?>
					</ul>
				</div>
				<?php endif;

} else {
include TYPEHO_ADMIN_PATH.'common.php';
$menu->title = _t('TE应用市场');
include TYPEHO_ADMIN_PATH.'header.php';
include TYPEHO_ADMIN_PATH.'menu.php';
?>
<main class="main">
	<div class="body container">
		<div class="typecho-page-title">
			<h2><?php echo $menu->title; ?></h2>
		</div>
		<div class="row typecho-page-main" role="main">
			<div class="col-mb-12">
				<ul class="typecho-option-tabs fix">
					<li class="current"><a href="<?php echo htmlspecialchars($storeUrl.'market', ENT_QUOTES, 'UTF-8'); ?>"><?php _e('商店'); ?></a></li>
					<li><a href="<?php $this->options->adminUrl('plugins.php'); ?>"><?php _e('插件管理'); ?></a></li>
					<li><a href="<?php $this->options->adminUrl('themes.php'); ?>"><?php _e('主题管理'); ?></a></li>
					<li><a href="<?php $this->options->adminUrl('options-plugin.php?config=TeStore'); ?>"><?php _e('设置'); ?></a></li>
					<li><a rel="external noopener" href="https://www.yzmb.me/archives/net/testore-for-typecho" title="<?php _e('查看应用市场主页说明'); ?>" target="_blank"><?php _e('帮助'); ?></a></li>
				</ul>
			</div>
			<div class="col-mb-12 typecho-list">

			</div>
		</div>
	</div>
</main>
<?php
include TYPEHO_ADMIN_PATH.'copyright.php';
include TYPEHO_ADMIN_PATH.'common-js.php';
include TYPEHO_ADMIN_PATH.'footer.php';
?>
<style type="text/css">
.typecho-list-table {
	width:100%;
	table-layout:fixed;
}
.typecho-list-table .testore-table-name {
	width:20%;
}
.typecho-list-table .testore-table-type {
	width:45px;
	white-space:nowrap;
}
.typecho-list-table .testore-table-version {
	width:110px;
	white-space:nowrap;
}
.typecho-list-table .testore-table-author {
	width:20%;
}
.typecho-list-table .testore-table-actions {
	width:10%;
}
.typecho-list-table .testore-hot {
	float:none;
	white-space:nowrap;
}
.typecho-list-table img {
	margin-bottom:-1px;
}
.list-notice {
	text-align:center;
}
.tflink {
	padding-top:1px;
}
.tflink img {
	margin:0 4px -3px;
}
.testore-cards {
	display:grid;
	grid-template-columns:repeat(auto-fill,minmax(250px,1fr));
	gap:16px;
}
.testore-card {
	background:#fff;
	border:1px solid #e0e0e0;
	border-radius:4px;
	padding:12px 14px;
	display:flex;
	flex-direction:column;
	box-shadow:0 1px 2px rgba(0,0,0,.04);
}
.testore-card-head {
	margin-bottom:6px;
	line-height:1;
	display:flex;
	align-items:center;
	flex-wrap:wrap;
	gap:4px 6px;
}
.testore-card-head .testore-hot {
	float:none;
	margin-left:auto;
}
.testore-require {
	display:inline-block;
	font-size:.85em;
	line-height:1.5;
	padding:0 7px;
	border-radius:3px;
	border:1px solid #e8b4b4;
	background:#fbeff0;
	color:#c9302c;
	white-space:nowrap;
}
.testore-type {
	display:inline-block;
	font-size:.85em;
	line-height:1.5;
	padding:0 8px;
	border-radius:3px;
	color:#fff;
}
.testore-type-plugin {
	background:#6f9fc8;
}
.testore-type-theme {
	background:#7bab68;
}
.testore-hot {
	float:right;
	color:#c9771e;
	font-weight:bold;
}
.testore-card-name {
	margin:2px 0 6px;
	font-size:1.15em;
	line-height:1.6;
	word-break:break-all;
}
.testore-card-name img {
	margin-bottom:-2px;
}
.testore-card-desc {
	color:#666;
	margin-bottom:8px;
	min-height:2.6em;
	overflow:hidden;
}
.testore-card-meta {
	color:#999;
	font-size:.9em;
	display:flex;
	justify-content:space-between;
	margin-bottom:10px;
	gap:8px;
}
.testore-card-actions {
	margin-top:auto;
}
.testore-card-actions form {
	display:inline-block;
	margin-right:8px;
	margin-bottom:0;
}
.testore-btn-update {
	background:#e8891c;
	border-color:#d97a0e;
	color:#fff;
}
.testore-btn-update:hover,
.testore-btn-update:active {
	background:#d97a0e;
	border-color:#c86d05;
	color:#fff;
}
.testore-update {
	width:14px;
	height:14px;
	margin:0 0 -2px 4px;
}
.testore-section-title {
	border-bottom:2px solid #e0e0e0;
	padding-bottom:6px;
	margin:18px 0 14px;
}
.testore-empty {
	text-align:center;
	color:#999;
	padding:20px 0;
	grid-column:1 / -1;
}
.testore-ajax-notice {
	text-align:center;
	padding:30px 0;
}
.testore-style-toggle {
	display:inline-block;
	margin-right:6px;
	padding:4px 12px;
	border:1px solid #d0d0d0;
	border-radius:3px;
	background:#f9f9f9;
	color:#666;
	font-size:.9em;
	line-height:1.6;
	text-decoration:none;
	vertical-align:middle;
	white-space:nowrap;
}
.testore-style-toggle:hover {
	border-color:#467b96;
	color:#467b96;
	text-decoration:none;
}
.testore-style-toggle:active {
	background:#467b96;
	border-color:#467b96;
	color:#fff;
}
.testore-toast {
	position:fixed;
	top:40px;
	left:50%;
	transform:translateX(-50%);
	z-index:9999;
	padding:10px 18px;
	border-radius:4px;
	color:#fff;
	background:#666;
	box-shadow:0 2px 8px rgba(0,0,0,.2);
}
.testore-toast-ok { background:#2ea44f; }
.testore-toast-fail { background:#d9534f; }
@media screen and (max-width:500px) {
	.btn-xs {font-size:1.1em;}
	.testore-cards {grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px;}
	.testore-card-meta {flex-direction:column;gap:2px;}
}
</style>
<script type="text/javascript">
$(function(){
	var list = $('.typecho-list'),
		pretag = '<div class="testore-ajax-notice">',
		suftag = '</div>';

	//记住样式并按当前地址重新加载
	list.on('click', '.testore-style-toggle', function() {
		var style = $(this).attr('data-style');

		document.cookie = 'testore_style=' + style + '; path=/; max-age=31536000; samesite=Lax';
		window.location.reload();
	});

	//轻提示: 操作结果就地呈现, 全程免跳转刷新
	var toast = function(msg, ok) {
		var tag = $('<div class="testore-toast ' + (ok ? 'testore-toast-ok' : 'testore-toast-fail') + '"></div>').text(msg).appendTo(document.body);
		setTimeout(function(){ tag.fadeOut(300, function(){ tag.remove(); }); }, 3200);
	};

	//把加载图标还原为操作按钮
	var restoreBtn = function() {
		list.find('img[alt="loading"]').each(function(){
			$(this).replaceWith($(this).data('origin'));
		});
	};

	//列表加载与操作回执均走ajax, 空请求带非空data以发送表单Content-Type(jQuery 对空对象省略该头部), 适应默认配置的PHP 5.6主机
	var loadList = function(first) {
		$.ajax({
			type:'post',
			data:{_:1},
				url:<?php echo json_encode($this->security->getTokenUrl(Typecho_Common::url(__TYPECHO_ADMIN_DIR__.'te-store/market?action=loadhome&keywords='.rawurlencode($keywords).'&group='.rawurlencode($group).'&page='.rawurlencode($page), $this->options->index)), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>,
			beforeSend:function(){
				if (first) {
					list.html(pretag + '<span class="loading">... <?php _e('资源列表加载中... 开启缓存或使用代理可减少读取耗时。'); ?></span>' + suftag);
				}
			},
			error:function(){
				if (first) {
					list.html(pretag + '<?php _e('资源列表加载失败，请刷新页面重试。'); ?>' + suftag);
				} else {
				toast('<?php _e('列表刷新失败'); ?>', false);
				}
			},
			success:function(content){
				list.html(content);
				var op = $('form#operation');
				//附加准确token
				op.each(function(){
					var form = $(this),
						action = form.attr('action');
					form.attr('action',action + '&_=<?php echo $security->getToken($request->getRequestUrl()); ?>');
				});
			}
		});
	};

	//升级流程: 先请求启用新版, 自身升级转入助手页面, 其余插件写回原有设置后就地提示
	var upgrade = function(data) {
		var enable = $.post(data.activateUrl, {_:1});
		if (data.restoreUrl) {
			enable.always(function(){
				$.post(data.restoreUrl, {_:1}).done(function(result){
					toast(result && result.msg ? result.msg : '<?php _e('操作完成'); ?>', result && result.ok);
				}).fail(function(){
					toast('<?php _e('操作请求失败，请重试'); ?>', false);
				}).always(function(){
					restoreBtn();
					loadList(false);
				});
			});
			return;
		}
		enable.done(function(){
			$.post(data.checkUrl, {_:1}).done(function(status){
				window.location.assign(status && status.ok ? data.redirect : data.pluginsUrl);
			}).fail(function(){
				window.location.assign(data.pluginsUrl);
			});
		}).fail(function(){
			window.location.assign(data.pluginsUrl);
		});
	};

	//操作表单统一ajax提交, 读取JSON回执后弹轻提示并静默重拉列表
	list.on('submit','form#operation',function(e){
		e.preventDefault();
		var btn = $(this).children('button'),
			kind = btn.data('kind') ? btn.data('kind') : '<?php _e('插件'); ?>',
			tip = '<?php _e('确定'); ?>' + btn.text() + kind + ' ' + btn.data('name') + ' <?php _e('吗？'); ?>';
		//升级已启用插件: 提示自动停用启用、设置写回与中途关闭页面的后果
		if (btn.data('active')) {
			tip += '\n<?php _e('将自动停用并重新启用，完成后自动写回原有设置。若中途关闭页面，插件设置可能丢失，请到插件管理页手动启用并检查设置。'); ?>';
		}
		if (!confirm(tip)) {
			return false;
		}
		//替换加载图标, 记住原按钮以便回执时还原
		btn.replaceWith($('<img src="<?php $options->adminUrl('img/ajax-loader.gif');?>" title="<?php _e('正在'); ?>' + btn.text() + '..." alt="loading"/>').data('origin', btn));
		var form = $(this);
		$.post(form.attr('action'), {_:1}, function(data){
			//自身升级与已启用插件升级: 文件就位后进入后续请求
			if (data && data.ok && data.activateUrl) {
				upgrade(data);
				return;
			}
			toast(data && data.msg ? data.msg : '<?php _e('操作完成'); ?>', data && data.ok);
			//安装或卸载成功后按最新状态还原按钮
			if (data && data.ok) {
				var action = form.attr('action');
				if (action.indexOf('theme-install?') > -1) {
					form.replaceWith($('<button type="button" class="btn btn-xs" disabled="disabled"></button>').text('<?php _e('已安装'); ?>'));
				} else if (action.indexOf('/install?') > -1) {
					//卸载地址只保留插件名和token
					form.attr('action', action.split('&').filter(function(part, i){
						return i == 0 || part.indexOf('_=') === 0;
					}).join('&').replace('/install?', '/uninstall?'));
					btn.addClass('btn-warn').removeClass('primary').text('<?php _e('删除'); ?>');
				} else if (action.indexOf('/uninstall?') > -1) {
					//安装地址沿用当前token
					form.attr('action', form.data('install') + '&' + action.split('&').filter(function(part){
						return part.indexOf('_=') === 0;
					}).join('&'));
					btn.addClass('primary').removeClass('btn-warn').text('<?php _e('安装'); ?>');
				}
			}
			restoreBtn();
			loadList(false);
		}).fail(function(){
			toast('<?php _e('操作请求失败，请重试'); ?>', false);
			restoreBtn();
			loadList(false);
		});
		return false;
	});

	loadList(true);
});
</script>
<?php
}
