<?php

declare(strict_types=1);

namespace Plugin\WhaleLoginDevices;

use App\Models\Plugin as StoredPlugin;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class SessionMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $operation = $route instanceof Route ? RouteScope::operation($route, $request->method()) : null;
        if ($operation === null || ($operation === 'remove' && $request->input('session_id') !== 'current')) {
            return $next($request);
        }

        try {
            // Long-lived workers can retain route middleware after disable.
            // Re-read only for matched operations; never cache the flag or user.
            $plugin = StoredPlugin::query()->useWritePdo()->where('code', Plugin::CODE)->first(['is_enabled', 'config']);
        } catch (Throwable) {
            return $operation === 'issue' ? $next($request) : $this->reply(503, ['message' => 'Login devices unavailable']);
        }
        if ($plugin === null || !$plugin->is_enabled) {
            return $next($request);
        }
        $settings = json_decode((string) $plugin->config, true);
        $recordIp = filter_var($settings['record_ip'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($operation === 'issue') {
            $response = $next($request);
            if ($response instanceof JsonResponse && $response->isSuccessful()) {
                $data = $response->getData(true);
                $auth = $data['data']['auth_data'] ?? null;
                if (is_string($auth) && str_starts_with($auth, 'Bearer ')) {
                    try {
                        $token = Sessions::findToken($auth);
                        if ($token !== null) {
                            Sessions::record($request, $token, $recordIp);
                        }
                    } catch (Throwable) {
                        // Never log the bearer, raw IP/UA, query bindings or exception details.
                        Log::warning('Whale Login Devices could not record sign-in metadata.');
                    }
                }
            }
            return $response;
        }

        if ($operation === 'quick-login') {
            try {
                $auth = $request->input('auth_data') ?? $request->header('Authorization');
                if (!Sessions::mayGenerateLink($auth)) {
                    return $this->reply(401, ['message' => '登录已失效，请重新登录']);
                }
            } catch (Throwable) {
                return $this->reply(503, ['message' => 'Login devices unavailable']);
            }
            // The original action still validates identity and builds the link.
            return $next($request);
        }

        // Reuse Xboard's authenticated guard to identify the actual bearer.
        $user = Auth::guard('sanctum')->user();
        if (!$user instanceof User) {
            return $this->reply(403, ['message' => '未登录或登陆已过期']);
        }
        if ($operation === 'remove') {
            $id = Sessions::currentId($user);
            if ($id === null) {
                return $this->reply(403, ['message' => 'No current personal access token']);
            }
            // Keep the native owner check and any other route middleware in place.
            $request->merge(['session_id' => $id]);
            return $next($request);
        }

        $response = $next($request);
        if (!$response instanceof JsonResponse || !$response->isSuccessful()) {
            return $response;
        }
        $data = $response->getData(true);
        if (!is_array($data['data'] ?? null)) {
            return $response;
        }
        try {
            $data['data'] = Sessions::list($user, $recordIp);
            $response->setData($data);
            $response->headers->set('Cache-Control', 'private, no-store');
            return $response;
        } catch (Throwable) {
            return $this->reply(503, ['message' => 'Login devices unavailable']);
        }
    }

    private function reply(int $status, array $data): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'private, no-store']);
    }
}
