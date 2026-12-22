@extends('layouts.app')
@section('title', $note->title)
@section('subtitle', ($note->pages ? $note->pages.' صفحة · ' : '').$note->humanSize())
@section('actions')
    @if ($note->status === 'done')
        <a href="{{ route('notes.pdf', [$note, 'download' => 1]) }}" class="btn-primary">تحميل PDF</a>
    @endif
@endsection

@section('content')
    <div class="grid gap-6 xl:grid-cols-[1fr_340px]">
        <div class="min-w-0 space-y-6">
            <section x-data="extractor(@js(route('notes.format', $note)), @js(route('notes.status', $note)), @js($autostart), @js($note->status === 'processing'), @js((int) $note->updated_at?->diffInSeconds(now(), true)), @js(['قراءة صفحات الملف', 'التعرف على النصوص', 'تحديد العناوين والجداول', 'ترتيب المحتوى']))" class="card p-5">
                <div x-show="!running" class="flex flex-col gap-4 sm:flex-row sm:items-center">
                    <div class="flex-1">
                        <div class="flex items-center gap-2">
                            <h3 class="font-bold text-slate-900">إعادة التنسيق بالذكاء الاصطناعي</h3>
                            @include('partials.status-badge', ['status' => $note->status, 'label' => $note->statusLabel()])
                        </div>
                        <p class="mt-1 text-sm text-slate-500">
                            @if ($note->status === 'done')
                                اتنسقت {{ $note->formatted_at?->diffForHumans() }}. راجع المعاينة، ولو في حاجة مش مظبوطة اضغط إعادة التنسيق.
                            @else
                                Gemini هيقرا الملف وينقل محتواه زي ما هو (عناوين، جداول، نقاط، ملاحظات)، وبعدين يتطبع بهويتك.
                            @endif
                        </p>
                        @if ($note->status === 'failed' && $note->error)
                            <p x-show="!error" class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ $note->error }}</p>
                        @endif
                        <p x-show="error" x-cloak x-text="error" class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700"></p>
                    </div>
                    <button @click="run()" class="btn-{{ $note->status === 'done' ? 'secondary' : 'primary' }}">
                        {{ $note->status === 'done' ? 'إعادة التنسيق' : 'ابدأ التنسيق' }}
                    </button>
                </div>

                <div x-show="running" x-cloak class="py-4">
                    <div class="mb-5 flex items-center gap-4">
                        <span class="relative grid h-14 w-14 place-items-center">
                            <span class="absolute inset-0 animate-spin rounded-full border-4 border-brand-100 border-t-brand-600"></span>
                        </span>
                        <div>
                            <p class="font-bold text-slate-900">Gemini بيقرا الملف وينظّمه...</p>
                            <p class="text-sm text-slate-500">ممكن ياخد من دقيقة لكام دقيقة حسب حجم الملف. شغال في الخلفية، فتقدر تتنقل في الموقع وترجع. <span class="font-mono" x-text="elapsed + 'ث'"></span></p>
                        </div>
                    </div>
                    <ol class="grid gap-2 sm:grid-cols-4">
                        <template x-for="(s, i) in steps" :key="i">
                            <li class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-semibold transition"
                                :class="i < step ? 'bg-emerald-50 text-emerald-700' : (i === step ? 'bg-brand-50 text-brand-700 ring-1 ring-brand-200' : 'bg-slate-50 text-slate-400')">
                                <span x-text="i < step ? '✓' : (i + 1)"></span><span x-text="s"></span>
                            </li>
                        </template>
                    </ol>
                </div>
            </section>

            @if ($note->status === 'done' && $note->blocks())
                @php
                    $typeNames = ['unit' => 'وحدة', 'lesson' => 'درس', 'heading' => 'عنوان', 'paragraph' => 'فقرة', 'bullets' => 'نقاط', 'numbered' => 'خطوات', 'table' => 'جدول', 'note' => 'ملاحظة', 'flow' => 'تسلسل', 'cards' => 'مراحل', 'image' => 'صورة'];
                    $plain = fn ($t) => trim(str_replace('**', '', (string) $t));
                    // بيانات قص الصور من الملف الأصلي (نفس أداة قص رسومات الأسئلة)
                    $imgItem = fn ($i, $b) => ['id' => 'note-img-'.$i, 'pdf' => route('notes.file', $note), 'page' => $b['page'] ?? 1, 'box' => $b['box'] ?? null,
                        'save' => route('notes.image', [$note, $i]), 'pad' => 0.012, 'opts' => ['clean' => false, 'noBackground' => true]];
                    $pendingImages = collect($note->pendingImages())->map(fn ($b, $i) => $imgItem($i, $b))->values();
                    $imgUrls = collect($note->blocks())->filter(fn ($b) => ($b['type'] ?? '') === 'image' && $note->imagePath($b))
                        ->map(fn ($b) => \Illuminate\Support\Facades\Storage::disk('public')->url($b['src']));
                @endphp
                @if ($pendingImages->isNotEmpty())
                    <section x-data="autoFigures(@js($pendingImages))" class="card p-4">
                        <div class="flex items-center gap-3 text-sm">
                            <span x-show="running" class="h-5 w-5 animate-spin rounded-full border-2 border-brand-100 border-t-brand-600"></span>
                            <span x-show="!running" x-cloak class="text-emerald-600">✓</span>
                            <p class="flex-1 font-semibold text-slate-700">
                                <span x-show="running">جارٍ قص الصور من الملف... <span x-text="done"></span> / <span x-text="items.length"></span></span>
                                <span x-show="!running" x-cloak>تم قص <span x-text="done - failed"></span> صورة. راجعها في "تعديل المحتوى"، ولو أي صورة مقصوصة غلط اضغط "قص تاني".</span>
                            </p>
                        </div>
                        <div class="mt-3 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-brand-500 transition-all" :style="`width:${items.length ? done / items.length * 100 : 0}%`"></div></div>
                    </section>
                @endif
                <div x-data="{
                        v: {{ $note->updated_at?->getTimestampMs() ?? 0 }},
                        busy: false,
                        error: '',
                        printable: {{ count($note->printBlocks()) }},
                        imgs: @js((object) $imgUrls->all()),
                        imageSaved(d) {
                            if (!String(d.id).startsWith('note-img-')) return;
                            this.imgs[String(d.id).slice(9)] = d.url + '?t=' + Date.now();
                            this.printable = Math.max(this.printable, 1);
                            clearTimeout(this._t);
                            this._t = setTimeout(() => { this.v = Date.now(); }, 600); // تحديث المعاينة مرة واحدة بعد آخر صورة
                        },
                        async toggle(el, block, part = null, index = null) {
                            if (this.busy) return;
                            this.busy = true; this.error = '';
                            try {
                                const r = await fetch(@js(route('notes.toggle', $note)), {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                    body: JSON.stringify({ block, part, index }),
                                });
                                if (!r.ok) throw new Error();
                                const d = await r.json();
                                el.dataset.hidden = d.hidden ? '1' : '0';
                                this.printable = d.printable;
                                this.v = d.v;
                            } catch (e) { this.error = 'ما اتحفظش التعديل، جرّب تاني.'; }
                            this.busy = false;
                        },
                    }" @figure-saved.window="imageSaved($event.detail)" class="space-y-6">
                    <section class="card overflow-hidden">
                        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                            <h3 class="font-bold text-slate-900">المعاينة بهويتك</h3>
                            <a href="{{ route('notes.pdf', $note) }}" target="_blank" class="btn-ghost btn-sm">فتح في صفحة جديدة</a>
                        </div>
                        <template x-if="printable > 0">
                            <iframe :src="@js(route('notes.pdf', $note)) + '?v=' + v + '#view=FitH'" class="h-[760px] w-full bg-slate-100" title="معاينة المذكرة"></iframe>
                        </template>
                        <p x-show="printable === 0" x-cloak class="p-8 text-center text-sm text-slate-500">شلت كل الأجزاء. رجّع جزء واحد على الأقل عشان المذكرة تتطبع.</p>
                    </section>

                    <section class="card overflow-hidden">
                        <div class="border-b border-slate-100 px-5 py-3">
                            <h3 class="font-bold text-slate-900">تعديل المحتوى</h3>
                            <p class="mt-1 text-xs text-slate-500">اضغط "شيل" على أي جزء أو صف أو نقطة مش عاوزها في الـ PDF، و▲ ▼ عشان تطلّع أي جزء (زي صورة) فوق أو تنزّله تحت. المعاينة فوق هتتحدّث، وتقدر ترجّع أي حاجة بزرار "رجّع".</p>
                            <p x-show="error" x-cloak x-text="error" class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700"></p>
                        </div>
                        <ol class="divide-y divide-slate-100" dir="{{ $note->isRtl() ? 'rtl' : 'ltr' }}">
                            @foreach ($note->blocks() as $i => $b)
                                <li id="block-{{ $i }}" data-hidden="{{ empty($b['hidden']) ? '0' : '1' }}" class="group scroll-mt-24 px-5 py-3 target:bg-amber-50 data-[hidden=1]:bg-slate-50">
                                    <div class="flex items-start gap-3">
                                        <span class="mt-0.5 shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600" dir="rtl">{{ $typeNames[$b['type']] ?? $b['type'] }}</span>
                                        <div class="min-w-0 flex-1 text-sm text-slate-800 group-data-[hidden=1]:text-slate-400 group-data-[hidden=1]:line-through">
                                            {{ \Illuminate\Support\Str::limit(\App\Models\Note::blockPreview($b) ?: (isset($b['rows'][0]) ? implode(' | ', array_map($plain, $b['rows'][0])) : ''), 160) }}
                                        </div>
                                        {{-- تحريك الجزء لفوق/لتحت في الترتيب --}}
                                        <form method="POST" action="{{ route('notes.move', $note) }}" class="flex shrink-0 gap-0.5">
                                            @csrf
                                            <input type="hidden" name="block" value="{{ $i }}">
                                            <button name="dir" value="up" title="طلّعه فوق" @disabled($loop->first) class="rounded px-1.5 py-0.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-30">▲</button>
                                            <button name="dir" value="down" title="نزّله تحت" @disabled($loop->last) class="rounded px-1.5 py-0.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-30">▼</button>
                                        </form>
                                        <button type="button" @click="toggle($el.closest('li'), {{ $i }})" :disabled="busy" class="btn-ghost btn-sm shrink-0" dir="rtl">
                                            <span class="group-data-[hidden=1]:hidden text-rose-600">شيل</span><span class="hidden group-data-[hidden=1]:inline text-emerald-700">رجّع</span>
                                        </button>
                                    </div>

                                    @if (($b['type'] ?? '') === 'image')
                                        <div class="mt-2 flex items-end gap-3 ps-12 group-data-[hidden=1]:opacity-40">
                                            <template x-if="imgs[{{ $i }}]"><img :src="imgs[{{ $i }}]" class="max-h-32 max-w-[60%] rounded-lg border border-slate-200 bg-white" alt=""></template>
                                            <span x-show="!imgs[{{ $i }}]" class="text-xs text-slate-400">لسه ما اتقصّتش</span>
                                            <button type="button" @click="$dispatch('crop-figure', @js($imgItem($i, $b)))" class="btn-ghost btn-sm" dir="rtl">✂ قص تاني</button>
                                        </div>
                                    @endif
                                    @php
                                        $subs = [];
                                        if (($b['type'] ?? '') === 'table') {
                                            foreach (array_slice($b['rows'] ?? [], 1, null, true) as $ri => $row) {
                                                $subs[] = ['row', $ri, implode(' | ', array_map($plain, $row)), in_array($ri, $b['hidden_rows'] ?? [], true)];
                                            }
                                        } else {
                                            foreach ($b['items'] ?? [] as $ii => $item) {
                                                $subs[] = ['item', $ii, $plain($item), in_array($ii, $b['hidden_items'] ?? [], true)];
                                            }
                                        }
                                    @endphp
                                    @if (count($subs) > 1)
                                        <ul class="mt-2 space-y-1 border-s-2 border-slate-100 ps-3 group-data-[hidden=1]:hidden">
                                            @foreach ($subs as [$part, $idx, $text, $isHidden])
                                                <li data-hidden="{{ $isHidden ? '1' : '0' }}" class="group/sub flex items-start gap-2 text-xs">
                                                    <span class="min-w-0 flex-1 text-slate-600 group-data-[hidden=1]/sub:text-slate-400 group-data-[hidden=1]/sub:line-through">{{ \Illuminate\Support\Str::limit($text, 150) }}</span>
                                                    <button type="button" @click="toggle($el.closest('li'), {{ $i }}, '{{ $part }}', {{ $idx }})" :disabled="busy" class="shrink-0 rounded px-1.5 py-0.5 font-semibold hover:bg-slate-100" dir="rtl">
                                                        <span class="text-rose-600 group-data-[hidden=1]/sub:hidden">شيل</span><span class="hidden text-emerald-700 group-data-[hidden=1]/sub:inline">رجّع</span>
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </section>
                </div>
            @endif
        </div>

        <aside class="space-y-6">
            <form method="POST" action="{{ route('notes.update', $note) }}" class="card space-y-4 p-5">
                @csrf @method('PUT')
                <h3 class="font-bold text-slate-900">الإعدادات</h3>
                <div>
                    <label class="label">اسم الملف</label>
                    <input name="title" value="{{ old('title', $note->title) }}" class="input" required>
                </div>
                <div>
                    <label class="label">المسافة تحت الهيدر (مم)</label>
                    <input type="number" name="top_spacing" value="{{ old('top_spacing', rtrim(rtrim(number_format($note->top_spacing ?? 8, 1, '.', ''), '0'), '.')) }}" min="0" max="60" step="0.5" class="input">
                    <p class="mt-1 text-xs text-slate-500">المسافة بين لوجو الورقة الرسمية وأول المحتوى في كل صفحة.</p>
                </div>
                @if (\App\Models\Setting::brand()['cover_path'] ?? null)
                    <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                        <input type="checkbox" name="show_cover" value="1" @checked($note->show_cover) class="h-4 w-4 rounded border-slate-300 text-brand-600">
                        الغلاف أول صفحة (من الهوية)
                    </label>
                @else
                    <input type="hidden" name="show_cover" value="{{ $note->show_cover ? 1 : 0 }}">
                @endif
                <button class="btn-secondary btn-sm">حفظ</button>
            </form>
            <section class="card overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-3 text-sm font-bold text-slate-700">الملف الأصلي</div>
                <iframe src="{{ route('notes.file', $note) }}#toolbar=0&view=FitH" class="h-[420px] w-full bg-slate-100" title="الملف الأصلي"></iframe>
            </section>
            <form method="POST" action="{{ route('notes.destroy', $note) }}" onsubmit="return confirm('حذف المذكرة؟')">
                @csrf @method('DELETE')
                <button class="btn-danger w-full">حذف</button>
            </form>
        </aside>
    </div>
@endsection
