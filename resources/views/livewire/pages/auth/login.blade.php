<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public LoginForm $form;

    /**
     * Handle an incoming authentication request.
     */
    public function login(string $recaptchaToken = ''): void
    {
        $this->validate();

        $this->form->authenticate($recaptchaToken);

        Session::regenerate();

        $this->redirect(route('inicio', absolute: false), navigate: true);
    }
}; ?>

<div>
    <div class="mb-6">
        <p class="text-xs font-semibold uppercase tracking-[.2em] text-teal-200">Bienvenido de nuevo</p>
        <h1 class="mt-2 text-2xl font-bold text-white">Inicia sesión en LeadsYa</h1>
        <p class="mt-2 text-sm leading-6 text-white/60">Accede a tus clientes, leads y métricas desde un solo lugar.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    @if ($errors->has('form.email'))
        <div class="mb-4 rounded-xl border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm text-rose-100" role="alert">
            {{ $errors->first('form.email') }}
        </div>
    @endif
    <x-input-error :messages="$errors->get('recaptcha')" class="mb-4 text-rose-200" />

    <form wire:submit="login" class="space-y-5">
        <div>
            <label for="email" class="mb-2 block text-sm font-medium text-white/85">Correo electrónico</label>
            <input wire:model="form.email" id="email" class="block w-full rounded-xl border border-white/15 bg-white/[.07] px-4 py-3 text-white placeholder:text-white/35 focus:border-teal-300 focus:outline-none focus:ring-2 focus:ring-teal-300/20" type="email" name="email" required autofocus autocomplete="username" placeholder="nombre@empresa.com" />
        </div>

        <div>
            <div class="mb-2 flex items-center justify-between gap-3">
                <label for="password" class="text-sm font-medium text-white/85">Contraseña</label>
                @if (Route::has('password.request'))
                    <a class="text-xs font-medium text-teal-200 underline-offset-4 hover:text-teal-100 hover:underline" href="{{ route('password.request') }}" wire:navigate>¿Olvidaste tu contraseña?</a>
                @endif
            </div>
            <input wire:model="form.password" id="password" class="block w-full rounded-xl border border-white/15 bg-white/[.07] px-4 py-3 text-white focus:border-teal-300 focus:outline-none focus:ring-2 focus:ring-teal-300/20" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('form.password')" class="mt-2 text-rose-200" />
        </div>

        <label class="flex items-center gap-3 text-sm text-white/65">
            <input wire:model="form.remember" id="remember" name="remember" type="checkbox" class="rounded border-white/25 bg-white/10 text-teal-400 focus:ring-teal-300" />
            Mantener sesión iniciada
        </label>

        <div class="space-y-4 pt-1">
            <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-gradient-to-r from-purple-500 to-teal-500 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-purple-950/25 transition hover:brightness-110 focus:outline-none focus:ring-2 focus:ring-teal-200 focus:ring-offset-2 focus:ring-offset-slate-900 disabled:cursor-wait disabled:opacity-60" wire:loading.attr="disabled" wire:target="login">
                <span wire:loading.remove wire:target="login">Iniciar sesión</span>
                <span wire:loading wire:target="login">Ingresando…</span>
            </button>
            <p data-recaptcha-error class="hidden text-center text-sm text-rose-200" role="alert" aria-live="polite"></p>
            <p class="text-center text-xs leading-5 text-white/45">Si tu cuenta está bloqueada, restablece la contraseña para volver a ingresar.</p>
        </div>
    </form>
</div>

@script
<script>
    const loginForm = $wire.$el.querySelector('form[wire\\:submit="login"]');
    const recaptchaSiteKey = @js(config('services.recaptcha.site_key'));

    if (loginForm && recaptchaSiteKey && !loginForm.dataset.recaptchaReady) {
        loginForm.dataset.recaptchaReady = '1';

        loginForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            event.stopImmediatePropagation();

            const errorBox = loginForm.querySelector('[data-recaptcha-error]');
            errorBox?.classList.add('hidden');

            try {
                if (!window.grecaptcha) {
                    throw new Error('reCAPTCHA no está disponible. Recarga la página e inténtalo de nuevo.');
                }

                const token = await new Promise((resolve, reject) => {
                    window.grecaptcha.ready(() => {
                        window.grecaptcha.execute(recaptchaSiteKey, { action: 'login' })
                            .then(resolve)
                            .catch(reject);
                    });
                });

                await $wire.call('login', token);
            } catch (error) {
                if (errorBox) {
                    errorBox.textContent = error.message || 'No se pudo cargar reCAPTCHA. Inténtalo de nuevo.';
                    errorBox.classList.remove('hidden');
                }
            }
        }, true);
    }
</script>
@endscript
