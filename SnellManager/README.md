# Snell 节点管理 1.0.0

`SnellManager` 使用 Xboard 原表 `v2_server` 保存真实 `type=snell` 节点。无需占位协议、数据库迁移、修改 Xboard 或 Xboard-Node。原生节点列表可读取 Snell 行；**新增、编辑、启停和删除请用插件菜单**，原生协议下拉框不变。不要通过其他工具覆盖 `code` 或 `protocol_settings`。

## 所需组件

- PHP 8.2+、[Xboard d826a3b](https://github.com/cedar2025/Xboard/tree/d826a3b32f73bde24acce2a3ab033c6538ce121d) 对应的 `admin_menus` / `admin_crud` 后台、V2 节点 API 和正常运行的流量及统计队列。原生后台没有 Snell 专属颜色或编辑表单。
- 节点机单独运行第三方 [xboard-snell v2.0.3](https://github.com/josephrandall577/xboard-snell/releases/tag/v2.0.3)，固定 Snell **v6 / default**，同端口使用各用户的 UUID 作为 PSK。不是官方 snell-server，插件不包含、安装或管理节点进程。仅按 [V2 契约](https://github.com/josephrandall577/xboard-snell/blob/v2.0.3/docs/xboard-v2-update-guide.md) 对接，不支持共享密钥、机器模式、WebSocket 或旧版 userkey。
- Surge 下发必须同时安装并启用 [SurgeVless 1.2.0+](https://github.com/fishyu-yu/Xboard-Plugin/tree/main/SurgeVless)，客户端基线为 Surge iOS 6.0+ / Mac 6.12+。可选 SubscriptionPage 1.2.0+ 仅显示协议标签。其他格式不导出 Snell。

## 在测试站接入

1. 备份数据库与插件。核对合集的 SHA-256，先安装或升级 `SurgeVless`，再上传 `SnellManager-1.0.0.zip`，启用并重载 PHP / Octane。保持后台、订阅和节点 API 全程 HTTPS；禁止代理缓存订阅或记录带 token 的查询串。
2. 在 **插件管理 → Snell 节点管理 → 权限组对照** 查找测试组 ID。在 **Snell 节点** 新增，填写连接地址、连接端口、实际监听端口、权限组 ID、标签、倍率。分时倍率每行如 `00:00-07:59=0.5`，包含首尾分钟。先打开「启用用户同步」，关闭「在订阅中显示」。保存后记下原生节点 ID。请勿使用与 ID 相同的其他节点数字 `code`（Xboard 节点令牌查询优先匹配 code）。
3. 在受信任的独立节点上按 [上游配置样例](https://github.com/josephrandall577/xboard-snell/blob/v2.0.3/config.example.toml) 设置以下字段，替换所有示例值。使用面板的**全局服务端通信令牌**，不是管理员令牌或订阅 token。该令牌可访问其他节点，不能交给不受信任的主机；不要粘贴到插件、工单或日志中。不要让 Xboard-Node 同时接管该 ID 或监听端口。

```toml
[node]
listen = "0.0.0.0:6160"
mode = "default"

[panel]
url = "https://panel.example.com"
token = "REPLACE_LOCALLY"
node_id = 128
api_version = 2
pull_interval = 60
push_interval = 60
```

4. 启动节点，检查最近联系时间、测试组用户同步和实际端口。监听地址及端口由节点本地配置决定，面板修改不会热更新。启用显示后按原订阅地址使用 `flag=surge`，可加 `types=snell`、`types=snell,vless` 或 `filter=香港`。模板须保留 `$proxies` 和策略组引用。已授权的 Snell 节点追加在普通节点之后。插件使用请求内临时数据，不重新查询已被权限过滤的节点；其他节点过滤插件应使用早于 `PHP_INT_MAX` 的优先级。
5. 至少用两个测试账户验证同端口不同 PSK、TCP / UDP、流量方向和倍率、到期、封禁、流量用尽、重置 UUID、跨组不可见及撤销。先核对客户端和节点兼容性，再开放给真实用户。不要把真实配置上传到在线校验服务。

## 停用、升级和回退

- **隐藏不等于停用**。隐藏仅从订阅移除；已有配置仍能使用。停用会隐藏并清空实际权限组，在原行协议设置中保留待恢复组 ID。V2 轮询成功后返回 `users: []`。重新启用前核对组和显示开关。
- 在插件内停用节点后，先等节点确认空快照、结清流量，再停止节点进程，最后在插件中删除。**删除记录、断网或令牌失效不保证撤销缓存凭据**。紧急撤销应直接停止节点进程。上游有离线缓存和重试，丢失上报响应可能导致重复计费；不保证跨节点实时配额。
- 禁用、卸载以及 Xboard 执行升级时会暂停所有本插件节点，保留节点和统计，不自动重新开放。恢复后在插件里逐一重新启用。卸载后若要清理，请先重新安装插件或在卸载前完成删除。不要只移除插件目录。每次变更插件后重载相关常驻进程。
- 仅管理 `type=snell` 且 `code` 以 `snell-manager-` 开头的行。插件拦截原生管理页针对这些行的编辑、复制、删除和批量修改；原生列表、排序和流量重置仍可用。原生 API 和第三方应用如何显示未知协议取决于版本。

仓库提供模拟 V2 用户和流量的 ZIP 集成测试；不等同于生产部署或 Snell 服务端、Surge 实机验证。原创部分按随包 LICENSE 授权，第三方节点程序另行取得并遵守其许可。
