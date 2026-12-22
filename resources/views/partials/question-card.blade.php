{{-- بطاقة سؤال قابلة للاختيار. يتطلب أن تكون داخل x-data="picker" --}}
@php($letters = $question->isRtl() ? ['أ','ب','ج','د','هـ','و','ز','ح'] : ['a','b','c','d','e','f','g','h'])
<label class="group card flex gap-4 p-4 sm:p-5 cursor-pointer transition hover:border-brand-300 hover:shadow-md"
       :class="selected.includes({{ $question->id }}) && '!border-brand-500 ring-2 ring-brand-500/20 bg-brand-50/30'">
    <input type="checkbox" value="{{ $question->id }}" x-model.number="selected"
           class="mt-1 h-5 w-5 shrink-0 rounded-md border-slate-300 text-brand-600 accent-brand-600">

    <div class="min-w-0 flex-1">
        <div class="mb-2 flex flex-wrap items-center gap-2">
            @include('partials.type-badge')
            @if ($question->difficultyLabel())
                <span class="badge bg-slate-100 text-slate-600">{{ $question->difficultyLabel() }}</span>
            @endif
            @if ($question->topic)
                <span class="badge bg-slate-100 text-slate-600">{{ $question->topic }}</span>
            @endif
            @if ($question->page)
                <span class="text-xs text-slate-400">ص {{ $question->page }}@if($question->number) · سؤال {{ $question->number }}@endif</span>
            @endif
            @if (($showDocument ?? false) && $question->document)
                <a href="{{ route('documents.show', $question->document_id) }}" @click.stop class="text-xs text-brand-600 hover:underline truncate max-w-48">{{ $question->document->title }}</a>
            @endif
        </div>

        <p class="text-[15px] font-semibold leading-relaxed text-slate-900" dir="{{ $question->isRtl() ? 'rtl' : 'ltr' }}">{!! \App\Support\RichText::render($question->text) !!}</p>

        @include('partials.question-figure')

        @if ($question->options)
            <ol class="mt-3 grid gap-2 sm:grid-cols-2" dir="{{ $question->isRtl() ? 'rtl' : 'ltr' }}">
                @foreach ($question->options as $i => $option)
                    <li class="flex items-start gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">
                        <span class="font-bold text-brand-700">{{ $letters[$i] ?? $i + 1 }})</span>
                        <span>{{ $option }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($question->answer)
            <p class="mt-3 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800"><span class="font-bold">الإجابة:</span> {{ $question->answer }}</p>
        @endif
    </div>

    <div class="flex shrink-0 flex-col gap-1 opacity-60 transition group-hover:opacity-100">
        <a href="{{ route('questions.edit', [$question, 'back' => url()->full()]) }}" @click.stop class="btn-ghost btn-sm" title="تعديل">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.9 4.1a2.1 2.1 0 013 3L8 19l-4 1 1-4L16.9 4.1z"/></svg>
        </a>
    </div>
</label>
