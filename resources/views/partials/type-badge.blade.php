@php
    $colors = [
        'mcq' => 'bg-sky-50 text-sky-700 ring-sky-200',
        'true_false' => 'bg-violet-50 text-violet-700 ring-violet-200',
        'fill_blank' => 'bg-amber-50 text-amber-700 ring-amber-200',
        'essay' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'matching' => 'bg-pink-50 text-pink-700 ring-pink-200',
        'other' => 'bg-slate-100 text-slate-600 ring-slate-200',
    ];
@endphp
<span class="badge ring-1 {{ $colors[$question->type] ?? $colors['other'] }}">{{ $question->typeLabel() }}</span>
