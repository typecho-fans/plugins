<?php
/**
 * 东方返回顶部样式
 *
 * @package BackToTop
 * @author 夏目贵志
 * @version 1.1
 * @link https://xiamuyourenzhang.cn/
 */

class BackToTop_Plugin implements Typecho_Plugin_Interface
{
    /**
     * 激活插件方法,如果激活失败,直接抛出异常
     * 
     * @access public
     * @return void
     * @throws Typecho_Plugin_Exception
     */
    public static function activate() {
        Typecho_Plugin::factory('Widget_Archive')->header = array('BackToTop_Plugin', 'header');
        Typecho_Plugin::factory('Widget_Archive')->footer = array('BackToTop_Plugin', 'footer');
    }

   /**
     * 禁用插件方法,如果禁用失败,直接抛出异常
     * 
     * @static
     * @access public
     * @return void
     * @throws Typecho_Plugin_Exception
     */
    public static function deactivate() {

    }
    
    /**
     * 获取插件配置面板
     * 
     * @access public
     * @param Typecho_Widget_Helper_Form $form 配置面板
     * @return void
     */
    public static function config(Typecho_Widget_Helper_Form $form) {

    }
    

   /**
     * 个人用户的配置面板
     * 
     * @access public
     * @param Typecho_Widget_Helper_Form $form
     * @return void
     */
    public static function personalConfig(Typecho_Widget_Helper_Form $form) {

    }

    
    /**
     * 页头输出相关代码
     *
     * @access public
     * @param unknown header
     * @return unknown
     */
    public static function header() {
        $Path = Helper::options()->pluginUrl . '/BackToTop/';
        echo '<link rel="stylesheet" type="text/css" href="' . $Path . 'css/BackToTop.css" />';
    }


    /**
     * 页脚输出相关代码
     *
     * @access public
     * @param unknown footer
     * @return unknown
     */
    public static function footer() {
		 mt_srand((int) (microtime(true) * 1000000));
		 $num = mt_rand( 1, 3 );
		  
		 switch( $num )
		 {
		 case 1: $image_file = "flandre.png";
			 break;
		 case 2: $image_file = "marisa.png";
			 break;
		 case 3: $image_file = "reimu.png";
			 break;
		 }		
        $Path = Helper::options()->pluginUrl . '/BackToTop/';
        echo '<img id="BackToTop" src="' . $Path . 'images/' . $image_file . '" title="返回顶部~">';
        echo '
		<script type="text/javascript">
		document.getElementById("BackToTop").addEventListener("click", function () {
			if ("scrollBehavior" in document.documentElement.style) {
				window.scrollTo({ top: 0, behavior: "smooth" });
			} else {
				window.scrollTo(0, 0);
			}
		});
		</script>
		';
    }
}




