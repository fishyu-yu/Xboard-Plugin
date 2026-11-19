<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use App\Services\Plugin\HookManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class Responses
{
    public static function data(array $data): JsonResponse
    {
        return self::privateJson(['status' => 'success', 'message' => 'success', 'data' => $data, 'error' => null]);
    }

    /** Xboard's plugin CRUD table expects `data` plus a `total` count; never cached. */
    public static function adminList(array $rows, int $total): JsonResponse
    {
        return self::privateJson(['data' => $rows, 'total' => $total]);
    }

    public static function adminData(array $data): JsonResponse
    {
        return self::privateJson(['data' => $data]);
    }

    public static function error(VerificationException $error): JsonResponse
    {
        $data = [
            'status' => 'fail', 'message' => $error->getMessage(), 'data' => null,
            'error' => $error->errorCode, 'code' => $error->errorCode,
            'verify_url' => Runtime::PAGE, 'plugin_version' => Runtime::VERSION,
        ];
        if ($error->errorCode === 'REALNAME_REQUIRED') $data['real_name_required'] = true;
        if ($error->diagnostics() !== []) $data['diagnostics'] = $error->diagnostics();
        return self::privateJson($data, $error->httpStatus);
    }

    /** Optional presentation for a denied subscription, not an authorization hook. */
    public static function subscriptionError(Request $request, VerificationException $error): Response
    {
        $denial = self::error($error);
        if ($error->errorCode !== 'REALNAME_REQUIRED') return $denial;

        try {
            $response = HookManager::filter('real_name_verify.subscribe.denied', $denial, $request);
            return $response instanceof Response ? $response : $denial;
        } catch (\Throwable) {
            return $denial;
        }
    }

    public static function unavailable(\Throwable $error): JsonResponse
    {
        // SQL, HTTP bodies and exception messages may contain secrets or personal data.
        try {
            Log::error('RealNameVerify operation failed', ['exception_type' => get_class($error)]);
        } catch (\Throwable) {
            // Even a logging failure must not turn an access check into an allow.
        }
        return self::error(new VerificationException('实名认证服务暂时不可用，请稍后重试或联系站点管理员。'));
    }

    private static function privateJson(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, [
            'Cache-Control' => 'private, no-store, no-cache, max-age=0, must-revalidate',
            'Pragma' => 'no-cache', 'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
