<?php

declare(strict_types=1);

namespace Plugin\RenewalBilling\Controllers;

use App\Http\Controllers\Controller;
use App\Exceptions\ApiException;
use App\Services\Plugin\PluginManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Plugin\RenewalBilling\Support\Billing;

class BillingController extends Controller
{
    public function invoice(Request $request, int $invoice)
    {
        $bill = DB::table('renewal_billing_invoices')->where('id', $invoice)->first();
        abort_unless($bill, 404);
        $receipt = $bill->order_id
            ? DB::table('renewal_billing_receipts')->where('order_id', $bill->order_id)->first()
            : null;
        $receiptUrl = $receipt ? Billing::signedReceiptUrl((int) $receipt->id) : null;
        return response()->view('RenewalBilling::invoice', [
            'invoice' => $bill,
            'number' => Billing::invoiceNumber((int) $bill->id),
            'billing' => $this->billing(),
            'receiptUrl' => $receiptUrl,
            'orderUrl' => $bill->order_id ? $this->orderUrl((int) $bill->order_id) : null,
            'brand' => admin_setting('app_name', 'Xboard'),
            'due' => $this->date((int) $bill->due_at),
            'issued' => $this->date((int) $bill->created_at),
            'error' => session('billing_error'),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
          ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function checkout(Request $request, int $invoice)
    {
        $bill = DB::table('renewal_billing_invoices')->where('id', $invoice)->first();
        abort_unless($bill, 404);
        try {
            $tradeNo = $this->billing()->createOrder($bill);
            return redirect()->away(Billing::siteOrigin() . '/#/order/' . rawurlencode($tradeNo));
        } catch (ApiException|\RuntimeException $error) {
            return redirect()->back()->with('billing_error', $error->getMessage());
        } catch (\Throwable $error) {
            Log::error('RenewalBilling checkout failed', ['invoice_id' => $invoice, 'error' => $error->getMessage()]);
            return redirect()->back()->with('billing_error', '暂时无法创建订单，请稍后再试。');
        }
    }

    public function receipt(int $receipt)
    {
        $paid = DB::table('renewal_billing_receipts')->where('id', $receipt)->first();
        abort_unless($paid, 404);
        return response()->view('RenewalBilling::receipt', [
            'receipt' => $paid, 'number' => Billing::receiptNumber((int) $paid->id),
            'brand' => admin_setting('app_name', 'Xboard'),
            'paidDate' => $this->date((int) $paid->paid_at),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
          ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function billing(): Billing
    {
        $plugin = app(PluginManager::class)->getEnabledPlugins()['renewal_billing'] ?? null;
        return new Billing($plugin?->getConfig() ?? []);
    }

    private function date(int $timestamp): string
    {
        return CarbonImmutable::createFromTimestamp($timestamp, config('app.timezone', 'UTC'))->format('Y-m-d H:i');
    }

    private function orderUrl(int $orderId): ?string
    {
        $tradeNo = DB::table('v2_order')->where('id', $orderId)->value('trade_no');
        return $tradeNo ? Billing::siteOrigin() . '/#/order/' . rawurlencode($tradeNo) : null;
    }
}
