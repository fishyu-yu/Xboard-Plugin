<?php

declare(strict_types=1);

namespace Plugin\TelegramCheckin\Support;

use InvalidArgumentException;

final class Reward
{
    public static function bytes(mixed $mebibytes): int
    {
        if (!is_int($mebibytes)
            && !(is_float($mebibytes) && is_finite($mebibytes) && floor($mebibytes) === $mebibytes)
            && !(is_string($mebibytes) && preg_match('/^[0-9]+(?:\.0+)?$/D', $mebibytes))) {
            throw new InvalidArgumentException('每日签到奖励必须是整数 MiB');
        }

        $amount = (int) $mebibytes;
        if ($amount < 1 || $amount > 10240) {
            throw new InvalidArgumentException('每日签到奖励须在 1–10240 MiB 之间');
        }

        return $amount * 1048576;
    }

    public static function gib(int $bytes): string
    {
        return number_format(max(0, $bytes) / 1073741824, 2, '.', '');
    }
}
