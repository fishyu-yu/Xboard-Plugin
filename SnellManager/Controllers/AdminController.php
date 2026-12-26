<?php

declare(strict_types=1);

namespace Plugin\SnellManager\Controllers;

use App\Models\Plugin;
use App\Models\Server;
use App\Models\ServerGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Plugin\SnellManager\NodeInput;
use Plugin\SnellManager\Nodes;

final class AdminController
{
    public function nodes(Request $request): JsonResponse
    {
        return $this->listing($request, Nodes::managed(), true);
    }

    public function groups(Request $request): JsonResponse
    {
        return $this->listing($request, ServerGroup::query()->select('id', 'name'), false);
    }

    private function listing(Request $request, Builder $query, bool $nodes): JsonResponse
    {
        $this->authorize();
        $params = $request->validate([
            'current' => 'sometimes|integer|between:1,1000000', 'pageSize' => 'sometimes|integer|between:1,100',
            'search' => 'nullable|string|max:100', 'sort_field' => $nodes ? 'sometimes|in:id,name,rate' : 'sometimes|in:id,name',
            'sort_order' => 'sometimes|in:asc,desc',
        ]);
        $term = trim($params['search'] ?? '');
        if ($term !== '') {
            $query->where(static function (Builder $q) use ($term, $nodes): void {
                $q->where('name', 'like', '%' . $term . '%');
                if (ctype_digit($term)) $q->orWhere('id', $term);
                if ($nodes) $q->orWhere('host', 'like', '%' . $term . '%');
            });
        }
        $total = $query->count();
        $sort = $params['sort_field'] ?? 'id';
        $query->orderBy($sort, $params['sort_order'] ?? 'asc');
        if ($sort !== 'id') $query->orderBy('id');
        $rows = $query->forPage((int) ($params['current'] ?? 1), (int) ($params['pageSize'] ?? 20))->get();
        return $this->json(['data' => $nodes ? $rows->map([Nodes::class, 'row']) : $rows, 'total' => $total]);
    }

    public function save(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request): JsonResponse {
            $this->authorize(true);
            $data = NodeInput::parse($request);
            $node = $request->has('id') ? Nodes::managed()->lockForUpdate()->findOrFail($request->integer('id')) : new Server();
            if (ServerGroup::whereIn('id', $data['group_ids'])->count() !== count($data['group_ids'])) {
                throw ValidationException::withMessages(['group_ids' => '权限组不存在，请检查「权限组对照」。']);
            }
            Nodes::store($node, $data);
            // ServerService::getServer prefers a matching code over the numeric primary key.
            if (Server::where('code', (string) $node->id)->exists()) {
                throw ValidationException::withMessages(['id' => '此 ID 与已有节点的数字 code 冲突，请先调整该 code。']);
            }
            return $this->json(['data' => Nodes::row($node)]);
        });
    }

    public function delete(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request): JsonResponse {
            $this->authorize(true);
            $request->validate(['id' => 'required|integer|min:1']);
            $node = Nodes::managed()->lockForUpdate()->findOrFail($request->integer('id'));
            if ($node->enabled || $node->group_ids) {
                return $this->json(['message' => '请先停用节点，确认空用户列表同步成功并停止服务后再删除。'], 409);
            }
            $node->delete();
            return $this->json(['data' => true]);
        });
    }

    private function authorize(bool $write = false): void
    {
        $user = Auth::guard('sanctum')->user();
        abort_unless($user && $user->is_admin && !$user->banned, 403);
        $query = Plugin::query()->useWritePdo()->where('code', 'snell_manager');
        if ($write) $query->lockForUpdate();
        abort_unless($query->first()?->is_enabled, 404);
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return new JsonResponse($body, $status, ['Cache-Control' => 'no-store, private']);
    }
}
