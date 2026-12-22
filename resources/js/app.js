import './bootstrap';
import Alpine from 'alpinejs';
import Sortable from 'sortablejs';
import { registerFigureComponents } from './figures';

window.Sortable = Sortable;
registerFigureComponents(Alpine);

// رفع الملفات بالسحب والإفلات
Alpine.data('uploader', () => ({
    files: [],
    dragging: false,
    add(list) {
        const pdfs = [...list].filter((f) => f.type === 'application/pdf' || f.name.toLowerCase().endsWith('.pdf'));
        this.files = [...this.files, ...pdfs].slice(0, 10);
        this.sync();
    },
    remove(i) {
        this.files.splice(i, 1);
        this.sync();
    },
    sync() {
        const dt = new DataTransfer();
        this.files.forEach((f) => dt.items.add(f));
        this.$refs.input.files = dt.files;
    },
    size(bytes) {
        return bytes > 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.round(bytes / 1024) + ' KB';
    },
}));

// استخراج الأسئلة بـ Gemini
// الاستخراج يعمل في الخلفية على الخادم، والصفحة تسأل عن حالته كل 3 ثواني
Alpine.data('extractor', (url, statusUrl, autostart = false, processing = false, startedAgo = 0, steps = null) => ({
    running: false,
    error: null,
    elapsed: 0,
    timer: null,
    poller: null,
    steps: steps || ['قراءة صفحات الملف', 'التعرف على النصوص (OCR)', 'تحديد الأسئلة وأنواعها', 'تنظيم الخيارات والإجابات'],
    init() {
        if (processing) this.watch(startedAgo); // استخراج شغال بالفعل (مثلاً بعد تحديث الصفحة)
        else if (autostart) this.run();
    },
    get step() {
        return Math.min(this.steps.length - 1, Math.floor(this.elapsed / 12));
    },
    async run() {
        this.error = null;
        try {
            const { data } = await window.axios.post(url, { replace: true }, { timeout: 60000 });
            this.handle(data, 0);
        } catch (e) {
            this.fail(e);
        }
    },
    watch(from = 0) {
        this.running = true;
        this.elapsed = from;
        clearInterval(this.timer);
        clearInterval(this.poller);
        this.timer = setInterval(() => this.elapsed++, 1000);
        this.poller = setInterval(() => this.check(), 3000);
    },
    async check() {
        try {
            const { data } = await window.axios.get(statusUrl, { timeout: 20000 });
            this.handle(data);
        } catch (e) {
            if (e.response) this.fail(e); // خطأ حقيقي؛ أما انقطاع الشبكة فنعيد المحاولة في الدورة التالية
        }
    },
    handle(data, from) {
        if (data.status === 'done') {
            this.stop();
            window.location.href = window.location.pathname + '?extracted=' + data.count;
        } else if (data.status === 'processing') {
            if (!this.poller) this.watch(from ?? data.elapsed ?? 0);
        }
    },
    fail(e) {
        this.stop();
        this.error = e.response?.data?.message || 'تعذر الاتصال بالخادم. تأكد إن السيرفر شغال وحدّث الصفحة.';
    },
    stop() {
        this.running = false;
        clearInterval(this.timer);
        clearInterval(this.poller);
        this.poller = null;
    },
}));

// اختيار الأسئلة
// التحديد محفوظ في المتصفح (sessionStorage)، فبيفضل وأنت بتتنقل بين الصفحات أو تغيّر الفلاتر،
// ويتمسح بعد الإضافة للامتحان أو الحذف أو زرار "إلغاء".
const SELECTION_KEY = 'question-selection';
const readSelection = () => {
    try {
        return (JSON.parse(sessionStorage.getItem(SELECTION_KEY)) || []).map(Number).filter(Boolean);
    } catch {
        return [];
    }
};

Alpine.data('picker', (allIds = []) => ({
    selected: readSelection(),
    allIds,
    init() {
        this.$watch('selected', (v) => sessionStorage.setItem(SELECTION_KEY, JSON.stringify(v)));
        // بعد إرسال نموذج (إضافة للامتحان / حذف) نمسح التحديد
        this.$el.addEventListener('submit', () => sessionStorage.removeItem(SELECTION_KEY));
    },
    get allSelected() {
        return this.allIds.length > 0 && this.allIds.every((id) => this.selected.includes(id));
    },
    // كام سؤال مختار من صفحات تانية (مش ظاهرين هنا)
    get elsewhere() {
        return this.selected.filter((id) => !this.allIds.includes(id)).length;
    },
    toggleAll() {
        // يحدد/يلغي أسئلة الصفحة دي بس، ويسيب المختار من الصفحات التانية
        this.selected = this.allSelected
            ? this.selected.filter((id) => !this.allIds.includes(id))
            : [...new Set([...this.selected, ...this.allIds])];
    },
    clear() {
        this.selected = [];
    },
}));

// ترتيب أسئلة الامتحان بالسحب
Alpine.data('examBuilder', () => ({
    total: 0,
    init() {
        Sortable.create(this.$refs.list, {
            handle: '.drag-handle',
            animation: 160,
            ghostClass: 'opacity-40',
            onEnd: () => this.renumber(),
        });
        this.renumber();
        this.$refs.list.addEventListener('input', () => this.computeTotal());
    },
    renumber() {
        this.$refs.list.querySelectorAll('[data-index]').forEach((el, i) => (el.textContent = i + 1));
        this.computeTotal();
    },
    computeTotal() {
        this.total = [...this.$refs.list.querySelectorAll('input[data-mark]')]
            .reduce((s, el) => s + (parseFloat(el.value) || 0), 0);
    },
    fillMarks(value) {
        this.$refs.list.querySelectorAll('input[data-mark]').forEach((el) => (el.value = value));
        this.computeTotal();
    },
}));

window.Alpine = Alpine;
Alpine.start();
