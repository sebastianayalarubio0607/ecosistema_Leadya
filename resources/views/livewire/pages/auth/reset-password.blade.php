<?php

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    #[Locked]
    public string $token = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Mount the component.
     */
    public function mount(string $token): void
    {
        $this->token = $token;

        $this->email = request()->string('email');
    }

    /**
     * Reset the password for the given user.
     */
    public function resetPassword(): void
    {
        $this->validate([
            'token' => ['required'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $status = Password::reset(
            $this->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) {
                $user->forceFill([
                    'password' => Hash::make($this->password),
                    'remember_token' => Str::random(60),
                    'failed_login_attempts' => 0,
                    'estado_logueo' => 'activo',
                    'session_version' => (int) $user->session_version + 1,
                ])->save();
                RateLimiter::clear(Str::transliterate(Str::lower($user->email).'|'.request()->ip()));

                event(new PasswordReset($user));
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        if ($status != Password::PASSWORD_RESET) {
            $this->addError('email', __($status));

            return;
        }

        Session::flash('status', __($status));

        $this->redirectRoute('login', navigate: true);
    }
}; ?>

<div>
    <div class="mb-6">
        <p class="text-xs font-semibold uppercase tracking-[.2em] text-teal-200">Seguridad de tu cuenta</p>
        <h1 class="mt-2 text-2xl font-bold text-white">Restablece tu contraseña</h1>
        <p class="mt-2 text-sm leading-6 text-white/60">Elige una contraseña segura para volver a ingresar.</p>
    </div>

    <form wire:submit="resetPassword" class="space-y-5">
        <div>
            <label for="email" class="mb-2 block text-sm font-medium text-white/85">Correo electrónico</label>
            <input wire:model="email" id="email" class="block w-full rounded-xl border border-white/15 bg-white/[.07] px-4 py-3 text-white focus:border-teal-300 focus:outline-none focus:ring-2 focus:ring-teal-300/20" type="email" name="email" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2 text-rose-200" />
        </div>

        <div>
            <label for="password" class="mb-2 block text-sm font-medium text-white/85">Nueva contraseña</label>
            <input wire:model="password" id="password" class="block w-full rounded-xl border border-white/15 bg-white/[.07] px-4 py-3 text-white focus:border-teal-300 focus:outline-none focus:ring-2 focus:ring-teal-300/20" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2 text-rose-200" />
        </div>

        <div>
            <label for="password_confirmation" class="mb-2 block text-sm font-medium text-white/85">Confirma la nueva contraseña</label>
            <input wire:model="password_confirmation" id="password_confirmation" class="block w-full rounded-xl border border-white/15 bg-white/[.07] px-4 py-3 text-white focus:border-teal-300 focus:outline-none focus:ring-2 focus:ring-teal-300/20" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2 text-rose-200" />
        </div>

        <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-gradient-to-r from-purple-500 to-teal-500 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-purple-950/25 transition hover:brightness-110 disabled:cursor-wait disabled:opacity-60" wire:loading.attr="disabled" wire:target="resetPassword">
            <span wire:loading.remove wire:target="resetPassword">Guardar contraseña</span>
            <span wire:loading wire:target="resetPassword">Guardando…</span>
        </button>
    </form>
</div>
