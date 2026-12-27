# Snell 节点管理 1.1.0

`SnellManager` 将 Snell v6 注册到 Xboard 的**原生节点管理弹窗**。在下拉框中选择 **Snell** 即可新增和编辑，不需要使用占位协议，也不需要修改 Xboard 或 Xboard-Node 源码。

插件仍保留一个备用管理页，用于旧版后台资源不匹配时的运维和回退；正常使用优先走原生「节点管理」。

## 所需组件

- PHP 8.2+、Xboard `d826a3b` 及其 `admin_menus` / 插件路由运行时。
- Xboard 原生后台构建 `xboard-admin-dist ef5f43da335092cbff8fdf0ad7ff9b4d92d7d0d7`。插件只对这份构建的 SHA-256 做前端适配；资源版本不匹配时，不注入脚本，原生后台保持不变。
- 节点机单独运行第三方 [xboard-snell v2.0.3](https://github.com/josephrandall577/xboard-snell/releases/tag/v2.0.3)，使用 Snell **v6 / default**。每个 Xboard 用户的 UUID 是独立 PSK。插件不安装或管理 Snell 服务端进程。
- 订阅下发安装 [SnellVless 2.0.0+](../SnellVless/README.md)。旧 `SurgeVless` 安装记录会被同一个内部 code `surge_vless` 原地升级，不会创建第二个订阅插件。

## 原生节点管理

1. 在插件管理上传并启用 `SnellManager-1.1.0.zip`，重载 PHP / Octane。
2. 打开 **节点管理 → 添加节点**，在协议下拉框选择 **Snell**。
3. 填写节点名称、权限组、节点地址、连接端口和服务端口。Snell 由固定的 v6 / default 配置运行，不填写共享 PSK。
4. 打开「启用用户同步」后，按需打开「在订阅中显示」。隐藏不会撤销已经下发的凭据；停用会清空实际权限组并让节点在下次轮询返回空用户列表。
5. 可继续使用原生倍率、动态倍率、流量上限、标签、显示开关、复制、批量启停和批量隐藏。Snell 不允许分配 Xboard 机器；原生节点表显示 `Snell · <节点ID>`。

Snell 自定义 ID 后缀会保存为 `snell-manager-<后缀>`，仅用于人类可读的节点 code；节点端仍使用原生数字 `node_id`。节点通信令牌是 Xboard 的全局服务端通信令牌，不是管理员令牌、订阅 token 或用户 UUID。

## 节点端配置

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

使用 HTTPS 和受信任节点。全局服务端通信令牌可访问其他节点，不要发给第三方或记录到访问日志。关闭订阅缓存。监听端口由 xboard-snell 本地配置决定；面板修改服务端端口后，需要同步修改节点配置并重启进程。不要让 Xboard-Node 同时接管同一个节点 ID 或端口。

## 客户端下发

各格式按客户端能力追加 Snell v6。以下是导出目标，不代表所有客户端都做过真机连接验收：

| 客户端 / 格式 | Snell v6 | 备注 |
|---|---:|---|
| Whale / FlClash / Mihomo YAML | ✅ | Whale 首次和刷新请求使用 `flag=flclash`；内核低于 Mihomo 1.19.34 时不下发 Snell |
| sing-box | ✅ | 需要 sing-box 1.14.0+，生成 `type: snell`, `version: 6`, `mode: default` |
| Surge | ✅ | iOS 5.20+ / Mac 6.7+，生成 `snell, host, port, psk, version=6` |
| Stash | ✅ | iOS / tvOS 3.6+、macOS 4.3+ |
| Surfboard | ✅ | 移动端 2.38+、TV 1.3+ |
| Egern | ✅ | 2.22+，生成 Snell provider YAML |
| Shadowrocket | 实验性 | 采用其 v6 Base64 URI 形式，建议实机验证后开放 |
| SMProxy / Corduit | ✅ | 生成各自的 v6 URI / YAML 格式 |
| Loon | ❌ | 官方资料仍限 v4 / v5，不下发 v6 |
| Quantumult X | ❌ | 没有已验证的 Snell v6 配置格式，不下发 |

Whale 既有订阅无需改地址。无法识别客户端时不注入通用订阅；对已匹配但版本不明的旧客户端，可用 `snell=0` 显式关闭 Snell。`types=snell` 仍可只筛选 Snell，普通 VLESS 节点不会因 Snell 适配而消失。

## 停用、升级和回退

- **隐藏不等于停用**。隐藏只影响之后的订阅；已有配置仍能连接。
- 停用 Snell 节点后，先等待节点成功同步空用户列表、结清待报流量，再停止 xboard-snell 进程，最后删除节点。紧急撤销应直接停止节点进程。
- 禁用或升级 SnellManager 会暂停全部受管 Snell 节点，升级完成后在原生表单逐个重新开启「启用用户同步」和「在订阅中显示」。
- 升级旧 `SurgeVless` 时直接上传 `SnellVless-2.0.0.zip`，不要先卸载。内部 code 保留 `surge_vless` 以保留原安装记录、配置和升级路径。
- 如果后台资源不是已核对的构建版本，插件不会注入原生下拉框；可以使用备用「插件管理 → Snell 节点（备用）」页面，但不要同时通过两个入口编辑同一节点。

测试使用虚构账户和本地 SQLite；已验证原生保存、批量操作、旧 ZIP 升级、Whale 3.4.4 内核配置解析和多种订阅格式。真实 xboard-snell、生产队列和各客户端实机仍需部署站点单独验收。
