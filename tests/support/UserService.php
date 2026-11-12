<?php

namespace App\Services;

// Stand-in for Xboard's database-backed reset-time service; hook classes are upstream snapshots.
final class UserService
{
    public function getResetDay($user): ?int { return $user->resetDays; }
}
