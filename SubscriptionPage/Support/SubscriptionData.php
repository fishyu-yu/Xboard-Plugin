<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

use DateTimeImmutable;
use DateTimeZone;

final class SubscriptionData
{
    public static function make(array $user, string $planName, ?int $resetDays, string $timezone, ?int $now = null): array
    {
        $now ??= time();
        $upload = max(0, (int) ($user['u'] ?? 0));
        $download = max(0, (int) ($user['d'] ?? 0));
        $total = max(0, (int) ($user['transfer_enable'] ?? 0));
        $used = $upload + $download;
        $remaining = max(0, $total - $used);
        $expiry = isset($user['expired_at']) ? (int) $user['expired_at'] : null;
        $hasPlan = !empty($user['plan_id']);

        [$status, $statusLabel, $message] = match (true) {
            !empty($user['banned']) => ['suspended', '账户已停用', '请前往用户中心联系站点管理员。'],
            !$hasPlan && $total === 0 => ['inactive', '暂无订阅', '选择一个套餐，开启你的连接。'],
            $expiry !== null && $expiry <= $now => ['expired', '订阅已到期', '续费后即可继续使用订阅服务。'],
            $total <= 0 || $used >= $total => ['exhausted', '流量已用尽', '请等待流量重置，或前往用户中心查看套餐。'],
            default => ['active', '订阅正常', '一切就绪，随时连接。'],
        };

        $usagePercent = match (true) {
            $total === 0 => 0,
            $used >= $total => 100,
            default => min(99.9, round($used / $total * 100, 1)),
        };
        $daysLeft = $expiry === null ? null : max(0, (int) ceil(($expiry - $now) / 86400));
        $date = static fn (int $timestamp): string => (new DateTimeImmutable('@' . $timestamp))
            ->setTimezone(new DateTimeZone($timezone))->format('Y-m-d');

        return [
            'plan_name' => $planName !== '' ? $planName : ($hasPlan ? '当前套餐' : '未订购套餐'),
            'status' => $status,
            'status_label' => $statusLabel,
            'message' => $message,
            'used' => self::traffic($used),
            'total' => self::traffic($total),
            'has_quota' => $total > 0,
            'remaining' => self::traffic($remaining),
            'upload' => self::traffic($upload),
            'download' => self::traffic($download),
            'usage_percent' => $usagePercent,
            'expiry' => !$hasPlan && $total === 0 ? '—' : ($expiry === null ? '长期有效' : $date($expiry)),
            'expiry_hint' => !$hasPlan && $total === 0 ? '开通后显示有效期' : ($expiry === null ? '无需担心到期' : ($daysLeft > 0 ? '剩余 ' . $daysLeft . ' 天' : '请及时续费')),
            'reset' => $resetDays === null ? '不自动重置' : ($resetDays <= 0 ? '今日重置' : $resetDays . ' 天后重置'),
            'speed' => empty($user['speed_limit']) ? '不限速' : (int) $user['speed_limit'] . ' Mbps',
            'devices' => empty($user['device_limit']) ? '不限设备' : (int) $user['device_limit'] . ' 台设备',
            'updated_at' => (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone($timezone))->format('Y-m-d H:i'),
        ];
    }

    public static function traffic(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $value = (float) max(0, $bytes);
        $index = 0;
        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . ' ' . $units[$index];
    }
}
