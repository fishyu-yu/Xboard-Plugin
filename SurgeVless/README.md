# Surge VLESS WebSocket 订阅 1.0.0

Xboard 会按 `flag` 或客户端 User-Agent 选择订阅格式。其原生 Surge 导出器先按协议白名单过滤节点，再生成配置行。这两步都缺少 VLESS，显式加上 `flag=surge` 只会选到原有 Surge 格式。详见 [Xboard Surge 导出器](https://github.com/cedar2025/Xboard/blob/d826a3b32f73bde24acce2a3ab033c6538ce121d/app/Protocols/Surge.php#L11-L79)。

插件在 Surge 导出阶段补充带 TLS 和无 TLS 的 VLESS WebSocket 节点，使用 Xboard 下发的用户 ID、服务器地址、端口、WebSocket 路径及握手请求头。TLS 节点可分别设置 SNI 与 WebSocket Host，且只有原节点显式允许时才跳过证书校验。导出使用面板的 Surge 模板，生成的节点同时进入 `$proxy_group`。模板的 `[Proxy]` 段须保留 `$proxies`。Xboard 的订阅授权、账户拦截、节点权限与筛选均先于导出执行。原有 Surge 协议沿用 Xboard 的节点格式。

## 安装与导入

1. 在 Xboard 后台的插件管理上传并启用 `SurgeVless-1.0.0.zip`，按站点部署方式重载 PHP / Octane 工作进程。也可将插件目录放在 `plugins/SurgeVless/` 后从后台安装。插件 code 为 `surge_vless`，无需额外设置或数据库迁移。
2. 在 **Surge iOS 6.0.0+ 或 Surge Mac 6.12.0+** 用 URL 导入整份配置。原订阅 URL 没有查询参数时追加 `?flag=surge`；已经带有 `?token=...` 等参数时追加 `&flag=surge`。已有 `flag` 时将其改为 `surge`。如果 Xboard 已能识别 Surge 的 User-Agent，原链接也会进入同一导出器。 [Surge VLESS 手册](https://manual.nssurge.com/policies/vless.html)
3. 在 Surge 的代理与策略组中核对节点，再分别连接一个带 TLS 和一个不带 TLS 的节点。含 VLESS 节点的托管配置会在更新地址中保留 `flag=surge` 及原请求的 `types`、`filter`。

停用插件并重载工作进程即可恢复 Xboard 原生导出。仍使用旧版 Surge 的设备可用 `types=shadowsocks` 筛选出 SS 节点。

## 兼容范围

- 宿主基线为 PHP 8.2+ 和使用 Laravel 容器解析 Surge 导出器的 [Xboard 官方版本](https://github.com/cedar2025/Xboard/tree/d826a3b32f73bde24acce2a3ab033c6538ce121d)。已注册自定义 Surge 导出器或已将 VLESS 加入原生导出白名单的宿主沿用其现有实现。
- 插件支持常规 VLESS WebSocket。REALITY、其他传输、Vision 和 VLESS Encryption 超出本版本范围。
- 用上述 Xboard 源码运行导出回归：`php tests/surge_vless.php /path/to/Xboard`。测试使用虚构节点和请求数据。

从本仓库根目录构建和校验安装包：

```sh
php tools/package.php SurgeVless
php tools/package.php SurgeVless --check
```
