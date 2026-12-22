{{--
    خانة نص السؤال مع شريط تنسيق: لون / عريض / إزاحة / مسح التنسيق + معاينة حية.
    التنسيق بيتخزن كعلامات بسيطة: [color=#dc2626]...[/color] و [b]...[/b] (App\Support\RichText)
    $name, $value
--}}
<div x-data="richEditor(@js($value))" class="space-y-2">
    <div class="flex flex-wrap items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 p-1.5">
        <span class="px-1 text-xs text-slate-500">لوّن المحدد:</span>
        <template x-for="c in colors" :key="c.hex">
            <button type="button" @mousedown.prevent @click="wrap('[color=' + c.hex + ']', '[/color]')" :title="c.name"
                    class="h-6 w-6 rounded-full ring-2 ring-white transition hover:scale-110 hover:ring-slate-300" :style="'background:' + c.hex"></button>
        </template>
        <label class="relative h-6 w-6 cursor-pointer overflow-hidden rounded-full ring-2 ring-white hover:ring-slate-300" title="لون تاني"
               style="background: conic-gradient(red, yellow, lime, cyan, blue, magenta, red);">
            <input type="color" x-model="custom" @mousedown="remember()" @change="wrap('[color=' + custom + ']', '[/color]', true)" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
        </label>
        <span class="mx-1 h-5 w-px bg-slate-300"></span>
        <button type="button" @mousedown.prevent @click="wrap('[b]', '[/b]')" class="btn-ghost btn-sm font-black" title="عريض">B</button>
        <button type="button" @mousedown.prevent @click="indent(4)" class="btn-ghost btn-sm" title="زوّد المسافة أول السطور المحددة">⇥ إزاحة</button>
        <button type="button" @mousedown.prevent @click="indent(-4)" class="btn-ghost btn-sm" title="قلّل المسافة">⇤</button>
        <span class="mx-1 h-5 w-px bg-slate-300"></span>
        <button type="button" @mousedown.prevent @click="clearFormat()" class="btn-ghost btn-sm text-slate-500" title="يشيل الألوان والعريض من الجزء المحدد (أو من النص كله لو مفيش تحديد)">✕ مسح التنسيق</button>
    </div>

    <textarea x-ref="text" name="{{ $name }}" x-model="value" rows="5" class="input leading-relaxed" :dir="lang === 'ar' ? 'rtl' : 'ltr'"
              @keydown.tab.prevent="indent($event.shiftKey ? -4 : 4)" required></textarea>

    <div>
        <p class="mb-1 text-xs font-semibold text-slate-500">شكله في الامتحان:</p>
        <div class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-3 text-[15px] font-semibold leading-relaxed text-slate-900"
             :dir="lang === 'ar' ? 'rtl' : 'ltr'" x-html="render(value) || '<span class=&quot;text-slate-400&quot;>—</span>'"></div>
    </div>
    <p class="text-xs text-slate-500">حدد جزء من النص ودوس على لون. المسافات اللي بتكتبها أول السطر بتطلع زي ما هي (وزرار Tab بيعمل إزاحة). لأسئلة أكمل استخدم ____ مكان الفراغ.</p>
</div>

@once
    @push('scripts')
        <script>
            window.richEditor = (initial) => ({
                value: initial || '',
                custom: '#dc2626',
                saved: null,
                colors: [
                    { hex: '#dc2626', name: 'أحمر' }, { hex: '#1d4ed8', name: 'أزرق' }, { hex: '#15803d', name: 'أخضر' },
                    { hex: '#c2410c', name: 'برتقالي' }, { hex: '#7c3aed', name: 'بنفسجي' }, { hex: '#111827', name: 'أسود' },
                ],
                remember() { const t = this.$refs.text; this.saved = [t.selectionStart, t.selectionEnd]; },
                sel(useSaved) {
                    const t = this.$refs.text;
                    return useSaved && this.saved ? this.saved : [t.selectionStart, t.selectionEnd];
                },
                set(text, start, end) {
                    this.value = text;
                    this.$nextTick(() => { const t = this.$refs.text; t.focus(); t.setSelectionRange(start, end); });
                },
                wrap(open, close, useSaved = false) {
                    let [s, e] = this.sel(useSaved);
                    if (s === e) { alert('حدد الجزء اللي عاوز تنسّقه الأول.'); return; }
                    const v = this.value;
                    // ما نلوّنش المسافات/السطر الجديد اللي على الأطراف
                    while (s < e && /\s/.test(v[s])) s++;
                    while (e > s && /\s/.test(v[e - 1])) e--;
                    let inner = v.slice(s, e);
                    if (open.startsWith('[color=')) inner = inner.replace(/\[\/?color(=[^\]]*)?\]/g, ''); // لون جديد بيستبدل القديم
                    this.set(v.slice(0, s) + open + inner + close + v.slice(e), s, s + open.length + inner.length + close.length);
                },
                indent(n) {
                    const v = this.value;
                    let [s, e] = this.sel(false);
                    const lineStart = v.lastIndexOf('\n', s - 1) + 1;
                    let lineEnd = v.indexOf('\n', e > s && v[e - 1] === '\n' ? e - 1 : e);
                    if (lineEnd === -1) lineEnd = v.length;
                    const block = v.slice(lineStart, lineEnd).split('\n').map(l =>
                        n > 0 ? ' '.repeat(n) + l : l.replace(new RegExp('^ {1,' + (-n) + '}'), '')).join('\n');
                    this.set(v.slice(0, lineStart) + block + v.slice(lineEnd), lineStart, lineStart + block.length);
                },
                clearFormat() {
                    const [s, e] = this.sel(false);
                    const strip = (x) => x.replace(/\[\/?(?:b|color(?:=[^\]]*)?)\]/g, '');
                    if (s === e) {
                        if (confirm('مفيش تحديد. تشيل التنسيق من النص كله؟')) this.set(strip(this.value), 0, 0);
                        return;
                    }
                    const inner = strip(this.value.slice(s, e));
                    this.set(this.value.slice(0, s) + inner + this.value.slice(e), s, s + inner.length);
                },
                // نفس قواعد App\Support\RichText::render
                render(text) {
                    let h = (text || '').replace(/\r\n?/g, '\n')
                        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                    let before;
                    do {
                        before = h;
                        h = h.replace(/\[color=(#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?)\]((?:(?!\[color=)(?!\[\/color\])[\s\S])*?)\[\/color\]/g, '<span style="color: $1;">$2</span>');
                        h = h.replace(/\[b\]((?:(?!\[b\])(?!\[\/b\])[\s\S])*?)\[\/b\]/g, '<b>$1</b>');
                    } while (h !== before);
                    h = h.replace(/\[\/?(?:b|color(?:=[^\]]*)?)\]/g, '');
                    return h.split('\n').map(l => {
                        l = l.replace(/\t/g, '    ').replace(/^ +/, m => '&nbsp;'.repeat(m.length));
                        return l.replace(/ {2,}/g, m => ' ' + '&nbsp;'.repeat(m.length - 1));
                    }).join('<br>');
                },
            });
        </script>
    @endpush
@endonce
