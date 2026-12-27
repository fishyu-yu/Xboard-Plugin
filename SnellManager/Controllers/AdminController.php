<?php

declare(strict_types=1);

namespace Plugin\SnellManager\Controllers;

use App\Models\Server;
use App\Models\ServerGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Plugin\SnellManager\NodeInput;
use Plugin\SnellManager\Nodes;
use Plugin\SnellManager\ShadowTls;

final class AdminController
{
    public function nodes(Request $request): JsonResponse
    {
        return $this->listing($request, Nodes::managed(), true);
    }

    public function shadowTls(Request $request): JsonResponse
    {
        Nodes::authorize();
        $request->validate(['id' => 'required|integer|min:1']);
        $settings = ShadowTls::stored(Nodes::managed()->findOrFail($request->integer('id')));
        $sni = $settings['shadow_tls_sni'] ?? null;
        return $this->json(['data' => [
            'shadow_tls_enabled' => !empty($settings['shadow_tls_enabled']),
            'shadow_tls_sni' => ShadowTls::validSni($sni) ? $sni : '',
            'has_password' => ShadowTls::password($settings) !== null,
        ]]);
    }

    public function generatePassword(): JsonResponse
    {
        Nodes::authorize();
        return $this->json(['data' => ShadowTls::generate()]);
    }

    public function groups(Request $request): JsonResponse
    {
        return $this->listing($request, ServerGroup::query()->select('id', 'name'), false);
    }

    private function listing(Request $request, Builder $query, bool $nodes): JsonResponse
    {
        Nodes::authorize();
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
            Nodes::authorize(true);
            $data = NodeInput::parse($request);
            $node = $request->has('id') ? Nodes::managed()->lockForUpdate()->findOrFail($request->integer('id')) : new Server();
            Nodes::checkGroups($data['group_ids']);
            Nodes::store($node, $data);
            return $this->json(['data' => Nodes::row($node)]);
        });
    }

    public function delete(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request): JsonResponse {
            Nodes::authorize(true);
            $request->validate(['id' => 'required|integer|min:1']);
            $node = Nodes::managed()->lockForUpdate()->findOrFail($request->integer('id'));
            if ($node->enabled || $node->group_ids) {
                return $this->json(['message' => '请先停用节点，确认空用户列表同步成功并停止服务后再删除。'], 409);
            }
            $node->delete();
            return $this->json(['data' => true]);
        });
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return new JsonResponse($body, $status, ['Cache-Control' => 'no-store, private']);
    }
}
