# Snell 节点管理 1.2.0

`SnellManager` 将 Snell v6 注册到 Xboard 的**原生节点管理弹窗**。在下拉框中选择 **Snell** 即可新增和编辑，不需要使用占位协议，也不需要修改 Xboard 或 Xboard-Node 源码。

插件仍保留一个备用管理页，用于旧版后台资源不匹配时的运维和回退；正常使用优先走原生「节点管理」。

## 所需组件

- PHP 8.2+、Xboard `d826a3b` 及其 `admin_menus` / 插件路由运行时。
- Xboard 原生后台构建 `xboard-admin-dist ef5f43da335092cbff8fdf0ad7ff9b4d92d7d0d7`。插件只对这份构建的 SHA-256 做前端适配；资源版本不匹配时，不注入脚本，原生后台保持不变。
- 节点机单独运行第三方 [xboard-snell v2.0.3](https://github.com/josephrandall577/xboard-snell/releases/tag/v2.0.3)，使用 Snell **v6 / default**。每个 Xboard 用户的 UUID 是独立 PSK。插件不安装或管理 Snell 服务端进程。
- 订阅下发安装 [SnellVless 2.1.0+](../SnellVless/README.md)。旧 `SurgeVless` 安装记录会被同一个内部 code `surge_vless` 原地升级，不会创建第二个订阅插件。

## 原生节点管理

1. 在插件管理上传并启用 `SnellManager-1.2.0.zip`，重载 PHP / Octane。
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

## ShadowTLS v3（可选，仅 Surge）

**上线门槛：Surge iOS 6.0+ / Mac 6.12+。官方 ShadowTLS 的 Snell 示例仅给出 v4，v6 / default 组合必须完成下方真机验收后才能开放。** 本功能默认关闭。升级到 SnellManager 1.2.0 和 SnellVless 2.1.0，重载所有 PHP / Octane 工作进程再使用；不要混跑旧管理插件。无需数据库迁移。

```text
Surge → 公网 TCP 443：shadow-tls v3 --strict → 127.0.0.1:6160：xboard-snell v6 / default
```

外层利用真实站点的 TLS 握手，使用节点共享密码验证，认证后将字节流原样转交内层。每人仍以自己的 UUID 作为 Snell PSK，由原 V2 API 同步用户和计费。面板开关**只影响订阅下发**，不会安装进程、修改监听或切换防火墙。开启后只有 Surge 收到该节点，其他格式跳过它，不回退为裸 Snell。关闭时各客户端沿用原输出。无法识别 Surge 具体版本时不能靠版本检测保证兼容性。

### 节点机部署

1. 从 [shadow-tls 官方 Releases](https://github.com/ihciah/shadow-tls/releases) 获取与系统架构匹配、支持 v3 和 strict 的版本，核验来源及发布方提供的校验信息后，将可执行文件安装到 `/usr/local/bin/shadow-tls`（root 所有，0755）。确认 TCP 443 未被占用。选一个从节点机可达、长期稳定、支持 **TLS 1.3** 的真实域名作为 SNI（如 `captive.apple.com`，先实测），不要用面板域名。`--tls` 必须与订阅 `shadow-tls-sni` 完全一致，不能带 scheme、端口、通配符、路径或空格。
2. 准备独立的 16–64 位节点密码，只能使用 `A–Z a–z 0–9 _ -`。可在原生 Snell 编辑表单点「随机生成」取得 32 位新密码，点「复制新密码」后存入密码管理器，**先不要提交**。清理剪贴板，不要将密码写入命令历史、工单或日志。
3. 新节点将 xboard-snell 的 `[node]` 配置为 `listen = "127.0.0.1:6160"`、`mode = "default"`，重启后确认本机可达。已有公网节点迁移时先保留原监听（须能从回环地址访问），等测试完成再改为回环监听。
4. 以 root 创建 `/etc/systemd/system/shadow-tls.service`，权限 **0600**，替换两个占位符，不保留尖括号。示例使用 systemd 动态用户和绑定低端口的能力：

```ini
[Unit]
Description=ShadowTLS v3 for Snell
After=network-online.target
Wants=network-online.target

[Service]
DynamicUser=yes
AmbientCapabilities=CAP_NET_BIND_SERVICE
CapabilityBoundingSet=CAP_NET_BIND_SERVICE
NoNewPrivileges=yes
ExecStart=/usr/local/bin/shadow-tls --v3 --strict server --listen 0.0.0.0:443 --server 127.0.0.1:6160 --tls <SNI> --password <节点密码>
Restart=on-failure
RestartSec=3s

[Install]
WantedBy=multi-user.target
```

```sh
chmod 600 /etc/systemd/system/shadow-tls.service
systemctl daemon-reload
systemctl enable --now shadow-tls.service
systemctl is-active shadow-tls.service
```

`--password` 出现在启动参数中，0600 不能防止通过进程列表、systemd 属性或诊断输出读取它。只部署在受信任的主机，限制本机账户、监控采集和诊断访问。不要分享未经脱敏的服务状态或订阅内容。

### 上线、轮换与回滚

- **上线**：先部署 shadow-tls、放行 TCP 443（迁移时暂不关闭 6160）；在「节点管理」的 Snell 区块打开「启用 ShadowTLS」，填相同 SNI 和密码。**连接端口**填公网 443，**服务端口**填本机 6160。只给测试权限组显示，刷新订阅实测。通过后将 xboard-snell 改为回环监听并重启，在安全组及主机防火墙同时关闭公网 6160（含 IPv6），该节点业务只对外放行 TCP 443。核验后再扩大权限组。
- **保存**：`protocol_settings` 中的 `shadow_tls_password` 用 Laravel `APP_KEY` 加密；备份数据库时另行安全备份密钥。管理列表仅显示状态，编辑不会取回原密码。留空保留，填写新值即轮换；关闭开关不会清除旧配置。复制节点会生成独立密码且默认停用；部署副本前在编辑表单重新生成、复制并保存一份已知的新密码。密码无法解密、配置不完整或不合法时不会下发该节点。
- **轮换**：持有该节点订阅的所有用户都知道外层密码；禁用单个账号只撤销内层授权。泄露时先隐藏节点，安排维护窗口，生成并安全保存新密码，更新 unit，执行 `systemctl daemon-reload` 和 `systemctl restart shadow-tls`，同步保存面板密码，再向测试组显示、刷新并验证，最后恢复原权限并通知用户更新订阅。只有一个 `--password`，旧配置会失效。
- **回滚**：关闭开关、将连接端口改回 6160；恢复 xboard-snell 原公网监听并重启，重开公网 6160，刷新订阅并验证裸 Snell。确认切回后停用外层服务，收回不再使用的 443 规则。
- **限制**：后端看到的来源 IP 均为 `127.0.0.1`，按 IP 的在线统计和设备数可能失真。UDP 依赖 Snell 在 TCP 隧道中的封装，需实测 DNS 和 QUIC，不能据此推断所有 UDP 应用可用。

### 手动验收清单（待真机验证）

- [ ] iOS 6.0+ 和 Mac 6.12+ 上两名测试用户的 PSK 不同、外层密码相同，均可连接，TCP 和 UDP 中继（DNS、QUIC）正常。
- [ ] 同步后封禁及到期用户被内层拒绝，流量统计与倍率正确。
- [ ] 收口后从公网直连 6160 失败，443 未认证访问表现为真实站点。
- [ ] 关闭 ShadowTLS 并按回滚步骤操作后，裸 Snell 恢复可用。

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
- 升级旧 `SurgeVless` 时直接上传 `SnellVless-2.1.0.zip`，不要先卸载。内部 code 保留 `surge_vless` 以保留原安装记录、配置和升级路径。
- 如果后台资源不是已核对的构建版本，插件不会注入原生下拉框；可以使用备用「插件管理 → Snell 节点（备用）」页面，但不要同时通过两个入口编辑同一节点。

测试使用虚构账户和本地 SQLite；已验证原生保存、批量操作、旧 ZIP 升级、Whale 3.4.4 内核配置解析和多种订阅格式。真实 xboard-snell、生产队列和各客户端实机仍需部署站点单独验收。
