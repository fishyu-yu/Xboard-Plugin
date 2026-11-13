<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

/**
 * The admin SPA calls plugin CRUD endpoints as `{axios baseURL}/api/v2/{secure_path}{schema path}`.
 * Plugin routes are loaded without the core admin prefix, so this helper reproduces the exact
 * upstream `AdminRoute` prefix without modifying Xboard core.
 */
final class AdminRoute
{
    public static function securePath(): string
    {
        $path = (string) admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', (string) config('app.key'))));
        $path = preg_replace('/[\x00-\x20\x7f]/', '', $path);
        $path = trim(is_string($path) ? $path : '', '/');
        // Never let configured separators or traversal segments escape the intended admin scope.
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment !== '' && $segment !== '.' && $segment !== '..') {
                $segments[] = $segment;
            }
        }
        return implode('/', $segments);
    }

    public static function prefix(): string
    {
        $path = self::securePath();
        return $path === '' ? 'api/v2' : 'api/v2/' . $path;
    }
}
