# Telegram 每日签到插件 1.0.1

这是 [Xboard 官方 Telegram Bot 插件](https://github.com/cedar2025/Xboard/tree/master/plugins-core/Telegram)的扩展。官方 Bot 已提供 `/bind`、`/traffic`、`/getlatesturl`、`/unbind`、工单及支付通知；本插件增加 `/account`、`/checkin`、`/help`，使用同一个 Bot 和现有的 `telegram_id` 绑定，不需要第二个 Bot Token。

## 安装

1. 在 Xboard 后台启用 Telegram Bot，配置 Bot Token 和 webhook，先用私聊测试官方 `/bind` 与 `/traffic`。**官方 Telegram 插件必须保持启用。**
2. 上传 `TelegramCheckin-1.0.1.zip` 到 Xboard 插件管理，安装并启用「Telegram 每日签到」。也可将 `TelegramCheckin/` 放入 Xboard 的 `plugins/TelegramCheckin/` 后安装。插件 code 是 `telegram_checkin`。
3. 在插件配置中设置每天奖励的 MiB 数，默认 100 MiB，仅接受整数 1–10240。保存后按 Xboard 现有方式重载 PHP / Octane 进程，并在 Telegram 后台设置页重新执行一次「设置 Webhook」，刷新 Bot 命令菜单。
4. 私聊 Bot 发送 `/help` 查看命令；发送 `/bind 订阅链接` 绑定，`/account` 查询账户，`/checkin` 签到。

如需让官方 `/start` 欢迎词列出新命令，可在官方 Telegram 插件配置的「已绑定用户命令列表」加入 `/account` 和 `/checkin`。Bot 的命令菜单会自动追加这两项。

官方插件的命令列表使用 `/start` 这样的分发键；本插件在发送给 Telegram 的菜单中过滤掉前导 `/`，以符合 [BotCommand API 格式](https://core.telegram.org/bots/api#botcommand)。聊天中实际发送的命令仍带 `/`。

## 奖励规则

- 仅私聊、已绑定且有未过期套餐的非停用账户可以签到。
- 按 Xboard `app.timezone` 的自然日计算，每个 Xboard 用户每天至多一次。
- 奖励增加 `v2_user.transfer_enable`，单位为字节；`/account` 和官方 `/traffic` 会反映新额度。不会更改套餐到期时间。
- 插件的 `telegram_checkin_logs` 表保留奖励流水，并以 `(user_id, checkin_date)` 唯一键防止重复发放；用户行锁和同一事务保证并发签到时只增加一次。
- Xboard 的常规流量重置只清零已用流量，不会清零已赠额度；购买或切换套餐时，Xboard 自身可能重设 `transfer_enable`，此前赠送的额度可能被新套餐额度覆盖。
- 账户若意外关联了多个 Telegram 相同 ID，插件拒绝 `/account` 和 `/checkin`，需管理员核对绑定数据。

卸载插件时 Xboard 会回滚插件迁移，签到流水将被删除；已经发放到用户总流量的额度不会自动扣回。停用插件不会删除流水。

## 兼容性

按 2026-10-26 的 [Xboard 官方插件指南](https://github.com/cedar2025/Xboard/blob/master/docs/en/development/plugin-development-guide.md)、[Telegram 插件](https://github.com/cedar2025/Xboard/blob/master/plugins-core/Telegram/Plugin.php)、[消息入口](https://github.com/cedar2025/Xboard/blob/master/app/Http/Controllers/V1/Guest/TelegramController.php) 与 [插件迁移机制](https://github.com/cedar2025/Xboard/blob/master/app/Services/Plugin/PluginManager.php)实现。需要该版本的插件钩子系统、PHP 8.2+ 和数据库迁移权限。旧版或第三方分支的兼容性需在实际站点验证。

本地验证：`php tests/telegram_checkin.php`；打包：`php tools/package.php TelegramCheckin`。本仓库没有实际 Xboard 站点和 MySQL 服务，因此生产环境 webhook、数据库迁移及并发事务仍需在安装站点验收。
