<?php

namespace Tests;

use App\Models\User;
use App\Support\SessionManager;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function actingAsActiveUser(User $user): static
    {
        $now = now();
        $user->forceFill([
            'session_version' => max(1, (int) $user->session_version + 1),
            'session_expires_at' => $now->copy()->addHours(SessionManager::SESSION_TTL_HOURS),
            'session_last_seen_at' => $now,
            'last_login_at' => $now,
        ])->save();

        return $this->actingAs($user)->withSession([
            SessionManager::SESSION_VERSION_KEY => $user->session_version,
        ]);
    }
}
