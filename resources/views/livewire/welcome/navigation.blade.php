<nav class="flex items-center gap-1">
    @auth
        <a href="{{ route('home') }}"
            class="px-4 py-2 text-sm font-medium text-slate-600 hover:text-orange-600 transition-colors">
            Ir a mi inicio
        </a>
    @else
        <a href="{{ route('login') }}"
            class="px-4 py-2 text-sm font-medium text-slate-600 hover:text-orange-600 transition-colors">
            Iniciar Sesión
        </a>
    @endauth

    <a href="{{ route('register') }}"
        class="px-4 py-2 text-sm font-medium text-slate-600 hover:text-orange-600 transition-colors">
        Registrarse
    </a>
    
</nav>
