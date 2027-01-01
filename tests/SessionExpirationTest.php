<?php

namespace ALajusticia\Logins\Tests;

use ALajusticia\Logins\CurrentLogin;
use ALajusticia\Logins\Logins;
use ALajusticia\Logins\Models\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Events\TokenAuthenticated;
use ReflectionProperty;

class SessionExpirationTest extends TestCase
{
    protected User $user;

    /**
     * Define environment setup.
     */
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('logins.sanctum_token_tracking', true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.lifetime' => 120]);

        $this->freezeSecond();
        $this->user = User::factory()->create();
    }

    public function test_the_login_of_an_active_session_does_not_expire(): void
    {
        Auth::login($this->user);

        foreach (range(1, 4) as $request) {
            $this->travel(100)->minutes();
            $this->request();

            $this->assertSame(1, $this->user->logins()->count());
        }

        $this->assertExpiresIn(120);

        // Without activity, it expires with its session
        $this->travel(121)->minutes();
        $this->assertSame(0, $this->user->logins()->count());
    }

    public function test_the_login_of_an_active_session_does_not_expire_when_updates_are_throttled(): void
    {
        config(['logins.activity_update.interval' => 600, 'logins.activity_update.cache_store' => 'array']);
        Auth::login($this->user);
        $this->request();

        // Not updated, but it keeps the session active for 120 minutes more
        $this->travel(9)->minutes();
        $this->request();

        $this->travel(119)->minutes();
        $this->assertSame(1, $this->user->logins()->count());

        $this->request();
        $this->assertExpiresIn(130);
    }

    public function test_an_expired_login_is_restored_when_its_session_is_still_active(): void
    {
        Auth::login($this->user);
        Login::query()->update(['expires_at' => now()->subHour()]);
        $this->assertSame(0, $this->user->logins()->count());

        $this->request();

        $this->assertSame(1, $this->user->logins()->where('session_id', session()->getId())->count());
        $this->assertExpiresIn(120);
    }

    public function test_a_revoked_login_is_not_restored(): void
    {
        Auth::login($this->user);
        Login::query()->delete();

        $this->request();

        $this->assertSame(0, $this->user->logins()->withExpired()->count());
    }

    public function test_a_remembered_login_keeps_its_expiration_until_the_session_outlives_it(): void
    {
        config(['auth.guards.web.remember' => 300]);
        Auth::login($this->user, true);
        $this->assertExpiresIn(300);

        $this->travel(100)->minutes();
        $this->request();
        $this->assertExpiresIn(200);

        $this->travel(100)->minutes();
        $this->request();
        $this->assertExpiresIn(120);
    }

    public function test_the_login_of_a_token_is_not_extended(): void
    {
        $token = $this->user->createToken('mobile', ['*'], now()->addMinutes(30))->accessToken;
        $this->user->withAccessToken($token);
        $token->setRelation('tokenable', $this->user);

        $this->travel(10)->minutes();
        app()->forgetInstance(CurrentLogin::class);
        event(new TokenAuthenticated($token));

        $this->assertEquals(now(), $this->user->logins()->firstOrFail()->last_activity_at);
        $this->assertExpiresIn(20);
    }

    public function test_the_guard_receives_the_options_supported_by_laravel(): void
    {
        config(['app.key' => 'key', 'hashing.rehash_on_login' => false, 'auth.timebox_duration' => 1000]);
        Auth::forgetGuards();

        foreach (['hashKey' => 'key', 'rehashOnLogin' => false, 'timeboxDuration' => 1000] as $property => $value) {
            if (property_exists(SessionGuard::class, $property)) {
                $this->assertSame($value, (new ReflectionProperty(SessionGuard::class, $property))->getValue(Auth::guard()));
            }
        }

        $this->assertInstanceOf(SessionGuard::class, Auth::guard());
    }

    /**
     * Simulate an authenticated request, for which Laravel would build a new container.
     */
    protected function request(): void
    {
        app()->forgetInstance(CurrentLogin::class);

        Logins::checkSessionId($this->user);
    }

    protected function assertExpiresIn(int $minutes): void
    {
        $this->assertSame(
            now()->addMinutes($minutes)->toDateTimeString(),
            $this->user->logins()->firstOrFail()->expires_at->toDateTimeString()
        );
    }
}
