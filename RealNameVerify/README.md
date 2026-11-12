# Didit 实名认证 v1.0.1

Xboard 独立功能插件。未完成身份认证的账户不能下单、结算、兑换礼品卡、读取订阅或使用其他用户功能；用户中心会引导到独立认证页面。通过 Didit 的证件核验、活体检测和人证比对后恢复使用。

## 安装前先看

- **v1.0 仅支持 HTTP 节点同步，不支持当前 Xboard 的 WebSocket 节点模式。** 上游的 WS 增量授权没有可拒绝的插件钩子，全量过滤不足以防止绕过。启用前必须停止旧 `ws-server` daemon、关闭 Supervisor / systemd 的自动拉起，并让节点使用 HTTP 同步；插件启用时会拒绝新 WS 启动 / 重启 / reload。若你的站点必须使用 WS，**不要启用本安装包**。插件无法追溯控制从未加载它的既有进程，不会声称已解决此限制。
- **启用后立即对全部现有账户生效**，不会把老用户或已有套餐自动标记为已认证。先在独立测试站确认配置，再安排生产启用时间并通知用户。
- 管理后台和支付通知不受此门禁影响，避免管理员无法配置或已收款订单无法入账。管理员 / 员工使用自己的用户中心购买时仍需认证，没有隐性豁免。
- 本插件对接 **Didit v3、live 应用**。Sandbox 的模拟通过不能解锁生产账户；本地演示 / 测试不是真实认证。
- 必须使用 HTTPS、与用户中心**同源**的认证地址。插件不支持跨域读取主题登录凭据。
- 本插件核验身份，不承诺特定国家证件都受 Didit 支持，也不替代站点的合规、隐私政策或法务评估。

## 安装

1. 先确认节点使用 HTTP 同步。如曾启用 WebSocket，停止旧 daemon，并关闭 Supervisor / systemd / Docker 重启策略的自动拉起，再执行后续步骤。
2. 将 `dist/RealNameVerify-1.0.1.zip` 上传到 Xboard 管理后台的插件管理页面。
3. 安装「Didit 实名认证」，**先填写下节配置，再启用**。
4. 安装时 Xboard 自动运行插件迁移，创建 `real_name_verifications` 表；不修改核心用户表。
5. 按站点现有方式重载 PHP / Octane / 队列工作进程，并清除用户中心 HTML 的 CDN / 反向代理缓存。旧 worker 若从未加载插件，不能靠运行时配置刷新补上门禁。
6. 确认 Xboard 原有的每分钟调度正常运行。Webhook 的待同步状态由调度或用户点击「刷新认证状态」拉取确认。

如需要手动停止上游 WS daemon，在 Xboard 根目录执行（也要处理进程守护的自动重启设置）：

```bash
php artisan ws-server stop
```

```bash
php artisan ws-server status
```

也可将 `RealNameVerify/` 放在 Xboard 的 `plugins/RealNameVerify/` 后从后台安装、配置并启用。**目录必须名为 `RealNameVerify`，code 为 `real_name_verify`**。

服务器不需要安装本仓库的 Node.js 开发依赖，也不需要额外执行 Composer 来安装 Didit SDK。本插件内置了隔离命名空间的官方 Webhook 验签子集，许可证和来源见 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)。

## Didit 控制台配置

打开 [Didit Business Console](https://business.didit.me)，使用一个 **live Application**：

1. 创建并发布身份核验 Workflow，至少包含并强制通过：
   - ID Verification（证件核验）
   - Liveness（活体检测）
   - Face Match（人证比对）
2. 复制 Workflow 的稳定 UUID，填入插件的「Didit Workflow ID」。**不要使用只有邮箱 / 手机验证的流程。**
3. 创建该 Application 的 API Key，授予创建 session、读取 session decision 所需权限，填入「Didit API Key」。
4. 创建 Webhook destination，填写：

   ```text
   https://你的用户中心域名/api/v1/real-name-verify/webhook
   ```

   - Payload version：`v3`
   - 订阅事件：`status.updated` 和 `data.updated`
   - 将此 destination 的 `secret_shared_key` 填入插件「Didit Webhook Secret」。**它不是 API Key。**
5. 若配置了 callback 域名白名单，允许用户中心的 HTTPS origin。
6. 插件的「用户中心 HTTPS 地址」留空继承 Xboard `app_url`；或填写 `https://panel.example.com` 这样的根地址，不带路径、查询参数或 hash。

插件创建会话时自动传入以下**浏览器回跳地址**：

```text
https://你的用户中心域名/real-name-verify
```

它与 Webhook 地址不同。`verificationSessionId`、`status=Approved` 等回跳参数不是认证凭据，插件不会据此放行。

> Didit 的套餐、费用、文档支持范围和数据保留规则可能变化，请以控制台当前显示为准。创建会话可能产生费用；不要把旧版「免费无限次」等介绍当作保证。

### 建议同时设置

- **隐私政策**：在本站说明 Didit 处理哪些资料、用途、保留期、删除 / 申诉渠道，再填「站点隐私政策地址」。默认页面在新建会话前要求明确勾选同意。
- **重复身份规则**：如果要求「一人一账户」，在 Didit Workflow 把重复人脸 / 重复身份信号配置为 Review 或 Decline。Didit 默认的部分重复信号只是提示，**本插件不额外收集证件号，也不承诺原子级一人一户唯一性**。
- **保留策略**：在 Didit 的 Data retention 设置按业务需要选择期限。本地重置、禁用插件或卸载插件，不等于删除 Didit 端的资料。
- **密钥管理**：Xboard 将插件配置写入数据库，本版后台没有专用密码输入类型。限制管理员、数据库和备份访问；不要把 API Key / Webhook Secret 放进主题自定义脚本。

## 使用流程

1. 用户登录用户中心。
2. 自动引导脚本读取当前主题已有的同源 panel 登录凭据，调用插件的已鉴权状态接口。未认证则进入 `/real-name-verify`。
3. 用户阅读说明并同意，点击「前往 Didit 认证」。证件与人脸资料直接在 Didit 页面采集。
4. Didit 回跳后，用户点击「刷新认证状态」；或等待每分钟调度处理已验签的 Webhook 通知。
5. 只有服务端从 Didit retrieve-decision API 确认 **live、总体 Approved，且证件 / 活体 / 人证比对均有 Approved 结果**，才能恢复使用。

审核中继续等待；需要补交材料时继续原会话；未通过 / 中止 / 过期可在额度内重新申请。默认每账户每 UTC 日最多尝试创建 **3 次**，可设为 1–10 次。继续已有会话不消耗新建次数。创建请求失败也计入尝试，且不会自动重试付费创建请求。

「刷新认证状态」向 Didit 查询，最多每账户每 15 秒一次；页面每 10 秒只轮询**本站本地状态**，不会自动反复请求第三方 API。页面隐藏时停止轮询。

## 拦截范围

| 入口 | 未认证时的行为 |
| --- | --- |
| `/api/v1/user/*`、`/api/v2/user/*` | 除下述最小登录检查外，HTTP `423`、`code=REALNAME_REQUIRED`，不执行控制器 |
| 下单、已有订单结算、续费 / 流量重置购买 | 不允许；服务层 `order.create.before` 再次检查，覆盖 RenewalBilling 的下单路径 |
| 礼品卡、优惠券、工单、邀请、个人修改等用户接口 | 不允许 |
| `/user/info`（v1 / v2，GET / HEAD） | 仅返回 `id`、`email`、`banned`、`real_name_required`，用于防止主题把未实名误当作登录失效；不返回 UUID、套餐、余额或订阅 |
| `/s/{token}` 和旧订阅 API | 浏览器和订阅客户端都拒绝，`raw=1` 不绕过；先于 SubscriptionPage 处理 |
| `client` 中间件保护的应用配置 / 版本接口 | 原始订阅 token 校验之后再核验身份；包括 `/api/v1/client/app/getConfig` 的直接 UUID 配置导出，不替换核心鉴权 alias |
| RenewalBilling 的签名账单 / 收据页及付款入口 | 先验证原有 relative 签名，再按目标账户核验；未实名不能利用签名链接绕过，HTML 引导到认证页 |
| HTTP 节点同步用户列表 | 批量过滤未认证 UUID；**节点下次同步后生效，不保证立即断开已建立的连接**。v1 不支持 WS 增量同步 |
| 官方 Telegram / TelegramCheckin | 未认证时拦截绑定、账户、流量、订阅地址、签到和申请加入订阅群；帮助 / 开始说明、解绑等安全退出功能保留。群加入在原 Webhook 验证之后、核心批准之前拦截 |
| 登录、注册、找回密码、OAuth 登录回调 | 保留，以便用户登录并认证 |
| 管理后台、支付通知、节点流量上报 | 保留，不伪造收款失败、不修改历史付款 |
| 插件认证页、本人状态 / 创建 / 刷新接口 | 保留；敏感接口必须通过 Xboard 原有 panel API 鉴权 |

第三方插件若直接写核心数据库、另开不受 `user` 中间件保护的业务接口，不能凭此插件自动覆盖所有自定义逻辑；需要单独接入认证检查。已付款订单仍按原流程入账，但未认证账户仍无法读取订阅，且不在节点同步授权列表中。

## 主题兼容与自动引导

已检查以下主题的实际存储和路由约定：

- Xboard 官方默认主题：`VUE_NAIVE_ACCESS_TOKEN` 的 `{value,time,expire}`，`expire` 为绝对 Unix 毫秒时间。
- 当前工作区 Whale-Network 2.1.6 / EZ-THEME-R 衍生主题：`auth_data`、`cookie_auth_data` 和同源 `auth_data` cookie；不将订阅 `token` 当作 panel 登录凭据。

插件通过 `web` 响应中间件在用户中心根 HTML 的 `<head>` 前段注入同源 JS / CSS，不改主题源码、编译 chunk 或核心文件。不依赖菜单 DOM 选择器、Vue 私有实例，也不占用主题原有的 `#/verify` OAuth 回调。

- 新版本脚本由插件路由直接提供，不依赖 Xboard 升级插件时重新复制 public 静态资源。
- 后端门禁独立于脚本。删除 / 禁用 JS、直接调用接口或伪造本地「已认证」标记都不能取得用户功能权限。
- 自动引导可在插件配置中关闭；**关闭不会关闭服务端拦截**。
- 主题若把 API 指向另一个 origin、改了登录存储格式、根页面不是 Xboard 的 `/`，需另行适配；当前版本不猜测未知凭据。
- 若站点额外设置 CSP，须允许插件的同源脚本与样式。插件会尽量沿用现有 script nonce，但**不会削弱或移除站点 CSP**。阻止脚本时后端仍拦截，自动跳转可能不可用。
- CDN / Nginx 不应静态缓存 `/`、`/real-name-verify`、`/api/v1/real-name-verify/*` 或 `423` 响应。已有缓存需要主动清除，不能只依赖新增响应头。

## 审批变更、调度与故障恢复

认证不是永久锁存的 `verified=true`：

- Approved 后也可能被 Didit 改为 Declined / Resubmitted / Kyc Expired。
- 新的合法 Webhook 通知会持久化待同步标记，并使既有批准暂时失效；通知中的状态本身不能授予通过。
- Webhook **不进行耗时第三方请求**，落库后立即返回 `202`，适应 Didit 的约 5 秒回调时限。
- 正常等待中的会话每约 5 分钟后台确认一次，Approved 每约 12 小时复查；每分钟调度按到期顺序处理，默认每批最多 25 个会话。
- 已确认结果最多允许缓存 24 小时。调度 / 网络长期失效后会暂停放行，用户可刷新原会话结果，**无需为重新确认而再次拍证件**。
- 同步失败保留待同步标记并退避，不把第三方错误当作已认证。

在 Xboard 根目录可手动运行：

```bash
php artisan realname:sync --limit=25
```

`--limit` 支持 1–100。输出说明处理数、失败数和仍待同步数，不会隐藏批量上限。账户量大时按配额、运行时长和待同步数量调整运维频率；不要把调度未运行误认为 Didit 审核中。

更换 Workflow 或需要用户重新认证时，撤销指定用户的本地会话关联：

```bash
php artisan realname:reset 123
```

命令会交互确认；自动化可显式加 `--force`。不会将账户标记为通过，不清除当日尝试计数，不删除 Didit 资料，也不会让旧会话的回调重新绑定到账户。没有「手动通过」接口。

## 安全和数据

- v3 固定 API origin：`https://verification.didit.me`；禁止跟随 API HTTP 重定向，不接受客户端指定 provider URL。
- Webhook 使用官方 PHP SDK 的完整 raw-body / V2 HMAC、常数时间比较、签名内时间戳 ±300 秒、头 / body 时间戳绑定和 Previous 轮换签名。**不接受只有已弃用 Simple 签名的请求**。
- 当前 `session_id + vendor_data + workflow_id` 与本地账户关联；`vendor_data` 为服务端生成、重试时保留的随机匿名账户标识，不是邮箱、证件号或可由浏览器指定的 user ID。
- 长期 worker 的每次检查都从主数据库读取插件启用状态和配置，不依赖已加载的 PluginManager 配置副本；修改 Workflow / 密钥或禁用插件不会一直沿用旧值。首次安装、启用和更新代码仍必须按部署方式重载 worker。
- 会话创建、刷新、重置和回调更新在数据库中锁定已有核心用户行，防止首次创建并发重复会话和旧响应覆盖新会话。不依赖进程内数组锁作为生产并发保证。
- Didit 会话 URL 是 bearer capability，使用 Laravel `APP_KEY` 加密后保存；只向该账户已鉴权的页面 API 返回，前端再次校验 Didit HTTPS 域名。
- 本地保存会话 ID、状态、匿名标识、尝试计数和时间，不保存姓名、证件号码、证件 / 人脸图片、完整 decision 或 Webhook payload。错误响应和日志不输出密钥或第三方原文。
- 页面使用 nonce CSP、禁止嵌入、禁止索引、`no-store`、`no-referrer`；长期 panel token 不进入 URL、Didit metadata 或回跳地址。
- 禁用插件会停止新请求的门禁，不删除记录。**卸载可能由 Xboard 回滚迁移并删除本地记录**；先备份并核对上游迁移行为。重装后的本地状态不保留，不要在生产随意卸载。

## 兼容依据与验证边界

按 2026-11-13 检查的 [cedar2025/Xboard `d826a3b`](https://github.com/cedar2025/Xboard/commit/d826a3b32f73bde24acce2a3ab033c6538ce121d)，PHP 8.2+ / Laravel 12 插件系统开发。依赖 `InitializePlugins` 在路由匹配前初始化、插件 routes 自动加载、`order.create.before`、`client.subscribe.before`、`server.users.get` 和 Telegram 的现有钩子。

官方参考：

- [Didit 创建会话](https://docs.didit.me/sessions-api/create-session)
- [读取决定](https://docs.didit.me/sessions-api/retrieve-session)
- [验证状态](https://docs.didit.me/integration/verification-statuses)
- [Webhook](https://docs.didit.me/integration/webhooks)
- [PHP SDK](https://docs.didit.me/integration/server-sdks/php)
- [数据保留](https://docs.didit.me/console/data-retention)
- [Xboard 插件加载](https://github.com/cedar2025/Xboard/blob/d826a3b32f73bde24acce2a3ab033c6538ce121d/app/Services/Plugin/PluginManager.php)

本仓库验证使用真实 Illuminate 路由 / 数据库 / Blade 和上游插件基类 / 钩子快照、SQLite、模拟 Didit HTTP，以及浏览器测试。**没有接入用户生产 Xboard、真实 Didit Key、真实证件或生产 MySQL / PostgreSQL 并发环境**。后台 ZIP 上传、真实外网回调、生产节点同步与实际扣费不在本地模拟覆盖范围内，不能据本地通过声称已经完成真实实名认证联调。

开发测试和演示命令见本仓库的 `tests/realname/README.md`（仅开发目录，不包含在生产安装包中）。打包：

```bash
php tools/package.php RealNameVerify
```
