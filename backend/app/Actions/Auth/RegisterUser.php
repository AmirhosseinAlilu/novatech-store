<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Register a customer and sign them in.
 *
 * One write use case: the row is created and the session started together, so
 * the SPA never has to follow a successful registration with a login call.
 */
final class RegisterUser
{
    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function execute(array $data, Request $request): User
    {
        try {
            $user = $this->createCustomer($data);
        } catch (UniqueConstraintViolationException) {
            // RegisterRequest's `unique` rule catches this first in normal use,
            // but two concurrent sign-ups can still race past it. Catching the
            // database's own verdict keeps the contract at 422 instead of
            // leaking a 500 with SQL in it.
            throw ValidationException::withMessages([
                'email' => 'The email has already been taken.',
            ]);
        }

        Auth::guard('web')->login($user);

        // Fires the framework's Login event; nothing extra to dispatch here.
        // New session id for the freshly authenticated user, so a session
        // fixed before sign-up cannot be reused after it.
        $request->session()->regenerate();

        // The framework's own hook for "a user just appeared". Phase 3 ships no
        // email verification, so nothing listens yet; it stays because it is the
        // documented seam a later phase binds to.
        event(new Registered($user));

        if (! empty($data['marketing_consent'])) {
            \App\Services\Messaging\ConsentService::record(
                channel: 'email',
                purpose: 'marketing',
                granted: true,
                source: 'registration',
                user: $user,
                ip: $request->ip(),
                userAgent: $request->userAgent()
            );
        }

        return $user;
    }

    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    private function createCustomer(array $data): User
    {
        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            // Plaintext on purpose: User casts `password` to 'hashed', so
            // hashing here as well would double-hash it.
            'password' => $data['password'],
        ]);

        // Assigned directly, never through fill(): `role` is not fillable, so no
        // request payload can influence it.
        $user->role = UserRole::Customer;

        // Single table, so no transaction — see the transaction convention in
        // docs/architecture/backend.md. The `hashed` cast has already replaced
        // the plaintext password in the model's attributes by this point.
        $user->save();

        return $user;
    }
}
