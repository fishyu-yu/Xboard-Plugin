<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>续费账单 {{ $number }} · {{ $brand }}</title>
<style>
:root{font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#192b43;background:#f3f6fa}*{box-sizing:border-box}body{margin:0}main{max-width:880px;margin:36px auto;padding:0 18px}.top{display:flex;justify-content:space-between;gap:16px;align-items:center;margin-bottom:28px}.brand{font-size:19px;font-weight:750;color:#1c3659}.tag{background:#e8eef7;color:#496581;border-radius:99px;padding:7px 13px;font-size:13px}.paper{background:#fff;border:1px solid #dce5ef;border-radius:14px;box-shadow:0 12px 40px #1634580a;overflow:hidden}.head{padding:32px 38px;background:#fafcfe;border-bottom:1px solid #e8edf3;display:flex;justify-content:space-between;gap:20px}.head h1{font-size:27px;margin:0 0 9px}.muted{color:#697c93}.status{align-self:flex-start;border-radius:7px;padding:7px 12px;background:#fff3d6;color:#875b00;font-weight:650}.status.paid{background:#dff6e8;color:#17633b}.status.void{background:#edf0f4;color:#64748b}.body{padding:34px 38px}.grid{display:grid;grid-template-columns:repeat(2,1fr);gap:22px}.label{font-size:12px;color:#788ba0;margin-bottom:6px}.value{font-size:16px;font-weight:600}table{width:100%;border-collapse:collapse;margin-top:35px}th{text-align:left;background:#f6f8fb;color:#5c7088;font-size:13px}th,td{padding:15px;border-bottom:1px solid #e8edf3}th:last-child,td:last-child{text-align:right;white-space:nowrap}.total{display:flex;justify-content:flex-end;gap:30px;align-items:baseline;font-size:20px;font-weight:750;margin-top:25px}.total strong{font-size:31px;color:#245ee9}.actions{margin-top:30px;display:flex;gap:12px;flex-wrap:wrap}.button{appearance:none;display:inline-block;border:0;border-radius:8px;background:#2463eb;color:white;text-decoration:none;padding:12px 22px;font-size:15px;font-weight:650;cursor:pointer}.button.secondary{background:#eef3fa;color:#24426a}.notice{padding:14px 16px;border-radius:8px;background:#fff4e6;color:#805316;margin-top:24px}.foot{font-size:12px;color:#8391a4;text-align:center;margin:22px 0 36px}@media(max-width:600px){main{margin:18px auto}.head,.body{padding:23px}.head h1{font-size:23px}.grid{grid-template-columns:1fr;gap:16px}.total{justify-content:space-between}}
@media print{body{background:#fff}main{margin:0;max-width:none}.paper{box-shadow:none}.actions,.foot{display:none}}</style>
</head>
<body><main>
<div class="top"><div class="brand">{{ $brand }}</div><div class="tag">客户账单</div></div>
<section class="paper"><div class="head"><div><h1>续费账单</h1><div class="muted">{{ $number }}</div></div><div class="status {{ $invoice->status === 'paid' ? 'paid' : ($invoice->status === 'void' ? 'void' : '') }}">{{ $invoice->status === 'paid' ? '已付款' : ($invoice->status === 'void' ? '已失效' : '待付款') }}</div></div>
<div class="body"><div class="grid"><div><div class="label">账单日期</div><div class="value">{{ $issued }}</div></div><div><div class="label">续费到期时间</div><div class="value">{{ $due }}</div></div></div>
<table><thead><tr><th>项目</th><th>金额</th></tr></thead><tbody><tr><td>{{ $invoice->plan_name }} · {{ \Plugin\RenewalBilling\Support\Billing::periodLabel($invoice->period) }} 续费</td><td>¥{{ \Plugin\RenewalBilling\Support\Billing::money($invoice->subtotal_amount) }}</td></tr>@if($invoice->discount_rate > 0)<tr><td>账户折扣 {{ $invoice->discount_rate }}%</td><td>−¥{{ \Plugin\RenewalBilling\Support\Billing::money($invoice->subtotal_amount - $invoice->amount_due) }}</td></tr>@endif</tbody></table>
<div class="total"><span>账单金额</span><strong>¥{{ \Plugin\RenewalBilling\Support\Billing::money($invoice->amount_due) }}</strong></div>
@if($error)<div class="notice" role="alert">{{ $error }}</div>@endif
<div class="actions">@if($invoice->status === 'unpaid' && $billing->validInvoice($invoice))
<form method="post" action="{{ request()->fullUrl() }}">@csrf<button class="button" type="submit">立即续费并付款</button></form>
@elseif($invoice->status === 'unpaid')<div class="notice">账单付款期限已过，请在用户中心重新选购套餐。</div>@endif
@if($orderUrl && $invoice->status === 'unpaid')<a class="button secondary" href="{{ $orderUrl }}">继续支付订单</a>@endif
@if($receiptUrl)<a class="button secondary" href="{{ $receiptUrl }}">查看付款收据</a>@endif
<button class="button secondary" type="button" onclick="window.print()">打印账单</button></div>
<p class="muted" style="font-size:13px;margin-top:25px">确认续费后进入安全支付页面。账户余额可能抵扣部分款项，最终应付金额以支付页显示为准。本账单和收据不是税务电子发票。</p>
</div></section><div class="foot">{{ $brand }} · 安全账单链接，请勿转发</div>
</main></body></html>
