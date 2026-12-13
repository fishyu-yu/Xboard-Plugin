# Whale 在线设备 · WhaleDevices 1.0.0

独立的 Xboard 只读插件。用节点最近 **300 秒**上报的不同源 IP 估算在线数，另可识别当前面板登录会话。**两者没有一一对应关系**：共用出口可能少计，双栈、移动网络切换可能多计。这不是物理设备清单，也不是登录 IP 历史。

无需修改 Xboard 核心、安装主题、安装 `WhaleLoginDevices` 或应用登录补丁。插件不提供界面；客户端需要主动请求扩展字段。它不新增路由或数据表，不修改登录会话、设备限制或节点状态，不提供强制断开或删除功能。

## 安装、验证与卸载

1. 确认面板符合下文的兼容条件。备份数据库和插件目录；Docker 部署应持久化 Xboard 的 `plugins/`。使用 HTTPS，禁止代理、CDN 或客户端跨账户缓存 `getSubscribe` 响应，勿记录响应正文或认证头。原响应含订阅凭据，详情还含用户的在线 IP。
2. 对照 `WhaleDevices-1.0.0.zip.sha256` 校验同名 ZIP。在后台「插件管理」上传 **`WhaleDevices-1.0.0.zip`**，安装并启用「Whale 在线设备」。也可手动解压至 `plugins/WhaleDevices/` 后在后台安装并启用，确保 `config.json` 直接位于该目录，插件代码为 `whale_devices`。无需迁移、配置、定时任务或额外依赖。
3. 按站点部署方式重载 PHP-FPM / Octane 等常驻进程。用测试账号依次请求不带参数、`summary` 和 `detail` 的原接口，核对原字段、会话 ID 和节点上报。不要将真实令牌放入 URL、截图或日志。
4. **停用或卸载**：在插件管理中先停用，需要移除时再卸载并删除插件文件，重载工作进程。验证相同请求已无扩展字段。无需清 Redis、改表或注销用户，原登录令牌与节点上报均保留。

## API v1

仅扩展已认证的 `GET /api/v1/user/getSubscribe`。沿用原请求认证和响应封装，只向成功响应的 `data` 添加 `whale_devices`。未指定、其他值、数组或仅请求体传参不触发；不接受 `uid`、`user_id` 或 `session_id` 选择账户或会话。原版未登录或登录过期仍由宿主拒绝。不影响客户端订阅下载和 `getActiveSession`。

`?whale_devices=summary` 返回的 **`data.whale_devices`** 示例（没有 `items` 和 `current_session_id`）：

```json
{
  "version": 1,
  "online": {"window_seconds": 300, "updated_at": 1795168800, "count": 1}
}
```

`?whale_devices=detail` 返回的 **`data.whale_devices`** 示例：

```json
{
  "version": 1,
  "current_session_id": "42",
  "online": {
    "window_seconds": 300,
    "updated_at": 1795168800,
    "count": 1,
    "items": [
      {"ip": "203.0.113.8", "nodes": ["香港 01"], "last_seen_at": 1795168790, "location": null}
    ]
  }
}
```

- `current_session_id` 为本次认证所用的、属于本用户的 Sanctum 个人令牌主键（正整数字符串），可与原会话列表的 `id` 按字符串比较。官方无 ID 前缀的 Bearer 同样有效。若实际为 Cookie 会话、令牌归属不符或无法确认，返回 `null`；不按请求头、IP 或登录时间推测，不返回令牌内容、哈希或其他用户资料。
- `updated_at` 是服务器读取快照的时间，`last_seen_at` 是该 IP 最新上报时间，均为 Unix 秒。仅计入 `[updated_at - 300, updated_at]` 内的有效上报；移除 IPv4 和方括号 IPv6 的端口，规范化 IPv6 并合并 IPv4 映射地址。跨节点按 IP 合并，按最新时间倒序，同秒按规范化 IP 文本升序。`count` 是全量，详情最多 100 项。
- `nodes` 仅含该用户可见且实际匹配上报 ID 的节点显示名，去重后返回数组。隐藏、无权限、节点流量耗尽、节点已删除或名称读取失败均不暴露节点 ID、地址或配置，可能为 `[]`。不推测父子节点对应关系。`location` 固定为 `null`，不调用 IP 定位服务。
- **空与不可用不同**：Redis 正常但无记录（包括键已过期）或全部过期时为 `count: 0`，详情含 `items: []`；设备服务缺失、读取失败或非空数据格式完全无法识别时为 `online: null`，仍可识别会话。部分损坏的记录被跳过。若扩展字段缺失，客户端应按原版订阅处理，不应视为在线数为零。

## 兼容性与验证边界

面向 PHP 8.2+、官方 [Xboard 935522d](https://github.com/cedar2025/Xboard/commit/935522d28bbeb666824facd8bdd674db8ab37df1) 和 [d826a3b](https://github.com/cedar2025/Xboard/commit/d826a3b32f73bde24acce2a3ab033c6538ce121d)。依赖 `UserController::getSubscribe` 的 `user.subscribe.response` 过滤器以及请求用户的 `currentAccessToken()`，而非钩子中不含 ID 的订阅模型。重复注册使用同一静态回调，不保存用户或请求对象。旧 JWT 版本、定制守卫或改过可见性规则的分支未经验证。

官方 `DeviceStateService` 的公开单用户方法不返回节点与时间戳，所以按其存储约定，通过宿主默认 Redis 连接只读一次 `HGETALL user_devices:<当前用户 ID>`（前缀由宿主处理），字段为 `nodeId:IP`，值为 Unix 秒。不扫描键空间，不使用可能过期的数据库 `online_count`。HTTP /alive 和 WebSocket report.devices 均需由宿主正常写入该结构；未上报与没有在线 IP 无法仅靠空键区分。详情仅在有有效 IP 时按官方 `ServerController::fetch`、`ServerService::getAvailableServers` 的账户、权限组、展示和流量条件批量查询所需节点的 ID、名称；摘要不查节点。升级面板后应复核钩子、存储格式和节点可见性规则。

本地自动化覆盖：使用未修改的上述两版官方源码及锁定的 Laravel / Sanctum，在内存 SQLite 与 Redis 测试替身下通过官方 `PluginManager` 测试 ZIP 上传、安装、启停和卸载；经官方路由测试认证、查询隔离、字段契约、原响应保留、可见性及故障降级。另有聚合、窗口边界和 100 项截断测试。未在生产站点、真实 Redis / MySQL、实际节点上报、Docker / Octane 并发环境或主题界面联调。
