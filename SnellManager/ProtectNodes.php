<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use App\Http\Controllers\V2\Admin\Server\ManageController;
use App\Models\Server;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class ProtectNodes
{
    public static function attach(RouteMatched $event): void
    {
        $route = $event->route;
        if ($route->getControllerClass() !== ManageController::class || !in_array($route->getActionMethod(), [
            'getNodes', 'save', 'update', 'copy', 'drop', 'batchUpdate', 'batchDelete',
        ], true)) return;
        if (!in_array(self::class, $route->gatherMiddleware(), true)) {
            $route->middleware(self::class);
            $route->computedMiddleware = null;
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        $action = $request->route()->getActionMethod();
        if ($action === 'getNodes') return $this->restoreForm($next($request));
        $batch = in_array($action, ['batchUpdate', 'batchDelete'], true);
        $creating = $action === 'save' && !$request->filled('id');
        $snell = $action === 'save' && $request->input('type') === 'snell';
        $encrypted = $snell ? ShadowTls::takePassword($request) : null;
        if ($creating && !$snell) return $next($request);
        if (!$creating) {
            $request->validate($batch ? ['ids' => 'required|array', 'ids.*' => 'integer|min:1'] : ['id' => 'required|integer|min:1']);
        }
        $ids = $creating ? [] : ($batch ? $request->input('ids') : [$request->integer('id')]);
        if (!$snell && !Nodes::managed()->whereIn('id', $ids)->exists()) return $next($request);

        return DB::transaction(function () use ($request, $action, $ids, $snell, $encrypted, $batch, $next): Response {
            Nodes::authorize(true);
            $nodes = Nodes::managed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($action === 'save') {
                if (!$snell || ($ids && $nodes->isEmpty())) return $this->conflict('不允许在 Snell 与其他协议间直接转换。');
                $node = $nodes->first() ?? new Server();
                $data = NodeInput::native($request, $node, $encrypted);
                Nodes::checkGroups($data['group_ids']);
                Nodes::store($node, $data);
                return $this->success();
            }
            if ($nodes->isEmpty()) return $this->conflict('节点已变化，请刷新列表。');
            if ($action === 'copy') {
                $source = $nodes->first();
                $copy = $source->replicate(['code', 'u', 'd', 'id', 'created_at', 'updated_at']);
                Nodes::store($copy, ['show' => false, 'enabled' => false, 'group_ids' => Nodes::groups($source),
                    'shadow_tls' => ShadowTls::copy($source)]);
                return $this->success();
            }
            $deleting = in_array($action, ['drop', 'batchDelete'], true);
            if ($deleting) {
                foreach ($nodes as $node) {
                    if ($node->enabled || $node->group_ids) return $this->conflict('请先停用 Snell 节点，确认授权清空并停止节点进程，再删除。');
                }
            } else {
                if ($request->has('machine_id')) return $this->conflict('Snell 仅支持独立节点，不能分配机器。');
                $changes = $request->validate(['show' => 'sometimes|boolean', 'enabled' => 'sometimes|boolean']);
                if (!$changes) return $this->conflict('未选择要更新的属性。');
            }
            foreach ($nodes as $node) {
                if ($deleting) {
                    $node->delete();
                    continue;
                }
                $groups = Nodes::groups($node);
                if ($changes['enabled'] ?? $node->enabled) Nodes::checkGroups($groups);
                elseif (!empty($changes['show'])) throw ValidationException::withMessages(['show' => '请先启用 Snell 节点。']);
                Nodes::store($node, $changes + ['group_ids' => $groups]);
            }
            $remaining = array_values(array_diff($ids, $nodes->modelKeys()));
            if ($batch && $remaining) {
                // Laravel resolves the controller request from the container, not a cloned pipeline input.
                $original = $request->all();
                $request->merge(['ids' => $remaining]);
                if (!$deleting && isset($changes['show'])) $request->merge(['show' => (int) $changes['show']]);
                try {
                    $response = $next($request);
                    if (!$response->isSuccessful()) abort($response);
                    return $response;
                } finally {
                    $request->replace($original);
                }
            }
            return $this->success();
        });
    }

    private function restoreForm(Response $response): Response
    {
        if (!$response instanceof JsonResponse || !$response->isSuccessful()) return $response;
        $payload = $response->getData();
        if (!isset($payload->data) || !is_array($payload->data)) return $response;
        $ids = [];
        foreach ($payload->data as $row) {
            if ($row->type === 'snell') $ids[] = $row->id;
        }
        if (!$ids) return $response;
        $nodes = Nodes::managed()->whereIn('id', $ids)->get(['id', 'enabled', 'protocol_settings'])->keyBy('id');
        $paused = $nodes->where('enabled', false);
        $groups = \App\Models\ServerGroup::whereIn('id', $paused->flatMap([Nodes::class, 'groups'])->unique()->all())
            ->get(['id', 'name'])->keyBy('id');
        foreach ($payload->data as $row) {
            if ($node = $nodes->get($row->id)) {
                $row->protocol_settings = ['shadow_tls_enabled' => !empty(ShadowTls::stored($node)['shadow_tls_enabled'])];
                if ($node->enabled) continue;
                $row->group_ids = Nodes::groups($node);
                $row->groups = $groups->only($row->group_ids)->values()->all();
            }
        }
        return $response->setData($payload);
    }

    private function success(): JsonResponse
    {
        return new JsonResponse(['status' => 'success', 'data' => true]);
    }

    private function conflict(string $message): JsonResponse
    {
        return new JsonResponse(['status' => 'fail', 'message' => $message], 409);
    }
}
