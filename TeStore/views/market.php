<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

$storeUrl = Typecho_Common::url(__TYPECHO_ADMIN_DIR__.'te-store/',$this->options->index);
$keywords = htmlspecialchars($this->request->keywords ?? "");
$group = htmlspecialchars($this->request->group ?? "");
$page = htmlspecialchars($this->request->page ?? "");
$tab = htmlspecialchars($this->request->tab ?? "");
define('TYPEHO_ADMIN_PATH',__TYPECHO_ROOT_DIR__.__TYPECHO_ADMIN_DIR__);

//异步加载首页推荐与混合资源卡片
if ($this->request->is('action=loadhome')) {
	$this->security->protect();

	$pluginData = $this->getPluginData();
	$themeData = $this->getThemeData();
	$hotData = $this->getHotData();
	$installedThemes = $this->getLocalThemes();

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
		$zipKey = strtolower(trim((string)($hot['zip'] ?? '')));
		if ($zipKey !== '' && !isset($hotByZip[$zipKey])) {
			$hotByZip[$zipKey] = $entry;
		}
		$nameKey = strtolower($hot['name']).'|'.(string)($hot['type'] ?? '');
		if (!isset($hotByKey[$nameKey])) {
			$hotByKey[$nameKey] = $entry;
		}
		$rank++;
	}

	//插件与主题统一整理为卡片条目
	$items = array();
	foreach ($pluginData as $plugin) {
		$author = htmlspecialchars_decode(strip_tags($plugin['authorHtml']));
		$infos = $this->getLocalInfos($plugin['pluginName']);
		$installed = $infos && $infos[0]==$author;
		$items[] = array(
			'type' => 'plugin',
			'name' => $plugin['pluginName'],
			'desc' => $plugin['desc'],
			'version' => $plugin['version'],
			'authorHtml' => $plugin['authorHtml'],
			'author' => $author,
			'mark' => $plugin['mark'],
			'docUrl' => $plugin['pluginUrl'],
			'zipFile' => $plugin['zipFile'],
			'themeDir' => '',
			'repoPath' => '',
			'installed' => $installed,
			'update' => $installed && $infos[1]<$plugin['version']
		);
	}
	foreach ($themeData as $theme) {
		$author = htmlspecialchars_decode(strip_tags($theme['authorHtml']));
		$items[] = array(
			'type' => 'theme',
			'name' => $theme['themeName'],
			'desc' => $theme['desc'],
			'version' => $theme['version'],
			'authorHtml' => $theme['authorHtml'],
			'author' => $author,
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
			$zipKey = strtolower(trim((string)($item['zipFile'] ?? '')));
			if ($zipKey !== '' && isset($hotByZip[$zipKey])) {
				$hot = $hotByZip[$zipKey];
			} else {
				$nameKey = strtolower($item['name']).'|'.$item['type'];
				$hot = $hotByKey[$nameKey] ?? null;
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

	//卡片渲染: 类型徽标、热度、状态标记与操作按钮
	$renderCard = function($item) use ($storeUrl) {
		$name = $item['name'];
		$mark = $item['mark'];
		$isTheme = ($item['type']=='theme');
		$id = $isTheme ? 'theme-'.$item['themeDir'] : 'plugin-'.$name;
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
		$html = '<div class="testore-card" id="'.$id.'">';
		$html .= '<div class="testore-card-head"><span class="testore-type testore-type-'.($isTheme ? 'theme' : 'plugin').'">'.$typeBadge.'</span>';
		if (isset($item['downloads']) && $item['downloads']) {
			$html .= '<span class="testore-hot" title="'._t('历史下载量').'">&#8681; '.number_format($item['downloads']).'</span>';
		}
		$html .= '</div>';
		$html .= '<h3 class="testore-card-name"><a rel="external noopener" href="'.$url.'" title="'._t('点击查看详情').'"'.($url!=='#' ? ' target="_blank"' : '').'>'.$name.'</a>';
		if ($tefans) {
			$html .= ' <a href="http://typecho-fans.github.io" title="'._t('Typecho-Fans社区维护版').'" target="_blank"><img src="'.Typecho_Common::url('TeStore/views/tf.svg',$this->options->pluginUrl).'" alt="typecho-fans"/></a>';
		}
		if ($mark=='N/A' || $mark=='不可用') {
			$html .= ' <img src="'.Typecho_Common::url('TeStore/views/na.svg',$this->options->pluginUrl).'" title="'._t('已失效或版本过旧').'" alt="n/a"/>';
		} elseif ($mark=='Special' || $mark=='特殊') {
			$html .= ' <img src="'.Typecho_Common::url('TeStore/views/sp.svg',$this->options->pluginUrl).'" title="'._t('安装用法特殊请先阅读文档').'" alt="special"/>';
			if ($isTheme) {
				$html .= ' <span class="warning">'._t('需配套插件').'</span>';
			}
		}
		$html .= '</h3>';
		$html .= '<p class="testore-card-desc">'.$item['desc'].'</p>';
		$html .= '<div class="testore-card-meta"><span>'._t('版本').' '.($item['version'] ? $item['version'] : '--').'</span><span class="testore-card-author">'.$item['authorHtml'].'</span></div>';
		$html .= '<div class="testore-card-actions">';
		if ($isTheme) {
			if ($item['installed']) {
				$html .= '<button type="button" class="btn btn-xs" disabled="disabled">'._t('已安装').'</button>';
			} else {
				$html .= '<form id="operation" action="'.$storeUrl.'theme-install?theme='.rawurlencode($item['themeDir']).'" method="post" enctype="application/x-www-form-urlencoded">';
				$html .= '<button type="submit" class="btn btn-xs primary" data-name="'.$name.'" data-kind="'._t('主题').'">'._t('安装').'</button></form>';
			}
		} else {
			$uninstall = $item['installed'] && !$item['update'];
			$authors = preg_split('/(,|&)/',$item['author']);
			foreach ($authors as $key=>$val) {
				$authors[$key] = trim($val);
			}
			$html .= '<form id="operation" action="'.$storeUrl.($uninstall ? 'uninstall' : 'install').'?plugin='.$name.($uninstall ? '' : '&author='.implode('_',$authors).'&zip='.$item['zipFile']).'" method="post" enctype="application/x-www-form-urlencoded">';
			$html .= '<button type="submit" class="btn btn-xs '.($uninstall ? 'btn-warn' : 'primary').'" data-name="'.$name.'">'.($uninstall ? _t('删除') : ($item['update'] ? _t('升级') : _t('安装'))).'</button></form>';
			if ($item['update']) {
				$html .= '<span class="error testore-update">'._t('有新版本！').'</span>';
			}
		}
		$html .= '</div></div>';
		return $html;
	};

	//处理分页
	$chunked = array_chunk($filtered,20);
	$page = $page && isset($chunked[$page-1]) ? $page-1 : 0;
	$nav = $filtered ? new Typecho_Widget_Helper_PageNavigator_Box(count($filtered),$page+1,20,
		$storeUrl.'market?tab=home&'.($keywords ? 'keywords='.$keywords.'&' : '').($group ? 'group='.$group.'&' : '').'page={page}') : NULL;
?>
				<div class="typecho-list-operate clearfix" style="margin-top:0;">
					<ul class="typecho-option-tabs fix">
						<li<?php if (!$group) : ?> class="current"<?php endif; ?>><a href="<?php echo $storeUrl.'market'; ?>"><?php _e('全部'); ?></a></li>
						<li<?php if ($group=='plugin') : ?> class="current"<?php endif; ?>><a href="<?php echo $storeUrl.'market?group=plugin'; ?>"><?php _e('插件'); ?></a></li>
						<li<?php if ($group=='theme') : ?> class="current"<?php endif; ?>><a href="<?php echo $storeUrl.'market?group=theme'; ?>"><?php _e('主题'); ?></a></li>
						<li<?php if ($group=='installed') : ?> class="current"<?php endif; ?>><a href="<?php echo $storeUrl.'market?group=installed'; ?>"><?php _e('已安装'); ?></a></li>
					</ul>
					<form method="get">
						<div class="search" role="search">
							<?php if ($keywords) : ?>
							<a href="<?php echo $storeUrl.'market'.($group ? '?group='.$group : ''); ?>"><?php _e('&laquo; 取消筛选'); ?></a>
							<?php endif; ?>
							<input type="text" class="text-s" placeholder="<?php _e('搜索插件、主题或作者'); ?>" value="<?php echo htmlspecialchars($keywords); ?>" name="keywords" />
							<input type="hidden" value="home" name="tab" />
							<input type="hidden" value="<?php echo htmlspecialchars($group); ?>" name="group" />
							<button type="submit" class="btn btn-s"><?php _e('筛选'); ?></button>
						</div>
					</form>
				</div>

				<?php if ($hotItems) : ?>
				<h3 class="testore-section-title"><?php _e('热门推荐'); ?></h3>
				<div class="testore-cards">
					<?php foreach ($hotItems as $item) : echo $renderCard($item); endforeach; ?>
				</div>
				<h3 class="testore-section-title"><?php _e('全部资源'); ?></h3>
				<?php endif; ?>
				<div class="testore-cards">
					<?php if ($chunked) :
					foreach ($chunked[$page] as $item) : echo $renderCard($item); endforeach;
					elseif ($keywords || $group) : ?>
					<p class="list-notice testore-empty"><?php _e('没有找到符合要求的资源。'); ?></p>
					<?php else : ?>
					<p class="list-notice testore-empty"><?php _e('未成功读取资源信息，请检查%s来源设置%s后重试。','<a href="'.$this->options->adminUrl .'options-plugin.php?config=TeStore">','</a>'); ?></p>
					<?php endif; ?>
				</div>

				<?php if ($chunked) : ?>
				<div class="typecho-list-operate clearfix">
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
//旧插件/主题页链接落到首页对应筛选
if ($tab=='plugins') {
	$group = $group ? $group : 'plugin';
} elseif ($tab=='themes') {
	$group = $group ? $group : 'theme';
}
$actionName = 'loadhome';
?>
<div class="main">
	<div class="body container">
		<div class="colgroup">
			<div class="typecho-page-title col-mb-12">
				<h2><?php echo $menu->title; ?></h2>
			</div>
		</div>
		<div class="row typecho-page-main" role="form">
			<div class="col-mb-12">
				<ul class="typecho-option-tabs fix">
					<li<?php if (!$tab || $tab=='home') : ?> class="current"<?php endif; ?>><a href="<?php echo $storeUrl.'market'; ?>"><?php _e('首页'); ?></a></li>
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
</div>
<?php
include TYPEHO_ADMIN_PATH.'copyright.php';
include TYPEHO_ADMIN_PATH.'common-js.php';
include TYPEHO_ADMIN_PATH.'footer.php';
?>
<style type="text/css">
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
.testore-update {
	margin-left:4px;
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

	//轻提示: 操作结果就地呈现, 全程免跳转刷新
	var toast = function(msg, ok) {
		var tag = $('<div class="testore-toast ' + (ok ? 'testore-toast-ok' : 'testore-toast-fail') + '"></div>').text(msg).appendTo(document.body);
		setTimeout(function(){ tag.fadeOut(300, function(){ tag.remove(); }); }, 3200);
	};

	//列表加载与操作回执均走ajax
	var loadList = function(first) {
		$.ajax({
			type:'post',
			url:'<?php $security->index(__TYPECHO_ADMIN_DIR__.'te-store/market?action='.$actionName.'&keywords='.$keywords.'&group='.$group.'&page='.$page); ?>',
			beforeSend:function(){
				if (first) {
					list.html(pretag + '<span class="loading"><?php _e('资源列表加载中... 开启缓存或使用代理可减少读取耗时。'); ?></span>' + suftag);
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

	//操作表单统一ajax提交, 读取JSON回执后弹轻提示并静默重拉列表
	list.on('submit','form#operation',function(e){
		e.preventDefault();
		var btn = $(this).children('button'),
			kind = btn.data('kind') ? btn.data('kind') : '<?php _e('插件'); ?>';
		if (!confirm('<?php _e('确定'); ?>' + btn.text() + kind + ' ' + btn.data('name') + ' <?php _e('吗？'); ?>')) {
			return false;
		}
		//替换加载图标
		btn.replaceWith('<img src="<?php $options->adminUrl('img/ajax-loader.gif');?>" title="<?php _e('正在'); ?>' + btn.text() + '..." alt="loading"/>');
		$.post($(this).attr('action'), function(data){
			toast(data && data.msg ? data.msg : '<?php _e('操作完成'); ?>', data && data.ok);
			loadList(false);
		}).fail(function(){
			toast('<?php _e('操作请求失败，请重试'); ?>', false);
			loadList(false);
		});
		return false;
	});

	loadList(true);
});
</script>
<?php
}
