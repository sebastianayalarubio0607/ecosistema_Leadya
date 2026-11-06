<?php

use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public string $email = '';

    /**
     * Send a password reset link to the provided email address.
     */
    public function sendPasswordResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        $status = Password::sendResetLink(
            $this->only('email')
        );

        if ($status != Password::RESET_LINK_SENT) {
            $this->addError('email', __($status));

            return;
        }

        $this->reset('email');

        session()->flash('status', __($status));
    }
}; ?>

<div>
    <div class="mb-6">
        <p class="text-xs font-semibold uppercase tracking-[.2em] text-teal-200">Recuperación de acceso</p>
        <h1 class="mt-2 text-2xl font-bold text-white">¿Olvidaste tu contraseña?</h1>
        <p class="mt-2 text-sm leading-6 text-white/60">Ingresa el correo asociado a tu cuenta y te enviaremos un enlace para crear una contraseña nueva.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form wire:submit="sendPasswordResetLink" class="space-y-5">
        <div>
            <label for="email" class="mb-2 block text-sm font-medium text-white/85">Correo electrónico</label>
            <input wire:model="email" id="email" class="block w-full rounded-xl border border-white/15 bg-white/[.07] px-4 py-3 text-white placeholder:text-white/35 focus:border-teal-300 focus:outline-none focus:ring-2 focus:ring-teal-300/20" type="email" name="email" required autofocus autocomplete="username" placeholder="nombre@empresa.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2 text-rose-200" />
        </div>

        <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-gradient-to-r from-purple-500 to-teal-500 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-purple-950/25 transition hover:brightness-110 disabled:cursor-wait disabled:opacity-60" wire:loading.attr="disabled" wire:target="sendPasswordResetLink">
            <span wire:loading.remove wire:target="sendPasswordResetLink">Enviar enlace</span>
            <span wire:loading wire:target="sendPasswordResetLink">Enviando…</span>
        </button>
        <a href="{{ route('login') }}" wire:navigate class="block text-center text-sm font-medium text-teal-200 hover:text-teal-100">Volver al inicio de sesión</a>
    </form>
</div>
