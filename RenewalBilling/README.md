# 续费账单与收据插件 1.0.1

独立的 Xboard 功能插件。按用户现有套餐的最近一次已完成订单周期，在到期前生成续费账单并发送邮件；用户从账单页确认续费时才创建 Xboard 待支付订单，然后进入 Xboard 原生支付页。订单开通完成后生成收据并发送邮件。另有到期前及逾期邮件提醒。

## 安装

1. 从 [GitHub Releases](https://github.com/fishyu-yu/Xboard-Plugin/releases) 下载 `RenewalBilling-1.0.1.zip` 与同名 `.zip.sha256`，核对 SHA-256 后，在 Xboard 后台上传、安装并启用。不要上传整个仓库的 `Source code` 压缩包。
2. 确保 Xboard 的 `app_url` 指向用户可访问的 HTTPS 域名，SMTP 已配置且能够发送邮件。
3. 确保 Xboard 定时调度器和 `send_email` 队列工作进程正常运行。插件每小时检查账单与提醒；投递失败最多尝试五次，并在插件表 `renewal_billing_deliveries` 保留状态。
4. 用测试账户完成一次付款、到期前账单生成、邮件链接打开和原生支付页跳转的站点验收。

也可把 `RenewalBilling/` 放入 Xboard 根目录的 `plugins/RenewalBilling/`，然后从后台安装并启用。插件 code 是 `renewal_billing`。Octane/PHP 常驻进程按站点现有方式重载。

在 ZIP 与校验文件所在目录检查完整性：

```bash
sha256sum -c RenewalBilling-1.0.1.zip.sha256
```

仅获授权维护者从完整源码仓库根目录本地打包时使用以下命令；`tools/` 不随生产安装包提供：

```bash
php tools/package.php RenewalBilling
```

## 账单规则

- 默认在到期前 7 天生成账单；到期前 3、1 天及逾期后 1、3、7 天发送提醒。天数可在插件设置中配置。用户关闭 Xboard 的到期提醒后，不发送催付提醒；账单生成邮件与付款收据仍作为交易邮件发送。
- 只处理有到期时间、允许续费、拥有有效价格且存在最近一次已完成周期订单的套餐。一次性套餐和流量重置订单跳过。
- 一位用户的同一次到期日只有一张账单。套餐、价格、折扣或到期时间改变时，不会静默创建金额不同的订单；账单页提示用户从用户中心重新选购。
- 账单付款期限默认为到期后 14 天。到期后经 Xboard 创建的订单可能按 Xboard 原生规则归类为“新购”，服务起算也由 Xboard 决定。
- 用户从 Xboard 原生页面支付同一套餐时，插件会尝试把该订单关联到未付账单。Xboard 订单是支付及开通的唯一依据；插件账单不自行开通服务。
- 账单金额按建单时的套餐价和用户折扣快照展示。Xboard 创建订单时可能使用账户余额抵扣；支付手续费也可能在结账时加入。支付页显示最终渠道应付金额。
- 收据覆盖插件启用后经过 `order.open.after` 的新购、续费和套餐变更订单。收据展示账户余额抵扣、支付手续费和渠道实付，可用浏览器打印或保存 PDF。

## 邮件与安全

安装时添加三种独立邮件模板：`renewal_billing_invoice`、`renewal_billing_reminder`、`renewal_billing_receipt`。使用 Xboard 现有邮件配置和 `MailService`，同时写入 Xboard 邮件日志。模板首次安装时写入 `v2_mail_templates`，后续不会覆盖已编辑内容。

账单与收据邮件使用有有效期的签名链接。链接持有者可以查看对应账单或收据；账单付款按钮为带 CSRF 校验和限流的 POST。请勿转发邮件链接，也不要在 CDN 缓存 `/billing/` 路径。用户中心的最终支付步骤仍交给 Xboard。

## 范围与上线核对

这里的账单与收据不是税务电子发票。该版本不提供税号、税率、退款冲销、会计导出或独立管理后台；如需正式电子发票，应按经营地区接入开票服务。

实现依据：[Xboard 插件指南](https://github.com/cedar2025/Xboard/blob/master/docs/en/development/plugin-development-guide.md)、[订单创建和完成钩子](https://github.com/cedar2025/Xboard/blob/master/app/Services/OrderService.php)、[原生支付跳转](https://github.com/cedar2025/Xboard/blob/master/app/Services/PaymentService.php)。本仓库不含实际 Xboard 站点或数据库，邮件网关、计划任务、迁移及真实支付回调必须在安装站点验收。卸载插件会回滚插件数据表，历史账单和收据数据应先备份。
