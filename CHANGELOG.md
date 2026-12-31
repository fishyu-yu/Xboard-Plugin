# 变更记录

版本以每个插件的 `config.json` 为准，分别采用 SemVer 和 `<插件目录>/v<版本>` 标签。
本记录不把本地模拟测试等同于生产验收，也不追溯撤销旧版本已合法授予的许可。

## 2026-12-31（合集 2026.12.31）— SubscriptionPage 1.3.0

- 以 open-claude-ui 的组件为参考重写订阅页，加入用量环、外观分段选择、订阅链接遮罩与二维码弹窗。订阅地址、鉴权和客户端协议保持不变。
- 纸飞机轨迹和流量环线性绘制，状态点与复制反馈使用短动画，开启减少动态效果时直接显示最终状态。
- 导入入口可在当前系统与全部客户端之间切换。保留 Android 推荐、受限浏览器提示及无 JavaScript 的手动复制、扫码和原生链接。

## 2026-12-27（合集 2026.12.27.1）— SnellManager 1.2.0、SnellVless 2.1.0

- Snell 原生表单新增可选 ShadowTLS v3。节点共享密码使用 APP_KEY 加密保存，编辑留空保留、复制自动换密；列表只显示开关。无数据库迁移。
- Surge 为受保护的 Snell v6 节点追加 ShadowTLS 参数；配置不完整、旧导出器及其他格式跳过该节点。未启用节点沿用原输出。上线前按 SnellManager 文档部署节点机并完成双用户真机验收。

### 同批交付的原生管理与多客户端支持

- 在已核对的 Xboard 原生后台中支持选择、创建、编辑、复制、筛选及批量管理 Snell。未知后台构建保持原样并提供备用管理入口。无需修改宿主源码或迁移数据库。
- SurgeVless 更名为 SnellVless，保留内部标识 `surge_vless`，支持原地升级。新增 Whale / Mihomo、sing-box、Stash、Surfboard 和客户端专用 Snell v6 输出；Shadowrocket 链接为实验性适配。
- 升级 SnellManager 会暂停受管节点，保留 ID、用量及权限组。请重载 PHP / Octane，核对权限组后重新开启同步和订阅显示。

## 2026-12-27 — SnellManager 1.0.0、SurgeVless 1.2.0、SubscriptionPage 1.2.0

- 新增 Snell 节点管理和权限组对照页。原生节点表存储 `type=snell`，支持独立连接与监听端口、标签、分时倍率、隐藏和停用。停用节点、禁用或升级插件会暂停授权，重新启用时需逐一核对权限组。无数据库迁移。
- Surge 导出器配合 SnellManager 下发 xboard-snell v2 的 Snell v6 / default 节点，按用户 UUID 分配 PSK。支持按类型、名称和标签筛选；订阅展示页增加 Snell 标签。其他客户端不导出该协议。
- 节点端须单独部署并使用 V2 HTTPS 轮询。请先在测试站核对真实客户端、节点同步和流量结算。

## 2026-12-18 — RealNameVerify 1.2.2

- 认证页、用户及管理接口和 Webhook 要求 HTTPS。明文请求不重定向、不注入读取凭据的脚本。使用 TLS 终止代理时须正确配置可信代理。
- 补充无需实名账户的响应契约回归；不改变认证状态或门禁。旧版 Whale App 对该状态的解析问题需客户端升级。

## 2026-12-18 — SubscriptionPage 1.1.0

- 订阅展示页对齐 Whale 主题的品牌、外观与线性动效。桌面并排展示用量和二维码，手机使用单栏，尊重减少动态效果偏好。
- Android 优先展示浏览器确认的关联客户端；无法确认时推荐 Whale Network 公开下载页并保留手动导入。可覆盖或关闭下载入口，iOS / iPadOS 不显示。
- 默认限制微信、QQ、360、百度和搜狗浏览器，仅返回更换浏览器指引；可在后台调整。保留原生订阅响应，无新增数据库迁移。

## 2026-12-18 — RealNameVerify 1.2.1

- 认证页商家名由 Whale Network 更新为 Whale Network Inc.，不覆盖其他站点的自定义品牌。仪表盘提示、账户菜单徽标和认证页对齐 Whale Theme 2.4 的导航和深浅色。窄屏采用单列分组，操作避开安全区与底部导航。
- App 内未登录的说明页优先展示认证流程与隐私政策，补充加密身份信息的保存说明；优化原生客户端读取的状态提示。无新增迁移，不改变认证或计费规则。

## 2026-12-13 — WhaleDevices 1.0.0

- 新增独立的 Whale 在线设备插件。仅在已认证用户主动请求 `getSubscribe?whale_devices=summary` 或 `detail` 时返回在线 IP 统计；详情附最近 100 项、可见节点名及当前个人会话 ID。
- 只读当前用户最近 300 秒的设备上报，按规范化 IP 跨节点去重。在线状态不可用时仍可识别当前会话。不改核心、主题或会话接口，无数据库迁移，不依赖 WhaleLoginDevices。

## 2026-12-07 — SurgeVless 1.1.0

- 补齐 VLESS TCP、HTTPUpgrade、gRPC、XHTTP 以及可组合的 REALITY、Vision 和 VLESS Encryption；新增 TUIC v4/v5。
- 修复 Trojan、VMess 的传输导出和 Hysteria 2 的版本判断、混淆、端口跳跃；补齐 Surge 支持的 Shadowsocks 加密方式及 simple-obfs、Shadow TLS。
- Surge 策略组只引用成功导出的节点。含支持节点的托管配置均保留 Surge 格式及请求筛选参数。配置调整无需数据库迁移。

## 2026-12-07 — SurgeVless 1.0.0

- 在 Xboard 的 Surge 订阅和策略组中导出有 TLS 或无 TLS 的 VLESS WebSocket 节点，保留 WebSocket 路径、握手请求头、SNI 和证书校验设置。
- 兼容 Surge iOS 6.0.0+ 和 Mac 6.12.0+。沿用现有订阅入口与账户权限，无数据库迁移。

## 2026-11-20 — WhaleLoginDevices 1.0.0

- 新增可从 Xboard 后台上传的「Whale 登录设备」插件，无需修改 Xboard 核心或升级 Whale Theme 2.1.7。不与旧源码补丁同时使用。
- 在原会话接口返回有效登录会话、App/Web 来源与当前会话标记；可撤销当前登录，并核对快捷登录凭据是否过期。插件默认不记录、不显示登录 IP，不回填历史数据。
- 新增独立元数据表。停用恢复原接口行为，卸载删除插件元数据但保留宿主登录令牌。已在未修改的官方 Xboard 基线与 SQLite 验证，生产代理、MySQL/MariaDB 与 Docker 尚未验证。

## 2026-11-20 — SubscriptionGuard 1.0.0 / RealNameVerify 1.2.0

- 新增订阅拦截插件。套餐到期、无有效配额、流量用尽或被要求实名但未通过时，兼容客户端只收到一条无效 SS 提示节点；用浏览器打开订阅链接时跳转到管理员配置的页面，留空使用面板地址。
- RealNameVerify 1.2.0 提供可选的订阅拒绝展示钩子。单独使用时保持原 JSON 拒绝行为，不改变节点、订单或 API 门禁，无新迁移。
- 仅改变订阅下载，不劫持 HTTP/HTTPS 流量。客户端缓存的真实节点仍依赖节点侧同步与授权。

## 2026-11-16 — RealNameVerify 1.1.0

- 账户默认无需实名。后台「认证用户」列出全部账户，管理员可以按邮箱或用户 ID 搜索并设置或取消实名要求。
- 仅对被要求实名且未通过的账户执行服务端门禁。用户中心保留页面导航并提示前往认证。
- 认证页增加 Whale 主题样式的「菜单」，可跳转到仪表盘、套餐、订单等页面。
- 增加只加列迁移 `verification_required`，保留历史认证和人工判定。升级后需为仍要求实名的账户设置要求。

## 2026-11-14 — RealNameVerify 1.0.5

- 修复 Xboard 后台管理页调用 `api/v2/{secure_path}/plugin/real-name-verify/*` 时出现 `The route ... could not be found`：管理路由改由插件路由文件以 `api/v2/{realNameSecurePath}` 动态段注册，不再依赖插件启动阶段读取 `admin_setting('secure_path')`；单段与多段管理员路径均可命中，`AdminAuth` 继续校验 Sanctum 管理员身份。
- 仪表盘用户菜单新增「实名认证」入口：未认证/审核中/过期等状态显示徽标并链接认证页，已认证账户显示「已认证」；切换账户或退出时同步更新。
- 无新迁移；从 1.0.4 升级后需重载 PHP/Octane/队列 worker 并清理 OPcache。1.0.4 的管理功能、身份快照与软引导保持不变。
- 详情见 [RealNameVerify/README.md](RealNameVerify/README.md)；未在真实 Xboard 管理员 SPA/生产库/真实 Didit 环境联调。

## 2026-11-14 — RealNameVerify 1.0.4

- 未实名用户默认可进入仪表盘查看实名提示并退出登录；其他用户页面仍跳转认证页，真实数据继续由服务端 `REALNAME_REQUIRED` 门禁拦截；可在插件配置关闭软引导。
- 在 Xboard 原插件后台新增「认证用户」「运行状态」两个页面（`admin_menus` / `admin_crud`，不新开后台）：查看 Didit 加密身份快照（姓名、身份编码、证件类型/国家、出生日期），执行人工通过、撤销认证、恢复自动判定、重置会话；查看 API/Workflow/Webhook/站点地址状态、同步队列，并调整页面引导、仪表盘放行、每日次数与 Sandbox 放行。
- 新增只加列迁移 `2026_11_14_000001_add_admin_fields_to_real_name_verifications.php`：`environment`、`identity_ciphertext`、`identity_synced_at`、`manual_*`、`last_admin_*`。身份快照使用 `APP_KEY` 加密；人工状态不改写 Didit 原始 `status` / `verified_at`，重置会删除身份快照。
- 管理接口使用核心 Sanctum + `is_admin` 校验，响应 `no-store`，不返回密钥、会话 URL 或 `vendor_data`；Sandbox 通过默认拒绝，仅测试站可显式开启。
- 详情、限制与升级说明见 [RealNameVerify/README.md](RealNameVerify/README.md)；本次未做真实 Xboard 管理员 SPA / 生产数据库 / 真实 Didit 联调。

## 2026-11-13 — 首次私有仓库发布与专有许可版本

| 插件 | 本次版本 | 前一本地安装包版本 | 版本标签 |
| --- | --- | --- | --- |
| 订阅展示页 | 1.0.14 | 1.0.13 | `SubscriptionPage/v1.0.14` |
| Telegram 每日签到 | 1.0.1 | 1.0.0 | `TelegramCheckin/v1.0.1` |
| 续费账单与收据 | 1.0.1 | 1.0.0 | `RenewalBilling/v1.0.1` |
| Didit 实名认证 | 1.0.1 | 1.0.0 | `RealNameVerify/v1.0.1` |

### 仓库与发行

- 为有权授权的项目原创部分采用专有、非开源 [许可证](LICENSE)，同步项目级 Composer / npm 元数据。此前合法取得的 MIT 版本仍按原条款处理；第三方许可不变。
- 建立 `main`、短期主题分支、Conventional Commits、独立插件版本标签及发布前检查规则，见 [维护规范](CONTRIBUTING.md)。
- 完善多插件 README、独立安装说明、第三方材料边界与测试范围说明。
- 提供每个插件独立的后台安装 ZIP 和 `.zip.sha256`；构建产物不进入 Git 历史，通过私有仓库的 GitHub Releases 提供。
- 打包时核对配置、完整文件清单、字节内容与必需许可文件；拒绝符号链接、本地配置、数据库和运行产物，防止将 `.gitignore` 误当成 ZIP 安全过滤器。
- 增加统一 PHP 测试入口 `composer test:all`，旧 `composer test` 仍只验证订阅展示页；`npm test` 验证认证页 JavaScript 单元测试。
- 在现有版本约束内，将仅开发使用的 Symfony HTTP Foundation / HTTP Kernel 升级至 7.4.23、Mime 升级至 7.4.22，处理锁文件审计发现的安全公告；这些开发依赖不随插件 ZIP 分发。
- 保留现有客户端图标，补充适用的上游许可、固定来源与 Clash Party 原始字标；独立素材授权不自动延伸给下载者，原有图标和商标权利不变。

### 插件变更

本次相对于上述本地版本主要是许可、文档、版本标识和发行工具整理，不新增业务功能，不修改迁移或抹去已有数据。Didit 的资源版本标识同步到 1.0.1，避免更新后继续使用旧缓存资源。

### 安装与升级

1. 下载对应插件的 ZIP 与同名 `.sha256`，核对 SHA-256。不要把 GitHub 自动生成的整个仓库 Source code 压缩包当作插件安装包。
2. 先备份 Xboard 数据库、现有插件与配置，在测试站核对具体版本的兼容性。
3. 阅读对应插件 README，在后台上传安装或升级；需要数据库迁移的插件按 Xboard 机制执行迁移，不要通过卸载再安装来升级。
4. 按部署方式重载 PHP / Octane / 队列工作进程，检查调度、缓存和第三方回调配置。

### 必须保留的限制

- **Didit v1 仅支持 HTTP 节点同步。** 启用前停止旧 WS daemon 并关闭守护进程自动拉起；新加载插件的进程会阻止 WS start/restart/reload，但无法追溯控制从未加载插件的旧 worker。启用后对全部现有用户生效。
- Didit 仅在 v3 live 总体及证件核验、活体、人证比对均 Approved 时放行；本地模拟通过不是身份认证结果。
- Telegram 签到依赖持续启用的官方 Telegram 插件；账单依赖 SMTP、调度与 `send_email` 队列，且不是税务电子发票。
- 未连接真实生产 Xboard、Didit Key / 证件 / 扣费、外网 Webhook、生产数据库并发或真实 WS/Workerman 守护进程；真实客户端唤起、支付与邮件链路不属于本地测试覆盖范围。
- 第三方 SDK、测试快照和图标不被重新授权为专有材料。图标来源不等同于再分发或商标授权证明，详见 [第三方声明](THIRD_PARTY_NOTICES.md)。
