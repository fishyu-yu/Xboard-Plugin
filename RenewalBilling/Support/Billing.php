<?php

declare(strict_types=1);

namespace Plugin\RenewalBilling\Support;

use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PlanService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Plugin\RenewalBilling\Jobs\DeliverBillingMail;

final class Billing
{
    private const INVOICES = 'renewal_billing_invoices';
    private const RECEIPTS = 'renewal_billing_receipts';
    private const DELIVERIES = 'renewal_billing_deliveries';

    public function __construct(private readonly array $settings = []) {}

    public static function invoiceNumber(int $id): string
    {
        return 'RB-' . str_pad((string) $id, 8, '0', STR_PAD_LEFT);
    }

    public static function receiptNumber(int $id): string
    {
        return 'RC-' . str_pad((string) $id, 8, '0', STR_PAD_LEFT);
    }

    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    public static function siteOrigin(): string
    {
        $configured = (string) (admin_setting('app_url') ?: config('app.url', ''));
        $parts = parse_url($configured);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \RuntimeException('请先设置有效的面板地址。');
        }
        return strtolower($parts['scheme']) . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    public static function signedInvoiceUrl(int $id): string
    {
        return self::siteOrigin() . URL::temporarySignedRoute('renewal_billing.invoice', now()->addDays(365), ['invoice' => $id], absolute: false);
    }

    public static function signedReceiptUrl(int $id): string
    {
        return self::siteOrigin() . URL::temporarySignedRoute('renewal_billing.receipt', now()->addDays(365), ['receipt' => $id], absolute: false);
    }

    public static function periodLabel(string $period): string
    {
        return match (PlanService::getPeriodKey($period)) {
            Plan::PERIOD_MONTHLY => '月付',
            Plan::PERIOD_QUARTERLY => '季付',
            Plan::PERIOD_HALF_YEARLY => '半年付',
            Plan::PERIOD_YEARLY => '年付',
            Plan::PERIOD_TWO_YEARLY => '两年付',
            Plan::PERIOD_THREE_YEARLY => '三年付',
            Plan::PERIOD_ONETIME => '一次性',
            Plan::PERIOD_RESET_TRAFFIC => '流量重置',
            default => $period,
        };
    }

    public static function mailTemplates(): array
    {
        $head = '<!doctype html><html lang="zh-CN"><meta charset="utf-8"><body style="margin:0;background:#f2f5f9;font-family:Arial,sans-serif;color:#203047"><table width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:36px 12px"><table width="560" style="max-width:560px;width:100%;background:#fff;border:1px solid #dde5ee;border-radius:12px"><tr><td style="padding:28px 32px">';
        $tail = '<p style="color:#718096;font-size:12px;margin-top:30px">{{name}} · 此邮件由系统自动发送</p></td></tr></table></td></tr></table></body></html>';
        $button = '<p style="margin:26px 0"><a href="{{url}}" style="background:#2463eb;color:#fff;text-decoration:none;padding:12px 22px;border-radius:7px">查看账单并续费</a></p>';
        return [
            'renewal_billing_invoice' => [
                'subject' => '续费账单 {{invoice_no}} · {{name}}',
                'content' => $head . '<h2 style="margin-top:0">您的续费账单已生成</h2><p>套餐：{{plan}}</p><p>账单编号：{{invoice_no}}</p><p>应付金额：<strong>¥{{amount}}</strong></p><p>到期时间：{{due}}</p>' . $button . '<p>确认续费后将进入安全支付页面。价格或套餐发生变化时，系统会要求重新确认。</p>' . $tail,
            ],
            'renewal_billing_reminder' => [
                'subject' => '续费提醒 {{invoice_no}} · {{name}}',
                'content' => $head . '<h2 style="margin-top:0">续费提醒</h2><p>{{message}}</p><p>套餐：{{plan}}</p><p>账单编号：{{invoice_no}}</p><p>应付金额：<strong>¥{{amount}}</strong></p><p>到期时间：{{due}}</p>' . $button . $tail,
            ],
            'renewal_billing_receipt' => [
                'subject' => '付款收据 {{receipt_no}} · {{name}}',
                'content' => $head . '<h2 style="margin-top:0">付款成功</h2><p>套餐：{{plan}}</p><p>收据编号：{{receipt_no}}</p><p>订单编号：{{order_no}}</p><p>结算金额：<strong>¥{{amount}}</strong></p><p>付款时间：{{paid}}</p><p style="margin:26px 0"><a href="{{url}}" style="background:#2463eb;color:#fff;text-decoration:none;padding:12px 22px;border-radius:7px">查看及打印收据</a></p>' . $tail,
            ],
        ];
    }

    public function run(): void
    {
        $now = $this->now();
        $lead = $this->boundedInt('invoice_days_before', 7, 1, 60);
        User::where('banned', false)->whereNotNull('email')->whereNotNull('plan_id')
            ->where('expired_at', '>=', $now->timestamp)
            ->where('expired_at', '<=', $now->addDays($lead)->timestamp)
            ->chunkById(200, function ($users): void {
                foreach ($users as $user) {
                    try {
                        $this->createInvoice($user);
                    } catch (\Throwable $error) {
                        Log::error('RenewalBilling invoice generation failed', ['user_id' => $user->id, 'error' => $error->getMessage()]);
                    }
                }
            });

        DB::table(self::INVOICES)->where('status', 'unpaid')->orderBy('id')->chunkById(200, function ($invoices): void {
            foreach ($invoices as $invoice) {
                try {
                    $this->reconcile($invoice);
                } catch (\Throwable $error) {
                    Log::error('RenewalBilling reconciliation failed', ['invoice_id' => $invoice->id, 'error' => $error->getMessage()]);
                }
            }
        });
        // Recover deliveries if the queue dispatch or a worker failed.
        DB::table(self::DELIVERIES)->where('status', 'sending')
            ->where('updated_at', '<', time() - 600)->update(['status' => 'failed', 'updated_at' => time()]);
        DB::table(self::DELIVERIES)->whereIn('status', ['pending', 'failed'])
            ->where('attempts', '<', 5)->orderBy('id')->chunkById(200, function ($deliveries): void {
                foreach ($deliveries as $delivery) {
                    DeliverBillingMail::dispatch((int) $delivery->id);
                }
            });
    }

    private function createInvoice(User $user): void
    {
        $plan = Plan::find($user->plan_id);
        if (!$plan || !$plan->renew || $user->expired_at === null) return;
        $last = Order::where('user_id', $user->id)->where('plan_id', $plan->id)
            ->where('status', Order::STATUS_COMPLETED)
            ->whereNotIn('period', [Plan::PERIOD_ONETIME, Plan::PERIOD_RESET_TRAFFIC, 'onetime_price', 'reset_price'])
            ->orderByDesc('paid_at')->first();
        if (!$last) return;
        $period = PlanService::getPeriodKey((string) $last->period);
        if (in_array($period, [Plan::PERIOD_ONETIME, Plan::PERIOD_RESET_TRAFFIC], true)) return;
        $price = $plan->prices[$period] ?? null;
        if ($price === null || !is_numeric($price) || $price <= 0) return;
        $subtotal = (int) ($price * 100);
        $discount = min(100, max(0, (int) $user->discount));
        $total = max(0, (int) ($subtotal - $subtotal * $discount / 100));
        $stamp = time();
        DB::table(self::INVOICES)->insertOrIgnore([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'plan_name' => $plan->name,
            'period' => $period, 'due_at' => (int) $user->expired_at,
            'subtotal_amount' => $subtotal, 'discount_rate' => $discount,
            'amount_due' => $total, 'status' => 'unpaid', 'order_id' => null,
            'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
        $invoice = DB::table(self::INVOICES)->where('user_id', $user->id)
            ->where('due_at', (int) $user->expired_at)->first();
        if ($invoice && $invoice->status === 'unpaid' && $this->mailEnabled()) {
            $this->queueDelivery('invoice', (int) $invoice->id, "invoice:{$invoice->id}:created");
        }
    }

    private function reconcile(object $invoice): void
    {
        $user = User::find($invoice->user_id);
        $now = $this->now();
        $grace = $this->boundedInt('invoice_grace_days', 14, 1, 90);
        if ($invoice->order_id) {
            $order = Order::find($invoice->order_id);
            if ($order && (int) $order->status === Order::STATUS_COMPLETED) {
                $this->recordPayment($order);
                return;
            }
            if ($order && (int) $order->status === Order::STATUS_PROCESSING) return;
            if (!$order || (int) $order->status === Order::STATUS_CANCELLED) {
                DB::table(self::INVOICES)->where('id', $invoice->id)->where('status', 'unpaid')
                    ->update(['order_id' => null, 'updated_at' => time()]);
            }
        }
        if (!$user || $user->banned || (int) $user->plan_id !== (int) $invoice->plan_id
            || (int) $user->expired_at > (int) $invoice->due_at
            || $now->timestamp > $invoice->due_at + $grace * 86400) {
            DB::table(self::INVOICES)->where('id', $invoice->id)->where('status', 'unpaid')
                ->update(['status' => 'void', 'updated_at' => time()]);
            return;
        }
        if (!$this->mailEnabled() || !$user->remind_expire) return;
        $today = $now->toDateString();
        $due = CarbonImmutable::createFromTimestamp($invoice->due_at, $this->timezone());
        foreach ($this->days('remind_before_days', [3, 1]) as $days) {
            if ($due->subDays($days)->toDateString() === $today) {
                $this->queueDelivery('reminder', $invoice->id, "invoice:{$invoice->id}:before:{$days}");
            }
        }
        foreach ($this->days('remind_after_days', [1, 3, 7]) as $days) {
            if ($due->addDays($days)->toDateString() === $today && $days <= $grace) {
                $this->queueDelivery('reminder', $invoice->id, "invoice:{$invoice->id}:after:{$days}");
            }
        }
    }

    public function recordPayment(Order $order): void
    {
        if ((int) $order->status !== Order::STATUS_COMPLETED) return;
        $stamp = time();
        $linked = DB::table(self::INVOICES)->where('order_id', $order->id)->first();
        if (!$linked) {
            // The customer may have renewed from Xboard's regular order page.
            $candidate = DB::table(self::INVOICES)->where('user_id', $order->user_id)
                ->where('plan_id', $order->plan_id)->where('status', 'unpaid')
                ->whereNull('order_id')->where('created_at', '<=', (int) $order->created_at)
                ->where('due_at', '>=', $stamp - $this->boundedInt('invoice_grace_days', 14, 1, 90) * 86400)
                ->where('due_at', '<=', $stamp + $this->boundedInt('invoice_days_before', 7, 1, 60) * 86400)
                ->orderByDesc('due_at')->first();
            if ($candidate) {
                DB::table(self::INVOICES)->where('id', $candidate->id)->where('status', 'unpaid')
                    ->whereNull('order_id')->update(['order_id' => $order->id, 'updated_at' => $stamp]);
            }
        }
        DB::table(self::RECEIPTS)->insertOrIgnore([
            'order_id' => $order->id, 'user_id' => $order->user_id,
            'order_no' => $order->trade_no, 'plan_name' => $order->plan?->name ?? '套餐',
            'period' => (string) $order->period,
            'amount_paid' => max(0, (int) $order->total_amount),
            'balance_amount' => max(0, (int) $order->balance_amount),
            'handling_amount' => max(0, (int) $order->handling_amount),
            'paid_at' => (int) ($order->paid_at ?: $stamp), 'created_at' => $stamp,
        ]);
        $receipt = DB::table(self::RECEIPTS)->where('order_id', $order->id)->first();
        DB::table(self::INVOICES)->where('order_id', $order->id)->where('status', 'unpaid')
            ->update(['status' => 'paid', 'updated_at' => $stamp]);
        // A user may have paid from the regular Xboard order page.
        if (!$receipt) return;
        if (!$this->mailEnabled()) return;
        $this->queueDelivery('receipt', (int) $receipt->id, "receipt:{$order->id}:paid");
    }

    public function queueDelivery(string $kind, int $subjectId, string $key): void
    {
        $stamp = time();
        $inserted = DB::table(self::DELIVERIES)->insertOrIgnore([
            'event_key' => $key, 'kind' => $kind, 'subject_id' => $subjectId,
            'status' => 'pending', 'attempts' => 0, 'last_error' => null,
            'sent_at' => null, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
        if ($inserted) {
            $id = DB::table(self::DELIVERIES)->where('event_key', $key)->value('id');
            DeliverBillingMail::dispatch((int) $id);
        }
    }

    public function mailParameters(object $delivery): ?array
    {
        $name = admin_setting('app_name', 'Xboard');
        if ($delivery->kind === 'receipt') {
            $receipt = DB::table(self::RECEIPTS)->where('id', $delivery->subject_id)->first();
            if (!$receipt) return null;
            $user = User::find($receipt->user_id);
            if (!$user || !$user->email) return null;
            $url = self::signedReceiptUrl((int) $receipt->id);
            return ['email' => $user->email, 'subject' => '付款收据 ' . self::receiptNumber((int) $receipt->id),
                'template_name' => 'renewal_billing_receipt', 'template_value' => [
                    'name' => $name, 'receipt_no' => self::receiptNumber((int) $receipt->id),
                    'order_no' => $receipt->order_no, 'plan' => $receipt->plan_name,
                    'amount' => self::money((int) $receipt->amount_paid + (int) $receipt->balance_amount + (int) $receipt->handling_amount),
                    'paid' => $this->formatDate((int) $receipt->paid_at), 'url' => $url,
                ]];
        }
        $invoice = DB::table(self::INVOICES)->where('id', $delivery->subject_id)->first();
        if (!$invoice || $invoice->status !== 'unpaid') return null;
        $user = User::find($invoice->user_id);
        if (!$user || !$user->email) return null;
        if ($delivery->kind === 'reminder' && !$user->remind_expire) return null;
        $url = self::signedInvoiceUrl((int) $invoice->id);
        $message = $invoice->due_at >= time() ? '您的套餐即将到期，请及时完成续费。' : '您的套餐已到期，续费账单仍可在保留期内支付。';
        return ['email' => $user->email,
            'subject' => ($delivery->kind === 'invoice' ? '续费账单 ' : '续费提醒 ') . self::invoiceNumber((int) $invoice->id),
            'template_name' => $delivery->kind === 'invoice' ? 'renewal_billing_invoice' : 'renewal_billing_reminder',
            'template_value' => [
                'name' => $name, 'invoice_no' => self::invoiceNumber((int) $invoice->id),
                'plan' => $invoice->plan_name, 'amount' => self::money((int) $invoice->amount_due),
                'due' => $this->formatDate((int) $invoice->due_at), 'message' => $message, 'url' => $url,
            ]];
    }

    public function validInvoice(object $invoice): bool
    {
        $grace = $this->boundedInt('invoice_grace_days', 14, 1, 90);
        return $invoice->status === 'unpaid' && time() <= $invoice->due_at + $grace * 86400;
    }

    public function currentQuoteMatches(object $invoice, User $user, Plan $plan): bool
    {
        $price = $plan->prices[$invoice->period] ?? null;
        return (int) $user->plan_id === (int) $invoice->plan_id
            && !$user->banned
            && (int) $user->expired_at === (int) $invoice->due_at
            && $plan->renew && $price !== null && is_numeric($price)
            && (int) ($price * 100) === (int) $invoice->subtotal_amount
            && min(100, max(0, (int) $user->discount)) === (int) $invoice->discount_rate;
    }

    public function createOrder(object $invoice): string
    {
        return DB::transaction(function () use ($invoice): string {
            $locked = DB::table(self::INVOICES)->where('id', $invoice->id)->lockForUpdate()->first();
            if (!$locked || !$this->validInvoice($locked)) throw new \RuntimeException('账单已失效。');
            if ($locked->order_id) {
                $existing = Order::find($locked->order_id);
                if ($existing && in_array((int) $existing->status, [Order::STATUS_PENDING, Order::STATUS_PROCESSING, Order::STATUS_COMPLETED], true)) {
                    return $existing->trade_no;
                }
                if ($existing && (int) $existing->status !== Order::STATUS_CANCELLED) {
                    throw new \RuntimeException('关联订单状态已变化，请稍后刷新账单。');
                }
            }
            $user = User::find($locked->user_id);
            $plan = Plan::find($locked->plan_id);
            if (!$user || !$plan || !$this->currentQuoteMatches($locked, $user, $plan)) {
                throw new \RuntimeException('套餐、到期时间或价格已变化，请在用户中心重新选择套餐。');
            }
            $order = OrderService::createFromRequest($user, $plan, $locked->period);
            DB::table(self::INVOICES)->where('id', $locked->id)->update([
                'order_id' => $order->id, 'updated_at' => time(),
            ]);
            return $order->trade_no;
        }, 3);
    }

    private function mailEnabled(): bool
    {
        return filter_var($this->settings['mail_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    }

    private function boundedInt(string $key, int $default, int $min, int $max): int
    {
        return min($max, max($min, (int) ($this->settings[$key] ?? $default)));
    }

    private function days(string $key, array $default): array
    {
        $value = $this->settings[$key] ?? $default;
        if (is_string($value)) $value = json_decode($value, true);
        if (!is_array($value)) return $default;
        return array_values(array_unique(array_filter(array_map('intval', $value), fn ($day) => $day >= 1 && $day <= 60)));
    }

    private function timezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone());
    }

    private function formatDate(int $timestamp): string
    {
        return CarbonImmutable::createFromTimestamp($timestamp, $this->timezone())->format('Y-m-d H:i');
    }
}
