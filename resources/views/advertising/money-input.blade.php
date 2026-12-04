@php
    $decimals = $currency['decimals'] ?? 0;
@endphp
<span class="mt-1 flex min-w-0 items-center overflow-hidden rounded-xl border border-white/10 bg-slate-900/65 text-white focus-within:border-violet-300 focus-within:ring-1 focus-within:ring-violet-300"
    x-data="advertisingMoney(@js($value ?? ''), {{ $decimals }})"
    @isset($model) x-modelable="amount" x-model="{{ $model }}" @endisset>
    <span class="shrink-0 border-r border-white/10 px-3 py-2 text-xs font-semibold text-violet-200">{{ $currency['code'] ?? '—' }}</span>
    <input @isset($id) id="{{ $id }}" @endisset type="text" value="{{ str_replace('.', ',', (string) ($value ?? '')) }}"
        x-ref="amount" x-effect="sync(amount, $refs.amount)" x-on:input="read($event.target)" x-on:blur="finish($event.target)"
        inputmode="{{ $decimals ? 'decimal' : 'numeric' }}" maxlength="27" autocomplete="off"
        @disabled(!$currency) @isset($disabledWhen) x-bind:disabled="{{ $disabledWhen }}" @endisset
        @isset($requiredWhen) x-bind:required="{{ $requiredWhen }}" @endisset
        @isset($description) aria-describedby="{{ $description }}" @endisset
        @if(!empty($invalid)) aria-invalid="true" @endif
        class="min-w-0 flex-1 border-0 bg-transparent px-3 py-2 text-sm text-white focus:ring-0 disabled:opacity-60">
    @isset($name)
        <input type="hidden" name="{{ $name }}" value="{{ $value ?? '' }}" x-bind:value="amount"
            @disabled(!$currency) @isset($disabledWhen) x-bind:disabled="{{ $disabledWhen }}" @endisset>
    @endisset
</span>
