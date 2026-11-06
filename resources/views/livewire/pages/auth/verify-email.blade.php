<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    /**
     * Send an email verification notification to the user.
     */
    public function sendVerification(): void
    {
        if (Auth::user()->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);

            return;
        }

        Auth::user()->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

}; ?>

<div>
    <div class="mb-6">
        <p class="text-xs font-semibold uppercase tracking-[.2em] text-teal-200">Confirma tu cuenta</p>
        <h1 class="mt-2 text-2xl font-bold text-white">Revisa tu correo electrónico</h1>
        <p class="mt-2 text-sm leading-6 text-white/65">Enviamos un enlace de verificación a la dirección de tu cuenta. Confírmala para completar el acceso.</p>
    </div>

    @if (session('status') === 'verification-link-sent')
        <div class="mb-5 rounded-xl border border-emerald-300/25 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-100" role="status">
            Enviamos un nuevo enlace de verificación. Revisa tu bandeja de entrada y la carpeta de correo no deseado.
        </div>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row">
        <button wire:click="sendVerification" type="button" class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-gradient-to-r from-purple-500 to-teal-500 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-purple-950/25 transition hover:brightness-110">
            Reenviar correo de verificación
        </button>
        <form method="POST" action="{{ route('logout') }}" class="flex-1">
            @csrf
            <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-white/20 bg-white/5 px-4 py-3 text-sm font-semibold text-white/85 transition hover:bg-white/10">Cerrar sesión</button>
        </form>
    </div>
</div>
