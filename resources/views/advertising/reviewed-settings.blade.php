@if(!empty($step['settings']))
    <dl class="mt-2 grid gap-x-5 gap-y-2 text-xs sm:grid-cols-2">
        @foreach($step['settings'] as $label => $value)
            <div class="min-w-0">
                <dt class="text-white/55">{{ $label }}</dt>
                <dd class="whitespace-pre-line break-words text-white/85">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
@endif
