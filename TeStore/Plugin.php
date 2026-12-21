<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;
/**
 * 读取Github上维护的专用表格实现应用市场各项功能
 *
 * @package TeStore
 * @author 羽中, zhulin3141, Ryan
 * @version 1.2.10
 * @link https://www.yzmb.me/archives/net/testore-for-typecho
 * @copyright Copyright (c) 2014-2020 Yuzhong Zheng (jzwalk)
 * @license MIT
 */
class TeStore_Plugin implements Typecho_Plugin_Interface
{
	/**
	 * 激活插件方法,如果激活失败,直接抛出异常
	 *
	 * @access public
	 * @return void
	 * @throws Typecho_Plugin_Exception
	 */
	public static function activate()
	{
		$tempDir = __TYPECHO_ROOT_DIR__.__TYPECHO_PLUGIN_DIR__.'/TeStore/.tmp';
		$dataDir = __TYPECHO_ROOT_DIR__.__TYPECHO_PLUGIN_DIR__.'/TeStore/data';

		if (!class_exists('ZipArchive')) {
			return _t('主机未安装ZipArchive扩展, 无法安装插件');
		}

		if (!is_dir($tempDir) && !@mkdir($tempDir)) {
			throw new Typecho_Plugin_Exception('无法创建临时目录.');
		}

		if(!self::testWrite($tempDir)){
			throw new Typecho_Plugin_Exception('.tmp目录没有写入权限');
		}

		Typecho_Plugin::factory('admin/menu.php')->navBar = array('TeStore_Plugin','render');
		Helper::addPanel(1,'TeStore/market.php',_t('TE应用市场'),_t('TE应用市场'),'administrator');
		Helper::addRoute('te-store_market',__TYPECHO_ADMIN_DIR__.'te-store/market','TeStore_Action','market');
		Helper::addRoute('te-store_install',__TYPECHO_ADMIN_DIR__.'te-store/install','TeStore_Action','install');
		Helper::addRoute('te-store_uninstall',__TYPECHO_ADMIN_DIR__.'te-store/uninstall','TeStore_Action','uninstall');
		Helper::addRoute('te-store_theme_install',__TYPECHO_ADMIN_DIR__.'te-store/theme-install','TeStore_Action','installTheme');
	}

	/**
	 * 禁用插件方法,如果禁用失败,直接抛出异常
	 *
	 * @static
	 * @access public
	 * @return void
	 * @throws Typecho_Plugin_Exception
	 */
	public static function deactivate()
	{
		Helper::removePanel(1,'TeStore/market.php');
		Helper::removeRoute('te-store_market');
		Helper::removeRoute('te-store_install');
		Helper::removeRoute('te-store_uninstall');
		Helper::removeRoute('te-store_theme_install');
	}

	/**
	 * 获取插件配置面板
	 *
	 * @access public
	 * @param Typecho_Widget_Helper_Form $form 配置面板
	 * @return void
	 */
	public static function config(Typecho_Widget_Helper_Form $form)
	{
		$settings = NULL;
		try {
			$settings = Helper::options()->plugin('TeStore');
		} catch (Exception $e) {
			// 首次启用时配置记录尚未创建，使用表单默认值。
		}
		$mirrorType = '';
		$mirrorEndpoint = 'https://cdn.jsdelivr.net';
		$mirrorCustom = '';

		if (isset($settings->mirror_type) || isset($settings->mirror_endpoint) || isset($settings->mirror_custom)) {
			$mirrorType = $settings->mirror_type;
			$mirrorEndpoint = isset($settings->mirror_endpoint) ? $settings->mirror_endpoint : $mirrorEndpoint;
			$mirrorCustom = isset($settings->mirror_custom) ? $settings->mirror_custom : '';
		} elseif (isset($settings->proxy) && $settings->proxy) {
			if ($settings->proxy === 'cdn.jsdelivr.net/gh') {
				$mirrorType = 'cdn';
			} elseif ($settings->proxy === 'jsd.onmicrosoft.cn/gh') {
				$mirrorType = 'cdn';
				$mirrorEndpoint = 'https://cdn.jsdmirror.cn';
			} else {
				$mirrorType = 'proxy';
				$mirrorEndpoint = 'custom';
				$mirrorCustom = rtrim($settings->proxy, '/');
			}
		}

		$source = new Typecho_Widget_Helper_Form_Element_Textarea('source',
		NULL,'https://github.com/typecho-fans/plugins/blob/master/TESTORE.md'.PHP_EOL.'https://github.com/typecho-fans/plugins/blob/master/README.md',_t('插件信息来源'),
		_t('应为可公开访问且包含符合本插件规定表格内容的页面地址, 每行一个, 默认: ').'<br/>
		<strong><a href="https://github.com/typecho-fans/plugins/blob/master/README.md">https://github.com/typecho-fans/plugins/blob/master/README.md</a> - <span class="warning">'._t('Typecho-Fans内部插件索引(社区维护版列表)').'</span><br/>
		<a href="https://github.com/typecho-fans/plugins/blob/master/TESTORE.md">https://github.com/typecho-fans/plugins/blob/master/TESTORE.md</a> - <span class="warning">'._t('Typecho-Fans外部插件登记表(TeStore专用)').'</span></strong><br/>
		'._t('以上Markdown语法文件在Github上由多人共同维护, 参与方式详见文件说明'));
		$source->addRule('required',_t('文件地址不能为空'));
		$form->addInput($source);

		$cache = new Typecho_Widget_Helper_Form_Element_Select('cache_time',
			array(
				'0'=>_t('不缓存'),
				'6'=>_t('6小时'),
				'12'=>_t('12小时'),
				'24'=>_t('1天'),
				'72'=>_t('3天'),
				'168'=>_t('1周')
			),
			'24',_t('数据缓存时限'),_t('设置本地缓存数据时间'));
		$form->addInput($cache);

		$mirrorTypeInput = new Typecho_Widget_Helper_Form_Element_Radio('mirror_type',
			array(
				''=>_t('关闭'),
				'cdn'=>_t('jsDelivr兼容CDN'),
				'proxy'=>_t('URL前缀代理')
			),
			$mirrorType,_t('镜像类型'),_t('CDN仅加速GitHub仓库文件；URL前缀代理可加速所有HTTP(S)信息源和插件下载'));
		$form->addInput($mirrorTypeInput);

		$mirrorEndpointInput = new Typecho_Widget_Helper_Form_Element_Select('mirror_endpoint',
			array(
				'https://cdn.jsdelivr.net'=>_t('CDN - cdn.jsdelivr.net'),
				'https://gcore.jsdelivr.net'=>_t('CDN - gcore.jsdelivr.net'),
				'https://cdn.jsdmirror.cn'=>_t('CDN - cdn.jsdmirror.cn'),
				'https://cdn.jsdmirror.com'=>_t('CDN - cdn.jsdmirror.com'),
				'https://cdn.gh-proxy.org'=>_t('代理 - cdn.gh-proxy.org'),
				'https://v6.gh-proxy.org'=>_t('代理 - v6.gh-proxy.org'),
				'https://gh-proxy.com'=>_t('代理 - gh-proxy.com'),
				'https://gh.monlor.com'=>_t('代理 - gh.monlor.com'),
				'https://ghproxy.imciel.com'=>_t('代理 - ghproxy.imciel.com'),
				'https://ghproxy.xyz'=>_t('代理 - ghproxy.xyz'),
				'custom'=>_t('自定义地址')
			),
			$mirrorEndpoint,_t('镜像节点'),_t('请选择与镜像类型一致的节点；请求失败时自动回退原地址'));
		$form->addInput($mirrorEndpointInput);

		$mirrorCustomInput = new Typecho_Widget_Helper_Form_Element_Text('mirror_custom',
			NULL,$mirrorCustom,_t('自定义镜像地址'),_t('仅在镜像节点选择“自定义地址”时生效，必须使用HTTPS；CDN地址可带或不带/gh'));
		$form->addInput($mirrorCustomInput);

		// 保留旧字段供Typecho回填，保存时由configHandle移除。
		$form->addInput(new Typecho_Widget_Helper_Form_Element_Hidden('proxy', NULL, ''));

		$curl = new Typecho_Widget_Helper_Form_Element_Checkbox('curl',
		array(1=>'是'),0,	_t('cURL方式下载'),_t('默认方式无效时可尝试'));
		$form->addInput($curl);

		$showNavMenu = new Typecho_Widget_Helper_Form_Element_Radio('showNavMenu',
		array(1=>_t('显示'),0=>_t('关闭')),1,_t('导航快捷按钮'));
		$form->addInput($showNavMenu);
	}

	/**
	 * 检查cURL支持
	 *
	 * @param array $settings
	 * @return string
	 */
	public static function configCheck(array $settings)
	{
		if (!class_exists('ZipArchive')) {
			return _t('主机未安装ZipArchive扩展, 无法安装插件');
		}
		if (!empty($settings['curl']) && !extension_loaded('curl')) {
			return _t('主机未安装cURL扩展, 无法使用此方式下载');
		}

		$mirrorType = isset($settings['mirror_type']) ? $settings['mirror_type'] : '';
		$endpoint = isset($settings['mirror_endpoint']) ? $settings['mirror_endpoint'] : '';
		$custom = isset($settings['mirror_custom']) ? trim($settings['mirror_custom']) : '';
		$cdnEndpoints = array(
			'https://cdn.jsdelivr.net',
			'https://gcore.jsdelivr.net',
			'https://cdn.jsdmirror.cn',
			'https://cdn.jsdmirror.com'
		);
		$proxyEndpoints = array(
			'https://cdn.gh-proxy.org',
			'https://v6.gh-proxy.org',
			'https://gh-proxy.com',
			'https://gh.monlor.com',
			'https://ghproxy.imciel.com',
			'https://ghproxy.xyz'
		);

		if ($mirrorType !== '' && $mirrorType !== 'cdn' && $mirrorType !== 'proxy') {
			return _t('镜像类型无效');
		}
		if ($mirrorType === 'cdn' && $endpoint !== 'custom' && !in_array($endpoint, $cdnEndpoints, true)) {
			return _t('请选择jsDelivr兼容CDN节点');
		}
		if ($mirrorType === 'proxy' && $endpoint !== 'custom' && !in_array($endpoint, $proxyEndpoints, true)) {
			return _t('请选择URL前缀代理节点');
		}
		if ($mirrorType && $endpoint === 'custom') {
			$parts = @parse_url($custom);
			if (!$parts || !isset($parts['scheme']) || strtolower($parts['scheme']) !== 'https'
				|| empty($parts['host']) || isset($parts['query']) || isset($parts['fragment'])
				|| isset($parts['user']) || isset($parts['pass'])) {
				return _t('自定义镜像地址必须是无查询参数的HTTPS地址');
			}
		}
	}

	/**
	 * 保存配置并清理旧版 proxy 字段
	 *
	 * @param array $settings
	 * @param boolean $isInit
	 * @return void
	 */
	public static function configHandle(array $settings, $isInit)
	{
		unset($settings['proxy']);
		Helper::configPlugin('TeStore', $settings);
	}

	/**
	 * 个人用户的配置面板
	 *
	 * @access public
	 * @param Typecho_Widget_Helper_Form $form
	 * @return void
	 */
	public static function personalConfig(Typecho_Widget_Helper_Form $form){}

	/**
	 * 输出导航按钮
	 *
	 * @access public
	 * @return void
	 */
	public static function render()
	{
		$options = Helper::options();
		if ($options->plugin('TeStore')->showNavMenu && Typecho_Widget::widget('Widget_User')->pass('administrator',true)){
			echo '<a href="'.$options->adminUrl.'extending.php?panel=TeStore%2Fmarket.php"><span class="message notice"><i class="mime-script"></i>'._t('TE应用市场').'</span></a>';
		}
	}

	/**
	 * 判断目录可写
	 *
	 * @access public
	 * @return boolean
	 */
	public static function testWrite($dir)
	{
		$testFile = "_test.txt";
		$fp = @fopen($dir."/".$testFile,"w");
		if (!$fp) {
			return false;
		}
		fclose($fp);
		$rs = @unlink($dir."/".$testFile);
		if ($rs) {
			return true;
		}
		return false;
	}

}
