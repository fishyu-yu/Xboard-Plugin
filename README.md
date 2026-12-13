# Xboard 插件

面向 Xboard 官方插件系统的八个功能插件，可按需安装，不需要一次启用全部插件。本仓库不包含完整 Xboard，也不修改 Xboard 核心或主题源码。

本项目按**私有仓库、专有软件**方式维护；本次发布中自有且有权重新许可的代码适用 [LICENSE](LICENSE)。第三方代码、图标及商标保留各自权利和许可，详见 [第三方声明](THIRD_PARTY_NOTICES.md)。历史版本已经合法授予的 MIT 权利不会因本次版本或许可调整而被撤销。

## 插件一览

| 插件 | 版本 | 用途 | 关键前置条件 | 详细说明 |
| --- | --- | --- | --- | --- |
| 订阅展示页 / `SubscriptionPage` | **1.0.14** | 浏览器打开原订阅链接时显示套餐、流量、到期时间、导入按钮和本地二维码；客户端仍走原订阅生成流程 | PHP 8.2+、官方订阅钩子与 `intercept()`、Xboard 自带 BaconQrCode 2.x | [安装、配置与协议说明](SubscriptionPage/README.md) |
| Telegram 每日签到 / `TelegramCheckin` | **1.0.1** | 扩展官方 Bot，提供账户查询和每日签到送流量 | **官方 Telegram 插件持续启用**，Bot Token / webhook / 绑定已可用，具备数据库迁移权限 | [安装与奖励规则](TelegramCheckin/README.md) |
| 续费账单与收据 / `RenewalBilling` | **1.0.1** | 生成续费账单、邮件提醒及付款收据，付款仍交给 Xboard | 可访问的 HTTPS `app_url`、SMTP、定时调度、`send_email` 队列、数据库迁移权限 | [安装、账单与邮件要求](RenewalBilling/README.md) |
| Didit 实名认证 / `RealNameVerify` | **1.2.0** | 按用户设置实名要求；可与订阅拦截插件联动。 | **仅 HTTP 节点同步**，需要 Didit v3 live 工作流、API Key、Webhook Secret、同源 HTTPS 用户中心、调度及数据库迁移权限 | [上线限制与完整配置](RealNameVerify/README.md) |
| 订阅拦截与引导 / `SubscriptionGuard` | **1.0.0** | 套餐到期、流量用尽或未完成必需实名时，只下发无效 SS 提示节点；浏览器打开订阅链接时跳转到指定页面。 | 官方订阅钩子与 `protocols.manager`；实名联动需要 RealNameVerify 1.2.0+ | [安装与客户端兼容范围](SubscriptionGuard/README.md) |
| Whale 在线设备 / `WhaleDevices` | **1.0.0** | 在订阅信息中按需显示当前用户近 300 秒在线 IP 和当前会话 ID，只读 | 官方订阅响应钩子、Sanctum 及节点设备上报；无需登录设备插件 | [安装、卸载与 API 契约](WhaleDevices/README.md) |
| Whale 登录设备 / `WhaleLoginDevices` | **1.0.0** | 在原接口显示有效登录会话、App/Web 来源与可选登录 IP，支持撤销当前会话 | 支持后台上传 ZIP 与 Sanctum 的 Xboard、插件迁移权限；不与旧源码补丁同时使用 | [安装、IP 开关与验证范围](WhaleLoginDevices/README.md) |
| Surge 订阅兼容 / `SurgeVless` | **1.1.0** | 补齐 VLESS、TUIC、Hysteria 2、Trojan、VMess 和 Shadowsocks 导出与策略组映射 | Surge iOS 6.0.0+ 或 Mac 6.12.0+；部分 TLS 参数需更高版本 | [安装与协议对照](SurgeVless/README.md) |

旧版 Xboard、缺少相应插件钩子的版本及第三方分支，均需按各插件文档在实际站点验收。

### 实名认证：启用前必须处理的限制

> **RealNameVerify 仅支持 HTTP 节点同步，不支持 Xboard WebSocket 节点模式。** 启用前必须停止旧 `ws-server` daemon，并关闭 Supervisor / systemd / Docker 重启策略等自动拉起，让节点改用 HTTP 同步。插件加载后会拒绝新的 WS 启动、重启和 reload，但无法追溯控制从未加载插件的既有 daemon。依赖 WS 的站点不要启用此包。
>
> **升级到 1.1.0 后，既有和新注册账户默认无需实名。** 管理员可在「认证用户」逐个设置要求。HTTP 节点授权在节点下次同步时更新。

对被要求实名的账户，订阅、Telegram 和签名账单等相关入口均检查认证状态。完整拦截范围、主题兼容、回调验签、隐私及故障恢复见 [RealNameVerify/README.md](RealNameVerify/README.md)。

## 下载安装包

发布入口：**[GitHub Releases](https://github.com/fishyu-yu/Xboard-Plugin/releases)**。私有仓库及其发布资源只对获授权账户开放；无法访问时请联系维护者确认权限。

在相应发布的 **Assets** 中下载所需插件的 ZIP，以及与它同名的 SHA-256 校验文件：

| 插件安装包 | 校验文件 |
| --- | --- |
| `SubscriptionPage-1.0.14.zip` | `SubscriptionPage-1.0.14.zip.sha256` |
| `TelegramCheckin-1.0.1.zip` | `TelegramCheckin-1.0.1.zip.sha256` |
| `RenewalBilling-1.0.1.zip` | `RenewalBilling-1.0.1.zip.sha256` |
| `RealNameVerify-1.2.0.zip` | `RealNameVerify-1.2.0.zip.sha256` |
| `SubscriptionGuard-1.0.0.zip` | `SubscriptionGuard-1.0.0.zip.sha256` |
| `WhaleDevices-1.0.0.zip` | `WhaleDevices-1.0.0.zip.sha256` |
| `WhaleLoginDevices-1.0.0.zip` | `WhaleLoginDevices-1.0.0.zip.sha256` |
| `SurgeVless-1.1.0.zip` | `SurgeVless-1.1.0.zip.sha256` |

最新版合集发布页应同时提供全部插件 ZIP 和各自的校验文件。尚未发布的版本可按[本地打包](#本地打包)说明生成。实名插件从 1.1.0 升级到 1.2.0 不增加迁移；从更旧版本升级仍需执行此前的迁移。

**上传的是这些单插件安装包，不是 GitHub 自动提供的 `Source code (zip)` / `Source code (tar.gz)`。** 自动源码归档包含整个开发仓库，不是 Xboard 后台可直接安装的插件包。

将 ZIP 与对应 `.sha256` 放在同一目录，在该目录校验，例如：

```bash
sha256sum -c SubscriptionPage-1.0.14.zip.sha256
```

其他插件以相同方式校验对应文件。校验用于确认下载完整性，不代替发布来源、访问权限或许可审查；校验不一致时不要安装。

## 安装与升级

1. **先读目标插件文档。** 特别是官方 Telegram Bot、账单邮件 / 队列，以及实名插件的 HTTP-only、同源 HTTPS、live Didit 工作流和全部老用户受影响的条件。实名插件应先安装、填好配置，再启用。
2. **先备份。** 保存数据库、现有插件目录、插件配置和修改过的邮件模板，并妥善备份 Xboard `.env` / `APP_KEY`。其中可能含密钥和用户数据，不应提交到仓库或公开分享。实名会话 URL 依赖 `APP_KEY` 加密，恢复时必须保留匹配的密钥。
3. **通过后台安装或升级。** 在 Xboard 管理后台的插件管理中上传对应 ZIP，执行安装 / 升级；不要为了升级先卸载插件。也可把单插件目录放入 Xboard 根目录的 `plugins/` 后从后台安装，目录名称不可更改：

   | 目录 | 插件 code |
   | --- | --- |
   | `plugins/SubscriptionPage/` | `subscription_page` |
   | `plugins/TelegramCheckin/` | `telegram_checkin` |
   | `plugins/RenewalBilling/` | `renewal_billing` |
   | `plugins/RealNameVerify/` | `real_name_verify` |
   | `plugins/SubscriptionGuard/` | `subscription_guard` |
   | `plugins/WhaleDevices/` | `whale_devices` |
   | `plugins/WhaleLoginDevices/` | `whale_login_devices` |
   | `plugins/SurgeVless/` | `surge_vless` |

4. **检查迁移和配置。** SubscriptionPage、SubscriptionGuard、WhaleDevices 和 SurgeVless 无需数据库迁移。TelegramCheckin、RenewalBilling、RealNameVerify 和 WhaleLoginDevices 由 Xboard 插件安装或升级流程执行各自的迁移，需要数据库权限。确认迁移成功后再启用，失败时查看站点日志。TelegramCheckin 保存签到流水，RenewalBilling 保存账单、收据、投递状态并安装邮件模板，RealNameVerify 保存认证状态，WhaleLoginDevices 保存登录元数据且默认关闭 IP 记录。
5. **重载工作进程。** 按站点已有部署方式重载 PHP / PHP-FPM / Octane 以及相关队列 / Horizon 工作进程，确保新文件和插件钩子被加载。RealNameVerify 启用前未加载插件的旧 worker 不能靠配置刷新自动补上门禁；不要重新启动已停用的 WS daemon。账单与实名插件还要求 Xboard 定时调度持续正常运行。
6. **清理缓存并做站点验收。** 不要在 CDN / 反向代理强制缓存订阅路径、`/billing/`、认证页或认证 API；实名主题引导还需要清除已有用户中心根 HTML 缓存。用受控测试账户检查浏览器、实际订阅客户端、Bot 私聊、邮件链接及相关门禁，再按业务流程上线。

停用与卸载不同：**卸载可能回滚插件迁移，删除签到流水、历史账单 / 收据或本地认证记录**；先备份并核对站点的 Xboard 行为。回退代码不能自动恢复已删除的数据。恢复数据库或回退版本也不会自动删除 Didit 端已采集的资料。

安装服务器不需要本仓库的 Node.js 开发依赖，也不应复制 `tests/`、`.tools/`、`vendor/`、`node_modules/` 或演示输出到生产插件目录。Didit 验签所需的隔离代码已随实名插件打包，不需要另外安装 Didit SDK。

## 验证范围与上线边界

本仓库的测试工具使用上游插件基类 / 钩子快照、Illuminate 路由 / Blade、模型替身、内存 SQLite、模拟 Didit HTTP 和浏览器夹具。它们用于检查本地逻辑，不等于完整 Xboard 部署验收。

**尚未完成生产 Xboard、真实 Didit 账户 / Key / 证件、真实外网 Webhook、生产 MySQL / PostgreSQL 并发锁竞争的联调验证。** 后台 ZIP 上传与升级、真实迁移、SMTP / 队列 / 调度、真实付款回调、节点同步、应用唤起及最终客户端更新，都必须在目标环境另行验证。不要据本地模拟结果宣称生产实名流程、外网回调或并发事务已获验证。

实名认证的详细测试覆盖与限制见 [tests/realname/README.md](tests/realname/README.md)。所有演示用户、panel token、订阅 token、Didit Key、会话及结果都是虚构数据；测试服务不能暴露到公网，测试脚本不能复制到生产站点。

## 本地开发与测试

以下命令均在**仓库根目录**执行。仅安装插件的站点管理员无需执行本节。

### 开发环境

- PHP **8.2+**、Composer **2.x**，并满足锁定依赖的扩展要求。
- 启用 `mbstring`、`iconv`、`openssl`、PDO 与 **`pdo_sqlite`**；实名认证测试使用内存 SQLite，不是生产数据库。演示还需要 `session`，打包需要 **`zip` / `ZipArchive`**；`ctype`、`filter`、`tokenizer` 等基础扩展及其他依赖以 Composer 平台检查为准。
- Node.js **20.9+** 与 npm；建议使用当前受支持的 **LTS**。最低版本来自当前锁定的 Playwright / sharp 等开发依赖，不代表推荐继续使用已结束支持的 Node 版本。
- 允许测试运行器创建独立 PHP 子进程，并确保 `tests/output/` 可写。部分 Windows 本地工作区可能另有 `.tools/php/php.exe`，但它不是通用前提，也不保证随仓库提供。

安装依赖：

```bash
composer install
```

```bash
composer check-platform-reqs
```

```bash
npm ci
```

### PHP 与 JavaScript 测试

运行默认 PHP 测试组和打包回归：

```bash
composer test:all
```

`test:all` 分别启动六个独立 PHP 插件测试入口，避免各插件的模型 / 类替身互相污染，并运行 `test:package` 的隔离打包回归；实名认证运行器还会把自己的九套测试分进程执行。也可单独运行：

```bash
composer test:subscription
```

```bash
composer test:telegram
```

```bash
composer test:billing
```

```bash
composer test:realname
```

```bash
composer test:subscription-guard
```

```bash
composer test:whale-devices
```

```bash
composer test:package
```

兼容旧工作流的命令仍然**只运行订阅展示页测试**，并不等于全量测试：

```bash
composer test
```

JavaScript 单元测试入口：

```bash
npm test
```

它运行 `node --test tests/realname/auth.test.cjs`；原有 `npm run test:realname:js` 入口也保留。它不启动浏览器，也不访问 Didit。

### Whale 在线设备集成测试

`composer test:whale-devices` 覆盖聚合逻辑，已纳入 `test:all`。实际 ZIP 的集成测试单独运行，使用下节所述的独立 Xboard 源码、对应锁定依赖、内存 SQLite 和 Redis 测试替身，不会连接生产数据。已核对官方 `935522d` 和 [`d826a3b`](https://github.com/cedar2025/Xboard/commit/d826a3b32f73bde24acce2a3ab033c6538ce121d)。

```bash
php tools/package.php WhaleDevices
```

```bash
composer test:whale-devices:integration -- /path/to/xboard /path/to/xboard/vendor/autoload.php dist/WhaleDevices-1.0.0.zip
```

### Whale 登录设备集成测试

`composer test:all` 不下载上游源码，也不包含这项测试。此测试使用未打补丁的官方 [cedar2025/Xboard `935522d`](https://github.com/cedar2025/Xboard/commit/935522d28bbeb666824facd8bdd674db8ab37df1)、该提交的 `composer.lock` 所安装的 Laravel/Sanctum 等依赖，以及 PHP 的 `pdo_sqlite` 和 `zip` 扩展。请在独立的测试目录准备源码和依赖，不使用生产面板、`.env` 或此仓库的 `vendor/autoload.php`。

```bash
php tools/package.php WhaleLoginDevices
```

```bash
composer test:whale-login-devices -- /path/to/xboard /path/to/xboard/vendor/autoload.php dist/WhaleLoginDevices-1.0.0.zip
```

脚本将安装包交给官方 `PluginManager`，在临时目录和内存 SQLite 中验证上传、安装、启停和卸载，并通过官方路由测试会话签发、读取、到期与撤销。不覆盖实际 MySQL/MariaDB、Docker 生命周期或生产代理链路。

### 浏览器演示与回归

浏览器脚本**不会自行启动预览服务**。先安装依赖，再在两个独立终端保持本机服务运行：

```bash
php -S 127.0.0.1:8788 tests/preview.php
```

```bash
php -S localhost:8790 tests/realname/preview.php
```

- 订阅演示：`http://127.0.0.1:8788/s/demo-token`；状态和客户端说明见 [SubscriptionPage/README.md](SubscriptionPage/README.md)。
- 实名演示：`http://localhost:8790/demo/login?state=unverified`；其他状态、主题夹具及限制见 [测试说明](tests/realname/README.md)。
- `.claude/launch.json` 只是可选的、本机使用且被忽略的启动配置，**不保证随仓库或发布提供**，不要假定所有工作区都有预配置的启动项；没有它也可使用上述命令。演示不是完整 Xboard / Whale SPA。

安装 Playwright Chromium，供默认的订阅浏览器脚本使用：

```bash
npx playwright install chromium
```

然后在另一个终端运行订阅浏览器回归。现有脚本默认地址仍为 `8787`，本说明在 `8788` 启动，因此显式传入 `PREVIEW_URL`：

```bash
PREVIEW_URL=http://127.0.0.1:8788 npm run test:browser
```

实名浏览器脚本默认连接 `http://localhost:8790`，保持原有默认浏览器 `msedge`：

```bash
npm run test:realname:browser
```

`BROWSER_CHANNEL` 为可选项，用于选择本机已安装的浏览器，例如 `chrome` 或 `msedge`；订阅脚本未设置时使用 Playwright Chromium，实名脚本未设置时使用 Edge，并非自动回退到已下载的 Chromium。比如已安装 Chrome 时可运行：

```bash
BROWSER_CHANNEL=chrome npm run test:realname:browser
```

可用 `REALNAME_PREVIEW_URL` 更改实名服务地址，或用 `PREVIEW_URL` 更改订阅服务地址；地址必须与实际运行的本机预览服务一致。上述临时环境变量写法适用于 Bash / Git Bash。

订阅浏览器检查会读取二维码并核对解码值、检查复制分支、设备适配和实时深浅模式；实名浏览器检查会拦截 Didit 导航，不访问真实认证服务。导入点击也不会实际启动订阅客户端。截图等输出保存在 `tests/output/`，不进入生产安装包。

## 本地打包

发布安装优先使用 Releases 附件。获授权的维护者可在开发环境使用以下命令生成单插件 ZIP 和同名 `.zip.sha256`：

```bash
php tools/package.php SubscriptionPage
```

```bash
php tools/package.php TelegramCheckin
```

```bash
php tools/package.php RenewalBilling
```

```bash
php tools/package.php RealNameVerify
```

```bash
php tools/package.php SubscriptionGuard
```

```bash
php tools/package.php WhaleDevices
```

```bash
php tools/package.php WhaleLoginDevices
```

输出目录为 `dist/`，文件名包含对应 `config.json` 的版本号；省略插件参数时默认打包 SubscriptionPage。安装包按单插件目录组织，包含所需运行文件、许可证和相关第三方声明，不打包开发依赖与测试工具。构建会核对完整清单及文件内容，已有版本内容不同时不会静默覆盖。生成安装包不代表已通过真实站点验收。

只校验已有安装包与当前源码、许可及 SHA-256 是否一致，不重新打包：

```bash
php tools/package.php RealNameVerify --check
```

维护与发布流程见 [CONTRIBUTING.md](CONTRIBUTING.md)，版本变更见 [CHANGELOG.md](CHANGELOG.md)。

## 许可与第三方权利

- **自有代码**：使用、修改、分发等权限以 [LICENSE](LICENSE) 和权利人的另行书面授权为准。私有仓库访问权或能够读取 ZIP 内的 PHP 文件，不等于获得开源许可或任意再分发权；专有发布也不意味着 PHP 源码已加密。
- **历史 MIT 授权**：已经依法取得的 MIT 版本及相应副本继续按其原许可使用；本次版本过渡不追溯撤销已有 MIT 授权。
- **第三方代码与素材**：其原有版权、许可和署名义务均须保留，不受本项目专有许可覆盖。汇总见 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)，另见订阅插件的 [图标来源声明](SubscriptionPage/THIRD_PARTY_NOTICES.md) 和实名插件的 [Didit 验签代码声明](RealNameVerify/THIRD_PARTY_NOTICES.md)。
- **图标与商标**：客户端名称及标志属于各自权利人；本次保留图标以发布方确认的独立授权为依据，授权凭据不公开，也不自动延伸给下载者。随包保留上游许可和源图；来源记录不等于通用再分发或商标授权。Hiddify 和 Orz 等材料另有适用限制，另行使用或分发前须核对自身权限。
