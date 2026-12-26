# Surge 订阅兼容 1.2.0

`SurgeVless` 在 Xboard 完成订阅授权、节点权限和请求筛选后生成 Surge 配置。插件沿用 Xboard 的订阅地址和 Surge 模板，可以在同一份配置中混合导出各类节点。生成的策略组只引用实际导出的节点。

## Xboard 与 Surge 的协议对照

| 协议 | 原生 Xboard Surge 导出 | 插件 1.2.0 |
| --- | --- | --- |
| Snell | 无原生节点类型 | 配合 SnellManager 1.0.0+，追加已授权的 v6 / default 节点，使用当前用户 UUID 作为 PSK |
| VLESS | 白名单和生成器均缺少 VLESS | TCP、WebSocket、HTTPUpgrade、gRPC、XHTTP。按传输组合支持无 TLS、TLS、REALITY、Vision 和 VLESS Encryption |
| TUIC | 整类漏导 | v4 使用 token，v5 使用 UUID 与密码。传递 SNI、ALPN、证书校验和端口跳跃 |
| Trojan、VMess | Trojan 丢失 WebSocket；VMess 只有 TCP 和基础 WebSocket 映射 | 输出 TCP、WebSocket 和 HTTPUpgrade，保留路径、Host 和握手请求头。Trojan 使用 TLS |
| Hysteria 2 | Surge 语义版本可能被当成旧构建号；原生行缺少混淆与端口跳跃 | 支持 Salamander、Gecko、端口范围、跳跃间隔和下载带宽 |
| Shadowsocks | 原生白名单只含部分加密方式；混淆只识别 `obfs` | 补齐 Surge 支持的 AEAD 和旧版配置加密方式；映射 `obfs`、`obfs-local`、simple-obfs 和 Shadow TLS v2/v3 |
| AnyTLS、SOCKS5、HTTP | 基本类型可导出 | 输出 AnyTLS、SOCKS5 / SOCKS5-TLS、HTTP / HTTPS，保留认证与 TLS 设置 |

资料：[Xboard 节点模型](https://github.com/cedar2025/Xboard/blob/d826a3b32f73bde24acce2a3ab033c6538ce121d/app/Models/Server.php) · [Xboard 原生导出器](https://github.com/cedar2025/Xboard/blob/d826a3b32f73bde24acce2a3ab033c6538ce121d/app/Protocols/Surge.php) · [Surge 协议清单](https://manual.nssurge.com/policies/overview.html)

- 客户端基线为 **Surge iOS 6.0.0+ 或 Mac 6.12.0+**。使用显式 TLS 指纹或公开 ECHConfigList 的节点需要 **iOS 6.1.0+ 或 Mac 6.13.0+**。 [VLESS 手册](https://manual.nssurge.com/policies/vless.html) · [TLS 手册](https://manual.nssurge.com/policies/tls.html)
- Hysteria v1、NaiveProxy、mieru、mKCP、Trojan REALITY、VMess / Trojan gRPC、Shadowsocks 2022 ChaCha20、v2ray-plugin 和 restls 缺少对应的 Surge 配置映射。带独立下载服务器的 XHTTP 也不导出。TUIC 的拥塞控制和 UDP 模式、Hysteria 2 的上传带宽采用 Surge 自身行为。Snell 需要另装 [SnellManager](https://github.com/fishyu-yu/Xboard-Plugin/tree/main/SnellManager)。使用 `flag=surge&types=snell` 可只取该协议。自定义模板须保留 `$proxies`。WireGuard 和 MASQUE 等协议仍无对应的原生节点类型。 [VLESS 手册](https://manual.nssurge.com/policies/vless.html) · [Shadowsocks 手册](https://manual.nssurge.com/policies/shadowsocks.html) · [TUIC 手册](https://manual.nssurge.com/policies/tuic.html) · [Hysteria 2 手册](https://manual.nssurge.com/policies/hysteria2.html)

## 安装与验证

1. 在 Xboard 后台上传 `SurgeVless-1.2.0.zip` 并安装或升级，启用后重载 PHP / Octane 工作进程。也可将插件目录放在 `plugins/SurgeVless/` 后从后台安装。插件标识仍为 `surge_vless`，无需数据库迁移。
2. 在 Surge 中选择从 URL 导入整份配置。原订阅链接没有查询参数时加 `?flag=surge`，已有查询参数时加 `&flag=surge`。如 Xboard 能从 User-Agent 识别 Surge，原链接也会走 Surge 导出器。托管更新保留 `flag=surge`、`types` 和 `filter`。
3. 自定义模板在 `[Proxy]` 中保留 `$proxies`，策略组可使用 `$proxy_group`。如果用户筛选后的所有节点都无法导出，订阅返回 HTTP 422，以免托管更新收到空策略组配置。

宿主基线为 PHP 8.2+ 和通过 Laravel 容器解析 Surge 导出器的 [Xboard 官方提交](https://github.com/cedar2025/Xboard/tree/d826a3b32f73bde24acce2a3ab033c6538ce121d)。如果容器中已有自定义 Surge 导出绑定，现有绑定优先。停用插件并重载工作进程即可恢复原生导出。

本地回归使用虚构节点，通过真实 Xboard 订阅控制器和协议选择器生成配置。可将测试生成的虚构配置交给 [Surge 官方配置验证服务](https://manual.nssurge.com/tools/profile-validation.html)。真实订阅包含账号凭据，应直接在 Surge 客户端内验证。

```sh
php tests/surge_vless.php /path/to/Xboard
php tools/package.php SurgeVless
php tools/package.php SurgeVless --check
```
