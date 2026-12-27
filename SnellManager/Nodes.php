<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use App\Models\Plugin as StoredPlugin;
use App\Models\Server;
use App\Models\ServerGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Nodes
{
    public static function authorize(bool $write = false): void
    {
        $user = Auth::guard('sanctum')->user();
        abort_unless($user && $user->is_admin && !$user->banned, 403);
        $query = StoredPlugin::query()->useWritePdo()->where('code', 'snell_manager');
        if ($write) $query->lockForUpdate();
        abort_unless($query->first()?->is_enabled, 404);
    }

    public static function checkGroups(array $groups): void
    {
        if (!$groups || ServerGroup::whereIn('id', $groups)->count() !== count($groups)) {
            throw ValidationException::withMessages(['group_ids' => '权限组不存在，请核对节点权限组。']);
        }
    }

    public static function managed(): Builder
    {
        return Server::query()->where('type', 'snell')->where('code', 'like', 'snell-manager-%');
    }

    public static function store(Server $node, array $data): void
    {
        if (!$node->exists) {
            $node->type = 'snell';
            $node->code = 'snell-manager-' . bin2hex(random_bytes(12));
        }
        if (isset($data['code']) && Server::where('code', $data['code'])->where('id', '!=', $node->id ?? 0)->exists()) {
            throw ValidationException::withMessages(['code' => '自定义节点 ID 已占用。']);
        }
        $shadow = $data['shadow_tls'] ?? ShadowTls::stored($node);
        unset($data['shadow_tls']);
        $node->fill($data);
        $settings = ['version' => 6, 'mode' => 'default'] + $shadow;
        // Server-token sync does not check enabled. An empty group list revokes users even without the plugin.
        if (!$node->enabled) {
            $settings['paused_groups'] = $data['group_ids'];
            $node->group_ids = [];
            $node->show = false;
        }
        // Server's accessor and mutator discard settings for types outside PROTOCOL_CONFIGURATIONS.
        $node->setRawAttributes(array_replace($node->getAttributes(), [
            'protocol_settings' => json_encode($settings, JSON_THROW_ON_ERROR),
        ]));
        try {
            $node->saveOrFail();
        } catch (\Illuminate\Database\QueryException $e) {
            // QueryException interpolates JSON bindings into its message.
            if (!isset($shadow['shadow_tls_password'])) throw $e;
            throw ValidationException::withMessages(['shadow_tls' => 'Snell 节点保存失败，请检查数据库和节点配置。']);
        }
        if ($node->enabled) {
            // ServerService::getServer prefers a matching code over the numeric primary key.
            if (Server::where('code', (string) $node->id)->exists()) {
                throw ValidationException::withMessages(['id' => '此 ID 与已有节点的数字 code 冲突，请先调整该 code。']);
            }
        }
    }

    public static function pauseAll(): void
    {
        DB::transaction(static function (): void {
            self::managed()->where('enabled', true)->lockForUpdate()->chunkById(100, static function ($nodes): void {
                foreach ($nodes as $node) {
                    self::store($node, ['enabled' => false, 'group_ids' => $node->group_ids]);
                }
            });
        });
    }

    public static function groups(Server $node): array
    {
        $settings = json_decode($node->getRawOriginal('protocol_settings') ?? '{}', true);
        return $node->enabled ? ($node->group_ids ?? []) : ($settings['paused_groups'] ?? []);
    }

    public static function row(Server $node): array
    {
        $groups = self::groups($node);
        $host = str_contains($node->host, ':') ? "[{$node->host}]" : $node->host;
        $schedule = array_map(static fn ($range) => $range['start'] . '-' . $range['end'] . '=' . $range['rate'],
            $node->rate_time_enable ? $node->rate_time_ranges : []);
        return [
            'id' => $node->id, 'name' => $node->name, 'type' => 'snell', 'version' => 6, 'mode' => 'default',
            'address' => $host . ':' . $node->port, 'host' => $node->host, 'port' => (int) $node->port,
            'server_port' => (int) $node->server_port, 'rate' => (string) $node->rate,
            'schedule' => implode("\n", $schedule), 'group_ids' => implode(', ', $groups ?? []),
            'tags' => implode(', ', $node->tags ?? []), 'show' => $node->show, 'enabled' => $node->enabled,
            'state' => !$node->enabled ? 'off' : ($node->show ? 'public' : 'hidden'),
            'shadow_tls_enabled' => !empty(ShadowTls::stored($node)['shadow_tls_enabled']),
            'last_check_at' => $node->last_check_at,
        ];
    }
}
