@php
    $map = [
        'uploaded' => 'bg-slate-100 text-slate-600',
        'processing' => 'bg-amber-50 text-amber-700 ring-1 ring-amber-200',
        'done' => 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200',
        'failed' => 'bg-rose-50 text-rose-700 ring-1 ring-rose-200',
    ];
@endphp
<span class="badge {{ $map[$status] ?? $map['uploaded'] }}">
    @if ($status === 'processing')<span class="h-1.5 w-1.5 animate-pulse rounded-full bg-amber-500"></span>@endif
    {{ $label }}
</span>
