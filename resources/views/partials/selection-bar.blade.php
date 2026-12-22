{{-- شريط الإجراءات للأسئلة المختارة (داخل x-data="picker") --}}
<div x-show="selected.length" x-cloak x-transition
     class="fixed bottom-5 left-1/2 z-30 w-[calc(100%-2rem)] max-w-3xl -translate-x-1/2 lg:left-[calc(50%-9rem)]">
    <form method="POST" action="{{ route('exams.add-questions') }}" x-data="{ mode: '{{ $exams->isNotEmpty() ? 'existing' : 'new' }}' }"
          class="flex flex-col gap-3 rounded-2xl bg-slate-900 p-3 text-white shadow-2xl sm:flex-row sm:items-center">
        @csrf
        <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>

        <div class="flex items-center gap-2 px-2">
            <span class="grid h-8 min-w-8 place-items-center rounded-full bg-amber-400 px-2 text-sm font-extrabold text-slate-900" x-text="selected.length"></span>
            <span class="text-sm font-semibold leading-tight">سؤال مختار
                <span x-show="elsewhere" x-cloak class="block text-[11px] font-normal text-slate-400">(<span x-text="elsewhere"></span> من صفحات تانية)</span>
            </span>
        </div>

        <div class="flex flex-1 items-center gap-2">
            @if ($exams->isNotEmpty())
                <select x-model="mode" class="rounded-lg border-0 bg-white/10 px-2 py-2 text-sm text-white [&>option]:text-slate-900">
                    <option value="existing">إلى امتحان موجود</option>
                    <option value="new">امتحان جديد</option>
                </select>
                <select name="exam_id" x-show="mode==='existing'" :disabled="mode!=='existing'"
                        class="min-w-0 flex-1 rounded-lg border-0 bg-white px-3 py-2 text-sm text-slate-900">
                    @foreach ($exams as $exam)
                        <option value="{{ $exam->id }}">{{ $exam->title }}</option>
                    @endforeach
                </select>
            @endif
            <input name="new_title" x-show="mode==='new'" :disabled="mode!=='new'" placeholder="عنوان الامتحان الجديد"
                   class="min-w-0 flex-1 rounded-lg border-0 bg-white px-3 py-2 text-sm text-slate-900" :required="mode==='new'">
        </div>

        <div class="flex gap-2">
            <button type="button" @click="clear()" class="btn-sm btn text-slate-300 hover:bg-white/10">إلغاء التحديد</button>
            <button class="btn-sm btn bg-amber-400 text-slate-900 hover:bg-amber-300">إضافة للامتحان ←</button>
        </div>
    </form>
</div>
