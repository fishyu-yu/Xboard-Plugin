# Didit 实名认证 v1.2.2

Xboard 独立功能插件。账户默认无需实名，管理员可以按用户启用或取消 Didit 实名要求。

## 1.2.2 HTTPS 与 App 兼容性

- **升级前**先确认用户中心与认证 API 使用有效的 HTTPS 证书。认证页面、用户及管理 API、Webhook 拒绝明文 HTTP（400 `REALNAME_HTTPS_REQUIRED`），不重放包含凭据的请求；站点首页在 HTTP 下不注入认证脚本。请在入口层关闭公网 HTTP 或只将普通网页访问跳转至 HTTPS；不能依靠重定向保护已通过明文发送的凭据。
- TLS 在反向代理终止时，请配置 Laravel 仅信任实际代理的 IP，并由网关覆盖 `X-Forwarded-Proto`。外部已使用 HTTPS 却收到上述错误时先检查代理配置，不要信任所有来源。请将节点与面板的同步地址也设为 `https://`，保持轮询模式。插件不修改外部服务器的证书或节点配置。
- `required: false` 是正常的账户豁免，不代表 `verified: true`。此时 `can_start`、`can_resume` 为 false，`attempts_remaining` 为 0，链接和重试时间为空；未曾通过的账户状态为 `unverified`，保留有效通过记录的为 `approved`。Whale App 3.4.3 对豁免状态报格式错误，需要更新客户端解析器；仅更新插件不能替换 App。不要通过伪造通过状态解决兼容性问题。
- 从 1.2.1 升级不新增数据库迁移。保留现有配置和记录，升级后重载常驻进程并清理缓存。

## 1.2.1 认证页面与 App 内说明

- 认证页将原品牌 `Whale Network` 显示为 `Whale Network Inc.`，保留其他自定义品牌。用户菜单、认证页和仪表盘提示采用 Whale Theme 2.4 的黑白配色与紧凑导航。手机使用单列分组，提示避开主题底部导航。
- App 从「查看本站认证说明与隐私政策」打开同一个 `/real-name-verify` 地址。没有网页登录凭据时优先展示流程与资料处理说明，阅读无需登录。配置了 HTTPS 隐私政策时，可在当前窗口打开。App 已登录不代表网页也已登录。
- 原生客户端通过已有的 `message` 字段获得下一步提示。ZIP 不替换 Flutter 控件或 Didit 的拍摄界面。未修改认证接口结构、授权、次数或计费规则。
- 从 1.2.0 直接上传 ZIP 升级，无新增迁移。保留原配置，重载常驻进程并清理页面缓存；升级前确认隐私政策与本站的身份信息保留规则一致。

## 1.2.0 订阅拦截联动

本版增加可选的订阅拒绝展示钩子。与 [SubscriptionGuard](../SubscriptionGuard/README.md) 一起启用时，要求实名但未通过的账户会收到无效提示节点，浏览器打开订阅链接会跳到面板或指定页面。其他入口、节点同步和实名判定不变；未启用订阅拦截插件时，仍返回原有 HTTP 423 JSON。由 1.1.0 直接上传 ZIP 升级即可，无新迁移，不要卸载旧版。

## 1.1.0 按用户设置实名要求

- 打开「插件管理 → Didit 实名认证 → 认证用户」，按邮箱或用户 ID 搜索任意账户。点击编辑，在「管理操作」中选择「要求实名」或「取消实名要求」，填写原因并保存。
- 用户可在各页面之间导航。被要求实名且尚未通过的用户会看到「前往认证」提示，相关服务端接口仍要求通过认证。认证页的「菜单」链接到 Whale 主题的仪表盘、套餐、订单和账户设置等页面。其他主题提供仪表盘入口。
- **升级后，既有和新注册账户默认无需实名。** 本版增加一条只加列迁移，保留会话、认证结果、加密身份快照和人工判定。可在后台为仍需实名的账户设置要求，已有有效认证可以继续使用。
- 原「未实名时允许进入仪表盘」开关已移除。可在「运行状态」控制是否显示实名提示。节点授权在 HTTP 节点下次同步时更新。
- 从 1.0.5 升级请直接上传 1.1.0 安装 ZIP，在后台完成升级并确认插件迁移已执行。按部署方式重载 PHP / Octane / 队列进程，并清理用户中心 HTML 缓存。

## 1.0.5 管理路由修复与仪表盘实名入口

- 修复后台管理页报错 `The route api/v2/{secure_path}/plugin/real-name-verify/... could not be found`：管理 API 不再依赖插件启动时读取 `admin_setting('secure_path')`，而是随插件路由文件一起，以 `api/v2/{securePath}/plugin/real-name-verify/*` 动态段匹配；单段和多段管理员路径都可用，仍由 `AdminAuth` 校验 Sanctum 管理员身份。
- 仪表盘用户菜单新增「实名认证」入口：未认证、审核中、已过期等状态显示对应徽标并链接到认证页面；已认证账户在同一位置显示「已认证」。状态由现有 `status` 轮询更新，切换账户或退出时同步移除。
- 1.0.5 **无新迁移**。从 1.0.4 直接上传 ZIP 升级，并按要求重载 PHP / PHP-FPM / Octane / 队列 worker、清理 OPcache。若升级后管理接口仍 404，请确认插件处于启用状态、worker 已加载新代码，且未使用会排除运行时插件路由的路由缓存配置。
- 后台管理功能、身份快照、人工状态和 1.0.4 的迁移说明见下节；从 1.0.3 升级仍需执行 1.0.4 的只加列迁移。

## 1.0.4 仪表盘软引导与退出登录

- 未实名用户默认可以进入**仪表盘**：仪表盘上显示实名提示、前往认证和退出登录入口；套餐、订单、账户设置等其他用户页面仍跳转认证页。可在插件配置关闭「未实名时允许进入仪表盘」，恢复所有页面强制跳转。
- **所有真实用户数据仍由服务端门禁拦截**。软引导只是页面呈现，`/api/v1/user/*`、订阅、订单、节点和其他业务数据不会因进入仪表盘而开放。
- 仪表盘错误只在实际收到 `REALNAME_REQUIRED`（HTTP 423 / 明确的 `real_name_required`）时替换为实名说明；网络、500、配置、认证服务故障等错误保持原提示，不会统一伪装成“未实名”。仅对当前主题明确显示的通用仪表盘错误做这一替换，其他错误文字不改。
- 认证页和仪表盘提示始终提供**退出登录**。退出使用主题已有的 `?logout=true` 清理入口并导航到登录页，避免强制跳转后无法退出；会清除同源认证存储，未认证状态不会再被锁定。
- 退出只结束当前浏览器的登录状态；本插件不新增服务端 token 吊销接口，服务端 token 的过期/吊销仍按 Xboard 既有机制。
- 认证页的注销入口和页脚「退出登录」在配置加载后始终可见，不再依赖前端是否成功读取到特定主题的 token 键。

### 认证用户与运行状态管理（Xboard 原后台）

- 不新开独立后台：在现有「插件管理 → Didit 实名认证」导航内增加两个页面，使用 Xboard 自带的 `admin_menus` / `admin_crud` 渲染。
- **认证用户**：分页、邮箱/用户 ID 搜索与排序；显示 Didit decision 中的姓名、身份编码、证件类型/签发国、出生日期和本地放行状态。可对单个账户执行「人工通过」「撤销认证」「恢复自动判定」「重置会话并要求重新认证」。
- **运行状态**：API Key / Workflow / Webhook Secret / 用户中心地址是否就绪、当前记录与同步队列数量、最近确认时间；可调整页面引导、仪表盘放行、每日创建次数、Sandbox 放行，并可「保存时排入一次同步」。
- 管理接口挂在 Xboard 管理员路径 `api/v2/{secure_path}/plugin/real-name-verify/*`（1.0.5 起按动态段匹配，不再依赖启动时读取 `secure_path`），使用核心 Sanctum + `is_admin` 校验；匿名或普通用户 token 一律 403。响应 `no-store`，不返回 API Key、Webhook Secret、会话 URL 或 `vendor_data`。
- 人工通过/撤销只写 `manual_status`，**不改写 Didit 原始 `status` / `verified_at`**。人工通过不随 24 小时确认窗口过期；人工撤销优先于任何 Didit Approved；「恢复自动判定」清除人工覆盖。重置会清除会话关联与加密身份快照，保留人工状态和当日次数。存在人工状态时用户不能新建认证会话，需要重新走 Didit 流程时请先「恢复自动判定」再「重置」。
- 所有人工操作必须填写原因（2–190 字），记录 `manual_by` / `manual_at` / `manual_reason` 与 `last_admin_*`，并写站点日志；日志不记录原因内容、邮箱或身份字段。
- 后台菜单需要包含 `admin_menus` / `admin_crud` 插件运行时的新版 Xboard（2026-11-13 `d826a3b` 起）。旧版会忽略这些声明，插件主体、认证页与服务端门禁不受影响。
- 1.0.4 之前已有的认证记录没有身份快照；用户下次刷新结果或调度复查读取 decision 时会自动补充，重置后则需要重新认证才能再次生成。姓名/编码等字段不可在后台手工编辑，避免与 Didit 结果不一致。

从 1.0.3 直接上传 1.0.4 ZIP 升级，新增一条**只加列、不改写历史记录**的迁移（`environment`、加密身份快照、人工状态与审计列）；保留原有 Didit 配置和认证记录。升级后按部署方式重载 PHP / Octane / 队列并发起一次迁移检查。软引导配置默认开启，若站点仍需原有强制跳转行为，请在插件设置关闭「未实名时允许进入仪表盘」。

## 1.0.3 Whale-Theme 界面重构

认证页对齐 [Whale-Theme 2.1.6](https://github.com/fishyu-yu/Whale-Theme) 的现行门户界面，而不是旧版深蓝营销页或暖灰独立卡片：

- 1240px 门户容器、品牌页头、29px 页面标题、24px 细边框卡片，以及随深浅色反转的胶囊主按钮。
- 桌面为认证状态 / 操作与流程 / 隐私说明双列；760px 以下改为单列，适配 320px 手机。
- 从已保存的 `theme_<当前主题名>` 读取公开的品牌、Logo 和默认外观，留空继承站点名称 / Logo。仅投影这几个公开字段，**不把完整主题配置送到浏览器**。
- 默认标识采用该主题原创鲸鱼轮廓，并保留 MIT 来源与许可；自定义 Logo 支持同源根相对路径和 HTTPS，加载失败显示本地标识。图片 CSP 只增加已配置 Logo 的来源，不放开脚本或 API 连接。
- 外观菜单与主题共享 `whale-appearance`（`system` / `light` / `dark`），支持键盘、跨页变化、实时系统偏好。旧 `theme` 键只作为解析后的颜色缓存，**不拿它覆盖用户的跟随系统选择**。
- 保留 1.0.2 的脱敏错误诊断，减少重复文案。页面不展示未认证可用的套餐、订单或其他业务导航，**未改变认证门禁、计费重试、审批与限额规则**。

从 1.0.1 / 1.0.2 直接上传 1.0.3 ZIP 升级即可，无新迁移，不要先卸载或清除认证记录。保留原有 Didit 配置，按部署方式重载 PHP / Octane / 队列并清除认证页缓存。本次 UI 重构**不解决 Didit HTTP 403 的应用权限 / 授权问题**，诊断与 HTTP-only 上线边界继续有效。不修改 Whale 主题源码，也不依赖 Vue / 主题打包资源运行。

## 1.0.2 诊断补丁

本版修复旧版将多种故障合并成「认证服务暂时不可用」的问题，并按实际操作显示「新建认证会话失败」「刷新认证结果失败」或「读取状态失败」。**它改进可定位性，不代表已查明或修复目标服务器的真实配置 / 网络问题。**

- 页面错误区和 JSON 错误响应会保留固定诊断代码、操作阶段、原始 Didit HTTP 状态；可识别时附安全的 cURL 错误号与 API 版本。
- 不返回第三方响应原文、请求 URL、API Key、panel token、会话 URL、个人资料或异常堆栈；诊断字段采用硬白名单。
- Didit 的 HTTP 401 / 403 属于第三方鉴权 / 权限问题，本地仍返回服务错误，**不会误注销面板用户**。
- 新建会话不自动重试；错误页的「重试读取状态」只读本站 GET，不再次创建或增加新建次数。新建请求本身的尝试计数规则保持不变。
- 前端请求等待上限调整为 25 秒，留出服务端 15 秒第三方请求及返回诊断的时间；服务端超时和重定向安全策略不变。

| 诊断代码（省略 `REALNAME_` 前缀） | 含义 / 建议 |
| --- | --- |
| `PROVIDER_AUTH_FAILED`，Didit HTTP 401 | 检查应用 API Key 是否有效及属于正确应用；不要把 Webhook Secret 当 API Key |
| `PROVIDER_FORBIDDEN`，HTTP 403 | 检查应用权限、Workflow 授权和 IP 限制 |
| `PROVIDER_BAD_REQUEST`，HTTP 400 / 422 | 核对 Workflow ID、发布状态及 callback 设置；不表示这些项目一定全部错误 |
| `PROVIDER_NOT_FOUND`，HTTP 404 | 检查 API 路径 / 版本、资源所属应用及会话 / 工作流是否存在 |
| `PROVIDER_PAYMENT_REQUIRED` / `PROVIDER_RATE_LIMITED` | Didit HTTP 402 计费限制或 429 请求限制，先检查控制台，不要反复创建 |
| `PROVIDER_DNS_FAILED` / `PROVIDER_CONNECTION_FAILED` | 面板服务器的 DNS、出站网络、代理或防火墙问题 |
| `PROVIDER_TIMEOUT`，cURL 28 | 请求超时；不能据此认定没有创建会话，因此不自动重试 |
| `PROVIDER_TLS_FAILED`，例如 cURL 60 / 77 | 检查 CA 证书、系统时间及代理；**不要关闭 TLS 校验** |
| `PROVIDER_CLIENT_ERROR` | 本地请求构建 / PHP HTTP 客户端依赖异常，不假称是 Didit 宕机 |
| `ENCRYPTION_FAILED` | Didit 已返回会话，但本地加密保存失败；检查现有 `APP_KEY` 和加密组件，**不要重新生成或随意更换 APP_KEY** |
| `INVALID_RESPONSE` | 响应格式或账户 / 会话关联未通过校验；门禁继续拒绝，不会为了诊断而放行 |

从 1.0.1 升级：备份后直接上传 1.0.2 ZIP 执行升级，**不要先卸载或清除认证记录**。本补丁无新迁移、不修改现有密钥配置、状态 / 限额和审批规则。按原部署方式重载 PHP / Octane / 队列进程并清除认证页缓存。重现一次后，只需向维护者提供错误区的诊断行或脱敏 JSON；不要提供 Authorization、API Key 或身份证件资料。

## 安装前先看

- **仅支持节点轮询（HTTP 模式，连接地址请使用 HTTPS），不支持当前 Xboard 的 WebSocket 节点模式。** 上游的 WS 增量授权没有可拒绝的插件钩子，全量过滤不足以防止绕过。启用前必须停止旧 `ws-server` daemon、关闭 Supervisor / systemd 的自动拉起，并让节点使用 HTTPS 轮询；插件启用时会拒绝新 WS 启动 / 重启 / reload。若你的站点必须使用 WS，**不要启用本安装包**。插件无法追溯控制从未加载它的既有进程，不会声称已解决此限制。
- **默认无需实名**。后台可为任何账户设置实名要求，包括管理员自己的用户中心账户。管理后台和支付通知继续按原流程处理。
- 本插件对接 **Didit v3、live 应用**。Sandbox 结果默认拒绝；只有在测试站由管理员显式打开「接受 Sandbox 通过（仅测试）」后，模拟通过才会解锁账户，生产环境必须保持关闭。本地演示 / 测试不是真实认证。
- 必须使用 HTTPS、与用户中心**同源**的认证地址。插件不支持跨域读取主题登录凭据。
- 本插件核验身份，不承诺特定国家证件都受 Didit 支持，也不替代站点的合规、隐私政策或法务评估。

## 安装

1. 先确认节点使用 HTTPS 轮询。如曾启用 WebSocket，停止旧 daemon，并关闭 Supervisor / systemd / Docker 重启策略的自动拉起，再执行后续步骤。
2. 将 `dist/RealNameVerify-1.2.2.zip` 上传到 Xboard 管理后台的插件管理页面。
3. 安装「Didit 实名认证」，**先填写下节配置，再启用**。
4. 安装时 Xboard 自动运行插件迁移，创建 `real_name_verifications` 表并增加身份快照、人工状态和实名要求等列。核心用户表无需迁移。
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
2. 页面脚本使用主题已有的同源登录凭据查询状态。需要实名的用户可通过提示或菜单中「实名认证」入口打开 `/real-name-verify`。
3. 用户阅读说明并同意，点击「前往 Didit 认证」。证件与人脸资料直接在 Didit 页面采集。
4. Didit 回跳后，用户点击「刷新认证状态」；或等待每分钟调度处理已验签的 Webhook 通知。
5. 服务端从 Didit retrieve-decision API 确认 **live、总体 Approved，且证件 / 活体 / 人证比对均有 Approved 结果** 后放行。管理员也可按现有流程人工通过或取消该账户的实名要求。

审核中继续等待；需要补交材料时继续原会话；未通过 / 中止 / 过期可在额度内重新申请。默认每账户每 UTC 日最多尝试创建 **3 次**，可设为 1–10 次。继续已有会话不消耗新建次数。创建请求失败也计入尝试，且不会自动重试付费创建请求。

「刷新认证状态」向 Didit 查询，最多每账户每 15 秒一次；页面每 10 秒只轮询**本站本地状态**，不会自动反复请求第三方 API。页面隐藏时停止轮询。

## 拦截范围

| 入口 | 被要求实名且未通过时的行为 |
| --- | --- |
| `/api/v1/user/*`、`/api/v2/user/*` | 除下述最小登录检查外，HTTP `423`、`code=REALNAME_REQUIRED`，不执行控制器 |
| 下单、已有订单结算、续费 / 流量重置购买 | 不允许；服务层 `order.create.before` 再次检查，覆盖 RenewalBilling 的下单路径 |
| 礼品卡、优惠券、工单、邀请、个人修改等用户接口 | 不允许 |
| `/user/info`（v1 / v2，GET / HEAD） | 仅返回 `id`、`email`、`banned`、`real_name_required`，用于防止主题把未实名误当作登录失效；不返回 UUID、套餐、余额或订阅 |
| `/s/{token}` 和旧订阅 API | 浏览器和订阅客户端都拒绝，`raw=1` 不绕过；先于 SubscriptionPage 处理 |
| `client` 中间件保护的应用配置 / 版本接口 | 原始订阅 token 校验之后再核验身份；包括 `/api/v1/client/app/getConfig` 的直接 UUID 配置导出，不替换核心鉴权 alias |
| RenewalBilling 的签名账单 / 收据页及付款入口 | 先验证原有 relative 签名，再按目标账户核验；未实名不能利用签名链接绕过，HTML 引导到认证页 |
| 节点轮询同步用户列表 | 批量过滤未认证 UUID；**节点下次同步后生效，不保证立即断开已建立的连接**。v1 不支持 WS 增量同步 |
| 官方 Telegram / TelegramCheckin | 未认证时拦截绑定、账户、流量、订阅地址、签到和申请加入订阅群；帮助 / 开始说明、解绑等安全退出功能保留。群加入在原 Webhook 验证之后、核心批准之前拦截 |
| 登录、注册、找回密码、OAuth 登录回调 | 保留，以便用户登录并认证 |
| 管理后台、支付通知、节点流量上报 | 保留，不伪造收款失败、不修改历史付款 |
| 插件认证页、本人状态 / 创建 / 刷新接口 | 保留；敏感接口必须通过 Xboard 原有 panel API 鉴权 |

第三方插件若直接写核心数据库、另开不受 `user` 中间件保护的业务接口，需要单独接入认证检查。已付款订单按原流程入账。

## 主题兼容与实名提示

已检查以下主题的实际存储和路由约定：

- Xboard 官方默认主题：`VUE_NAIVE_ACCESS_TOKEN` 的 `{value,time,expire}`，`expire` 为绝对 Unix 毫秒时间。
- 当前工作区 Whale-Network 2.1.6 / EZ-THEME-R 衍生主题：`auth_data`、`cookie_auth_data` 和同源 `auth_data` cookie；不将订阅 `token` 当作 panel 登录凭据。

插件通过 `web` 响应中间件在用户中心根 HTML 的 `<head>` 前段注入同源 JS / CSS。Whale 用户菜单的认证状态入口使用现有菜单结构。主题原有的 `#/verify` 继续处理 OAuth 回调。

- 新版本脚本由插件路由直接提供，不依赖 Xboard 升级插件时重新复制 public 静态资源。
- 后端门禁独立于脚本。删除 / 禁用 JS、直接调用接口或伪造本地「已认证」标记都不能取得用户功能权限。
- 可在插件配置中关闭用户中心实名提示。已设置的服务端实名要求仍生效。
- 主题若把 API 指向另一个 origin、改了登录存储格式、根页面不是 Xboard 的 `/`，需另行适配；当前版本不猜测未知凭据。
- 若站点额外设置 CSP，须允许插件的同源脚本与样式。插件会尽量沿用现有 script nonce。阻止脚本时后端仍拦截，页面实名提示可能无法显示。
- CDN / Nginx 不应静态缓存 `/`、`/real-name-verify`、`/api/v1/real-name-verify/*`、管理员路径下的 `/api/v2/{secure_path}/plugin/real-name-verify/*` 或 `423` 响应。已有缓存需要主动清除，不能只依赖新增响应头。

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

命令会交互确认；自动化可显式加 `--force`。不会将账户标记为通过，不清除当日尝试计数，不删除 Didit 资料，也不会让旧会话的回调重新绑定到账户。命令行不提供人工放行；需要人工通过/撤销时使用后台「认证用户」页（管理员权限、必须填写原因）。

## 安全和数据

- v3 固定 API origin：`https://verification.didit.me`；禁止跟随 API HTTP 重定向，不接受客户端指定 provider URL。
- Webhook 使用官方 PHP SDK 的完整 raw-body / V2 HMAC、常数时间比较、签名内时间戳 ±300 秒、头 / body 时间戳绑定和 Previous 轮换签名。**不接受只有已弃用 Simple 签名的请求**。
- 当前 `session_id + vendor_data + workflow_id` 与本地账户关联；`vendor_data` 为服务端生成、重试时保留的随机匿名账户标识，不是邮箱、证件号或可由浏览器指定的 user ID。
- 长期 worker 的每次检查都从主数据库读取插件启用状态和配置，不依赖已加载的 PluginManager 配置副本；修改 Workflow / 密钥或禁用插件不会一直沿用旧值。首次安装、启用和更新代码仍必须按部署方式重载 worker。
- 会话创建、刷新、重置和回调更新在数据库中锁定已有核心用户行，防止首次创建并发重复会话和旧响应覆盖新会话。不依赖进程内数组锁作为生产并发保证。
- Didit 会话 URL 是 bearer capability，使用 Laravel `APP_KEY` 加密后保存；只向该账户已鉴权的页面 API 返回，前端再次校验 Didit HTTPS 域名。
- 本地保存会话 ID、状态、匿名标识、尝试计数和时间；另保存 Didit decision 中的最小身份快照（姓名、证件号码、证件类型、签发国家、出生日期），使用 `APP_KEY` 加密写入 `identity_ciphertext`。不保存证件 / 人脸图片、完整 decision 或 Webhook payload。重置认证会删除身份快照；错误响应和日志不输出密钥、身份字段或第三方原文。
- 后台管理接口位于插件自带路由，但使用 Xboard 核心 Sanctum 管理员校验；`manual_status` 与审计列由人工操作写入，Webhook、调度和用户请求都不能修改它们。管理员页面仍受 Xboard 账户安全与 `banned` 状态约束。
- 页面使用 nonce CSP、禁止嵌入、禁止索引、`no-store`、`no-referrer`；长期 panel token 不进入 URL、Didit metadata 或回跳地址。
- 禁用插件会停止新请求的门禁，不删除记录。**卸载可能由 Xboard 回滚迁移并删除本地记录**；先备份并核对上游迁移行为。重装后的本地状态不保留，不要在生产随意卸载。

## 兼容依据与验证边界

按 2026-11-13 检查的 [cedar2025/Xboard `d826a3b`](https://github.com/cedar2025/Xboard/commit/d826a3b32f73bde24acce2a3ab033c6538ce121d)，PHP 8.2+ / Laravel 12 插件系统开发。依赖 `InitializePlugins` 在路由匹配前初始化、插件 routes 自动加载、`order.create.before`、`client.subscribe.before`、`server.users.get` 和 Telegram 的现有钩子。后台管理页依赖同一提交起的 `admin_menus` / `admin_crud` 运行时、`secure_path` 管理员前缀与 Sanctum `is_admin` 校验。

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
