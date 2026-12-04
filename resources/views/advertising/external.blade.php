<form method="POST" action="{{ route('advertising.external', $context) }}" target="_blank" rel="noopener" class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-end">
    @csrf
    <input type="hidden" name="operation_id" value="{{ \Illuminate\Support\Str::uuid() }}">
    @if(!empty($resourceId))<input type="hidden" name="resource_id" value="{{ $resourceId }}">@endif
    @if(!empty($externalOption))
        <input type="hidden" name="option" value="{{ $externalOption }}">
        <p class="self-center text-sm text-white/70">{{ $externalOption }}</p>
    @else
        <label class="text-sm text-white/70">
            Opción que requiere la plataforma original
            <input type="text" name="option" maxlength="180" @if(!empty($externalChoices)) list="advertising-external-options" @endif class="mt-1 block w-full rounded-xl border-white/10 bg-slate-900/60 text-sm text-white placeholder:text-white/45 focus:border-violet-300 focus:ring-violet-300" placeholder="Por ejemplo, una mención de página">
        </label>
        @if(!empty($externalChoices))
            <datalist id="advertising-external-options">
                @foreach($externalChoices as $choice)<option value="{{ $choice }}"></option>@endforeach
            </datalist>
        @endif
    @endif
    <button type="submit" class="rounded-xl border border-violet-300/25 bg-violet-500/10 px-4 py-2 text-sm font-semibold text-violet-100 hover:bg-violet-500/20">Abrir {{ $account->platform === 'meta' ? 'Meta Ads Manager' : 'Google Ads' }}</button>
</form>
