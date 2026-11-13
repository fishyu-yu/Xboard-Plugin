# RealNameVerify 开发验证

这里的用户、panel token、Didit Key、工作流、会话和认证结果全部是虚构测试数据。测试使用内存 SQLite 和 HTTP fakes；演示状态写入本机 `tests/output/` 下的 PHP session。没有真实证件、真实扣费、生产授权或第三方联网认证。

**这些测试工具不打入插件 ZIP，也不能复制到生产站点。**

## PHP

安装根目录 `composer.json` 的开发依赖，启用 PDO SQLite，然后运行：

```bash
composer test:realname
```

或逐套运行：

```bash
php tests/realname/domain.php
```

```bash
php tests/realname/domain_edges.php
```

```bash
php tests/realname/integration.php
```

```bash
php tests/realname/boundaries.php
```

```bash
php tests/realname/commands.php
```

```bash
php tests/realname/diagnostics.php
```

```bash
php tests/realname/admin.php
```

```bash
php tests/realname/theme.php
```

```bash
php tests/realname/onboarding.php
```

Windows 当前工作区可用便携 PHP；例如：

```bash
.tools/php/php.exe -d extension=pdo_sqlite tests/realname/domain.php
```

`tests/realname/run.php` 会分进程运行九套测试，避免与旧插件的模型替身相互污染。各套通过 `bootstrap.php` 的 `realnameMigrate()` 依次执行全部插件迁移（含 1.0.4 的身份/人工状态只加列迁移）。它在便携 Windows PHP 未配置 PDO SQLite 时为子进程加上扩展选项。正常开发 PHP 应在 php.ini 中启用 PDO SQLite。

覆盖内容：

- 1.0.5 管理路由与仪表盘入口：管理 API 在任意 `secure_path`（含多段路径）下命中、未命中后缀不被通配捕获、管理员权限不变；仪表盘菜单注入实名入口、未认证/已认证徽标、匿名不注入、切换账户同步。
- 1.0.4 仪表盘软引导与退出：仪表盘内实名提示、退出登录目标、仅实际 `REALNAME_REQUIRED` 才替换错误文案、软/强制模式开关、服务端数据门禁不变。
- 1.0.4 认证用户与运行状态管理：身份快照加密存储与解密容错、管理员/普通用户/匿名权限、分页搜索排序、输入校验、人工通过/撤销/恢复/重置对门禁与用户状态的影响、Sandbox 放行开关、运行配置保存不覆盖密钥、同步排队、禁用插件后管理接口失效、`admin_menus`/`admin_crud` 与已注册路由一致性。测试使用模型替身请求解析与真实 Illuminate Router，**不等于在真实 Xboard 管理员 SPA 中验证了 `secure_path`、Sanctum 登录态和浏览器渲染**。
- 1.0.3 Whale UI（保留）：品牌 / Logo / 默认外观仅公开字段投影，安全 URL 与按来源收窄的图片 CSP、nonce 首屏外观脚本、无新增业务导航、输入与品牌转义。
- 1.0.2 诊断回归（保留）：HTTP 状态和操作阶段、Guzzle / Laravel 连接异常与 cURL errno 分类、网络 / 本地客户端 / 加密错误区分、消息与 JSON 硬白名单脱敏、不保留原异常链、新建不自动重试、失败刷新不延长批准有效期。
- Didit v3 请求、固定 origin、禁止重定向、超时、付费创建不重试、会话复用、稳定匿名账户标识、明确同意、当日额度、URL 加密和安全地址。
- raw-body / V2 验签、Previous 签名、已签时间戳、伪造 / 过期 / 非 live / 测试回调隔离、通知持久化、幂等、旧会话关联、状态撤销和 24 小时确认 TTL。
- live + Approved 的证件 / 活体 / 人证比对结果才放行；不接受 callback 查询参数或创建响应的直接批准。
- 公平限量同步、失败退避、已删除用户不占据整批同步名额、节点 UUID 的批量过滤。
- 真实 Illuminate Router 对全部 41 个 v1 用户入口、2 个 v2 用户入口及 web user route 的门禁；最小 info 身份启动响应、已认证原流程、订单服务层钩子、订阅优先级、client 应用配置导出和禁用后的残留中间件。
- 实际 Laravel ThrottleRequests 的状态 / 新建 / 刷新独立限流键；Telegram 长 UTF-8 绑定链接、群加入前置拒绝；签名账单先验签再查 owner；长期实例配置变更即时生效。
- Blade 转义、CSP / 无缓存头、注入位置、配置异常不放行、命令参数校验、重置确认与调度描述。真实 Container::call 方法绑定验证 v1 启用时拒绝 WS 启动、保留 stop / status 和禁用后原有行为。

认证中间件在路由夹具中使用模型 / 令牌判定替身，**不等于在真实 Sanctum / Xboard 站点验证了过期 token、后台上传或真实数据库锁竞争**。锁定和钩子约定同时对照锁定版本上游源代码审查。

## JavaScript

```bash
npm run test:realname:js
```

包含主题 token 格式、绝对过期时间、禁止订阅 token fallback、storage 禁用、Cookie 备份优先级、凭据只发同源、安全 Didit URL、定向退出和域 Cookie 清除。

## 浏览器演示和回归

在仓库根目录启动本地 PHP 演示服务（仅绑定回环地址）：

```bash
php -S 127.0.0.1:8790 tests/realname/preview.php
```

随后打开 `http://localhost:8790`。PDO SQLite 须按前述方式启用。
`realname-preview` / `subscription-preview` 是本工作区可选的应用 Browser pane 配置；
`.claude/launch.json` 使用机器专用路径，已被 Git 忽略，不随仓库提供。两套演示服务可使用不同端口并存。

演示入口：

```text
http://localhost:8790/demo/login?state=unverified
http://localhost:8790/demo/login?state=pending
http://localhost:8790/demo/login?state=review
http://localhost:8790/demo/login?state=approved
http://localhost:8790/demo/login?state=stale
http://localhost:8790/demo/login?state=declined
http://localhost:8790/demo/login?state=limit
http://localhost:8790/demo/login?state=error
http://localhost:8790/demo/login?state=anonymous
http://localhost:8790/demo/login?state=create-auth-error
http://localhost:8790/demo/login?state=create-tls-error
http://localhost:8790/demo/login?state=refresh-forbidden-error
```

添加 `&theme=default` 切换为默认主题的包裹 token 格式；`&target=theme` 先显示一个最小主题壳，检查插件的自动引导。它不是完整 Whale 或 Xboard SPA。

启动配置已就绪后，使用已安装的 Edge：

```bash
BROWSER_CHANNEL=msedge npm run test:realname:browser
```

或设置 `BROWSER_CHANNEL=chrome` / `REALNAME_PREVIEW_URL`。Playwright 浏览器未安装时默认选择本机 Edge。

浏览器回归覆盖实际页面的同意 / 创建 / 继续 / 刷新、callback 伪造、审核 / 过期缓存 / 每日额度、桌面 / 320px / 深浅色 / reduced-motion、账号切换和旧响应隔离、非白名单外跳、默认主题同 tab 登录未提交 hash 的引导、域 Cookie 清理等。新增 `browser_whale_ui.cjs` 检查门户 tokens 与几何、三态外观与持久化 / 系统跟随 / 跨页同步、键盘菜单、受限 storage、手机单列、SVG 成功状态与无业务导航；`browser_onboarding.cjs` 检查仪表盘软提示、仅 423 实名响应才替换错误文案、退出登录、强制模式回退和 logout 页面不被重定向。Didit 导航全部由 Playwright 拦截，**不访问真实认证服务**。

截图保存在 `tests/output/realname-*.png`，不进入 ZIP 或 Git。测试脚本不会启动真实客户端、不操作生产账户。

## 安装包

```bash
php tools/package.php RealNameVerify
```

输出 `dist/RealNameVerify-1.0.5.zip` 及 `.sha256`，检查包内必需文件。公开路由脚本由插件自身读取本地资源提供，不依赖升级时重新发布 public 目录文件。
