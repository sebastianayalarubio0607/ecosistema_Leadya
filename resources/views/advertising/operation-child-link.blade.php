@php
    $child = ['campaign' => 'group', 'group' => 'ad'][$result['resource']] ?? null;
@endphp
@if($child && ctype_digit((string) $result['id']))
    <a class="mt-1 inline-block text-xs font-semibold text-violet-200 underline hover:text-white" href="{{ route('advertising.index', ['customer_id' => $record->customer_id, 'connection' => 'meta:'.$record->account, 'resource' => $child, 'parent_id' => $result['id']]) }}">{{ $child === 'group' ? 'Ver conjuntos de esta campaña' : 'Ver anuncios de este conjunto' }}</a>
@endif
