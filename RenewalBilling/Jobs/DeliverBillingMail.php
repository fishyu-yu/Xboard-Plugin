<?php

declare(strict_types=1);

namespace Plugin\RenewalBilling\Jobs;

use App\Services\MailService;
use App\Models\Plugin;
use App\Services\Plugin\PluginManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Plugin\RenewalBilling\Support\Billing;

class DeliverBillingMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;
    public int $timeout = 30;
    public array $backoff = [60, 300, 900, 1800];

    public function __construct(public readonly int $deliveryId)
    {
        $this->onQueue('send_email');
    }

    public function handle(): void
    {
        $claimed = DB::table('renewal_billing_deliveries')->where('id', $this->deliveryId)
            ->whereIn('status', ['pending', 'failed'])->where('attempts', '<', 5)
            ->update(['status' => 'sending', 'updated_at' => time()]);
        if (!$claimed) return;

        $delivery = DB::table('renewal_billing_deliveries')->where('id', $this->deliveryId)->first();
        if (!Plugin::where('code', 'renewal_billing')->where('is_enabled', true)->exists()) {
            DB::table('renewal_billing_deliveries')->where('id', $this->deliveryId)
                ->update(['status' => 'skipped', 'updated_at' => time()]);
            return;
        }
        // Queue workers boot without HTTP routes; signed links need the plugin routes registered.
        $plugins = app(PluginManager::class)->getEnabledPlugins();
        $plugin = $plugins['renewal_billing'] ?? null;
        if (!$plugin || !filter_var($plugin->getConfig('mail_enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            DB::table('renewal_billing_deliveries')->where('id', $this->deliveryId)
                ->update(['status' => 'skipped', 'updated_at' => time()]);
            return;
        }
        $billing = new Billing();
        $params = $billing->mailParameters($delivery);
        if ($params === null) {
            DB::table('renewal_billing_deliveries')->where('id', $this->deliveryId)
                ->update(['status' => 'skipped', 'updated_at' => time()]);
            return;
        }

        try {
            $result = MailService::sendEmail($params);
            if (!empty($result['error'])) throw new \RuntimeException((string) $result['error']);
            DB::table('renewal_billing_deliveries')->where('id', $this->deliveryId)
                ->update(['status' => 'sent', 'sent_at' => time(), 'last_error' => null,
                    'attempts' => $delivery->attempts + 1, 'updated_at' => time()]);
        } catch (\Throwable $error) {
            DB::table('renewal_billing_deliveries')->where('id', $this->deliveryId)
                ->update(['status' => 'failed', 'attempts' => $delivery->attempts + 1,
                    'last_error' => substr($error->getMessage(), 0, 1000), 'updated_at' => time()]);
            throw $error;
        }
    }
}
