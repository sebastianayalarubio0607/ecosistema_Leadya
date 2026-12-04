@php
    $retryParameters = array_filter([
        'customer_id' => $record->customer_id, 'connection' => 'meta:'.$record->account, 'resource' => $retryResource,
        'page' => $record->page_id, 'retry_id' => $record->id, 'retry_step' => $retryStep ?? null,
    ]);
@endphp
<div class="mt-2 flex flex-wrap gap-2">
    <a href="{{ route('advertising.meta-compose', $retryParameters) }}" class="rounded-lg border border-violet-300/30 px-3 py-2 text-sm font-semibold text-violet-100 hover:bg-violet-500/20">Editar</a>
    <a href="{{ route('advertising.meta-compose', $retryParameters + ['review_retry' => 1]) }}" class="rounded-lg bg-violet-600 px-3 py-2 text-sm font-semibold text-white hover:bg-violet-500">Reintentar</a>
</div>
