<?php

namespace ALajusticia\Logins\Tests;

use ALajusticia\Logins\Models\Login;
use Illuminate\Support\Facades\DB;

class PurgeTest extends TestCase
{
    public function test_expired_logins_are_purged_even_when_logged_out(): void
    {
        $this->createLogin('active', now()->addDay());
        $this->createLogin('logged-out', now()->addDay(), now());
        $this->createLogin('expired', now()->subDay());
        $this->createLogin('logged-out-and-expired', now()->subDay(), now()->subDays(2));

        $this->artisan('expirable:purge', ['model' => [Login::class]])->assertSuccessful();

        $this->assertSame(['active', 'logged-out'], DB::table('logins')->orderBy('id')->pluck('session_id')->all());
    }

    protected function createLogin(string $sessionId, $expiresAt, $deletedAt = null): void
    {
        DB::table('logins')->insert([
            'authenticatable_type' => User::class, 'authenticatable_id' => 1, 'session_id' => $sessionId,
            'last_activity_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            'expires_at' => $expiresAt, 'deleted_at' => $deletedAt,
        ]);
    }
}
