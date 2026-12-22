// قص رسومات الأسئلة من ملف الـ PDF الأصلي داخل المتصفح باستخدام pdf.js
// (لا يحتاج أي برامج على الخادم مثل Imagick أو Poppler)

let pdfjsPromise = null;
const docs = new Map();

async function pdfjs() {
    if (!pdfjsPromise) {
        pdfjsPromise = (async () => {
            const lib = await import('pdfjs-dist');
            const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
            lib.GlobalWorkerOptions.workerSrc = worker.default;
            return lib;
        })();
    }
    return pdfjsPromise;
}

export async function loadPdf(url) {
    if (!docs.has(url)) {
        const base = (document.querySelector('meta[name="pdfjs-base"]')?.content || '/vendor/pdfjs').replace(/\/$/, '');
        docs.set(url, pdfjs().then((lib) => lib.getDocument({
            url,
            // تحميل الملف في طلب واحد: سيرفر artisan serve يخدم طلب واحد في المرة،
            // وتقسيم الملف لأجزاء كان بيعمل مئات الطلبات ويوقف الموقع
            disableRange: true,
            disableStream: true,
            disableAutoFetch: true,
            cMapUrl: base + '/cmaps/',
            cMapPacked: true,
            standardFontDataUrl: base + '/standard_fonts/',
        }).promise));
    }
    return docs.get(url);
}

/** يرسم صفحة على canvas بعرض محدد بالبكسل */
export async function renderPage(doc, pageNum, canvas, targetWidth) {
    const page = await doc.getPage(Math.min(Math.max(1, pageNum), doc.numPages));
    const base = page.getViewport({ scale: 1 });
    const viewport = page.getViewport({ scale: targetWidth / base.width });
    canvas.width = Math.floor(viewport.width);
    canvas.height = Math.floor(viewport.height);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    await page.render({ canvas, canvasContext: ctx, viewport }).promise;
    return { width: canvas.width, height: canvas.height, aspect: base.height / base.width };
}

/** box من Gemini: [ymin, xmin, ymax, xmax] من 0 إلى 1000 → مستطيل نسبي مع هامش بسيط */
export function boxToRect(box, pad = 0.015) {
    if (!Array.isArray(box) || box.length !== 4) return null;
    const [y1, x1, y2, x2] = box.map((v) => v / 1000);
    return {
        x1: Math.max(0, x1 - pad), y1: Math.max(0, y1 - pad),
        x2: Math.min(1, x2 + pad), y2: Math.min(1, y2 + pad),
    };
}

// ===== إزالة العلامة المائية =====
// العلامة المائية عادةً لون فاتح أو ملوّن شفاف (أحمر/أزرق/رمادي فاتح)، والمحتوى (كلام، خطوط، جداول) غامق.
// أي بكسل أفتح قنواته (max of r,g,b) فوق الحد يبقى أبيض، والغامق يفضل زي ما هو.
// المنطقة بين (الحد - 25) والحد بتتمزج تدريجياً عشان حواف الحروف تفضل ناعمة.
export const WATERMARK_DEFAULT = 175;

export function watermarkPrefs() {
    try {
        const p = JSON.parse(localStorage.getItem('figure-watermark') || '{}');
        return { clean: p.clean !== false, strength: Number(p.strength) || WATERMARK_DEFAULT };
    } catch {
        return { clean: true, strength: WATERMARK_DEFAULT };
    }
}

function saveWatermarkPrefs(clean, strength) {
    try { localStorage.setItem('figure-watermark', JSON.stringify({ clean, strength })); } catch { /* ignore */ }
}

/** ينظف الـ canvas في مكانه. strength: 120 (أقوى، يمسح أكتر) → 230 (أخف) */
export function removeWatermark(canvas, strength = WATERMARK_DEFAULT) {
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const d = img.data;
    for (let i = 0; i < d.length; i += 4) {
        const r = d[i], g = d[i + 1], b = d[i + 2];
        const max = Math.max(r, g, b), min = Math.min(r, g, b);
        // بكسل ملوّن = علامة مائية، أو كلام غامق العلامة معدّية فوقه.
        // الكلام تحت علامة حمراء بيبقى مثلاً (152,82,44): أعلى قناة فيه أغمق بوضوح من العلامة لوحدها (240,160,160)،
        // فبنحكم على الملوّن بأعلى قناة وبحد أعلى، وعلى الرمادي بالإضاءة العادية.
        const colored = max - min > 45;
        const v = colored ? max : 0.299 * r + 0.587 * g + 0.114 * b;
        const hi = colored ? strength + 45 : strength;
        const lo = hi - (colored ? 15 : 30);
        let ink;
        if (v >= hi) {
            ink = 255;
        } else {
            // الكلام اللي بيفضل يرجع أسود/رمادي (من غير لون العلامة)
            ink = colored ? (v / lo) * 90 : v;
            if (v > lo) ink += (255 - ink) * ((v - lo) / (hi - lo)); // حواف ناعمة
        }
        d[i] = d[i + 1] = d[i + 2] = Math.min(255, ink);
        d[i + 3] = 255;
    }
    ctx.putImageData(img, 0, 0);
    return canvas;
}

/**
 * يشيل خلفية الصورة (لون التعبئة الفاتح جوه الإطار + الأبيض حواليه) ويخليها شفافة،
 * والبوردر والأيقونات والكلام (الأغمق أو الأشبع) بيفضلوا زي ما هم.
 */
export function removeBackground(canvas) {
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const d = img.data;
    // أكتر لون فاتح متكرر (غير الأبيض) = لون التعبئة
    const counts = new Map();
    for (let i = 0; i < d.length; i += 16) {
        const r = d[i], g = d[i + 1], b = d[i + 2];
        if (0.299 * r + 0.587 * g + 0.114 * b < 200 || (r > 248 && g > 248 && b > 248)) continue;
        const k = (r >> 3) << 10 | (g >> 3) << 5 | (b >> 3);
        counts.set(k, (counts.get(k) || 0) + 1);
    }
    let bg = [255, 255, 255], best = 0;
    for (const [k, n] of counts) {
        if (n > best) { best = n; bg = [((k >> 10) & 31) * 8 + 4, ((k >> 5) & 31) * 8 + 4, (k & 31) * 8 + 4]; }
    }
    const dist = (r, g, b, c) => Math.sqrt((r - c[0]) ** 2 + (g - c[1]) ** 2 + (b - c[2]) ** 2);
    for (let i = 0; i < d.length; i += 4) {
        const m = Math.min(dist(d[i], d[i + 1], d[i + 2], bg), dist(d[i], d[i + 1], d[i + 2], [255, 255, 255]));
        if (m < 22) d[i + 3] = 0;
        else if (m < 45) d[i + 3] = Math.round(((m - 22) / 23) * 255); // حواف ناعمة
    }
    ctx.putImageData(img, 0, 0);
    return canvas;
}

/**
 * بعد شيل الخلفية: لو الصورة جوه إطار (بوردر)، يقص على الإطار بالظبط ويشيل أي حاجة دخلت من بره
 * (زي جزء من عنوان الدرس فوقه). الإطار = عمودين جانبيين طوال متصلين + أقرب صف تحتهم/فوقهم مغطي العرض.
 */
export function trimToFrame(canvas) {
    const W = canvas.width, H = canvas.height;
    const a = canvas.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, W, H).data;
    const solid = (x, y) => a[(y * W + x) * 4 + 3] > 128;
    const tall = [];
    for (let x = 0; x < W; x++) {
        let run = 0, best = 0, start = 0, bs = 0;
        for (let y = 0; y < H; y++) {
            if (solid(x, y)) { if (!run) start = y; run++; if (run > best) { best = run; bs = start; } } else run = 0;
        }
        if (best > H * 0.4) tall.push({ x, y1: bs, y2: bs + best - 1 });
    }
    canvas.frame = null;
    if (tall.length < 2) return canvas;
    let L = tall[0].x, R = tall[tall.length - 1].x;
    if (R - L < W * 0.3) return canvas;
    const cover = (y) => { let n = 0; for (let x = L; x <= R; x++) n += solid(x, y) ? 1 : 0; return n / (R - L + 1); };
    let top = Math.min(...tall.map((t) => t.y1)), bottom = Math.max(...tall.map((t) => t.y2));
    const reach = Math.round(H * 0.15);
    let topOk = false, bottomOk = false;
    for (let y = top, lim = Math.max(0, top - reach); y >= lim; y--) if (cover(y) > 0.6) { top = y; topOk = true; break; }
    for (let y = bottom, lim = Math.min(H - 1, bottom + reach); y <= lim; y++) if (cover(y) > 0.6) { bottom = y; bottomOk = true; break; }
    // الإطار مقفول من فوق/تحت جوه القصة؟ لو لأ يبقى القصة قصيرة ولازم تتوسع
    canvas.frame = { topOpen: !topOk || top < 2, bottomOpen: !bottomOk || bottom > H - 3 };
    if (canvas.frame.topOpen || canvas.frame.bottomOpen) return canvas;
    // خط أو حافة من بره جنب الإطار (بينهم عمود فاضي): خد أعرض جزء متصل بس
    let segs = [], s = null;
    for (let x = L; x <= R; x++) {
        let any = false;
        for (let y = top; y <= bottom && !any; y += 2) any = solid(x, y);
        if (any && s === null) s = x;
        if (!any && s !== null) { segs.push([s, x - 1]); s = null; }
    }
    if (s !== null) segs.push([s, R]);
    if (segs.length > 1) [L, R] = segs.reduce((a, b) => (b[1] - b[0] > a[1] - a[0] ? b : a));

    const m = 3, x1 = Math.max(0, L - m), y1 = Math.max(0, top - m);
    const w = Math.min(W, R + m + 1) - x1, h = Math.min(H, bottom + m + 1) - y1;
    if (w >= W - 2 && h >= H - 2) return canvas;
    const out = document.createElement('canvas');
    out.width = w;
    out.height = h;
    out.getContext('2d').drawImage(canvas, x1, y1, w, h, 0, 0, w, h);
    out.frame = canvas.frame;
    return out;
}

/** يقص مستطيلاً نسبياً من الصفحة بدقة عالية ويرجّع PNG كـ data URL */
export async function cropToDataUrl(pdfUrl, pageNum, rect, opts = {}) {
    const { targetWidth = 2200, clean = false, strength = WATERMARK_DEFAULT, noBackground = false } = opts;
    const doc = await loadPdf(pdfUrl);
    const full = document.createElement('canvas');
    await renderPage(doc, pageNum, full, targetWidth);
    if (noBackground) {
        // صور المذكرات: شيل الخلفية واقطع على الإطار، ولو الإطار ناقص من فوق/تحت وسّع القصة وجرّب تاني
        let r = { ...rect }, best = null;
        for (let i = 0; i < 5; i++) {
            const piece = trimToFrame(removeBackground(cutRect(full, r, clean, strength)));
            best = piece;
            const f = piece.frame;
            if (!f || (!f.topOpen && !f.bottomOpen)) break;
            if (f.topOpen) r.y1 = Math.max(0, r.y1 - 0.025);
            if (f.bottomOpen) r.y2 = Math.min(1, r.y2 + 0.025);
        }
        return best.toDataURL('image/png');
    }
    return cutRect(full, rect, clean, strength).toDataURL('image/png');
}

function cutRect(full, rect, clean, strength) {
    const sx = Math.round(rect.x1 * full.width), sy = Math.round(rect.y1 * full.height);
    const sw = Math.max(1, Math.round((rect.x2 - rect.x1) * full.width));
    const sh = Math.max(1, Math.round((rect.y2 - rect.y1) * full.height));
    const out = document.createElement('canvas');
    out.width = sw;
    out.height = sh;
    out.getContext('2d').drawImage(full, sx, sy, sw, sh, 0, 0, sw, sh);
    if (clean) removeWatermark(out, strength);
    return out;
}

async function saveFigure(saveUrl, dataUrl) {
    const { data } = await window.axios.post(saveUrl, { data: dataUrl }, { headers: { Accept: 'application/json' } });
    return data.url;
}

export function registerFigureComponents(Alpine) {
    // نافذة قص الرسمة يدوياً
    Alpine.data('figureCropper', () => ({
        show: false, loading: false, saving: false, error: null,
        item: null, page: 1, pages: 1, rect: null, drag: null,
        clean: watermarkPrefs().clean, strength: watermarkPrefs().strength, original: null,

        init() {
            // تغيير الإعداد = معاينة فورية على الصفحة + حفظه للمرات الجاية
            this.$watch('clean', () => this.paint());
            this.$watch('strength', () => this.paint());
        },
        paint() {
            if (!this.original) return;
            const c = this.$refs.canvas;
            c.width = this.original.width;
            c.height = this.original.height;
            c.getContext('2d').drawImage(this.original, 0, 0);
            if (this.clean) removeWatermark(c, Number(this.strength));
            if (this.item?.opts?.noBackground) removeBackground(c);
            if (!this.item?.opts) saveWatermarkPrefs(this.clean, Number(this.strength)); // صور المذكرات ليها إعدادها الخاص
        },

        async open(item) {
            this.item = item;
            this.clean = item.opts?.clean ?? watermarkPrefs().clean;
            this.page = item.page || 1;
            this.rect = boxToRect(item.box) || { x1: 0.1, y1: 0.3, x2: 0.9, y2: 0.6 };
            this.error = null;
            this.show = true;
            await this.$nextTick();
            await this.draw();
        },
        close() {
            this.show = false;
        },
        async draw() {
            this.loading = true;
            try {
                const doc = await loadPdf(this.item.pdf);
                this.pages = doc.numPages;
                this.page = Math.min(Math.max(1, this.page), this.pages);
                const stage = this.$refs.stage;
                const pad = parseFloat(getComputedStyle(stage).paddingLeft) + parseFloat(getComputedStyle(stage).paddingRight);
                const width = Math.floor(Math.min((stage.clientWidth || 800) - pad - 2, 900));
                this.original = document.createElement('canvas');
                await renderPage(doc, this.page, this.original, width * (window.devicePixelRatio || 1));
                this.paint();
                this.$refs.canvas.style.width = width + 'px';
            } catch (e) {
                this.error = 'تعذر فتح ملف الـ PDF: ' + (e?.message || e);
            } finally {
                this.loading = false;
            }
        },
        async go(delta) {
            this.page += delta;
            await this.draw();
        },
        point(e) {
            const r = this.$refs.canvas.getBoundingClientRect();
            return {
                x: Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)),
                y: Math.min(1, Math.max(0, (e.clientY - r.top) / r.height)),
            };
        },
        down(e) {
            e.preventDefault();
            this.drag = this.point(e);
            this.rect = { x1: this.drag.x, y1: this.drag.y, x2: this.drag.x, y2: this.drag.y };
        },
        move(e) {
            if (!this.drag) return;
            const p = this.point(e);
            this.rect = {
                x1: Math.min(this.drag.x, p.x), y1: Math.min(this.drag.y, p.y),
                x2: Math.max(this.drag.x, p.x), y2: Math.max(this.drag.y, p.y),
            };
        },
        up() {
            this.drag = null;
        },
        get rectStyle() {
            if (!this.rect) return 'display:none';
            const r = this.rect;
            return `left:${r.x1 * 100}%;top:${r.y1 * 100}%;width:${(r.x2 - r.x1) * 100}%;height:${(r.y2 - r.y1) * 100}%`;
        },
        get valid() {
            return this.rect && this.rect.x2 - this.rect.x1 > 0.02 && this.rect.y2 - this.rect.y1 > 0.01;
        },
        async save() {
            if (!this.valid) return;
            this.saving = true;
            this.error = null;
            try {
                const url = await saveFigure(this.item.save, await cropToDataUrl(this.item.pdf, this.page, this.rect, { ...(this.item.opts || {}), clean: this.clean, strength: Number(this.strength) }));
                window.dispatchEvent(new CustomEvent('figure-saved', { detail: { id: this.item.id, url } }));
                this.show = false;
            } catch (e) {
                this.error = e.response?.data?.message || 'تعذر حفظ الرسمة.';
            } finally {
                this.saving = false;
            }
        },
    }));

    // قص تلقائي لكل الرسومات التي حدد Gemini مكانها ولم تُقص بعد
    Alpine.data('autoFigures', (items = []) => ({
        items, done: 0, failed: 0, running: false,
        init() {
            if (this.items.length) this.run();
        },
        async run() {
            this.running = true;
            for (const item of this.items) {
                try {
                    // item.opts: صور المذكرات ملونة، فبتتقص من غير مسح العلامة المائية (clean: false)
                    const url = await saveFigure(item.save, await cropToDataUrl(item.pdf, item.page, boxToRect(item.box, item.pad ?? 0.015), { ...watermarkPrefs(), ...(item.opts || {}) }));
                    window.dispatchEvent(new CustomEvent('figure-saved', { detail: { id: item.id, url } }));
                } catch (e) {
                    this.failed++;
                }
                this.done++;
            }
            this.running = false;
        },
    }));
}
