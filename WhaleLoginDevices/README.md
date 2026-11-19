# Whale 登录设备（Xboard 插件）

**可从 Xboard 后台上传，无需改核心源码、升级面板或重装 Whale Theme 2.1.7。** 已核对官方基线 [`935522d`](https://github.com/cedar2025/Xboard/commit/935522d28bbeb666824facd8bdd674db8ab37df1)。要求现有面板支持 ZIP 插件以及 Sanctum。其他版本或更改登录路由、认证守卫的定制面板应先在测试环境验证；不支持旧 JWT 后端。不要与旧 `Xboard-Login-Devices-v1.0.0.zip` 源码补丁同时启用；没有装过旧补丁的用户无需执行任何源码迁移步骤。

## 安装

1. 备份 Xboard 数据库。到「插件管理」上传 **`WhaleLoginDevices-1.0.0.zip`**，选择 **安装 → 启用**。安装过程自动创建插件自己的 `whale_login_devices` 表，不修改 `personal_access_tokens` 或其他核心表的列。
2. 插件默认不记录、不显示 IP。只有在服务器代理链验证通过后，在「Whale 登录设备」配置中开启「记录并显示登录 IP」并保存。若生产使用反向代理，确认只能通过预期入口访问应用、信任名单仅包含实际代理、边缘会重建转发头，并从站外用测试账号核对 Xboard 解析到的 IPv4/IPv6。插件沿用 Laravel `Request::ip()`，不直接使用客户端提交的转发头，也不调整宿主代理配置。
3. 使用测试账户分别从网页和支持 `WhaleNetworkApp/1.0` 标记的新版 App 重新登录。在主题「账户设置 → 近期登录设备」核对 App/Web、登录 IP、时间和有效登录会话总数。新版 App 使用同一接口。会话数不是 VPN 在线数或物理设备数；没记录的历史 IP 不会补回。

Docker 须持久化 Xboard 的 `plugins` 目录（官方镜像通常在 `/www/plugins`），否则重建容器会丢失插件文件。上传升级后若使用 Octane、PHP-FPM 或代码缓存，按现有维护方式重载 worker；无须更换 Xboard 镜像版本。没有验证可信代理时保持 IP 开关关闭。

## 停用与数据

停用会恢复原有接口行为，不删除账号、原有会话或插件数据；卸载会移除插件表和登录元数据，不删除登录令牌。撤销令牌会级联删除对应元数据；已过期会话不返回，元数据随宿主清理过期令牌一起移除。只在 Xboard 实际签发凭据后记录 IP（可选）和 User-Agent，不保存密码、令牌、哈希或订阅链接。关闭 IP 开关会停止采集并隐藏已记录的 IP，不会清除已有记录。客户端类型只用于展示，不参与鉴权。

插件只接入已识别的 Xboard 核心路由，不注册同名路由。读取会话走现有鉴权，保留接口 `GET /api/v1/user/getActiveSession` 和原响应封装。登出使用 `POST /api/v1/user/removeActiveSession` 的 `session_id: 'current'` 兼容新客户端；原参数不变。插件启用时，旧版公开快捷登录入口也会验证凭据尚未过期，并继续调用 Xboard 自身的处理流程。

## 验证范围

已使用未修改的官方 Xboard 核心、锁定的 Laravel/Sanctum 和 SQLite 测试实际的 ZIP 上传、安装、启用、停用和卸载，以及 App/Web、两种过期规则和会话撤销。尚未验证生产代理链、实际 MySQL/MariaDB 实例或 Docker 容器。
