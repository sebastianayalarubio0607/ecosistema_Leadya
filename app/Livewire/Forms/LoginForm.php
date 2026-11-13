<?php

namespace App\Livewire\Forms;

use App\Models\User;
use App\Services\RecaptchaVerifier;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Validate;
use Livewire\Form;

class LoginForm extends Form
{
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    #[Validate('boolean')]
    public bool $remember = false;

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(string $recaptchaToken): void
    {
        $this->ensureIsNotRateLimited();

        if (! app(RecaptchaVerifier::class)->verify($recaptchaToken, request()->ip())) {
            throw ValidationException::withMessages([
                'recaptcha' => 'No se pudo verificar que el inicio de sesión sea legítimo. Inténtalo de nuevo.',
            ]);
        }

        $user = User::query()->where('email', $this->email)->first();

        if ($user && $user->estado_logueo !== 'activo') {
            throw ValidationException::withMessages(['form.email' => 'La cuenta está bloqueada. Restablece tu contraseña para volver a ingresar.']);
        }
        if ($user && ! $user->estado_suscripcion) {
            throw ValidationException::withMessages(['form.email' => 'La suscripción está desactivada. Contacta al administrador.']);
        }

        if (! Auth::attempt($this->only(['email', 'password']), $this->remember)) {
            RateLimiter::hit($this->throttleKey());
            if ($user) {
                DB::transaction(function () use ($user): void {
                    $lockedUser = User::query()->lockForUpdate()->find($user->id);
                    if (! $lockedUser || $lockedUser->estado_logueo !== 'activo') {
                        return;
                    }
                    $attempts = (int) $lockedUser->failed_login_attempts + 1;
                    $lockedUser->forceFill([
                        'failed_login_attempts' => min($attempts, 5),
                        'estado_logueo' => $attempts >= 5 ? 'bloqueado' : 'activo',
                    ])->save();
                });
            }
            if ($user && $user->fresh()->estado_logueo === 'bloqueado') {
                throw ValidationException::withMessages(['form.email' => 'La cuenta se bloqueó por cinco intentos fallidos. Restablece tu contraseña para volver a ingresar.']);
            }

            throw ValidationException::withMessages([
                'form.email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        if ($user) {
            $user->forceFill(['failed_login_attempts' => 0])->save();
            session()->put('auth.session_version', (int) $user->session_version);
        }
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'form.email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }
}
