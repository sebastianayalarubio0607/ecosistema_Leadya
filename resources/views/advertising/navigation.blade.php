<nav aria-label="Gestión publicitaria" class="flex flex-wrap items-center gap-3">
    <a href="{{ route('advertising.index') }}" @if(request()->routeIs('advertising.index')) aria-current="page" @endif
        class="rounded-xl border border-violet-300/25 px-5 py-3 text-sm font-semibold text-violet-100 {{ request()->routeIs('advertising.index', 'advertising.create', 'advertising.edit', 'advertising.show') ? 'bg-violet-500/25' : 'bg-violet-500/10 hover:bg-violet-500/20' }}">Cuentas publicitarias</a>
    @if(auth()->user()->hasPermission('leadsya.gestion_publicitaria.auditoria'))
        <a href="{{ route('advertising.audit') }}" @if(request()->routeIs('advertising.audit')) aria-current="page" @endif
            class="rounded-xl border border-violet-300/25 px-5 py-3 text-sm font-semibold text-violet-100 {{ request()->routeIs('advertising.audit') ? 'bg-violet-500/25' : 'bg-violet-500/10 hover:bg-violet-500/20' }}">Bitácora</a>
    @endif
    <a href="{{ route('advertising.alerts') }}" @if(request()->routeIs('advertising.alerts')) aria-current="page" @endif
        class="rounded-xl border border-violet-300/25 px-5 py-3 text-sm font-semibold text-violet-100 {{ request()->routeIs('advertising.alerts') ? 'bg-violet-500/25' : 'bg-violet-500/10 hover:bg-violet-500/20' }}">
        Alertas @if($unreadAlerts)<span class="ms-1 rounded-full border border-amber-200/20 bg-amber-500/15 px-2 py-0.5 text-xs text-amber-100">{{ $unreadAlerts }}</span>@endif
    </a>
</nav>
