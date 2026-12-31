# 订阅展示页 1.3.0

用户在浏览器中打开原订阅链接时，看到套餐、流量、到期时间、可复制的订阅链接、本地二维码和客户端导入按钮。订阅客户端继续使用 Xboard 原有的协议生成流程，无需更换订阅地址。

这是独立插件 `SubscriptionPage`（code：`subscription_page`）。其他插件、统一安装说明和许可政策见 [仓库首页](https://github.com/fishyu-yu/Xboard-Plugin/blob/main/README.md)。

## 安装与升级

1. 准备本地构建的 `SubscriptionPage-1.3.0.zip` 和 `SubscriptionPage-1.3.0.zip.sha256`，或从 [GitHub Releases](https://github.com/fishyu-yu/Xboard-Plugin/releases) 的 Assets 下载同一版本的 ZIP 和校验文件。私有仓库资源需要获授权的 GitHub 账户；**不要上传 GitHub 自动生成的 `Source code` 源码归档**。
2. 备份现有插件目录、插件配置及站点数据库。将 ZIP 和校验文件放在同一目录，确认 SHA-256 一致后，在 Xboard 管理后台的插件管理中上传安装包，安装 / 升级并启用「订阅展示页」。升级不需要先卸载。
3. 品牌设置留空时继承 Whale 主题或面板的公开配置。升级前核对 Android 下载地址与浏览器限制名单，均可在插件后台调整。
4. 按站点现有部署方式重载 PHP / PHP-FPM / Octane 工作进程，确保读取新文件；检查 CDN / 反向代理没有强制缓存订阅路径。
5. 用受控测试账户的真实订阅链接检查浏览器展示，再在实际客户端更新同一订阅；订阅链接是凭证，请勿把真实地址贴到公开截图、工单或仓库中。

校验示例，在下载文件所在目录执行：

```bash
sha256sum -c SubscriptionPage-1.3.0.zip.sha256
```

也可把 `SubscriptionPage/` 复制到 Xboard 根目录的 `plugins/SubscriptionPage/`，再通过后台安装并启用。**目录必须名为 `SubscriptionPage`**。插件不需要数据库迁移，不修改核心或主题文件；安装服务器也不需要本仓库的 Node.js 开发依赖或额外前端构建。

若同时启用 RealNameVerify，被要求实名但尚未认证的账户会先被认证门禁拦截，浏览器和订阅客户端都不能读取订阅；本插件不会绕过该检查，`raw=1` 也不会。实名插件仅支持 HTTP 节点同步等限制见 [其安装说明](https://github.com/fishyu-yu/Xboard-Plugin/blob/main/RealNameVerify/README.md)。

## 兼容范围

沿用 2026-10-25 对 [cedar2025/Xboard 官方 master](https://github.com/cedar2025/Xboard) 的接口核对记录，依赖以下机制：

- `App\Services\Plugin\AbstractPlugin`、`client.subscribe.before` 钩子与 `intercept()`。
- Xboard 的 `client` 中间件先完成订阅 token 校验，再通过 `$request->user()` 提供用户。
- 插件视图命名空间 `SubscriptionPage::`。
- `ServerService::getAvailableServers($user)` 和 `client.subscribe.servers` 过滤器，用于可选的节点类型标签。
- PHP **8.2+**，以及 Xboard 自带的 `bacon/bacon-qr-code ^2.0`（本地 SVG 二维码）。

不承诺兼容没有此插件系统的旧版 Xboard 或第三方分支。上游 `master` 可能变化，部署时仍需核对实际站点的插件接口。

官方接口依据：[插件基类](https://github.com/cedar2025/Xboard/blob/master/app/Services/Plugin/AbstractPlugin.php)、[订阅控制器](https://github.com/cedar2025/Xboard/blob/master/app/Http/Controllers/V1/Client/ClientController.php)、[官方插件指南](https://github.com/cedar2025/Xboard/blob/master/docs/en/development/plugin-development-guide.md)。

## 访问方式与 HTML 识别

继续使用已有订阅地址，不需要另外生成展示页链接。例如：

```text
https://sub.example.com/s/你的Token
https://sub.example.com/api/v1/client/subscribe?token=你的Token
```

识别规则：

- 只考虑 **GET / HEAD** 请求；必须明确接受 `text/html`，且其质量值不为零。
- 若浏览器提供 Fetch Metadata，`Sec-Fetch-Dest` 必须为 `document`，`Sec-Fetch-Mode` 必须为 `navigate`；没有这两个头的旧浏览器仍可显示 HTML。
- 已知订阅客户端、后台 fetch、仅接受 `*/*` 的请求继续走原订阅流程。
- 带非空 `flag`，或带 `raw=1` 的请求继续走原订阅流程；畸形控制参数不会被强行解释为网页。
- 无效 token 仍交给 Xboard 原鉴权处理，不会显示用户页面。插件不另设公开账户查询入口。

若浏览器打开的原链接自带 `flag`，需要去掉 `flag` 才会显示展示页。例如 `?token=...&flag=meta` 保持原来的 YAML 响应；`raw=1` 同样会绕过展示页，而不是绕过鉴权。

### 通用链接与指定格式

复制按钮和二维码使用**通用订阅地址**，由 Xboard 按订阅客户端选择格式；一键导入则使用所选客户端需要的格式。生成的所有订阅链接统一添加 `raw=1`，避免部分客户端被误识别为浏览器。

生成链接会保留原始路径、路径或查询参数中的 token、`types`、`filter` 及其他查询参数；`raw` 和 `flag` 按目标链接重新设置，查询参数按 RFC 3986 编码。不会擅自替换订阅域名或将 HTTP 改成 HTTPS。

手动指定格式时，可按 Xboard 支持情况使用 `flag=meta`（Clash Meta / Mihomo）、`flag=sing-box`、`flag=surge`、`flag=stash`、`flag=quantumult-x` 或 `flag=clash`（旧版 Clash）。格式内容仍由 Xboard 生成，本插件不实现独立的协议转换器。

## 一键导入与设备适配

默认按操作系统显示适用的客户端按钮。点「全部」可以查看全部 9 个入口，再点系统名称恢复筛选。切换只改变显示范围，不会安装应用或改变订阅内容；无法识别系统时直接展示全部客户端。点击按钮才会通过客户端注册的 URL Scheme 请求打开应用并导入，**页面加载时不会自动跳转**。

| 设备 | 客户端按钮 |
| --- | --- |
| Android | FlClash、sing-box、Hiddify、v2rayNG |
| iOS / iPadOS | sing-box、Surge、Hiddify、Stash、Quantumult X |
| Windows | Clash Party、Hiddify |
| macOS | Clash Verge Rev、Surge、Hiddify、Stash |
| Linux | Clash Verge Rev、Hiddify |
| 无法识别 | 全部 9 个客户端 |

### Android 识别与下载

- Android 上优先推荐 [Whale Network 官方下载页](https://app.shenzhenluluuniversity.tech/#platforms)。这是普通用户可打开的公开页面，不是私有仓库附件。安装后登录即可同步节点，**无需也不能向 Whale Network 导入第三方订阅**。下载入口不拼接订阅地址或凭证，不自动唤起任何应用。
- 下载地址依次取插件 `private_client_url`、面板 `android_download_url`、官方下载页。只接受 HTTPS 或相对于 HTTPS 面板域名的根路径；非空但无效的地址隐藏入口。请确保已有面板地址指向 Whale Network；其他站点可关闭 `show_android_download`。iPhone、iPad（含桌面模式）与桌面端均不提供此 Android 入口。
- 在 HTTPS、浏览器支持且应用已与订阅域名建立关联时，使用 `navigator.getInstalledRelatedApps()` 查询浏览器允许返回的匹配项。同源 `/subscription-page/clients.webmanifest` 仅含固定元数据，反向代理需将该路径转发到 Xboard。**清单本身不能建立双向验证**，浏览器可能只检查前三项。没有关联、被拒绝或返回空结果均不能证明未安装，页面会保留下载与全部兼容的手动导入按钮。
- 确认安装了可导入的关联客户端时，将其置顶并标识；确认 Whale Network 时仅提示打开应用登录。两种情况都隐藏下载推荐。识别结果不上报或保存。iOS 不枚举应用，请自行选择已安装的客户端。


无 JavaScript 时会显示全部客户端的原生导入链接，仍可选中地址手动复制或扫码。**Hiddify 要求 HTTPS 订阅地址**；页面识别到 HTTP 地址时，其按钮不可用，不会替用户改域名或协议。

### 导入协议与官方依据

以下 `<编码后的订阅地址>` 使用对应的 URI 编码；站点名称作为名称或 fragment 时也会编码。具体客户端行为以上游版本为准。

- **FlClash**：`flclash://install-config?url=<编码后的订阅地址>`，使用 `flag=meta`。[Android 注册](https://github.com/chen08209/FlClash/blob/main/android/app/src/main/AndroidManifest.xml)、[链接处理](https://github.com/chen08209/FlClash/blob/main/lib/common/link.dart)。
- **Clash Party**：`mihomo://install-config?url=<编码后的订阅地址>`，使用 `flag=meta`。[协议注册](https://github.com/mihomo-party-org/clash-party/blob/main/electron-builder.yml)、[链接处理](https://github.com/mihomo-party-org/clash-party/blob/main/src/main/deeplink.ts)。
- **Clash Verge Rev**：`clash-verge://install-config?url=<编码后的订阅地址>`，使用 `flag=meta`。[协议注册](https://github.com/clash-verge-rev/clash-verge-rev/blob/main/src-tauri/tauri.conf.json)、[链接处理](https://github.com/clash-verge-rev/clash-verge-rev/blob/main/src-tauri/src/utils/resolve/scheme.rs)。
- **sing-box GUI**：`sing-box://import-remote-profile?url=<编码后的订阅地址>#<编码后的站点名称>`，使用 `flag=sing-box`。[官方规范](https://sing-box.sagernet.org/clients/general/)。
- **Surge**：`surge:///install-config?url=<编码后的订阅地址>`，使用 `flag=surge`。[官方文档](https://manual.nssurge.com/tools/url-scheme.html)。
- **Hiddify**：`hiddify://import/<完整订阅地址>#<编码后的站点名称>`，使用 `flag=sing-box`。[官方导入协议](https://hiddify.com/app/URL-Scheme/)、[HTTPS 要求](https://hiddify.com/app/How-to-use-Hiddify-app/)。
- **v2rayNG**：`v2rayng://install-config?url=<双重编码的订阅地址>#<编码后的站点名称>`，保留通用格式。双重编码对应 Android 查询参数解析及客户端额外的 URLDecoder，避免 token 中的加号等内容被错误解码。[官方处理逻辑](https://github.com/2dust/v2rayNG/blob/master/V2rayNG/app/src/main/java/com/v2ray/ang/ui/UrlSchemeActivity.kt)。
- **Stash**：`stash://install-config?url=<编码后的订阅地址>`，使用 `flag=stash`。[官方文档](https://stash.wiki/en/faq/url-schema)。
- **Quantumult X**：`quantumult-x:///add-resource?remote-resource=<编码后的JSON>`，JSON 仅增加 `server_remote`，使用 `flag=quantumult-x`，不替换已有配置。[官方文档](https://github.com/crossutility/Quantumult-X/blob/master/url-scheme.md)。

## 浏览器限制

默认与 Whale 主题配置一致：限制微信内置浏览器、QQ、360、百度和搜狗，允许 UC 和 Maxthon。可关闭 `browser_restriction` 或修改 `restricted_browsers`（英文逗号分隔的 `WeChat,QQ,360,Baidu,Sogou,UC,Maxthon` 子集）。这是插件独立配置，不会读取前端打包的 JavaScript。仅通过明确的 User-Agent 标识匹配，不凭缺少网络信息接口推断 360。

受限浏览器仅收到切换浏览器提示，可以主动复制当前页面地址；服务端不会生成套餐、订阅导入链接或二维码。原地址本身仍包含凭证。该功能不是鉴权，也不会更改订阅客户端、显式格式或 `raw=1` 的行为。

## 节点类型标签

从 Xboard 的 `ServerService::getAvailableServers($user)` 读取当前用户有权限的节点，应用 `client.subscribe.servers` 插件过滤器及原订阅链接的 `types` / `filter` 条件，只输出去重后的协议名称，如 VLESS、Trojan、Hysteria 2、Snell。Snell 标签只表示订阅源中存在这种节点。实际能否导入取决于 SnellManager、[SnellVless](https://github.com/fishyu-yu/Xboard-Plugin/blob/main/SnellVless/README.md) 版本、节点设置与客户端支持。

页面不接收节点地址、端口或密码。无节点、未知类型或读取失败时，整项隐藏，不影响展示页的其他功能。标签说明的是订阅源携带的协议类型，不保证所选客户端支持这些协议。

## 品牌配置与页面数据

| 配置项 | 留空或默认行为 |
| --- | --- |
| 站点名称 `brand_name` | 优先继承 Whale 主题名称，其次为 Xboard 后台 `app_name` |
| 品牌 Logo `logo_url` | 优先继承 Whale 主题 Logo，其次为 Xboard 后台 `logo` |
| 用户中心地址 `panel_url` | 继承 Xboard 后台 `app_url`，仅接受安全的 HTTP / HTTPS 地址 |
| 页面提示 `notice` | 默认「订阅链接仅供本人使用，请勿分享。」；纯文本，留空隐藏 |

- 修改面板品牌设置后，下次访问会读取新值；插件内显式填写的覆盖值优先。
- Logo 支持完整图片 URL、相对路径及受支持的 Base64 图片。相对路径优先基于面板 `app_url` 解析，适用于面板与订阅不在同一域名的情况；没有有效面板地址时再以当前请求地址解析。加载失败时保留站点名称。
- 如果 Logo 只写在独立前端主题文件里，而未保存到后台的 `logo` 设置，需要在面板后台或本插件「品牌 Logo」中填写图片地址。
- 套餐卡片显示套餐、订阅状态、剩余 / 已用 / 总计流量及到期时间，区分正常、到期、流量耗尽、账户停用和未开通状态；长期套餐显示「长期有效」。
- 到期日期使用 Xboard 的 `app.timezone`，页脚为 `© 当前年份 站点名称`，名称与页面品牌一致。
- 支持 HTTPS 剪贴板 API、选中复制兼容分支及手动复制提示。二维码由本站服务器本地生成 SVG 并内嵌，不调用在线二维码服务或 CDN；链接过长无法生成时，仍保留可复制地址。

### 当前视觉与本地资源

1.3.0 参考 [open-claude-ui](https://github.com/Caho1/open-claude-ui/tree/c89e1b38cfe49412964b567f762ced95b82ab3a7/code-examples)，用 Blade、CSS 与原生 JavaScript 实现紧凑页头、分段控件、用量环、链接工具栏和二维码对话框。无需安装 React、外部字体或前端运行库。桌面端并排展示流量和套餐详情，窄屏上下排列。流量环表示已用比例，数字表示剩余量；无流量额度时不显示比例。纸飞机尾迹沿路径匀速扫过，流量环从零绘制到实际用量，正常状态点轻微呼吸。首屏和客户端入口依次显现，复制成功时显示勾选与提示。系统开启「减少动态效果」时直接显示最终状态。

启用脚本时，默认只显示域名和掩码，直接点「复制链接」可复制完整通用地址；点眼睛显示并选中地址，再点一次或在输入框按 Esc 隐藏。「二维码」打开本地扫码弹窗，按 Esc、点击遮罩或关闭按钮退出。浏览器不支持原生对话框时二维码直接显示。**遮罩只减少旁观泄露，不是鉴权或加密**：浏览器地址栏、页面源码、导入链接和二维码仍可能包含凭证。

Whale / EZ-Theme 的已保存配置仅取品牌、Logo 与默认外观。同源时与主题共享 `whale-appearance`（跟随系统、浅色、深色）；不同域名的本地偏好相互独立。页面不依赖 Vue，也不需要修改主题。

客户端图标随插件本地打包并内嵌。来源包括官方仓库的 SVG / 通知标志、Orz-3 的社区透明 Alpha 作品，以及**从官方横版字标裁剪、缩放的 Clash Party 标志**。Clash Verge Rev 和 Clash Party 使用深浅两套资源，部分透明标志通过遮罩随背景调整明暗。不能一概称为本项目原创或未经修改的官方资产。

图标和商标仍归各自权利人；本项目的专有许可不会覆盖它们。发布方已确认本次保留图标所需的独立授权，但该确认不自动扩大其他下载者的使用或再分发权限。原始上游许可、源图及适用范围见 [third-party-licenses/README.md](third-party-licenses/README.md)，逐项来源和处理说明见本地 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)，汇总政策见仓库 [第三方声明](https://github.com/fishyu-yu/Xboard-Plugin/blob/main/THIRD_PARTY_NOTICES.md)（安装包内副本为 `REPOSITORY_THIRD_PARTY_NOTICES.md`）。来源记录本身不是通用图标或商标许可；另行使用或分发时仍须核对自身授权。

## 凭证、缓存与 CSP

- 页面不额外展示邮箱、密码、账户 UUID 或节点明细；**展示的订阅链接和二维码本身仍是访问凭证**。路径 / 查询参数中的订阅 token 会保留，不要公开页面截图、日志或链接。
- HTML 响应带有 `private, no-store, no-cache`、`no-referrer`、禁止搜索索引、禁止嵌入及基于 nonce 的 CSP，并按 `Accept`、`User-Agent` 和 Fetch Metadata 设置 `Vary`。
- 页面样式、脚本、客户端图标和二维码随 HTML 内嵌；除所配置的 Logo 图片外，不加载远程页面资源，不使用在线二维码服务或客户端图床。CSP 的图片来源仅允许内嵌资源及所配置 Logo 的来源，脚本网络连接为 `connect-src 'none'`。
- 若 CDN / 反向代理强制缓存订阅路径，必须取消该规则并清除已有缓存，不能只依赖插件响应头。不要让代理覆盖 nonce CSP 或把一个用户的 HTML 缓存给其他用户。
- 代理转发后若复制地址的域名或 HTTP / HTTPS 不正确，应检查站点和代理的请求来源配置；插件不会自行猜测生产订阅域名。

## 本地验证与演示

本仓库只有插件及开发工具，不含完整 Xboard。开发需要 PHP 8.2+、Composer 2、相应扩展；浏览器检查需要 Node.js 20.9+（建议当前受支持的 LTS）。完整环境、其他插件测试入口及生产验证边界见 [仓库首页](https://github.com/fishyu-yu/Xboard-Plugin/blob/main/README.md#本地开发与测试)。以下命令均在仓库根目录执行。

```bash
composer install
```

```bash
composer test:subscription
```

兼容旧工作流的 `composer test` 仍只运行本插件，不代表四插件的全量测试；全量入口为 `composer test:all`。

在独立终端启动本机演示服务并保持运行：

```bash
php -S 127.0.0.1:8788 tests/preview.php
```

打开 `http://127.0.0.1:8788/s/demo-token`。演示使用虚构套餐、节点和 token，可添加 `?state=expired`、`?state=exhausted`、`?state=suspended`、`?state=inactive` 或 `?state=lifetime` 查看状态；`?nodes=empty` / `?nodes=missing` 可检查节点标签缺失时的降级。

这些夹具不能复制到生产站点，也不能作为真实 token 鉴权证明。`.claude/launch.json` 是可选、本机使用且被忽略的启动配置，不保证随仓库提供；不依赖它也可按上述命令启动。

在另一个终端准备并运行浏览器检查：

```bash
npm ci
```

```bash
npx playwright install chromium
```

```bash
PREVIEW_URL=http://127.0.0.1:8788 npm run test:browser
```

现有浏览器脚本默认地址仍是 `http://127.0.0.1:8787`，所以使用本说明的 **8788** 服务时必须传入 `PREVIEW_URL`。未设置 `BROWSER_CHANNEL` 时使用 Playwright Chromium；也可选择已安装的 Chrome，例如：

```bash
BROWSER_CHANNEL=chrome PREVIEW_URL=http://127.0.0.1:8788 npm run test:browser
```

环境变量示例适用于 Bash / Git Bash。部分 Windows 本地工作区可能有 `.tools/php/php.exe` 可代替 `php`，但这不是仓库的通用依赖，也不随插件包提供。

### 测试覆盖不等于生产验收

测试脚本用于检查上游插件基类与钩子快照、Blade 渲染、状态计算、响应头、转义、客户端绕过、链接与导入地址编码、品牌继承和节点标签。浏览器检查还会读取二维码并核对解码值，检查复制分支、设备识别、实时深浅模式以及桌面 / 手机布局。

浏览器会拦截导入点击，**不会实际启动客户端**；本地夹具也不是用户的生产 Xboard。实际应用唤起、后台 ZIP 上传与升级、生产代理行为和最终客户端节点更新仍需安装后另行核对。测试工具、截图、`.tools/`、`vendor/` 与 `node_modules/` 不包含在生产安装包中。

## 打包与许可

获授权的维护者在仓库根目录运行：

```bash
php tools/package.php SubscriptionPage
```

省略参数的旧命令仍默认打包本插件：

```bash
php tools/package.php
```

生成 `dist/SubscriptionPage-1.3.0.zip` 及 `dist/SubscriptionPage-1.3.0.zip.sha256`。安装包按 `SubscriptionPage/` 单插件目录组织，包含运行文件、客户端图标、README、许可证及相关来源说明；不包含整个仓库或开发依赖。

本发布的自有且有权重新许可的代码适用仓库及安装包所附 `LICENSE`；第三方资源保留其原有权利与许可。此次版本 / 许可调整不追溯撤销已经依法授予的历史 MIT 权利，能下载或读取 PHP 文件也不等于获得任意再分发权。
