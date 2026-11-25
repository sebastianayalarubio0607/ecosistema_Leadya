@props(['model', 'live' => false])

<input
    type="text"
    inputmode="numeric"
    autocomplete="off"
    x-data="{
        group(digits) {
            return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        },
        digits(value) {
            return value.split(',')[0].replace(/\D/g, '').replace(/^0+(?=\d)/, '');
        },
        display(value) {
            if (value == null || value === '') return '';
            const number = Number(value);
            return Number.isFinite(number) ? this.group(String(Math.round(number))) : '';
        }
    }"
    x-bind:value="display($wire.get(@js($model)))"
    x-on:input="
        const field = $event.currentTarget;
        const value = digits(field.value);
        field.value = group(value);
        if (! @js($live)) $wire.set(@js($model), value, false);
    "
    @if($live)
        x-on:change="$wire.set(@js($model), digits($event.currentTarget.value))"
    @endif
    {{ $attributes }}
>
