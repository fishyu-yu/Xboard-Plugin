<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Plugin\RealNameVerify\Support\Responses;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\VerificationException;
use Symfony\Component\HttpFoundation\Response;

/** Signed capabilities are not a KYC exemption for this repository's billing plugin. */
final class BillingVerification
{
    public function handle(Request $request, Closure $next): Response
    {
        $target = match ($request->route()?->getName()) {
            'renewal_billing.invoice', 'renewal_billing.checkout' => ['renewal_billing_invoices', 'invoice'],
            'renewal_billing.receipt' => ['renewal_billing_receipts', 'receipt'],
            default => null,
        };
        if ($target === null || !app('url')->hasValidRelativeSignature($request)) return $next($request);
        try {
            $verification = Runtime::verification();
            if ($verification !== null) {
                $ownerId = DB::table($target[0])->where('id', $request->route($target[1]))->value('user_id');
                if ($ownerId !== null) { // Otherwise preserve the original controller's 404.
                    $owner = User::find($ownerId);
                    if ($owner === null) throw new VerificationException('账单对应账户不可用。', 403, 'AUTH_ACCOUNT_UNAVAILABLE');
                    if ($owner->banned) throw new VerificationException('此账户暂时不可用。', 403, 'AUTH_ACCOUNT_UNAVAILABLE');
                    $verification->assertVerified($owner);
                }
            }
        } catch (VerificationException $error) {
            if ($error->errorCode === 'REALNAME_REQUIRED' && $request->acceptsHtml()) {
                return redirect(Runtime::PAGE)->withHeaders([
                    'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
                ]);
            }
            return Responses::error($error);
        } catch (\Throwable $error) {
            return Responses::unavailable($error);
        }
        return $next($request);
    }
}
