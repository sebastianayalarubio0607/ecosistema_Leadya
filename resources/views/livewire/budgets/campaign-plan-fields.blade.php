@php
    $startOfMonth = $controlMonth.'-01';
    $endOfMonth = \Illuminate\Support\Carbon::parse($startOfMonth)->endOfMonth()->toDateString();
    $campaignFieldClass = 'mt-1 block w-full rounded-lg border-white/10 bg-slate-900/70 text-white';
@endphp
<div class="mt-3 grid gap-3 sm:grid-cols-3">
    <label class="text-xs text-white/60">% del presupuesto de la plataforma
        <x-budgets.whole-number-input :model="'campaignAllocationInputs.'.$campaign['key']" :disabled="!$canEditControlSchedule" class="{{ $campaignFieldClass }}" />
        @error('campaignAllocationInputs.' . $campaign['key'])<span class="text-rose-200">{{ $message }}</span>@enderror
    </label>
    <label class="text-xs text-white/60">Fecha de inicio
        <input type="date" wire:model="campaignStartDateInputs.{{ $campaign['key'] }}" @disabled(!$canEditControlSchedule) min="{{ $startOfMonth }}" max="{{ $endOfMonth }}" class="{{ $campaignFieldClass }}">
        @error('campaignStartDateInputs.' . $campaign['key'])<span class="text-rose-200">{{ $message }}</span>@enderror
    </label>
    <label class="text-xs text-white/60">Fecha de fin
        <input type="date" wire:model="campaignEndDateInputs.{{ $campaign['key'] }}" @disabled(!$canEditControlSchedule) min="{{ $startOfMonth }}" max="{{ $endOfMonth }}" class="{{ $campaignFieldClass }}">
        @error('campaignEndDateInputs.' . $campaign['key'])<span class="text-rose-200">{{ $message }}</span>@enderror
    </label>
</div>
<div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4 xl:grid-cols-7">
    @php($weekdayNames = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'])
    @foreach($weekdayNames as $weekday => $weekdayName)
        <label wire:key="campaign-weekday-{{ $campaign['key'] }}-{{ $weekday }}" class="flex {{ $canEditControlSchedule ? 'cursor-pointer hover:bg-white/[.06]' : 'cursor-not-allowed opacity-60' }} items-center justify-between gap-2 rounded-lg border border-white/10 bg-white/[.03] px-3 py-2 text-xs text-white/75 transition">
            <span>{{ $weekdayName }}</span>
            <span class="relative inline-flex h-5 w-9 shrink-0 items-center">
                <input type="checkbox" value="{{ $weekday }}" wire:model="operatingDaysInputs.{{ $campaign['key'] }}" @disabled(!$canEditControlSchedule) aria-label="Programar {{ $weekdayName }} para {{ $campaign['name'] }}" class="peer sr-only">
                <span class="absolute inset-0 rounded-full border border-white/15 bg-slate-900/80 transition peer-checked:bg-emerald-500/80 peer-focus-visible:outline-none peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-300/70"></span>
                <span class="pointer-events-none absolute left-0.5 top-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition peer-checked:translate-x-4"></span>
            </span>
        </label>
    @endforeach
</div>
