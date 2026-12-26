<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use App\Models\Server;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class Nodes
{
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
        $node->fill($data);
        $settings = ['version' => 6, 'mode' => 'default'];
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
        $node->saveOrFail();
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

    public static function row(Server $node): array
    {
        $settings = json_decode($node->getRawOriginal('protocol_settings') ?? '{}', true);
        $groups = $node->enabled ? $node->group_ids : ($settings['paused_groups'] ?? []);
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
            'last_check_at' => $node->last_check_at,
        ];
    }
}
