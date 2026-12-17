<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * 跨源资源共享（CORS）控制
 *
 * @package CorsControl
 * @author Ryan
 * @version 1.1.1
 * @link https://xiamp.net
 */

class CorsControl_Plugin implements Typecho_Plugin_Interface
{
    /**
     * 插件启用函数
     * @return void
     */
    public static function activate()
    {
        Typecho_Plugin::factory('Widget_Archive')->beforeRender = array('CorsControl_Plugin', 'beforeRender');
        Typecho_Plugin::factory('admin/write-post.php')->option = array('CorsControl_Plugin', 'addOption');
        Typecho_Plugin::factory('admin/write-page.php')->option = array('CorsControl_Plugin', 'addOption');
        Typecho_Plugin::factory('Widget_Contents_Post_Edit')->finishPublish = array('CorsControl_Plugin', 'applyOption');
        Typecho_Plugin::factory('Widget_Contents_Post_Edit')->finishSave = array('CorsControl_Plugin', 'applyOption');
        Typecho_Plugin::factory('Widget_Contents_Page_Edit')->finishPublish = array('CorsControl_Plugin', 'applyOption');
        Typecho_Plugin::factory('Widget_Contents_Page_Edit')->finishSave = array('CorsControl_Plugin', 'applyOption');
        return _t('插件已经激活。');
    }

    /**
     * 插件禁用函数
     *
     * @return void
     * @throws Typecho_Db_Exception
     */
    public static function deactivate()
    {
    }

    /**
     * 获取插件配置面板
     *
     * @access public
     * @param Typecho_Widget_Helper_Form $form 配置面板
     * @return void
     * @throws Typecho_Db_Exception
     * @throws Typecho_Exception
     */
    public static function config(Typecho_Widget_Helper_Form $form)
    {
        $input = new Typecho_Widget_Helper_Form_Element_Text('posts', null, null, "允许跨域访问的文章", "此处仅作展示，请在文章编辑页面控制");
        $input->input->setAttribute('readonly', '');
        $form->addInput($input);
    }

    /**
     * 个人用户的配置面板
     *
     * @access public
     * @param Typecho_Widget_Helper_Form $form
     * @return void
     */
    public static function personalConfig(Typecho_Widget_Helper_Form $form)
    {
    }

    public static function addOption($post)
    {
        $posts = self::getPosts();
        ?><li id="allowCors-wrapper" style="display: none"><input id="allowCors" name="allowCors" type="checkbox"<?php if(in_array((int)$post->cid, $posts, true)): ?> checked="true"<?php endif;?>/>
        <label for="allowCors"><?php _e("允许跨域访问") ?></label></li>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                let allowCorsWrapper = document.getElementById('allowCors-wrapper');
                let allowFeed = document.getElementById('allowFeed');
                if (allowCorsWrapper && allowFeed && allowFeed.parentNode) {
                    allowFeed.parentNode.after(allowCorsWrapper);
                    allowCorsWrapper.removeAttribute('style');
                }
            })
        </script>
        <?php
    }

    /**
     * 把跨域访问设置写入数据库
     *
     * @return void
     * @date 2020-04-12
     */
    public static function applyOption($contents, $post)
    {
        $allowCors = $post->request->get('allowCors', 'off');
        $posts = self::getPosts();
        $cid = (int)$post->cid;
        if ($allowCors === "on") {
            if (!in_array($cid, $posts, true)) {
                $posts[] = $cid;
            }
        } else {
            $posts = array_diff($posts, array($cid));
        }
        $obj = array(
            'posts' => implode(',', $posts)
        );
        if (method_exists(Helper::options(), 'tryDeserialize')) {
            $encoded = json_encode($obj);
        } else {
            $encoded = serialize($obj);
        }
        try {
            $db = Typecho_Db::get();
            $db->query($db->update('table.options')->rows(array('value' => $encoded))->where('name = ? and user = ?', 'plugin:CorsControl', 0));
        } catch (Exception $ex) {
            \Widget\Notice::alloc()->set('Cors 设置失败，请检查数据库：' . $ex->getMessage(), 'error');
        }
    }

    public static function getPosts()
    {
        $posts = Helper::options()->plugin('CorsControl')->posts;
        if (!isset($posts)) $posts = '';
        $posts = trim(str_replace(' ', '', $posts), ",");
        return array_map('intval', array_filter(explode(',', $posts), 'strlen'));
    }

    /**
     * 兼容启用时已保存的 Widget_Archive->header 钩子参数顺序
     *
     * @param string $header
     * @param Widget_Archive $archive
     * @return void
     */
    public static function header($header, $archive)
    {
        self::beforeRender($archive);
    }

    /**
     * 添加 CORS 头部，预检请求直接以 204 结束
     *
     * @param Widget_Archive $archive 归档组件
     * @return void
     */
    public static function beforeRender($archive)
    {
        if (!$archive->is('single')) {
            return;
        }

        $posts = self::getPosts();
        if (!in_array((int)$archive->cid, $posts, true)) {
            return;
        }

        $response = $archive->response;
        $response->setHeader('Access-Control-Allow-Origin', '*');
        $response->setHeader('Access-Control-Allow-Methods', 'GET, HEAD');
        $response->setHeader('Access-Control-Allow-Headers', '*');

        if ('OPTIONS' === $archive->request->getServer('REQUEST_METHOD')) {
            $response->setStatus(204);
            $response->throwContent('');
        }
    }
}
