# Xboard Plugin

为 [Xboard](https://github.com/cedar2025/Xboard) 提供 9 个可单独安装的插件，涵盖节点管理、订阅、设备、账单、Telegram 签到和实名认证。每个插件独立更新，在 Xboard 后台上传对应的 ZIP 即可安装，无需修改核心或主题源码。

**[下载最新合集](https://github.com/fishyu-yu/Xboard-Plugin/releases/latest)** · [安装与升级](#安装与升级) · [更新记录](CHANGELOG.md) · [本地开发与测试](#本地开发与测试) · [专有许可](LICENSE)

## 选择插件

点击插件名查看配置和兼容性说明。下表的下载链接指向已发布的 [2026.12.27.1 合集](https://github.com/fishyu-yu/Xboard-Plugin/releases/tag/plugins-2026.12.27.1)。

| 插件与文档 | 用途 | 安装包 | 校验 |
| --- | --- | --- | --- |
| [订阅展示页](SubscriptionPage/README.md) | 查看流量和到期时间、扫码或一键导入客户端，支持 Whale 外观与浏览器限制。 | [SubscriptionPage-1.2.0.zip][page] | [SHA-256][page-sha] |
| [订阅拦截与引导](SubscriptionGuard/README.md) | 套餐到期或流量用尽时，引导浏览器前往处理页，向兼容客户端返回无效提示节点。 | [SubscriptionGuard-1.0.0.zip][guard] | [SHA-256][guard-sha] |
| [Snell 节点管理](SnellManager/README.md) | 在 Xboard 原生节点管理中添加、编辑和启停 Snell v6 节点，可选 Surge ShadowTLS v3。 | [SnellManager-1.2.0.zip][snell] | [SHA-256][snell-sha] |
| [SnellVless 多客户端订阅](SnellVless/README.md) | 原 SurgeVless 的升级版，优先下发 Snell v6，同时保留 VLESS 等协议和旧 code 升级路径。 | [SnellVless-2.1.0.zip][snell-vless] | [SHA-256][snell-vless-sha] |
| [Whale 在线设备](WhaleDevices/README.md) | 按近 300 秒内节点上报的 IP 去重统计在线数，按需返回当前登录会话 ID。 | [WhaleDevices-1.0.0.zip][online] | [SHA-256][online-sha] |
| [Whale 登录设备](WhaleLoginDevices/README.md) | 查看有效登录会话及 App / Web 来源，支持撤销当前会话。默认不记录登录 IP。 | [WhaleLoginDevices-1.0.0.zip][login] | [SHA-256][login-sha] |
| [Telegram 每日签到](TelegramCheckin/README.md) | 在官方 Bot 中用 `/account` 查询账户，用 `/checkin` 每日领取流量。 | [TelegramCheckin-1.0.1.zip][telegram] | [SHA-256][telegram-sha] |
| [续费账单与收据](RenewalBilling/README.md) | 到期前发送续费账单和提醒，用户通过 Xboard 原生支付页付款，订单开通后收到收据。 | [RenewalBilling-1.0.1.zip][billing] | [SHA-256][billing-sha] |
| [Didit 实名认证](RealNameVerify/README.md) | 在后台按账户设置实名要求，默认无需认证。认证接口要求 HTTPS；节点用 HTTPS 轮询，不支持 WebSocket。 | [RealNameVerify-1.2.2.zip][verify] | [SHA-256][verify-sha] |

**在线设备和登录设备有什么区别？** `WhaleDevices` 统计近期使用节点的 IP，不代表物理设备数。它只提供只读接口，需客户端主动请求并展示。`WhaleLoginDevices` 管理的是面板登录会话。两个插件互不依赖。

**订阅展示页和拦截插件能一起用吗？** 可以。正常用户仍可查看展示页；触发拦截时，浏览器跳到处理页。配合 `RealNameVerify` 1.2.0+，还可引导被要求实名但尚未通过的用户。拦截只影响订阅下载，不会立即断开已建立的连接。

## 安装与升级

> [!WARNING]
> **依赖 WebSocket 节点同步的站点不要启用 RealNameVerify。** 切换到 HTTP 同步后，先停止旧 `ws-server` 并关闭自动重启。插件无法控制从未加载它的旧进程。请按[安装说明](RealNameVerify/README.md#安装前先看)准备同源 HTTPS 用户中心、Didit v3 live 工作流、API Key、Webhook Secret 和定时调度，配置完成后再启用。

### 1. 确认站点条件

先核对目标插件文档中的 Xboard 版本、钩子和依赖。使用旧版或定制面板时，请先在测试站验证。

- **订阅与客户端**：订阅展示页需要 PHP 8.2+ 和 Xboard 自带的 BaconQrCode 2.x。Surge 客户端最低为 iOS 6.0.0 或 Mac 6.12.0，部分 TLS 参数要求更高版本。
- **Snell**：先安装 SnellManager 1.2.0 和 SnellVless 2.1.0。Snell 节点直接在原生「节点管理」中创建；节点机单独部署 xboard-snell v2.0.3，使用 V2 HTTPS 轮询。升级管理插件会暂停节点，需核对权限组并恢复同步与显示。
- **设备**：两个 Whale 插件均面向 Sanctum。在线统计需要节点上报；登录设备插件不要与旧版登录设备源码补丁同时使用。
- **通知**：签到需要持续启用官方 Telegram 插件，并确认 Bot 绑定和 Webhook 可用。账单邮件需要用户可访问的 HTTPS `app_url`、SMTP、定时调度和 `send_email` 队列。

### 2. 下载并校验

下载所需插件的 **单个 ZIP** 和对应的 `.zip.sha256`，放在同一目录。GitHub 自动生成的 `Source code (zip)` 和 `Source code (tar.gz)` 是整个仓库的源码，不能上传到插件管理。

以订阅展示页为例，在下载目录运行以下命令。Linux 或 Git Bash 应显示 `OK`：

```bash
sha256sum -c SubscriptionPage-1.2.0.zip.sha256
```

Windows PowerShell 可用以下命令计算哈希值，与 `.zip.sha256` 中的第一列比对（忽略大小写）：

```powershell
Get-FileHash .\SubscriptionPage-1.2.0.zip -Algorithm SHA256
```

下载全部 9 个 ZIP 时，也可用[统一校验清单 SHA256SUMS][sums] 一次校验：`sha256sum -c SHA256SUMS`。**校验不一致时不要安装。**

### 3. 上传、启用与验收

1. **备份**数据库、插件目录、配置、自定义邮件模板和 `.env`。恢复实名数据时需保留匹配的 `APP_KEY`。
2. 在 Xboard 后台进入 **插件管理**，上传 ZIP，选择安装或升级。**升级不要先卸载**，卸载可能删除签到流水、账单、认证记录或登录元数据，也不会删除 Didit 端的资料。
3. 检查迁移结果，按插件文档配置后启用。`TelegramCheckin`、`RenewalBilling`、`RealNameVerify` 和 `WhaleLoginDevices` 需要数据库迁移权限，其余五个插件无需迁移。
4. 按部署方式重载 PHP-FPM、Octane 和相关队列进程。避免 CDN 或反向代理缓存订阅、账单和认证响应；启用实名插件后还要清除用户中心的 HTML 缓存。
5. 用测试账户走完实际流程。例如安装订阅展示页后，先用浏览器打开订阅链接，再用客户端刷新同一个链接，确认网页能展示、客户端仍能获取节点。

手动部署时保留插件目录名，例如 `plugins/SubscriptionPage/config.json`，再从后台安装。Docker 部署需持久化 `plugins/`。生产站点无需复制仓库的开发依赖或测试文件。

## 本地开发与测试

仅安装插件可跳过本节。开发需要 PHP 8.2+、Composer 2、Node.js 20.9+ 和 npm。启用 `mbstring`、`iconv`、`openssl`、`pdo_sqlite` 和 `zip` 等扩展，在仓库根目录执行：

```bash
composer install
composer check-platform-reqs
npm ci
composer test:all
npm test
```

`composer test:all` 运行六组 PHP 测试和打包回归；`composer test` 只测订阅展示页。`npm test` 只测实名认证页面的 JavaScript 逻辑。下列集成测试和浏览器回归需要单独运行。

[Plugin CI](https://github.com/fishyu-yu/Xboard-Plugin/actions/workflows/ci.yml) 在提交到 `main`、向 `main` 提交或更新 PR 时自动运行，也可手动触发。它用 PHP 8.3、Node.js 24 和 Chromium 运行 `composer test:all`、`npm test`、两组浏览器回归，并逐个构建插件 ZIP、核对文件清单和 SHA-256。CI 不发布制品，不连接生产站点；下方依赖外部 Xboard 源码的集成测试仍需单独运行。

### 本地打包

将 `SubscriptionPage` 换成目标插件的目录名。第一条命令按 `config.json` 的版本在 `dist/` 生成 ZIP 和 `.zip.sha256`；第二条只核对已有安装包的文件、许可和校验值，不重新打包。

```bash
php tools/package.php SubscriptionPage
php tools/package.php SubscriptionPage --check
```

### Surge 订阅导出测试

准备一份独立的 [Xboard 源码](https://github.com/cedar2025/Xboard/tree/d826a3b32f73bde24acce2a3ab033c6538ce121d)，将 `/path/to/xboard` 替换为实际路径。测试用虚构节点生成配置，不要将真实订阅提交给在线验证服务。

```bash
php tests/snell_vless.php /path/to/xboard
```

### Whale 在线设备集成测试

两个 Whale 测试都需要未修改的 Xboard 源码和按其 `composer.lock` 安装的依赖。请使用测试目录下的 `vendor/autoload.php`，不要指向生产面板或本仓库的依赖。在线设备测试使用内存 SQLite 和 Redis 测试替身，已核对上游 [935522d](https://github.com/cedar2025/Xboard/commit/935522d28bbeb666824facd8bdd674db8ab37df1) 和 [d826a3b](https://github.com/cedar2025/Xboard/commit/d826a3b32f73bde24acce2a3ab033c6538ce121d)。

```bash
php tools/package.php WhaleDevices
composer test:whale-devices:integration -- /path/to/xboard /path/to/xboard/vendor/autoload.php dist/WhaleDevices-1.0.0.zip
```

### Whale 登录设备集成测试

以 Xboard `935522d` 为基线，通过官方插件管理器和路由验证 ZIP 安装、启停、卸载，以及会话签发、读取、到期和撤销。

```bash
php tools/package.php WhaleLoginDevices
composer test:whale-login-devices -- /path/to/xboard /path/to/xboard/vendor/autoload.php dist/WhaleLoginDevices-1.0.0.zip
```

### Snell 集成测试

准备未修改的 [Xboard d826a3b](https://github.com/cedar2025/Xboard/tree/d826a3b32f73bde24acce2a3ab033c6538ce121d)、该版本自己的 `vendor/autoload.php`，以及同一目录中的 `SnellManager-1.2.0.zip`、`SnellVless-2.1.0.zip` 和 `SubscriptionPage-1.2.0.zip`。测试使用内存 SQLite、虚构用户和模拟 V2 请求，不连接真实面板、节点或 Surge 账号。

```bash
php tools/package.php SnellManager
php tools/package.php SnellVless
php tools/package.php SubscriptionPage
php tests/snell_integration.php /path/to/xboard /path/to/xboard/vendor/autoload.php dist/SnellManager-1.2.0.zip
```

测试覆盖原生管理、同步、计费、授权和多客户端订阅。可设置 `SNELL_ADMIN_JS` 为原版 `index-CEIYH7i8.js` 路径验证管理端适配；设置 `SNELL_TEST_OUTPUT` 为新建空目录导出虚构的 Whale YAML，供离线核心校验。真实节点连接和客户端登录另行验收。

把上个合集的 `SnellManager-1.0.0.zip` 和 `SurgeVless-1.2.0.zip` 放在单独目录，运行升级测试：

```bash
SNELL_PREVIOUS_DIST=/path/to/previous php tests/snell_upgrade.php /path/to/xboard /path/to/xboard/vendor/autoload.php dist/SnellManager-1.2.0.zip
```

### 浏览器演示与回归

浏览器脚本不会启动预览服务。任选一行，在一个终端启动本机预览，在另一个终端运行对应的回归命令（Bash / Git Bash）。

| 场景 | 启动本机预览 | 运行回归 |
| --- | --- | --- |
| [订阅展示页](SubscriptionPage/README.md#本地验证与演示) | `php -S 127.0.0.1:8788 tests/preview.php` | `PREVIEW_URL=http://127.0.0.1:8788 npm run test:browser` |
| [实名认证](tests/realname/README.md) | `php -S localhost:8790 tests/realname/preview.php` | `npm run test:realname:browser` |

订阅测试默认使用 Playwright Chromium，首次运行前执行 `npx playwright install chromium`。实名测试默认使用本机 Edge，可用 `BROWSER_CHANNEL=chrome` 指定已安装的 Chrome。演示只使用虚构数据，请勿将预览服务暴露到公网。

本地测试不能替代生产验收。真实节点同步、客户端唤起、数据库并发、支付、邮件投递和 Didit 外网回调仍需在目标环境核验。

## 反馈与许可

- [提交问题](https://github.com/fishyu-yu/Xboard-Plugin/issues)：请注明插件名、版本、Xboard 版本和复现步骤。请勿附上真实订阅链接、令牌、密钥、证件或用户资料。维护和发布流程见[贡献指南](CONTRIBUTING.md)。
- **本项目原创部分采用[专有许可](LICENSE)。** 公开源码和提供下载不代表授予使用、修改或再分发权。已合法取得的历史 MIT 授权继续有效。
- 第三方代码、图标和商标保留各自权利。详见[第三方声明](THIRD_PARTY_NOTICES.md)、[客户端图标](SubscriptionPage/THIRD_PARTY_NOTICES.md)、[Didit 验签代码](RealNameVerify/THIRD_PARTY_NOTICES.md)和 [SnellVless 导出器](SnellVless/THIRD_PARTY_NOTICES.md)的许可说明。

[page]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/SubscriptionPage-1.2.0.zip
[page-sha]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/SubscriptionPage-1.2.0.zip.sha256
[guard]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/SubscriptionGuard-1.0.0.zip
[guard-sha]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/SubscriptionGuard-1.0.0.zip.sha256
[online]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/WhaleDevices-1.0.0.zip
[online-sha]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/WhaleDevices-1.0.0.zip.sha256
[login]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/WhaleLoginDevices-1.0.0.zip
[login-sha]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/WhaleLoginDevices-1.0.0.zip.sha256
[telegram]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/TelegramCheckin-1.0.1.zip
[telegram-sha]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/TelegramCheckin-1.0.1.zip.sha256
[billing]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/RenewalBilling-1.0.1.zip
[billing-sha]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/RenewalBilling-1.0.1.zip.sha256
[verify]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/RealNameVerify-1.2.2.zip
[verify-sha]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/RealNameVerify-1.2.2.zip.sha256
[snell]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/SnellManager-1.2.0.zip
[snell-sha]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/SnellManager-1.2.0.zip.sha256
[snell-vless]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/SnellVless-2.1.0.zip
[snell-vless-sha]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/SnellVless-2.1.0.zip.sha256
[sums]: https://github.com/fishyu-yu/Xboard-Plugin/releases/download/plugins-2026.12.27.1/SHA256SUMS
