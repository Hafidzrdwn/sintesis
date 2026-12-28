<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\InternalLoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InternalLoginController extends Controller
{
    /**
     * Display the internal login view
     */
    public function create(): Response
    {
        return Inertia::render('Auth/InternalLogin');
    }

    /**
     * Handle internal login request
     */
    public function store(InternalLoginRequest $request): RedirectResponse
    {
        $request->ensureIsNotRateLimited();

        $identity = $request->input('identity');
        $password = $request->input('password');

        $user = User::where('email', $identity)
            ->orWhere('username', $identity)
            ->first();

        if (!$user || !Hash::check($password, $user->password)) {
            RateLimiter::hit($request->throttleKey());

            throw ValidationException::withMessages([
                'identity' => 'Username, email, atau password salah.',
            ]);
        }

        if (!in_array($user->role, ['admin', 'mentor'])) {
            throw ValidationException::withMessages([
                'identity' => 'Akun ini tidak memiliki akses ke portal internal.',
            ]);
        }

        if ($user->status !== 'active') {
            throw ValidationException::withMessages([
                'identity' => 'Akun Anda tidak aktif. Hubungi administrator.',
            ]);
        }

        RateLimiter::clear($request->throttleKey());

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended($this->getRedirectUrl($user));
    }

    /**
     * Get redirect URL based on user role
     */
    private function getRedirectUrl(User $user): string
    {
        return match ($user->role) {
            'admin' => '/admin/dashboard',
            'mentor' => '/mentor/dashboard',
            default => '/dashboard',
        };
    }

    /**
     * Destroy internal session / logout
     */
    public function destroy(): RedirectResponse
    {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('auth.internal.login');
    }
}
