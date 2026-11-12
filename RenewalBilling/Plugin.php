<?php

declare(strict_types=1);

namespace Plugin\RenewalBilling;

use App\Models\MailTemplate;
use App\Models\Order;
use App\Services\Plugin\AbstractPlugin;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Plugin\RenewalBilling\Support\Billing;

class Plugin extends AbstractPlugin
{
    public function boot(): void
    {
        $this->listen('order.open.after', function (Order $order): void {
            try {
                (new Billing($this->getConfig()))->recordPayment($order);
            } catch (\Throwable $error) {
                // The subscription is already open. A mail failure must not make payment look failed.
                Log::error('RenewalBilling receipt failed', ['order_id' => $order->id, 'error' => $error->getMessage()]);
            }
        });
    }

    public function schedule(Schedule $schedule): void
    {
        $config = $this->getConfig();
        $schedule->call(fn () => (new Billing($config))->run())
            ->hourly()->name('renewal_billing:run')->withoutOverlapping();
    }

    public function install(): void
    {
        foreach (Billing::mailTemplates() as $name => $template) {
            MailTemplate::firstOrCreate(['name' => $name], $template);
        }
    }
}
