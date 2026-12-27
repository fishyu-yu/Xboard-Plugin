# SnellVless · 多客户端订阅 2.1.0

`SnellVless` 是原 `SurgeVless` 的升级版。内部插件 code 保持 `surge_vless`，所以从旧版升级不会创建重复插件；显示名、源码目录和 ZIP 名称改为 SnellVless。Xboard 上传时按 code 安装到 `plugins/SurgeVless/`；手动部署也要沿用该路径和命名空间，不能同时放置两份。

它优先保证 Snell v6 / default 的下发，同时保留原有 VLESS、VMess、Trojan、TUIC、Hysteria 2、Shadowsocks、AnyTLS、SOCKS5 和 HTTP 导出。Snell 节点由 `SnellManager 1.2.0+` 在 Xboard 原生节点管理中创建。

## 安装与升级

1. 备份并安排维护窗口。升级 `SnellManager-1.2.0.zip` 会暂停受管节点，保留原有 ID、用量和待恢复权限组。
2. 上传 `SnellVless-2.1.0.zip`，Xboard 会识别旧的 `surge_vless` 记录并原地升级。不要先卸载 `SurgeVless`。
3. 重载 PHP / Octane 工作进程。无需数据库迁移。
4. 在原生节点管理中核对权限组，打开用户同步和订阅显示。使用原订阅地址；客户端会按 `flag`、User-Agent 和版本选择输出格式。

## 客户端输出

- Whale / FlClash / Mihomo：`flag=flclash` 输出 Clash Meta YAML，包含 Snell v6 和原有 VLESS。Whale 3.4.4 / 内置 Mihomo 已通过离线 `config.validate` 校验。
- sing-box：输出 JSON Snell outbound，要求 1.14.0+。
- Surge：输出 Snell policy，支持 `flag=surge` 和 `types=snell`。启用 [ShadowTLS v3](../SnellManager/README.md#shadowtls-v3可选仅-surge) 时限 Surge iOS 6.0+ / Mac 6.12+，其他格式跳过该节点。Snell v6 组合须真机验证后再开放。
- Stash、Surfboard：输出各自的完整配置格式。
- Egern、SMProxy、Corduit：通过客户端识别或显式请求生成对应 Snell v6 provider / link。
- Shadowrocket：输出实验性 v6 Base64 URI；建议先用测试账户实机验证。
- Loon 和 Quantumult X：不下发 Snell v6，避免返回看似成功但客户端无法识别的配置。

Egern 和 Corduit 是仅含 Snell 的配置片段，不是完整配置；无匹配节点时返回 422。其余格式按各自能力保留原有节点。Snell 适配通过请求内临时列表追加，不会绕过 `client.subscribe.servers` 权限过滤，也不会把 Snell 节点添加到不支持的客户端格式。

### 订阅参数

| 客户端 | flag | 说明 |
| --- | --- | --- |
| Whale / Mihomo | `flclash`、`meta`、`mihomo`、`verge` | [Mihomo 1.19.34+](https://github.com/MetaCubeX/mihomo/releases/tag/v1.19.34)，Whale 的 `flclash/1.0` 是应用请求标识，不当作内核版本 |
| [sing-box](https://sing-box.sagernet.org/configuration/outbound/snell/) | `sing-box` | 1.14.0+，保留 selector / urltest 的 include 和 exclude |
| [Surge](https://manual.nssurge.com/policies/snell.html) / [Surfboard](https://getsurfboard.com/docs/profile-format/proxy/external-proxy/snell) | `surge` / `surfboard` | 托管模板必须保留 `$proxies` 和 `$proxy_group` |
| [Stash](https://stash.wiki/proxy-protocols/proxy-types) | `stash` | v6 YAML |
| Shadowrocket / [SMProxy](https://github.com/SMProxy/docs/blob/main/docs/dev-docs/link-formats.en.md) | `shadowrocket` / `smproxy` | 两种不同的 URI 编码，非通用订阅 |
| [Egern](https://egernapp.com/docs/configuration/policy_groups) / [Corduit](https://github.com/blueokanna/Corduit/blob/main/wiki/Configuration.md) | `egern` / `corduit` | 仅 Snell YAML |

可选 `types=snell`、`types=snell,vless` 或 `filter=香港`。优先识别显式 flag；不认识的通用客户端不追加 Snell。已知旧内核不下发 v6；部分客户端仅发送产品名或外壳版本，无法可靠判断内核，可用 `snell=0` 排除。版本不明的 Hiddify 等已匹配 sing-box 或 Meta 格式的客户端可在确认内核支持后加 `snell=1`。其他导出器事先占用的容器绑定不会被覆盖。

## 示例

```text
# Surge
Snell HK = snell, hk.example.test, 443, psk=<用户UUID>, version=6
```

```yaml
# Whale / Mihomo / Clash Meta
- name: Snell HK
  type: snell
  server: hk.example.test
  port: 443
  psk: <用户UUID>
  version: 6
  mode: default
  udp: true
```

请勿把真实订阅 URL、用户 UUID 或节点服务端令牌提交到仓库或在线配置校验服务。生产站点需要分别验收 xboard-snell、客户端版本、TCP / UDP 和流量结算。

## Xboard 与 Surge 的协议对照

| 协议 | 原生 Xboard Surge 导出 | 插件 2.1.0 |
| --- | --- | --- |
| Snell | 无原生节点类型 | 配合 SnellManager 1.2.0+，追加已授权的 v6 / default 节点，使用当前用户 UUID 作为 PSK |
| VLESS | 白名单和生成器均缺少 VLESS | TCP、WebSocket、HTTPUpgrade、gRPC、XHTTP。按传输组合支持无 TLS、TLS、REALITY、Vision 和 VLESS Encryption |
| TUIC | 整类漏导 | v4 使用 token，v5 使用 UUID 与密码。传递 SNI、ALPN、证书校验和端口跳跃 |
| Trojan、VMess | Trojan 丢失 WebSocket；VMess 只有 TCP 和基础 WebSocket 映射 | 输出 TCP、WebSocket 和 HTTPUpgrade，保留路径、Host 和握手请求头。Trojan 使用 TLS |
| Hysteria 2 | Surge 语义版本可能被当成旧构建号；原生行缺少混淆与端口跳跃 | 支持 Salamander、Gecko、端口范围、跳跃间隔和下载带宽 |
| Shadowsocks | 原生白名单只含部分加密方式；混淆只识别 `obfs` | 补齐 Surge 支持的 AEAD 和旧版配置加密方式；映射 `obfs`、`obfs-local`、simple-obfs 和 Shadow TLS v2/v3 |
| AnyTLS、SOCKS5、HTTP | 基本类型可导出 | 输出 AnyTLS、SOCKS5 / SOCKS5-TLS、HTTP / HTTPS，保留认证与 TLS 设置 |

资料：[Xboard 节点模型](https://github.com/cedar2025/Xboard/blob/d826a3b32f73bde24acce2a3ab033c6538ce121d/app/Models/Server.php) · [Xboard 原生导出器](https://github.com/cedar2025/Xboard/blob/d826a3b32f73bde24acce2a3ab033c6538ce121d/app/Protocols/Surge.php) · [Surge 协议清单](https://manual.nssurge.com/policies/overview.html)

- 客户端基线为 **Surge iOS 6.0.0+ 或 Mac 6.12.0+**。使用显式 TLS 指纹或公开 ECHConfigList 的节点需要 **iOS 6.1.0+ 或 Mac 6.13.0+**。 [VLESS 手册](https://manual.nssurge.com/policies/vless.html) · [TLS 手册](https://manual.nssurge.com/policies/tls.html)
- Hysteria v1、NaiveProxy、mieru、mKCP、Trojan REALITY、VMess / Trojan gRPC、Shadowsocks 2022 ChaCha20、v2ray-plugin 和 restls 缺少对应的 Surge 配置映射。带独立下载服务器的 XHTTP 也不导出。TUIC 的拥塞控制和 UDP 模式、Hysteria 2 的上传带宽采用 Surge 自身行为。Snell 需要另装 [SnellManager](https://github.com/fishyu-yu/Xboard-Plugin/tree/main/SnellManager)。使用 `flag=surge&types=snell` 可只取该协议。自定义模板须保留 `$proxies`。WireGuard 和 MASQUE 等协议仍无对应的原生节点类型。 [VLESS 手册](https://manual.nssurge.com/policies/vless.html) · [Shadowsocks 手册](https://manual.nssurge.com/policies/shadowsocks.html) · [TUIC 手册](https://manual.nssurge.com/policies/tuic.html) · [Hysteria 2 手册](https://manual.nssurge.com/policies/hysteria2.html)
