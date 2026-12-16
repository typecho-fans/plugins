## 插件说明 ##

输入文章标题后在下方永久链接处自动生成对应的英文slug，支持百度、有道和谷歌翻译及拼音模式。

 **版本: v2.1.2**
 
 升级时，请先禁用旧版本后，覆盖文件再启用。
 
== 更新 2026-12-16 ==（[@benzBrake](https://github.com/benzBrake)）

 1. 缩略名操作接口增加登录权限与 CSRF 令牌校验，改为仅接受 POST 请求，防止翻译 API 额度被访客反复消耗。

== 更新 2017-2-11 ==（[@羽中](https://github.com/jzwalk)）

 1. 谷歌翻译使用[Google Translator API for free](https://github.com/statickidz/php-google-translate-free)改国内节点。

== 更新 2014-12-10 ==

 1. 增加有道、谷歌等翻译 API

== 更新 ==

 1. 把插件原来后台静默翻译，转为标题输入栏失去焦点时，实时使用 ajax 获取翻译结果显示在缩略名输入栏中。
 2. 去除原来英文翻译类，直接把功能集成到 action 中，并使用 typecho 内置的 client 类来代替原生的 curl 书写方法。
 3. 精简插件目录结构。

###### 更多详见论坛原帖：http://forum.typecho.org/viewtopic.php?f=6&t=4420