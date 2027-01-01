<?php

namespace ALajusticia\Logins\Tests;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

class SanctumTest extends TestCase
{
    /**
     * Define environment setup.
     */
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('logins.sanctum_token_tracking', true);
    }

    public function test_sanctum_token_creation_truncates_long_user_agent(): void
    {
        $user = User::factory()->create();
        Config::set('logins.user_agent_max_length', 64);

        $userAgent = 'Mozilla/5.0 '.str_repeat('[FBAN/FBIOS;FBAV/468.0.0.44.108]', 12);

        request()->headers->set('User-Agent', $userAgent);

        $token = $user->createToken('mobile');

        $login = $user->logins()
            ->where('personal_access_token_id', $token->accessToken->getKey())
            ->first();

        $this->assertNotNull($login);
        $this->assertSame(substr($userAgent, 0, 64), $login->user_agent);
    }

    public function test_sanctum_tracking_failure_does_not_block_token_creation(): void
    {
        $user = User::factory()->create();
        $handler = $this->fakeExceptionHandler();
        $token = null;

        Schema::drop('logins');

        $this->assertDoesntThrow(function () use ($user, &$token) {
            $token = $user->createToken('mobile');
        });

        $this->assertNotNull($token);
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->getKey(),
        ]);
        $this->assertCount(0, $handler->reported);
    }

    /**
     * Sanctum accepts a token until the earliest of its own expiration date and the configured expiration.
     */
    #[DataProvider('tokenExpirations')]
    public function test_login_expires_with_its_token(?int $configured, ?int $own, ?int $expected): void
    {
        $this->freezeSecond();
        Config::set('sanctum.expiration', $configured);
        $user = User::factory()->create();

        $user->createToken('mobile', ['*'], $own ? now()->addMinutes($own) : null);

        $login = $user->logins()->firstOrFail();
        $this->assertSame(
            $expected ? now()->addMinutes($expected)->toDateTimeString() : null,
            $login->expires_at?->toDateTimeString()
        );
    }

    public static function tokenExpirations(): array
    {
        return [
            'no expiration' => [null, null, null],
            'configured only' => [60, null, 60],
            'own date only' => [null, 30, 30],
            'own date first' => [60, 30, 30],
            'configured first' => [60, 90, 60],
        ];
    }
}
