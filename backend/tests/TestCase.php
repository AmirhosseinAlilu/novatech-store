<?php

namespace Tests;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\AssertionFailedError;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use \Tests\Support\AssertsQueryCount;
    /**
     * The password the auth tests use.
     *
     * A literal rather than the factory's "password", so a test that gets the
     * password wrong fails where it is written instead of somewhere in here.
     */
    protected const PASSWORD = 'correct-horse-1';

    /**
     * The origin the first-party SPA is served from.
     *
     * Sanctum only applies the session and CSRF middleware when a request
     * carries an Origin or Referer header matching SANCTUM_STATEFUL_DOMAINS, so
     * every test that exercises the cookie flow has to send one. Keep this in
     * step with the value pinned in phpunit.xml.
     */
    protected const SPA_ORIGIN = 'http://localhost:5173';

    /**
     * Mark the next request as coming from the SPA, making it stateful.
     *
     * Without this, auth endpoints answer 400 ("send a stateful request") and
     * protected ones answer 401, because Sanctum gives the request no session.
     */
    protected function spa(): static
    {
        return $this->withHeader('Origin', self::SPA_ORIGIN);
    }

    /**
     * Drop every resolved guard, the way a brand new HTTP request would.
     *
     * The test client keeps one application instance for a whole test, and
     * guards are singletons inside it: RequestGuard caches the user it
     * resolved and SessionGuard caches both the user and the fact that it was
     * logged out. A real request boots an empty container instead, so a guard
     * left over from an earlier request can keep answering 200 for a user who
     * is genuinely signed out. Call this between two requests whenever the
     * change of state is what the test is about.
     *
     * The session is deliberately left alone: it stands in for the session
     * cookie the browser would send back, so it has to survive the call.
     */
    protected function forgetGuards(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /**
     * A customer whose password the test knows.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function customer(array $attributes = []): User
    {
        return User::factory()->create([...$attributes, 'password' => self::PASSWORD]);
    }

    /**
     * An admin whose password the test knows.
     *
     * `role` is set through the factory state rather than mass assignment,
     * because `role` is deliberately absent from User::$fillable — a role is
     * never assigned from a request payload (ADR-010).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function admin(array $attributes = []): User
    {
        return User::factory()->admin()->create([...$attributes, 'password' => self::PASSWORD]);
    }

    /**
     * Sign in as a fresh admin and drop the guards, so the next request
     * resolves the session from scratch the way a real one would.
     *
     * Every admin catalogue write needs both halves, and forgetting the second
     * makes a test that asserts a 403 pass for the wrong reason — or a test
     * that asserts a 201 fail one.
     *
     * @param  list<string>  $permissions
     */
    protected function signInAsAdmin(array $attributes = [], array $permissions = []): User
    {
        $admin = $this->admin($attributes);

        if ($permissions) {
            $admin->givePermissionTo($permissions);
        }

        $this->signIn($admin);
        $this->forgetGuards();

        return $admin;
    }

    /**
     * Sign in through the real login endpoint, so the session is put together
     * exactly the way the SPA would put it together.
     *
     * @throws AssertionFailedError if the login is refused
     */
    protected function signIn(User $user, string $password = self::PASSWORD): static
    {
        $this->spa()->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => $password,
        ])->assertOk();

        return $this;
    }

    /**
     * The names of every cookie a response set.
     *
     * @return Collection<int, string>
     */
    protected function cookieNames(TestResponse $response): Collection
    {
        return collect($response->headers->getCookies())
            ->map(fn ($cookie): string => $cookie->getName());
    }

    /**
     * Ask for a reset link and return the plaintext token that was mailed.
     *
     * The caller must have called Notification::fake(): this reads the token
     * out of the notification, because the database only ever holds its hash.
     *
     * @throws RuntimeException when nothing was sent, which would otherwise
     *                          surface later as a confusing "invalid token"
     */
    protected function requestResetToken(User $user): string
    {
        $this->spa()->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

        $token = null;

        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            },
        );

        if ($token === null) {
            throw new RuntimeException("No password reset notification was sent to {$user->email}.");
        }

        return $token;
    }

    /**
     * Refuse to run the suite against anything but the dedicated testing schema.
     *
     * RefreshDatabase (used by the database tests) truncates and migrates the
     * configured database. If phpunit.xml were ever ignored, DB_DATABASE would
     * fall back to the development database from .env and the dev data would be
     * destroyed. The check runs before any database trait, so it fails closed.
     *
     * @return array<string, string>
     */
    protected function setUpTraits()
    {
        $this->guardAgainstRunningOnTheDevelopmentDatabase();

        return parent::setUpTraits();
    }

    private function guardAgainstRunningOnTheDevelopmentDatabase(): void
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($connection !== 'mysql' || ! preg_match('/(_test|_testing|_e2e)$/', $database)) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests against "%s:%s". The suite must run on a dedicated mysql test schema matching /(_test|_testing|_e2e)$/ — see docs/architecture/backend.md.',
                (string) $connection,
                $database,
            ));
        }
    }
}
