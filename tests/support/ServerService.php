<?php

namespace App\Services;

// Stand-in for the permission-filtered server list returned by Xboard.
final class ServerService
{
    public static function getAvailableServers($user): array
    {
        if ($user->serverLookupFails) {
            throw new \RuntimeException('Node metadata is unavailable');
        }

        return $user->servers;
    }
}
