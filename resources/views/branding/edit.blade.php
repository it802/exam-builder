@extends('layouts.app')
@section('title', 'الهوية والإعدادات')
@section('subtitle', 'شعارك وألوانك وخطك والورقة الرسمية — تُطبّق على كل ملفات PDF المُصدّرة')

@section('content')
    @unless ($gdEnabled)
        <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">
            <p class="font-bold">⚠ امتداد GD في PHP غير مفعّل — صور PNG (الشعار والورقة الرسمية) لن تظهر في ملف PDF</p>
            <p class="mt-1">افتح <code class="rounded bg-rose-100 px-1" dir="ltr">{{ $iniFile ?: 'php.ini' }}</code> وابحث عن السطر
                <code class="rounded bg-rose-100 px-1" dir="ltr">;extension=gd</code> واحذف <b>;</b> من أوله، ثم أعد تشغيل السيرفر.</p>
        </div>
    @endunless

    <form method="POST" action="{{ route('branding.update') }}" enctype="multipart/form-data"
          x-data="{ primary: '{{ old('primary_color', $brand['primary_color']) }}', secondary: '{{ old('secondary_color', $brand['secondary_color']) }}', name: @js(old('brand_name', $brand['brand_name'])), sub: @js(old('brand_subtitle', $brand['brand_subtitle'])), logo: @js($brand['logo_path'] ? asset('storage/'.$brand['logo_path']) : null), letterhead: @js($brand['letterhead_path'] ? asset('storage/'.$brand['letterhead_path']) : null), lhPdf: @js(str_ends_with(strtolower((string) $brand['letterhead_path']), '.pdf')) }"
          class="grid gap-6 xl:grid-cols-[1fr_380px]">
        @csrf

        <div class="space-y-6">
            {{-- Identity --}}
            <section class="card space-y-5 p-5 sm:p-6">
                <h3 class="font-bold text-slate-900">بيانات المؤسسة</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label">اسم المؤسسة / المدرسة</label><input name="brand_name" x-model="name" class="input" required></div>
                    <div><label class="label">سطر فرعي</label><input name="brand_subtitle" x-model="sub" class="input"></div>
                    <div><label class="label">ترويسة يمين (كل سطر منفصل)</label><textarea name="header_right" rows="3" class="input">{{ old('header_right', $brand['header_right']) }}</textarea></div>
                    <div><label class="label">ترويسة يسار (كل سطر منفصل)</label><textarea name="header_left" rows="3" class="input">{{ old('header_left', $brand['header_left']) }}</textarea></div>
                </div>
                <div><label class="label">نص التذييل</label><input name="footer_text" value="{{ old('footer_text', $brand['footer_text']) }}" class="input"></div>
                <div class="grid gap-4 sm:grid-cols-[1fr_auto]">
                    <div>
                        <label class="label">جملة نهاية الأسئلة <span class="font-normal text-slate-400">(بتطلع تحت آخر سؤال — اكتب اللي انت عاوزه، أو سيبها فاضية لو مش عاوزها)</span></label>
                        <input name="end_text" value="{{ old('end_text', $brand['end_text']) }}" class="input" dir="auto" placeholder="End of Questions">
                    </div>
                    <div>
                        <label class="label">المسافة فوقها (مم)</label>
                        <input type="number" name="end_spacing" min="0" max="100" step="1" value="{{ old('end_spacing', $brand['end_spacing']) }}" class="input sm:w-32">
                    </div>
                </div>
            </section>

            {{-- Files --}}
            <section class="card space-y-5 p-5 sm:p-6">
                <h3 class="font-bold text-slate-900">الشعار والورقة الرسمية</h3>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label class="label">الشعار (PNG / JPG)</label>
                        <div class="flex items-center gap-4 rounded-2xl border border-dashed border-slate-300 p-4">
                            <div class="grid h-20 w-20 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-50">
                                <template x-if="logo"><img :src="logo" class="max-h-20 max-w-20 object-contain"></template>
                                <span x-show="!logo" class="text-xs text-slate-400">لا يوجد</span>
                            </div>
                            <div class="min-w-0 space-y-2 text-sm">
                                <input type="file" name="logo" accept="image/png,image/jpeg" class="block w-full text-xs file:ml-2 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:font-semibold file:text-brand-700"
                                       @change="logo = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : logo">
                                @if ($brand['logo_path'])
                                    <label class="flex items-center gap-1.5 text-xs text-rose-600"><input type="checkbox" name="remove_logo" value="1"> حذف الشعار</label>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="label">ورقة رسمية كاملة (اختياري)</label>
                        <div class="rounded-2xl border border-dashed border-slate-300 p-4 text-sm">
                            <p class="mb-2 text-xs leading-relaxed text-slate-500">ملف <b>PDF</b> (الأفضل — يحافظ على الجودة الأصلية) أو صورة A4 لورقتك الرسمية. ستُستخدم خلفيةً لكل صفحة بدل الترويسة المولّدة. لو الـ PDF صفحتين: الأولى للصفحة الأولى والثانية لباقي الصفحات. اضبط الهوامش العلوية والسفلية لتناسبها.</p>
                            <input type="file" name="letterhead" accept="application/pdf,.pdf,image/png,image/jpeg" class="block w-full text-xs file:ml-2 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:font-semibold file:text-brand-700"
                                   @change="const f = $event.target.files[0]; if (f) { letterhead = URL.createObjectURL(f); lhPdf = f.type === 'application/pdf' || f.name.toLowerCase().endsWith('.pdf'); }">
                            <template x-if="letterhead">
                                <div class="mt-3 flex items-start gap-3">
                                    <template x-if="lhPdf"><iframe :src="letterhead + '#toolbar=0&navpanes=0&view=Fit'" class="h-36 w-28 rounded border border-slate-200 bg-white shadow-sm" title="الورقة الرسمية"></iframe></template>
                                    <template x-if="!lhPdf"><img :src="letterhead" class="h-28 rounded border border-slate-200 object-contain shadow-sm"></template>
                                    <div class="space-y-2 text-xs">
                                        <p class="font-semibold text-emerald-700">✓ الورقة الرسمية محفوظة</p>
                                        @if ($brand['letterhead_path'])
                                            @php $lh = @getimagesize(\Illuminate\Support\Facades\Storage::disk('public')->path($brand['letterhead_path'])); @endphp
                                            @if ($lh && $lh[0] < 1500)
                                                <p class="text-amber-700">دقتها {{ $lh[0] }}×{{ $lh[1] }} بكسل — قد تظهر مشوشة عند الطباعة. الأفضل 2480×3508.</p>
                                            @endif
                                            <label class="flex items-center gap-1.5 text-rose-600"><input type="checkbox" name="remove_letterhead" value="1"> حذف</label>
                                        @endif
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">غلاف الامتحان — أول صفحة (اختياري)</label>
                        @php($coverUrl = $brand['cover_path'] ? asset('storage/'.$brand['cover_path']) : null)
                        <div class="rounded-2xl border border-dashed border-slate-300 p-4 text-sm" x-data="{ cover: @js($coverUrl), coverPdf: @js($coverUrl && str_ends_with(strtolower($coverUrl), '.pdf')) }">
                            <p class="mb-2 text-xs leading-relaxed text-slate-500">صفحة الغلاف بتصميمك (<b>PDF</b> أو صورة A4) — بتتحط أول صفحة في كل امتحان قبل الأسئلة، من غير ترويسة ولا علامة مائية. لو الـ PDF أكتر من صفحة، كل صفحاته بتتحط. تقدر تخفيها لأي امتحان من صفحة الامتحان.</p>
                            <input type="file" name="cover" accept="application/pdf,.pdf,image/png,image/jpeg" class="block w-full text-xs file:ml-2 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:font-semibold file:text-brand-700"
                                   @change="const f = $event.target.files[0]; if (f) { cover = URL.createObjectURL(f); coverPdf = f.type === 'application/pdf' || f.name.toLowerCase().endsWith('.pdf'); }">
                            <template x-if="cover">
                                <div class="mt-3 flex items-start gap-3">
                                    <template x-if="coverPdf"><iframe :src="cover + '#toolbar=0&navpanes=0&view=Fit'" class="h-36 w-28 rounded border border-slate-200 bg-white shadow-sm" title="الغلاف"></iframe></template>
                                    <template x-if="!coverPdf"><img :src="cover" class="h-36 rounded border border-slate-200 object-contain shadow-sm"></template>
                                    <div class="space-y-2 text-xs">
                                        @if ($brand['cover_path'])
                                            <p class="font-semibold text-emerald-700">✓ الغلاف محفوظ</p>
                                            <label class="flex items-center gap-1.5 text-rose-600"><input type="checkbox" name="remove_cover" value="1"> حذف الغلاف</label>
                                        @else
                                            <p class="text-slate-500">اضغط "حفظ" عشان يترفع.</p>
                                        @endif
                                    </div>
                                </div>
                            </template>
                            @error('cover')<p class="mt-2 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>
            </section>

            {{-- Style --}}
            <section class="card space-y-5 p-5 sm:p-6">
                <h3 class="font-bold text-slate-900">الألوان والخط والتنسيق</h3>
                <div class="grid gap-4 sm:grid-cols-3">
                    @foreach (['primary_color' => ['اللون الأساسي', 'primary'], 'secondary_color' => ['اللون الثانوي', 'secondary'], 'text_color' => ['لون النص', null]] as $key => [$label, $model])
                        <div>
                            <label class="label">{{ $label }}</label>
                            <div class="flex items-center gap-2 rounded-xl border border-slate-300 bg-white p-1.5">
                                <input type="color" name="{{ $key }}" value="{{ old($key, $brand[$key]) }}" @if($model) x-model="{{ $model }}" @endif class="h-9 w-12 cursor-pointer rounded-lg border-0 bg-transparent">
                                <span class="font-mono text-sm text-slate-600" dir="ltr" @if($model) x-text="{{ $model }}" @endif>{{ $brand[$key] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label">الخط</label>
                        <select name="font_family" class="input">
                            @foreach ($fonts as $key => $label)<option value="{{ $key }}" @selected($brand['font_family'] === $key)>{{ $label }}</option>@endforeach
                            @if ($brand['font_path'])<option value="brand" @selected($brand['font_family'] === 'brand')>خط الهوية المرفوع</option>@endif
                        </select>
                    </div>
                    <div>
                        <label class="label">رفع خط الهوية (TTF)</label>
                        <input type="file" name="font" accept=".ttf,.otf" class="block w-full pt-2 text-xs file:ml-2 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:font-semibold file:text-brand-700">
                    </div>
                    <div>
                        <label class="label">حجم الخط</label>
                        <input type="number" name="font_size" min="9" max="20" step="0.5" value="{{ old('font_size', $brand['font_size']) }}" class="input">
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-4">
                    <div><label class="label" title="يُستخدم مع الورقة الرسمية فقط؛ مع الترويسة المولّدة يُحسب تلقائياً">هامش علوي للورقة الرسمية (مم)</label><input type="number" name="margin_top" value="{{ $brand['margin_top'] }}" class="input"></div>
                    <div><label class="label">هامش سفلي (مم)</label><input type="number" name="margin_bottom" value="{{ $brand['margin_bottom'] }}" class="input"></div>
                    <div><label class="label">هامش جانبي (مم)</label><input type="number" name="margin_side" value="{{ $brand['margin_side'] }}" class="input"></div>
                    <div>
                        <label class="label">ترقيم الأسئلة</label>
                        <select name="question_numbering" class="input">
                            <option value="arabic" @selected($brand['question_numbering'] === 'arabic')>١ ، ٢ ، ٣</option>
                            <option value="latin" @selected($brand['question_numbering'] === 'latin')>1 , 2 , 3</option>
                        </select>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label">علامة مائية نصية</label><input name="watermark_text" value="{{ old('watermark_text', $brand['watermark_text']) }}" class="input" placeholder="مثال: سري"></div>
                    <div class="flex flex-col justify-end gap-2 text-sm">
                        <label class="flex items-center gap-2"><input type="checkbox" name="watermark_logo" value="1" @checked($brand['watermark_logo'] === '1') class="h-4 w-4 accent-brand-600"> الشعار كعلامة مائية (إذا لم يوجد نص)</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="show_page_numbers" value="1" @checked($brand['show_page_numbers'] === '1') class="h-4 w-4 accent-brand-600"> ترقيم الصفحات في التذييل</label>
                    </div>
                </div>
            </section>
        </div>

        {{-- Live preview --}}
        <aside class="space-y-5">
            <div class="xl:sticky xl:top-24 space-y-5">
                <section class="card p-5">
                    <h3 class="mb-4 font-bold text-slate-900">معاينة سريعة للترويسة</h3>
                    <template x-if="letterhead && lhPdf">
                        <iframe :src="letterhead + '#toolbar=0&navpanes=0&view=Fit'" class="aspect-[1/1.414] w-full rounded-lg bg-white ring-1 ring-slate-200" title="معاينة الورقة الرسمية"></iframe>
                    </template>
                    <div x-show="!(letterhead && lhPdf)" class="aspect-[1/1.414] overflow-hidden rounded-lg bg-white p-4 shadow-inner ring-1 ring-slate-200"
                         :style="letterhead ? `background:url('${letterhead}') center / 100% 100% no-repeat; padding-top: 22%` : ''">
                        <div x-show="!letterhead" class="flex items-center justify-between gap-2 border-b-4 pb-2" :style="`border-color:${primary}`">
                            <div class="text-[9px] leading-tight text-slate-600 whitespace-pre-line">{{ $brand['header_right'] }}</div>
                            <div class="text-center">
                                <template x-if="logo"><img :src="logo" class="mx-auto mb-1 h-9 object-contain"></template>
                                <p class="text-[11px] font-extrabold" :style="`color:${primary}`" x-text="name"></p>
                                <p class="text-[8px] text-slate-500" x-text="sub"></p>
                            </div>
                            <div class="text-[9px] leading-tight text-slate-600 whitespace-pre-line text-left">{{ $brand['header_left'] }}</div>
                        </div>
                        <div class="mt-3 rounded px-2 py-1.5 text-center text-[10px] font-bold text-white" :style="`background:${primary}`">عنوان الامتحان</div>
                        <div class="mt-3 space-y-2">
                            <div class="rounded-sm px-2 py-1 text-[9px] font-bold" :style="`background:${secondary}33; border-right:3px solid ${secondary}`">السؤال الأول: اختر الإجابة الصحيحة</div>
                            @for ($i = 0; $i < 6; $i++)<div class="h-1.5 rounded bg-slate-100" style="width: {{ 95 - $i * 7 }}%"></div>@endfor
                        </div>
                    </div>
                    <p class="mt-3 text-xs text-slate-500">المعاينة تقريبية. الشكل النهائي يظهر في PDF.</p>
                </section>

                <section class="card p-5 text-sm">
                    <h3 class="mb-2 font-bold text-slate-900">الذكاء الاصطناعي</h3>
                    <p class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full {{ $geminiReady ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                        Gemini: {{ $geminiReady ? 'متصل' : 'غير مضبوط' }}
                        <span class="font-mono text-xs text-slate-400" dir="ltr">{{ $geminiModel }}</span>
                    </p>
                    @unless ($geminiReady)
                        <p class="mt-2 text-xs leading-relaxed text-slate-500">أضف <code dir="ltr">GEMINI_API_KEY=...</code> في ملف <code>.env</code> ثم أعد تشغيل الخادم.</p>
                    @endunless
                </section>

                <button class="btn-primary w-full">حفظ الهوية</button>
            </div>
        </aside>
    </form>
@endsection
