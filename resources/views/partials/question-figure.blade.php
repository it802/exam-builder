{{-- رسمة السؤال: جدول منسّق (لو Gemini أعاد بناءه) أو صورة، + أزرار القص/التحويل/الحذف --}}
@php $cropper = $question->cropperPayload(); @endphp
<div x-data="{
        url: @js($question->figureUrl()),
        hasFigure: @js((bool) $question->has_figure),
        tableHtml: @js($question->hasTable() ? view('partials.figure-table', ['table' => $question->figure_table, 'rtl' => $question->isRtl()])->render() : null),
        busy: false, error: null,
        async toTable() {
            this.busy = true; this.error = null;
            try {
                const { data } = await axios.post('{{ route('questions.figure-table.store', $question) }}', {}, { headers: { Accept: 'application/json' }, timeout: 180000 });
                this.tableHtml = data.html;
            } catch (e) {
                this.error = e.response?.data?.message || 'تعذر الاتصال بالخادم.';
            } finally { this.busy = false; }
        },
        async toImage() {
            if (!confirm('ترجع الرسمة صورة بدل الجدول؟')) return;
            await axios.delete('{{ route('questions.figure-table.destroy', $question) }}', { headers: { Accept: 'application/json' } });
            this.tableHtml = null;
        },
     }"
     @figure-saved.window="if ($event.detail.id === {{ $question->id }}) { url = $event.detail.url + '?t=' + Date.now(); hasFigure = true }"
     x-show="url || hasFigure || tableHtml" class="mt-3">

    {{-- جدول منسّق --}}
    <template x-if="tableHtml">
        <div class="max-w-full overflow-x-auto rounded-xl border border-emerald-200 bg-white p-2">
            <div x-html="tableHtml"></div>
        </div>
    </template>

    {{-- صورة --}}
    <template x-if="!tableHtml && url">
        <div class="inline-block max-w-full rounded-xl border border-slate-200 bg-white p-2">
            <img :src="url" alt="رسمة السؤال" class="max-h-64 max-w-full object-contain">
        </div>
    </template>
    <template x-if="!tableHtml && !url">
        <p class="inline-flex items-center gap-1.5 rounded-lg bg-orange-50 px-3 py-1.5 text-xs font-semibold text-orange-700 ring-1 ring-orange-200">⚠ السؤال يحتوي رسمة لم تُضف بعد</p>
    </template>

    <div class="mt-2 flex flex-wrap items-center gap-2">
        <template x-if="url">
            <button type="button" class="btn-sm btn bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-60" :disabled="busy" @click.prevent.stop="toTable()">
                <span x-show="busy" class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-white/40 border-t-white"></span>
                <span x-text="busy ? 'Gemini بيعيد بناء الجدول...' : (tableHtml ? '✨ إعادة إنشاء الجدول' : '✨ حوّلها لجدول منسّق')"></span>
            </button>
        </template>
        <template x-if="tableHtml">
            <span class="contents">
                <a href="{{ route('questions.edit', [$question, 'back' => url()->full()]) }}" @click.stop class="btn-secondary btn-sm">✎ تعديل الجدول</a>
                <button type="button" x-show="url" class="btn-ghost btn-sm" @click.prevent.stop="toImage()">رجّعها صورة</button>
            </span>
        </template>
        @if ($cropper)
            <button type="button" class="btn-secondary btn-sm" @click.prevent.stop="$dispatch('crop-figure', @js($cropper))"
                    x-text="url ? '✂ إعادة قص الرسمة' : '✂ قص الرسمة من الملف'"></button>
        @endif
        <a href="{{ route('questions.edit', [$question, 'back' => url()->full()]) }}" @click.stop x-show="!tableHtml" class="btn-ghost btn-sm">رفع صورة</a>
        <button type="button" x-show="url && !tableHtml" class="btn-ghost btn-sm text-rose-600"
                @click.prevent.stop="if (confirm('حذف الرسمة من السؤال؟')) axios.delete('{{ route('questions.figure.destroy', $question) }}', { headers: { Accept: 'application/json' } }).then(() => url = null)">حذف الرسمة</button>
    </div>
    <p x-show="error" x-cloak x-text="error" class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700"></p>
</div>
