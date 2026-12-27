<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class NodeInput
{
    public static function parse(Request $request): array
    {
        $data = $request->validate([
            'id' => 'sometimes|integer|min:1',
            'name' => ['required', 'string', 'max:128', 'not_regex:/[\x00-\x1f\x7f=,;#"\\\\]/'],
            'host' => 'required|string|max:253',
            'port' => 'required|integer|between:1,65535',
            'server_port' => 'required|integer|between:1,65535',
            'group_ids' => 'required|string|max:1024',
            'tags' => 'nullable|string|max:512',
            'rate' => ['required', 'numeric', 'regex:/\A\d{1,6}(?:\.\d{1,2})?\z/'],
            'schedule' => 'nullable|string|max:2048',
            'enabled' => 'required|boolean',
            'show' => 'required|boolean',
            'type' => 'sometimes|in:snell',
            'version' => 'sometimes|in:6',
            'mode' => 'sometimes|in:default',
            'protocol_settings' => 'prohibited',
            'psk' => 'prohibited',
        ]);
        $host = trim($data['host']);
        if (!filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw ValidationException::withMessages(['host' => '请填写有效的域名或 IP 地址。']);
        }
        $groups = self::split($data['group_ids']);
        if (!$groups || count($groups) > 100 || !collect($groups)->every(static fn ($id) => preg_match('/\A[1-9]\d{0,9}\z/', $id))) {
            throw ValidationException::withMessages(['group_ids' => '请填写 1–100 个有效的权限组 ID。']);
        }
        $ranges = self::ranges($data['schedule'] ?? '');
        return [
            'name' => trim($data['name']), 'host' => $host, 'port' => (string) $data['port'],
            'server_port' => (int) $data['server_port'], 'rate' => (string) $data['rate'],
            'rate_time_enable' => $ranges !== [], 'rate_time_ranges' => $ranges,
            'group_ids' => $groups, 'tags' => self::split($data['tags'] ?? ''),
            'enabled' => (bool) $data['enabled'], 'show' => $data['enabled'] && $data['show'],
        ];
    }

    public static function native(Request $request, \App\Models\Server $node, ?string $encrypted): array
    {
        $raw = $request->validate([
            'group_ids' => 'required|array|max:100', 'group_ids.*' => 'integer|min:1',
            'tags' => 'nullable|array', 'tags.*' => ['string', 'max:128', 'not_regex:/[,，\x00-\x1f]/'],
            'code' => ['nullable', 'string', 'regex:/\A[a-zA-Z0-9._-]{1,80}\z/'],
            'rate_time_enable' => 'nullable|boolean', 'rate_time_ranges' => 'nullable|array|max:100',
            'rate_time_ranges.*.start' => 'required|date_format:H:i', 'rate_time_ranges.*.end' => 'required|date_format:H:i',
            'rate_time_ranges.*.rate' => 'required|numeric|min:0',
            'transfer_enable' => 'nullable|integer|min:0', 'machine_id' => 'prohibited', 'parent_id' => 'nullable|in:0',
            'protocol_settings' => 'nullable|array:version,mode,shadow_tls_enabled,shadow_tls_sni',
            'protocol_settings.shadow_tls_enabled' => 'sometimes|boolean',
            'protocol_settings.shadow_tls_sni' => 'nullable', 'protocol_settings.version' => 'sometimes|in:6',
            'protocol_settings.mode' => 'sometimes|in:default', 'psk' => 'prohibited',
        ]);
        $ranges = empty($raw['rate_time_enable']) ? [] : ($raw['rate_time_ranges'] ?? []);
        $form = Request::create('/', 'POST', [
            'group_ids' => implode(',', $raw['group_ids']), 'tags' => implode(',', $raw['tags'] ?? []),
            'schedule' => implode("\n", array_map(static fn ($r) => $r['start'] . '-' . $r['end'] . '=' . $r['rate'], $ranges)),
            'show' => $request->input('show') ?? $node->show ?? false,
            'enabled' => $request->input('enabled') ?? $node->enabled ?? false,
        ] + $request->only(['host', 'name', 'port', 'server_port', 'rate']));
        $data = self::parse($form);
        $data['shadow_tls'] = ShadowTls::normalize($raw['protocol_settings'] ?? [], $node, $encrypted);
        $data['transfer_enable'] = $raw['transfer_enable'] ?? $node->transfer_enable ?? 0;
        if (!empty($raw['code'])) $data['code'] = 'snell-manager-' . $raw['code'];
        return $data;
    }

    private static function split(string $value): array
    {
        $items = array_map('trim', preg_split('/[,，]/u', $value));
        return array_values(array_unique(array_filter($items, static fn ($s) => $s !== '')));
    }

    private static function ranges(string $value): array
    {
        $ranges = [];
        $time = '((?:[01]\d|2[0-3]):[0-5]\d)';
        foreach (preg_split('/\R/', trim($value)) as $line) {
            if (trim($line) === '') continue;
            if (!preg_match("/\A$time-$time=(\d{1,6}(?:\.\d{1,2})?)\z/", trim($line), $m) || $m[1] > $m[2]) {
                throw ValidationException::withMessages(['schedule' => '请按 00:00-07:59=0.5 填写，同一时段不能跨天。']);
            }
            foreach ($ranges as $range) {
                if ($range['start'] <= $m[2] && $m[1] <= $range['end']) {
                    throw ValidationException::withMessages(['schedule' => '分时倍率时段不能重叠。']);
                }
            }
            $ranges[] = ['start' => $m[1], 'end' => $m[2], 'rate' => $m[3]];
        }
        return $ranges;
    }
}
