<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * يستخرج الأسئلة من ملف PDF (نصي أو ممسوح ضوئياً) باستخدام Gemini.
 * Gemini يقرأ الـ PDF كصور + نص، لذلك يعمل مع الملفات الممسوحة بدون OCR منفصل.
 */
class GeminiQuestionExtractor
{
    private const INLINE_LIMIT = 15 * 1024 * 1024; // أكبر من كده يُرفع عبر File API

    public function __construct(
        private ?string $apiKey = null,
        private ?string $model = null,
        private ?string $baseUrl = null,
        private ?int $pagesPerChunk = null,
        private ?int $timeout = null,
    ) {
        $this->apiKey ??= config('services.gemini.key');
        $this->model ??= config('services.gemini.model');
        $this->baseUrl = rtrim($this->baseUrl ?? config('services.gemini.base_url'), '/');
        $this->pagesPerChunk ??= max(1, (int) config('services.gemini.pages_per_chunk'));
        $this->timeout ??= (int) config('services.gemini.timeout');
    }

    /**
     * @return array<int, array<string, mixed>> قائمة الأسئلة
     */
    public function extract(string $pdfPath, ?int $pageCount = null): array
    {
        if (blank($this->apiKey)) {
            throw new RuntimeException('مفتاح Gemini غير مضبوط. أضف GEMINI_API_KEY في ملف .env');
        }
        if (! is_file($pdfPath)) {
            throw new RuntimeException('ملف الـ PDF غير موجود على الخادم.');
        }

        $filePart = $this->filePart($pdfPath);

        // ملف صغير أو عدد صفحات غير معروف → طلب واحد
        if (! $pageCount || $pageCount <= $this->pagesPerChunk) {
            return $this->request($filePart, null, null);
        }

        $questions = [];
        for ($from = 1; $from <= $pageCount; $from += $this->pagesPerChunk) {
            $to = min($pageCount, $from + $this->pagesPerChunk - 1);
            array_push($questions, ...$this->request($filePart, $from, $to));
        }

        return $questions;
    }

    public const NOTE_BLOCK_TYPES = ['unit', 'lesson', 'heading', 'paragraph', 'bullets', 'numbered', 'table', 'note', 'flow', 'cards', 'image'];

    /**
     * يطلّع محتوى مذكرة/ملخص كامل منظم (عناوين، فقرات، نقاط، جداول، ملاحظات) عشان نعيد تنسيقه بالهوية.
     *
     * @return array{title: string, subtitle: ?string, language: string, blocks: array<int, array<string, mixed>>}
     */
    public function noteContent(string $pdfPath, ?int $pageCount = null): array
    {
        if (blank($this->apiKey)) {
            throw new RuntimeException('مفتاح Gemini غير مضبوط. أضف GEMINI_API_KEY في ملف .env');
        }
        if (! is_file($pdfPath)) {
            throw new RuntimeException('ملف الـ PDF غير موجود على الخادم.');
        }

        $filePart = $this->filePart($pdfPath);
        $ranges = (! $pageCount || $pageCount <= $this->pagesPerChunk)
            ? [[null, null]]
            : array_map(fn ($from) => [$from, min($pageCount, $from + $this->pagesPerChunk - 1)], range(1, $pageCount, $this->pagesPerChunk));

        $result = ['title' => '', 'subtitle' => null, 'language' => 'en', 'blocks' => []];
        foreach ($ranges as $i => [$from, $to]) {
            $data = $this->jsonRequest($filePart, $this->notePrompt($from, $to), $this->noteSchema());
            if ($i === 0) {
                $result['title'] = trim((string) ($data['title'] ?? ''));
                $result['subtitle'] = filled($data['subtitle'] ?? null) ? trim((string) $data['subtitle']) : null;
                $result['language'] = ($data['language'] ?? null) === 'ar' ? 'ar' : 'en';
            }
            foreach ((array) ($data['blocks'] ?? []) as $block) {
                if ($block = $this->normalizeNoteBlock($block)) {
                    $result['blocks'][] = $block;
                }
            }
        }

        if (! $result['blocks']) {
            throw new RuntimeException('Gemini ما لقاش محتوى في الملف.');
        }

        return $result;
    }

    /** طلب يرجع JSON حسب schema (مع إنقاذ الرد المقطوع لو أمكن) */
    private function jsonRequest(array $filePart, string $prompt, array $schema): array
    {
        $response = $this->generate([
            'contents' => [['role' => 'user', 'parts' => [$filePart, ['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 65536,
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ],
        ]);

        $candidate = $response->json('candidates.0');
        $text = collect($candidate['content']['parts'] ?? [])->pluck('text')->implode('');
        if ($text === '') {
            $reason = $candidate['finishReason'] ?? $response->json('promptFeedback.blockReason') ?? 'UNKNOWN';
            throw new RuntimeException("Gemini لم يرجع نتيجة (السبب: {$reason}).");
        }

        $data = json_decode($text, true);
        if (! is_array($data)) {
            $data = $this->salvageJson($text);
        }
        if (! is_array($data)) {
            $hint = ($candidate['finishReason'] ?? '') === 'MAX_TOKENS' ? ' الرد طويل جداً، قلّل GEMINI_PAGES_PER_CHUNK في .env.' : '';
            throw new RuntimeException('تعذر قراءة رد Gemini كـ JSON.'.$hint);
        }

        return $data;
    }

    private function normalizeNoteBlock(mixed $b): ?array
    {
        if (! is_array($b) || ! in_array($b['type'] ?? null, self::NOTE_BLOCK_TYPES, true)) {
            return null;
        }
        $clean = fn ($s) => trim(preg_replace('/[ \t]+/u', ' ', (string) $s));
        $items = array_values(array_filter(array_map($clean, (array) ($b['items'] ?? [])), fn ($s) => $s !== ''));
        $rows = array_values(array_filter(array_map(
            fn ($r) => array_map($clean, array_values((array) $r)),
            (array) ($b['rows'] ?? [])
        ), fn ($r) => implode('', $r) !== ''));
        if ($rows) {
            $cols = max(array_map('count', $rows));
            $rows = array_map(fn ($r) => array_pad($r, $cols, ''), $rows);
        }

        $block = array_filter([
            'type' => $b['type'],
            'text' => $clean($b['text'] ?? ''),
            'tag' => $clean($b['tag'] ?? ''),
            'label' => $clean($b['label'] ?? ''),
            'items' => $items,
            'rows' => $rows,
        ], fn ($v) => $v !== '' && $v !== []);

        if ($block['type'] === 'image') {
            // صورة/رسمة: مكانها في الصفحة، والموقع بيقصها من الملف الأصلي بعدين
            $box = $this->normalizeBox($b['box'] ?? null);
            $page = (int) ($b['page'] ?? 0);
            if (! $box || $page < 1) {
                return null;
            }

            return ['type' => 'image', 'page' => $page, 'box' => $box] + array_intersect_key($block, ['text' => 1]);
        }

        $hasBody = match ($block['type']) {
            'bullets', 'numbered', 'flow' => isset($block['items']) || isset($block['text']),
            'table', 'cards' => isset($block['rows']),
            default => isset($block['text']),
        };

        return $hasBody ? $block : null;
    }

    private function notePrompt(?int $from, ?int $to): string
    {
        $range = $from
            ? "اقرأ فقط الصفحات من {$from} إلى {$to} (ترقيم الصفحات حسب ترتيبها في الملف بدءاً من 1) وتجاهل باقي الصفحات تماماً."
            : 'اقرأ كل صفحات الملف.';

        return <<<PROMPT
الملف المرفق مذكرة أو ملخص دروس أو ورقة شرح (ممكن يكون PDF نصي أو صور ممسوحة ضوئياً؛ اقرأ الصور بدقة كـ OCR).
المطلوب إعادة كتابة محتواه كاملاً بشكل منظم عشان نعيد تنسيقه ونطبعه بتصميم أحلى. {$range}

القواعد:
1. انقل كل المحتوى كما هو حرفياً بلغته الأصلية، بدون ترجمة ولا تلخيص ولا حذف ولا إضافة معلومات من عندك. صحح أخطاء الـ OCR الواضحة فقط.
2. تجاهل رؤوس وتذييلات الصفحات المتكررة وأرقام الصفحات واسم المعد المتكرر في كل صفحة.
3. title = العنوان الرئيسي للمذكرة، subtitle = السطر الوصفي تحته إن وجد (مثل اسم المادة والصف والترم واسم المعد). لا تكررهم داخل blocks.
4. language = ar لو المحتوى الأساسي عربي، وإلا en.
5. blocks بالترتيب كما في الملف، وكل block نوعه type:
   - unit: عنوان وحدة أو باب كبير. text = اسم الوحدة، tag = السطر الصغير فوقه إن وجد (مثل "UNIT 1 (LESSONS 1 – 6)").
   - lesson: عنوان درس. text = اسم الدرس، tag = الشارة الصغيرة جنبه إن وجدت (مثل "UNIT 1 • L2").
   - heading: عنوان فرعي داخل الدرس.
   - paragraph: فقرة. لو بتبدأ بكلمة مفتاحية متبوعة بنقطتين (مثل "Core Concept:") ضعها في label واكتب الباقي في text.
   - bullets: نقاط غير مرقمة في items. numbered: خطوات أو نقاط مرقمة في items بدون الأرقام.
   - table: جدول. rows = كل صفوف الجدول، والصف الأول هو صف العناوين. كل خلية نص، ولو الخلية فيها أكثر من سطر أو نقطة افصل بينها بـ " • ".
   - note: ملاحظة أو تنبيه مميز (مثل "Exam Alert:" أو "Golden Rules:" أو "Key Reminder:" أو "ملحوظة:"). label = الكلمة المميزة بدون النقطتين، text = الباقي.
   - flow: تسلسل أو دورة بأسهم (مثل "Input → Processing → Output"). label = العنوان إن وجد، items = الخطوات بالترتيب بدون الأسهم.
   - cards: رسمة عبارة عن صناديق/بطاقات جنب بعض فيها كلام (مثل مراحل أو خطوات "STAGE 1 … STAGE 5" أو أنواع أو مقارنات في مربعات). label = عنوانها لو موجود، rows = بطاقة في كل صف بالشكل [الشارة الصغيرة فوقها مثل "STAGE 1" أو فاضي, العنوان, الشرح تحته]. انقل كل الكلام اللي جواها.
   - image: صورة حقيقية أو أيقونات أو رسمة توضيحية مرسومة (فيها أشكال وأيقونات، مثل صندوق "ACCESSORIES" فيه رسمة فلاشة وراوتر). ضعها مكانها في الترتيب (بعد المحتوى اللي بتوضحه).
     ممنوع تستخدم image لأي رسمة أغلبها كلام (مراحل، خطوات، مربعات فيها نص، جداول) — دي اكتبها cards أو flow أو table أو bullets. وممنوع box الصورة يحتوي على عنوان أو فقرة أو جدول من الملف أو يكون بعرض الصفحة كلها. page = رقم صفحتها في الملف بدءاً من 1، box = حدود الصورة بإطارها وعنوانها الصغير جواها [ymin, xmin, ymax, xmax] كأعداد صحيحة من 0 إلى 1000 نسبةً لأبعاد الصفحة، بدون أي نص من خارجها. text = عنوانها لو مكتوب فوقها أو تحتها بره الإطار (وإلا فاضي). تجاهل اللوجوهات والزخارف وخلفيات الصفحة والعلامة المائية.
6. داخل أي نص: ضع الكلمات المكتوبة بخط عريض (bold) أو المهمة بين ** ** مثل **radar**.
7. لا تضع أي محتوى مرتين.
PROMPT;
    }

    private function noteSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'title' => ['type' => 'STRING'],
                'subtitle' => ['type' => 'STRING'],
                'language' => ['type' => 'STRING', 'enum' => ['ar', 'en']],
                'blocks' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'type' => ['type' => 'STRING', 'enum' => self::NOTE_BLOCK_TYPES],
                            'tag' => ['type' => 'STRING'],
                            'label' => ['type' => 'STRING'],
                            'text' => ['type' => 'STRING'],
                            'items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                            'rows' => ['type' => 'ARRAY', 'items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']]],
                            'page' => ['type' => 'INTEGER'],
                            'box' => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']],
                        ],
                        'required' => ['type'],
                        'propertyOrdering' => ['type', 'tag', 'label', 'text', 'items', 'rows', 'page', 'box'],
                    ],
                ],
            ],
            'required' => ['blocks'],
            'propertyOrdering' => ['title', 'subtitle', 'language', 'blocks'],
        ];
    }

    /**
     * يحوّل صورة رسمة (جدول) لجدول منظم. يرجع null لو الصورة مش جدول.
     */
    public function tableFromImage(string $imagePath): ?array
    {
        if (blank($this->apiKey)) {
            throw new RuntimeException('مفتاح Gemini غير مضبوط. أضف GEMINI_API_KEY في ملف .env');
        }
        if (! is_file($imagePath)) {
            throw new RuntimeException('صورة الرسمة غير موجودة.');
        }
        $mime = (getimagesize($imagePath)['mime'] ?? 'image/png');

        $response = $this->generate([
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode(file_get_contents($imagePath))]],
                    ['text' => 'الصورة مقصوصة من ورقة امتحان. إذا كانت تحتوي جدولاً فضع is_table = true و'.\App\Support\FigureTable::RULES
                        .' إذا لم تكن جدولاً (رسم أو شكل أو صورة) فضع is_table = false و rows فارغة.'],
                ],
            ]],
            'generationConfig' => [
                'temperature' => 0,
                'maxOutputTokens' => 8192,
                'responseMimeType' => 'application/json',
                'responseSchema' => \App\Support\FigureTable::schema(),
            ],
        ]);

        $text = collect($response->json('candidates.0.content.parts') ?? [])->pluck('text')->implode('');
        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw new RuntimeException('تعذر قراءة رد Gemini.');
        }

        return \App\Support\FigureTable::normalize($data);
    }

    /** يجهز جزء الملف: inline للملفات الصغيرة أو File API للكبيرة */
    private function filePart(string $path): array
    {
        if (filesize($path) <= self::INLINE_LIMIT) {
            return ['inline_data' => [
                'mime_type' => 'application/pdf',
                'data' => base64_encode(file_get_contents($path)),
            ]];
        }

        return ['file_data' => [
            'mime_type' => 'application/pdf',
            'file_uri' => $this->uploadFile($path),
        ]];
    }

    private function uploadFile(string $path): string
    {
        $size = filesize($path);

        $start = $this->http()
            ->withHeaders([
                'X-Goog-Upload-Protocol' => 'resumable',
                'X-Goog-Upload-Command' => 'start',
                'X-Goog-Upload-Header-Content-Length' => (string) $size,
                'X-Goog-Upload-Header-Content-Type' => 'application/pdf',
            ])
            ->post($this->baseUrl.'/upload/v1beta/files', ['file' => ['display_name' => basename($path)]]);

        $uploadUrl = $start->header('X-Goog-Upload-URL');
        if ($start->failed() || ! $uploadUrl) {
            throw new RuntimeException('تعذر بدء رفع الملف إلى Gemini: '.$this->errorMessage($start->json(), $start->status()));
        }

        $upload = $this->http()
            ->withHeaders([
                'X-Goog-Upload-Offset' => '0',
                'X-Goog-Upload-Command' => 'upload, finalize',
            ])
            ->withBody(file_get_contents($path), 'application/pdf')
            ->post($uploadUrl);

        $file = $upload->json('file');
        if ($upload->failed() || empty($file['uri'])) {
            throw new RuntimeException('فشل رفع الملف إلى Gemini: '.$this->errorMessage($upload->json(), $upload->status()));
        }

        // انتظار تجهيز الملف
        for ($i = 0; $i < 30 && ($file['state'] ?? 'ACTIVE') === 'PROCESSING'; $i++) {
            sleep(2);
            $file = $this->http()->get($this->baseUrl.'/v1beta/'.$file['name'])->json();
        }
        if (($file['state'] ?? 'ACTIVE') === 'FAILED') {
            throw new RuntimeException('Gemini لم يستطع معالجة الملف.');
        }

        return $file['uri'];
    }

    /**
     * يرسل الطلب مع إعادة المحاولة عند الضغط (429/500/503/504) بانتظار متزايد،
     * وإذا استمر الضغط أو الموديل غير متاح ينتقل تلقائياً للموديل البديل التالي.
     */
    /** @var array<string, ?int> */
    private array $exhausted = [];

    private function generate(array $payload): \Illuminate\Http\Client\Response
    {
        $models = array_values(array_unique(array_filter([$this->model, ...(array) config('services.gemini.fallback_models', [])])));
        $retries = max(0, (int) config('services.gemini.retries', 3));
        $lastError = null;
        $quotaWait = &$this->exhausted; // موديلات خلص حدها اليومي => مدة الانتظار (محفوظة بين دفعات نفس الملف)

        foreach ($models as $model) {
            if (array_key_exists($model, $quotaWait)) {
                continue;
            }
            $skipThinking = false;
            for ($attempt = 0; $attempt <= $retries; $attempt++) {
                try {
                    $response = $this->http(false)->post(
                        "{$this->baseUrl}/v1beta/models/{$model}:generateContent",
                        $skipThinking ? $payload : $this->withThinking($payload, $model)
                    );
                } catch (\Illuminate\Http\Client\ConnectionException $e) {
                    $lastError = 'تعذر الاتصال بخوادم Gemini.';
                    $this->backoff($attempt);

                    continue;
                }

                if ($response->successful()) {
                    return $response;
                }

                $status = $response->status();
                $lastError = $this->errorMessage($response->json(), $status);

                if ($status === 429 && ($quota = $this->quotaInfo($response->json() ?? []))) {
                    if ($quota['daily']) {
                        // الحد اليومي خلص: إعادة المحاولة بنفس الموديل تضيّع الوقت → الموديل التالي
                        $quotaWait[$model] = $quota['retry'];

                        continue 2;
                    }
                    // حد الدقيقة: ننتظر المدة اللي Gemini طلبها (بحد أقصى دقيقة)
                    if ($attempt < $retries) {
                        $this->pause(min(60, max(5, $quota['retry'] ?? 20)));
                    }

                    continue;
                }

                if (in_array($status, [429, 500, 502, 503, 504], true)) {
                    if ($attempt < $retries) {
                        $this->backoff($attempt);
                    }

                    continue; // إعادة المحاولة بنفس الموديل
                }

                // الموديل لا يدعم إعداد التفكير → نعيد بدونه
                if ($status === 400 && ! $skipThinking && stripos($lastError, 'thinking') !== false) {
                    $skipThinking = true;
                    $attempt--;

                    continue;
                }

                if ($status === 404) {
                    continue 2; // الموديل غير متاح → الموديل التالي
                }

                // أخطاء أخرى (مفتاح خاطئ، طلب غير صالح...) لا فائدة من إعادتها
                throw new RuntimeException('خطأ من Gemini: '.$lastError);
            }
        }

        if ($quotaWait && count($quotaWait) === count($models)) {
            $wait = array_filter($quotaWait);
            $when = $wait ? ' يتجدد بعد حوالي '.$this->humanDuration(min($wait)).'.' : ' يتجدد كل يوم.';

            throw new QuotaExceededException(
                'خلص الحد اليومي المجاني لمفتاح Gemini (حوالي 20 طلب في اليوم لكل موديل، والملف الكبير بياخد كذا طلب).'.$when
                .' الحل: استنى لحد ما يتجدد، أو فعّل الدفع (Billing) للمفتاح من Google AI Studio فيبقى الحد أكبر بكتير، أو حط مفتاح تاني في GEMINI_API_KEY.'
            );
        }

        throw new RuntimeException(
            'Gemini عليه ضغط كبير حالياً وكل المحاولات فشلت ('.implode('، ', $models).'). '
            .'جرّب مرة أخرى بعد دقائق. التفاصيل: '.$lastError
        );
    }

    /**
     * يقرأ تفاصيل خطأ 429: هل هو حد يومي (PerDay) أم حد الدقيقة؟ وكم ثانية ننتظر؟
     *
     * @return array{daily: bool, retry: ?int}|null
     */
    private function quotaInfo(array $json): ?array
    {
        $error = $json['error'] ?? [];
        $message = (string) ($error['message'] ?? '');
        $daily = false;
        $isQuota = stripos($message, 'quota') !== false;
        $retry = null;

        foreach ((array) ($error['details'] ?? []) as $detail) {
            $type = (string) ($detail['@type'] ?? '');
            if (str_ends_with($type, 'QuotaFailure')) {
                $isQuota = true;
                foreach ((array) ($detail['violations'] ?? []) as $v) {
                    $daily = $daily || preg_match('/per ?day|PerDay/i', ($v['quotaId'] ?? '').' '.($v['quotaMetric'] ?? ''));
                }
            }
            if (str_ends_with($type, 'RetryInfo') && preg_match('/^([\d.]+)s$/', (string) ($detail['retryDelay'] ?? ''), $m)) {
                $retry = (int) ceil((float) $m[1]);
            }
        }

        if (! $isQuota) {
            return null;
        }
        $daily = $daily || preg_match('/per ?day|daily/i', $message);
        if ($retry === null && preg_match('/retry in (?:(\d+)h)?(?:(\d+)m)?(?:([\d.]+)s)?/i', $message, $m)) {
            $retry = ((int) ($m[1] ?? 0)) * 3600 + ((int) ($m[2] ?? 0)) * 60 + (int) ceil((float) ($m[3] ?? 0));
        }
        // انتظار أطول من ساعة = عملياً حد يومي
        $daily = $daily || ($retry !== null && $retry > 3600);

        return ['daily' => (bool) $daily, 'retry' => $retry ?: null];
    }

    private function humanDuration(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);

        return trim(($h ? $h.' ساعة' : '').($h && $m ? ' و' : '').($m ? $m.' دقيقة' : '')) ?: 'دقيقة';
    }

    private function pause(int $seconds): void
    {
        if (! app()->runningUnitTests()) {
            sleep($seconds);
        }
    }

    /**
     * "التفكير" في موديلات Gemini 3 يبطّئ الاستخراج جداً بدون فائدة (نسخ نص لا استنتاج):
     * في التجربة: الافتراضي 320 ثانية لكل دفعة، و minimal حوالي 19 ثانية بنفس عدد الأسئلة.
     */
    private function withThinking(array $payload, string $model): array
    {
        $level = (string) config('services.gemini.thinking_level', 'minimal');

        if ($level !== '' && $level !== 'default' && preg_match('/gemini-(3|[4-9])|flash-latest|pro-latest/', $model)) {
            $payload['generationConfig']['thinkingConfig'] = ['thinkingLevel' => $level];
        } elseif (str_contains($model, 'gemini-2.5-flash')) {
            $payload['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
        }

        return $payload;
    }

    private function backoff(int $attempt): void
    {
        if (! app()->runningUnitTests()) {
            sleep(min(30, 4 * (2 ** $attempt))); // 4، 8، 16، 30 ثانية
        }
    }

    private function request(array $filePart, ?int $from, ?int $to): array
    {
        $response = $this->generate([
            'contents' => [[
                'role' => 'user',
                'parts' => [$filePart, ['text' => $this->prompt($from, $to)]],
            ]],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 65536,
                'responseMimeType' => 'application/json',
                'responseSchema' => $this->schema(),
            ],
        ]);

        $candidate = $response->json('candidates.0');
        $text = collect($candidate['content']['parts'] ?? [])->pluck('text')->implode('');

        if ($text === '') {
            $reason = $candidate['finishReason'] ?? $response->json('promptFeedback.blockReason') ?? 'UNKNOWN';
            throw new RuntimeException("Gemini لم يرجع نتيجة (السبب: {$reason}).");
        }

        $data = json_decode($text, true);
        if (! is_array($data)) {
            $data = $this->salvageJson($text);
        }
        if (! is_array($data)) {
            $hint = ($candidate['finishReason'] ?? '') === 'MAX_TOKENS'
                ? ' الرد طويل جداً، قلّل GEMINI_PAGES_PER_CHUNK في .env.'
                : '';
            throw new RuntimeException('تعذر قراءة رد Gemini كـ JSON.'.$hint);
        }

        return array_values(array_filter(
            array_map(fn ($q) => $this->normalize($q), $data['questions'] ?? []),
        ));
    }

    /** محاولة إنقاذ JSON مقطوع: نأخذ كل الأسئلة المكتملة فقط */
    private function salvageJson(string $text): ?array
    {
        $pos = strrpos($text, '},');
        while ($pos !== false) {
            $candidate = substr($text, 0, $pos + 1).']}';
            $decoded = json_decode($candidate, true);
            if (is_array($decoded)) {
                return $decoded;
            }
            $pos = strrpos(substr($text, 0, $pos), '},');
        }

        return null;
    }

    private function normalize(mixed $q): ?array
    {
        if (! is_array($q) || blank($q['text'] ?? null)) {
            return null;
        }

        $type = $q['type'] ?? 'other';
        $types = ['mcq', 'true_false', 'fill_blank', 'essay', 'matching', 'other'];
        $options = array_values(array_filter(array_map(
            fn ($o) => trim((string) $o),
            (array) ($q['options'] ?? [])
        ), fn ($o) => $o !== ''));

        return [
            'type' => in_array($type, $types, true) ? $type : 'other',
            'number' => filled($q['number'] ?? null) ? mb_substr((string) $q['number'], 0, 20) : null,
            'text' => trim((string) $q['text']),
            'options' => $options ?: null,
            'answer' => filled($q['answer'] ?? null) ? trim((string) $q['answer']) : null,
            'topic' => filled($q['topic'] ?? null) ? mb_substr(trim((string) $q['topic']), 0, 190) : null,
            'difficulty' => in_array($q['difficulty'] ?? null, ['easy', 'medium', 'hard'], true) ? $q['difficulty'] : null,
            'page' => is_numeric($q['page'] ?? null) ? (int) $q['page'] : null,
            'has_figure' => (bool) ($q['has_figure'] ?? false),
            'figure_box' => $this->normalizeBox($q['figure_box'] ?? null),
            'figure_table' => \App\Support\FigureTable::normalize($q['table'] ?? null),
            'language' => in_array($q['language'] ?? null, ['ar', 'en', 'fr'], true)
                ? $q['language']
                : (preg_match('/\p{Arabic}/u', (string) $q['text']) ? 'ar' : 'en'),
        ];
    }

    /** [ymin, xmin, ymax, xmax] صالح بين 0 و 1000 وإلا null */
    private function normalizeBox(mixed $box): ?array
    {
        if (! is_array($box) || count($box) !== 4) {
            return null;
        }
        $box = array_map(fn ($v) => max(0, min(1000, (int) $v)), array_values($box));
        [$y1, $x1, $y2, $x2] = $box;

        return ($y2 - $y1 >= 15 && $x2 - $x1 >= 15) ? $box : null;
    }

    private function prompt(?int $from, ?int $to): string
    {
        $range = $from
            ? "استخرج فقط الأسئلة الموجودة في الصفحات من {$from} إلى {$to} (ترقيم الصفحات حسب ترتيبها في الملف بدءاً من 1). تجاهل باقي الصفحات تماماً."
            : 'استخرج كل الأسئلة الموجودة في جميع صفحات الملف.';

        $tableRules = \App\Support\FigureTable::RULES;

        return <<<PROMPT
أنت خبير في تحليل أوراق الامتحانات وبنوك الأسئلة. الملف المرفق قد يكون PDF نصياً أو صوراً ممسوحة ضوئياً (اقرأ الصور بدقة كـ OCR).
{$range}

القواعد:
1. انسخ نص كل سؤال كما هو حرفياً بلغته الأصلية (عربي/إنجليزي)، بدون ترجمة أو إعادة صياغة، مع تصحيح أخطاء الـ OCR الواضحة فقط.
2. لا تُدرج العناوين أو التعليمات العامة أو بيانات الطالب أو أرقام الصفحات كأسئلة.
3. إذا كان السؤال الرئيسي يحتوي على بنود فرعية مستقلة (أ، ب، ج / 1، 2، 3) فكل بند سؤال مستقل، وضع نص التعليمات المشتركة في بداية كل بند إذا كان ضرورياً لفهمه.
4. type: mcq (اختيار من متعدد) | true_false (صح أو خطأ) | fill_blank (أكمل) | essay (مقالي/إجابة قصيرة/علل/قارن) | matching (توصيل) | other.
5. options: للاختيار من متعدد ضع نصوص الخيارات فقط بدون الحروف (أ، ب، a، b). للتوصيل ضع عناصر العمود الثاني. لغير ذلك اتركها فارغة.
6. answer: الإجابة فقط إذا كانت مكتوبة أو مُعلّمة في الملف (ملف محلول أو نموذج إجابة: مكتوبة بخط أو لون مختلف، أو الاختيار الصح محوَّط/متعلَّم، أو علامة ✓/✗)، وإلا اتركها فارغة. لا تخترع إجابات ولا تحلّ بنفسك. لا تكتب الإجابة داخل text.
   - اختيار من متعدد: نص الاختيار الصحيح كما هو في options بالضبط.
   - صح وخطأ: "صح" أو "خطأ" (أو True / False للأسئلة الإنجليزية)، ولو فيه تصحيح للعبارة الخاطئة اكتبه بعدها.
   - أكمل: الكلمات اللي تملأ الفراغات بالترتيب، وافصل بين إجابة كل فراغ والتاني بـ " | ".
   - مقالي أو غيره: الإجابة كاملة كما هي في الملف، واحتفظ بسطورها وترقيمها (1- ، 2- ...) وكل نقطة في سطر.
7. استخدم ____ للفراغات في أسئلة أكمل.
8. has_figure = true إذا كان السؤال يعتمد على رسم أو شكل أو دائرة أو جدول أو صورة. في هذه الحالة ضع figure_box = حدود الرسمة فقط (بدون نص السؤال) في صفحتها بصيغة [ymin, xmin, ymax, xmax] كأعداد صحيحة من 0 إلى 1000 نسبةً لأبعاد الصفحة. إذا لم توجد رسمة اترك figure_box فارغاً. وإذا كانت الرسمة جدولاً فضع أيضاً table: {$tableRules} (لغير الجداول اترك table فارغاً).
9. page = ترتيب الصفحة الفعلي في الملف بدءاً من 1 (وليس رقم الصفحة المطبوع عليها)، number = رقم السؤال كما هو مكتوب في الملف إن وجد.
10. language = ar أو en حسب لغة السؤال. topic = الموضوع/الدرس باختصار إن أمكن استنتاجه. difficulty = easy/medium/hard تقديرياً.
11. إذا لم توجد أسئلة أرجع questions كمصفوفة فارغة.
PROMPT;
    }

    private function schema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'questions' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'number' => ['type' => 'STRING'],
                            'type' => ['type' => 'STRING', 'enum' => ['mcq', 'true_false', 'fill_blank', 'essay', 'matching', 'other']],
                            'text' => ['type' => 'STRING'],
                            'options' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                            'answer' => ['type' => 'STRING'],
                            'topic' => ['type' => 'STRING'],
                            'difficulty' => ['type' => 'STRING', 'enum' => ['easy', 'medium', 'hard']],
                            'page' => ['type' => 'INTEGER'],
                            'has_figure' => ['type' => 'BOOLEAN'],
                            'figure_box' => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']],
                            'table' => \App\Support\FigureTable::schema(),
                            'language' => ['type' => 'STRING', 'enum' => ['ar', 'en', 'fr']],
                        ],
                        'required' => ['type', 'text'],
                        'propertyOrdering' => ['number', 'type', 'text', 'options', 'answer', 'topic', 'difficulty', 'page', 'has_figure', 'figure_box', 'table', 'language'],
                    ],
                ],
            ],
            'required' => ['questions'],
        ];
    }

    private function http(bool $withRetry = true): PendingRequest
    {
        $request = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
            ->timeout($this->timeout)
            ->connectTimeout(20);

        return $withRetry
            ? $request->retry(3, 3000, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException
                || (method_exists($e, 'response') && in_array($e->response?->status(), [429, 500, 503], true)), false)
            : $request;
    }

    private function errorMessage(?array $json, int $status): string
    {
        return ($json['error']['message'] ?? null) ?: "HTTP {$status}";
    }
}
