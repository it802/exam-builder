@extends('layouts.app')
@section('title', $question->exists ? 'تعديل سؤال' : 'سؤال جديد')
@section('subtitle', $question->exists ? 'صحّح نص السؤال أو الخيارات أو الإجابة' : 'أضف سؤالاً يدوياً لبنك الأسئلة')

@section('content')
    <form method="POST" enctype="multipart/form-data" action="{{ $question->exists ? route('questions.update', $question) : route('questions.store') }}"
          x-data="{ type: '{{ old('type', $question->type) }}', options: @js(old('options', $question->options ?: ['', '', '', ''])), lang: '{{ old('language', $question->language) }}' }"
          class="mx-auto max-w-3xl space-y-6">
        @csrf
        @if ($question->exists) @method('PUT') <input type="hidden" name="back" value="{{ $back ?? '' }}"> @endif
        @if ($examId) <input type="hidden" name="exam" value="{{ $examId }}"> @endif

        <section class="card space-y-5 p-5 sm:p-6">
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label">نوع السؤال</label>
                    <select name="type" x-model="type" class="input">
                        @foreach (\App\Models\Question::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="label">اللغة</label>
                    <select name="language" x-model="lang" class="input">
                        <option value="ar">العربية</option>
                        <option value="en">English</option>
                        <option value="fr">Français</option>
                    </select>
                </div>
                <div>
                    <label class="label">الصعوبة</label>
                    <select name="difficulty" class="input">
                        <option value="">—</option>
                        @foreach (\App\Models\Question::DIFFICULTIES as $k => $v)
                            <option value="{{ $k }}" @selected(old('difficulty', $question->difficulty) === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="label">نص السؤال</label>
                @include('partials.rich-editor', ['name' => 'text', 'value' => old('text', $question->text)])
            </div>

            <div x-show="type === 'mcq' || type === 'matching'" x-cloak>
                <label class="label" x-text="type === 'mcq' ? 'الخيارات' : 'عناصر العمود الثاني'"></label>
                <div class="space-y-2">
                    <template x-for="(opt, i) in options" :key="i">
                        <div class="flex gap-2">
                            <span class="grid w-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-sm font-bold text-slate-600" x-text="(lang === 'ar' ? ['أ','ب','ج','د','هـ','و','ز','ح'] : ['a','b','c','d','e','f','g','h'])[i] || (i+1)"></span>
                            <input :name="`options[${i}]`" x-model="options[i]" class="input" :dir="lang === 'ar' ? 'rtl' : 'ltr'">
                            <button type="button" @click="options.splice(i, 1)" class="btn-ghost text-rose-600">&times;</button>
                        </div>
                    </template>
                </div>
                <button type="button" @click="options.push('')" x-show="options.length < 8" class="btn-ghost btn-sm mt-2 text-brand-600">+ إضافة خيار</button>
            </div>

            <div>
                <label class="label">الإجابة الصحيحة (اختياري — تظهر في نموذج الإجابة)</label>
                <textarea name="answer" rows="2" class="input" :dir="lang === 'ar' ? 'rtl' : 'ltr'">{{ old('answer', $question->answer) }}</textarea>
            </div>

            @if ($question->hasTable())
                <div>
                    <label class="label">جدول السؤال <span class="font-normal text-slate-400">(عدّل أي خلية بالكتابة فيها مباشرةً)</span></label>
                    <div class="overflow-x-auto rounded-2xl border border-emerald-200 bg-white p-3">
                        @include('partials.figure-table', ['table' => $question->figure_table, 'rtl' => $question->isRtl(), 'editable' => true])
                    </div>
                    <label class="mt-2 flex items-center gap-1.5 text-xs text-rose-600"><input type="checkbox" name="remove_figure_table" value="1"> حذف الجدول (والرجوع للصورة)</label>
                </div>
            @endif

            <div x-data="{ preview: @js($question->figureUrl()) }">
                <label class="label">رسمة السؤال (اختياري)</label>
                <div class="flex flex-wrap items-start gap-4 rounded-2xl border border-dashed border-slate-300 p-4">
                    <template x-if="preview"><img :src="preview" class="max-h-48 max-w-xs rounded-lg border border-slate-200 bg-white object-contain p-1"></template>
                    <div class="space-y-2 text-sm">
                        <input type="file" name="figure" accept="image/png,image/jpeg"
                               @change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : preview"
                               class="block text-xs file:ml-2 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:font-semibold file:text-brand-700">
                        @if ($question->figure_path)
                            <label class="flex items-center gap-1.5 text-xs text-rose-600"><input type="checkbox" name="remove_figure" value="1"> حذف الرسمة الحالية</label>
                        @endif
                        @if ($question->exists && ($cropper = $question->cropperPayload()))
                            <button type="button" class="btn-secondary btn-sm" @click="$dispatch('crop-figure', @js($cropper))">✂ قص الرسمة من الملف الأصلي</button>
                            <p class="text-xs text-slate-500" @figure-saved.window="preview = $event.detail.url + '?t=' + Date.now()">الرسمة المقصوصة تُحفظ فوراً.</p>
                        @endif
                    </div>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">الموضوع / الدرس</label>
                    <input name="topic" value="{{ old('topic', $question->topic) }}" class="input">
                </div>
                <label class="flex items-center gap-3 self-end rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    <input type="hidden" name="has_figure" value="0">
                    <input type="checkbox" name="has_figure" value="1" @checked(old('has_figure', $question->has_figure)) class="h-4 w-4 accent-brand-600">
                    السؤال يعتمد على رسم أو شكل
                </label>
            </div>
        </section>

        <div class="flex items-center justify-between">
            <a href="{{ $back ?? route('questions.index') }}" class="btn-ghost">إلغاء</a>
            <button class="btn-primary">{{ $question->exists ? 'حفظ التعديلات' : 'إضافة السؤال' }}</button>
        </div>
    </form>

    @if ($question->exists)
        <form method="POST" action="{{ route('questions.destroy', $question) }}" class="mx-auto mt-6 max-w-3xl text-left"
              onsubmit="return confirm('حذف السؤال نهائياً من البنك ومن كل الامتحانات؟')">
            @csrf @method('DELETE')
            <button class="btn-danger btn-sm">حذف السؤال</button>
        </form>
    @endif
@endsection
