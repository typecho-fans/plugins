### Typecho文章浏览数排行插件Views v1.0.2

通过在文章数据表中自增字段views实现统计浏览次数效果并按排行输出热门文章列表。

输出访问次数：

```<?php Views_Plugin::theViews(); ?>```

定制文字：

```<?php Views_Plugin::theViews('有 ', ' 次点击'); ?>```

输出最受欢迎文章：

```<?php Views_Plugin::theMostViewed(); ?>```

- v1.0.2(26-12-16)：修复热门文章标题与链接输出的存储型 XSS，标题与 permalink 统一按 ENT_QUOTES 转义后再拼入属性，并通过内容组件读取 permalink 兼容 Typecho 1.3。（[@逗妇乳](https://blog.iplayloli.com)）
