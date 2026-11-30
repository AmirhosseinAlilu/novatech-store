<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

final class IssueAuthSession
{
    /**
     * Authenticate user into the web session guard, regenerate session ID,
     * and log to the dedicated security channel.
     *
     * @param array<string, mixed> $securityContext
     */
    public function execute(User $user, Request $request, bool $remember = true, array $securityContext = []): User
    {
        Auth::guard('web')->login($user, $remember);

        $request->session()->regenerate();

        $ipHash = hash('sha256', (string) $request->ip() . (string) config('app.key'));

        Log::channel('security')->info('Successful authentication session established', array_merge([
            'user_id' => $user->id,
            'ip_hash' => $ipHash,
            'auth_guard' => 'web',
            'session_id_hash' => hash('sha256', (string) $request->session()->getId()),
        ], $securityContext));

        return $user;
    }
}
