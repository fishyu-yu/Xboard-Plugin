<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use App\Http\Controllers\V2\Admin\Server\ManageController;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Symfony\Component\HttpFoundation\Response;

final class ProtectNodes
{
    public static function attach(RouteMatched $event): void
    {
        $route = $event->route;
        if ($route->getControllerClass() !== ManageController::class || !in_array($route->getActionMethod(), [
            'save', 'update', 'copy', 'drop', 'batchUpdate', 'batchDelete',
        ], true)) return;
        if (!in_array(self::class, $route->gatherMiddleware(), true)) {
            $route->middleware(self::class);
            $route->computedMiddleware = null;
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        $batch = in_array($request->route()->getActionMethod(), ['batchUpdate', 'batchDelete'], true);
        $ids = $batch ? $request->input('ids', []) : [$request->input('id')];
        if (!is_array($ids) || count(array_filter($ids, 'is_scalar')) !== count($ids)) {
            if (!$batch && $request->input('id') === null) return $next($request);
            return new JsonResponse(['message' => '节点 ID 无效。'], 422);
        }
        if (Nodes::managed()->whereIn('id', $ids)->exists()) {
            return new JsonResponse(['message' => '请在「插件管理 → Snell 节点管理」中操作 Snell 节点。'], 409);
        }
        return $next($request);
    }
}
