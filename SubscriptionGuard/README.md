# 订阅拦截与引导 v1.0.0

有效订阅凭据对应的账户若套餐到期、无有效流量配额或流量用尽，订阅将不再下发真实节点。可选配合 [RealNameVerify 1.2.0+](../RealNameVerify/README.md)，同样处理被要求实名但尚未通过的账户。正常账户继续走 Xboard 原有流程，也可与 `SubscriptionPage` 一起使用。

| 场景 | 用户收到的内容 |
| --- | --- |
| 浏览器直接打开异常账户的订阅链接 | HTTP 302 跳到指定的处理页；留空使用 Xboard 的 `app_url`。两个地址都无效时显示文字提示，不从请求的域名猜测面板地址。 |
| 兼容客户端更新异常账户的订阅 | HTTP 200，只下发一条名为「请登录面板处理您的账户订阅」的无效 Shadowsocks 节点。节点使用保留域名 `subscription-blocked.invalid`，没有真实代理或账户凭据。 |
| 已识别但暂不支持的客户端格式 | HTTP 403 和文字提示，不下发真实节点。客户端可能保留旧订阅。 |
| 错误或撤销的订阅凭据、封禁账户、实名服务故障 | 不提供节点或跳转。错误凭据仍由 Xboard 验证；实名服务故障保留实名插件原有错误，不伪装成“尚未实名”。 |

已实现通用 Base64 SS、Shadowrocket、Clash/Clash Meta、Stash、Shadowsocks SIP008、Quantumult X、Loon 的提示订阅。格式按 Xboard 对 `flag` 或 User-Agent 的识别结果选取。`raw=1` 或指定非空 `flag` 的链接不会触发浏览器跳转。Xboard 不识别客户端标识时按通用 Base64 格式；目前未实现 sing-box、Surge、Surfboard 的原生提示订阅。

**选中提示节点不等于打开网页。** Shadowsocks 不提供“启用节点时启动浏览器”的机制，与 MITM 证书无关。本插件只重定向浏览器打开的**订阅链接**，不会拦截或重定向经代理访问的第三方网站。客户端若支持 `profile-web-page-url`，也可以手动打开订阅的网页入口。提示用 Clash 配置在规则模式下仅对订阅请求域名和处理页域名配置 `DIRECT`，方便刷新或打开处理页；客户端全局代理、系统代理设置或处理页跳转到其他域名时，可能仍需先暂停代理。

**缓存节点不会立即消失。** 只有客户端成功刷新并接受替换订阅后，订阅列表才会变化；手动保存或复制的节点不受影响。能否继续连接旧节点，取决于 Xboard 和节点端的授权同步。此插件不改变节点端授权，也不替代实名插件的 HTTP 节点同步门禁。处理完账户后，请刷新原订阅链接以恢复真实节点。

## 安装

1. 上传 `SubscriptionGuard-1.0.0.zip` 到 Xboard「插件管理」，或将 `SubscriptionGuard/` 放到 `plugins/` 后从后台安装。不需要数据库迁移，不修改 Xboard 或主题源码。
2. 如需实名联动，将现有 `RealNameVerify` 从后台直接升级到 **1.2.0 或更新版本**，保留原有认证配置、记录和 HTTP 节点同步。只拦截订阅异常时不用安装实名插件。
3. 在「订阅拦截与引导」配置「账户处理页面」：例如 `https://panel.example.com/`、`https://panel.example.com/real-name-verify` 或你自己的说明页。留空使用 Xboard 面板地址；建议使用一个同时说明如何实名和续费的页面，不要填写包含 token 的私密地址或订阅地址。插件不会把原订阅 token、请求参数或 Referer 传给目标页面。
4. 启用插件，按站点方式重载 PHP/Octane worker。确认 CDN / 反向代理不缓存自定义订阅路径和 `/api/v1/client/subscribe`。修改配置或停用插件后同样重载常驻 worker。

## 兼容性与验收

依赖 Xboard 的 `client.subscribe.before`、`intercept()` 和 `protocols.manager`。实现按 Xboard `d826a3b32f73` 的接口设计，在实际站点应分别验收路径型和旧版 query-token 型订阅。用测试账户确认正常下载、套餐到期 / 用尽、必须实名 / 认证完成、错误 token、浏览器跳转和客户端刷新。仓库测试覆盖服务端行为与输出结构，不代表各客户端版本或目标 Xboard 部署已联调。

本地测试：从仓库根目录执行 `composer test:subscription-guard`（需要 PDO SQLite）。打包：`php tools/package.php SubscriptionGuard`。
