# CorsControl

为指定文章或页面开启跨源资源共享（CORS）访问，便于外部站点或应用读取内容。

## 功能

- 在文章和页面的编辑页提供“允许跨域访问”勾选项。
- 开启后为该内容页面输出 CORS 响应头：`Access-Control-Allow-Origin: *`、`Access-Control-Allow-Methods: GET, HEAD`、`Access-Control-Allow-Headers: *`。
- `OPTIONS` 预检请求直接返回 `204` 状态码。
- 插件设置页以只读方式展示已开启跨域访问的文章 ID 列表。

## 使用方法

1. 将 `CorsControl` 目录上传至 Typecho 的 `usr/plugins/`，保持目录名一致。
2. 在后台启用插件。
3. 编辑文章或页面，展开“高级选项”，勾选“允许跨域访问”后保存发布。
4. 再次保存时取消勾选即可关闭该内容的跨域访问。

## 更新日志

### 1.1.1

- 入口文件补充 `__TYPECHO_ROOT_DIR__` 环境检测，阻止脱离 Typecho 直接访问。
- 后台勾选项脚本增加节点存在性判断，适配页面结构变化。
- 插件设置项说明改为正向表述。

### 1.1.0

- 使用 `Widget_Archive->beforeRender` 钩子输出 CORS 响应头并处理预检请求。
- 支持文章与页面的跨域访问开关。
- 兼容 Typecho 新旧配置序列化格式。
