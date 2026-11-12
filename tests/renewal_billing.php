<?php

declare(strict_types=1);

namespace App\Models {
    class Plan
    {
        public const PERIOD_MONTHLY = 'monthly';
        public const PERIOD_QUARTERLY = 'quarterly';
        public const PERIOD_HALF_YEARLY = 'half_yearly';
        public const PERIOD_YEARLY = 'yearly';
        public const PERIOD_TWO_YEARLY = 'two_yearly';
        public const PERIOD_THREE_YEARLY = 'three_yearly';
        public const PERIOD_ONETIME = 'onetime';
        public const PERIOD_RESET_TRAFFIC = 'reset_traffic';
        public function __construct(public array $prices = [], public bool $renew = true) {}
    }
    class User
    {
        public function __construct(public int $plan_id, public int $expired_at, public int $discount = 0, public bool $banned = false) {}
    }
}

namespace App\Services {
    class PlanService
    {
        public static function getPeriodKey(string $period): string { return $period; }
    }
}

namespace {
    require __DIR__ . '/bootstrap.php';
    require __DIR__ . '/../RenewalBilling/Support/Billing.php';

    use App\Models\Plan;
    use App\Models\User;
    use Illuminate\Http\Request;
    use Plugin\RenewalBilling\Support\Billing;

    function billingAssert(bool $condition, string $message): void
    {
        if (!$condition) throw new \RuntimeException($message);
        if (PHP_SAPI !== 'cli-server' && !in_array('--render', $GLOBALS['argv'] ?? [], true)) echo "PASS: {$message}\n";
    }
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="preview-csrf-token">';
    }

    $billing = new Billing();
    $invoice = (object) ['plan_id' => 12, 'period' => 'monthly', 'due_at' => time() + 86400,
        'subtotal_amount' => 1000, 'discount_rate' => 10, 'amount_due' => 900,
        'status' => 'unpaid', 'created_at' => time(), 'plan_name' => '<script>套餐</script>', 'id' => 1,
        'order_id' => null];
    $user = new User(12, $invoice->due_at, 10);
    $plan = new Plan(['monthly' => 10]);
    billingAssert($billing->currentQuoteMatches($invoice, $user, $plan), 'unchanged renewal quote can be paid');
    $plan->prices['monthly'] = 12;
    billingAssert(!$billing->currentQuoteMatches($invoice, $user, $plan), 'changed plan price requires new quote');
    $plan->prices['monthly'] = 10;
    $user->expired_at += 86400;
    billingAssert(!$billing->currentQuoteMatches($invoice, $user, $plan), 'changed expiration invalidates old bill');
    $user->expired_at = $invoice->due_at;
    $user->banned = true;
    billingAssert(!$billing->currentQuoteMatches($invoice, $user, $plan), 'banned user cannot create renewal order');
    billingAssert(Billing::periodLabel('monthly') === '月付', 'billing period is readable');
    billingAssert(count(Billing::mailTemplates()) === 3, 'invoice, reminder, and receipt email templates exist');

    $request = Request::create('https://example.com/billing/invoices/1?signature=preview');
    app()->instance('request', $request);
    app()->instance('session', new class {
        public function token(): string { return 'preview-csrf-token'; }
    });
    $html = view('RenewalBilling::invoice', [
        'invoice' => $invoice, 'number' => Billing::invoiceNumber(1), 'billing' => $billing,
        'receiptUrl' => null, 'orderUrl' => null, 'brand' => 'NEXUS',
        'due' => '2026-11-01 12:00', 'issued' => '2026-10-26 12:00', 'error' => null,
    ])->render();
    billingAssert(str_contains($html, '&lt;script&gt;套餐&lt;/script&gt;'), 'invoice escapes plan name');
    billingAssert(str_contains($html, '立即续费并付款'), 'unpaid bill includes payment action');
    billingAssert(str_contains($html, 'preview-csrf-token'), 'payment form includes CSRF token');

    $receipt = (object) ['id' => 2, 'order_no' => 'TR-2', 'plan_name' => '<script>套餐</script>',
        'period' => 'monthly', 'amount_paid' => 700, 'balance_amount' => 200,
        'handling_amount' => 10];
    $receiptHtml = view('RenewalBilling::receipt', [
        'receipt' => $receipt, 'number' => Billing::receiptNumber(2), 'brand' => 'NEXUS',
        'paidDate' => '2026-10-26 12:00',
    ])->render();
    billingAssert(str_contains($receiptHtml, '账户余额抵扣') && str_contains($receiptHtml, '7.10'), 'receipt shows wallet credit and channel payment');
    billingAssert(str_contains($receiptHtml, '&lt;script&gt;套餐&lt;/script&gt;'), 'receipt escapes plan name');

    if (in_array('--render', $argv ?? [], true)) {
        file_put_contents(__DIR__ . '/output/renewal-invoice.html', $html);
        file_put_contents(__DIR__ . '/output/renewal-receipt.html', $receiptHtml);
    }

    if (PHP_SAPI === 'cli-server') {
        header('Content-Type: text/html; charset=UTF-8');
        echo isset($_GET['receipt']) ? $receiptHtml : $html;
    }
}
