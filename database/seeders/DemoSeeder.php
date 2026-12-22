<?php

namespace Database\Seeders;

use App\Models\Exam;
use App\Models\Question;
use Illuminate\Database\Seeder;

/** بيانات تجريبية لتجربة الواجهة وتصدير PDF بدون Gemini: php artisan db:seed --class=DemoSeeder */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            ['mcq', 'أي من الآتي يُعد من مصادر الطاقة المتجددة؟', ['الفحم', 'النفط', 'الطاقة الشمسية', 'الغاز الطبيعي'], 'الطاقة الشمسية', 'easy'],
            ['mcq', 'ناتج ٧ × ٨ يساوي:', ['٥٤', '٥٦', '٦٤', '٤٨'], '٥٦', 'easy'],
            ['mcq', 'Which planet is known as the Red Planet?', ['Venus', 'Mars', 'Jupiter', 'Saturn'], 'Mars', 'easy', 'en'],
            ['true_false', 'تتكون جزيئة الماء من ذرتي هيدروجين وذرة أكسجين.', null, 'صح', 'easy'],
            ['true_false', 'الشمس تدور حول الأرض.', null, 'خطأ', 'easy'],
            ['fill_blank', 'عاصمة دولة الكويت هي ____.', null, 'مدينة الكويت', 'easy'],
            ['fill_blank', 'تسمى العملية التي يصنع بها النبات غذاءه ____.', null, 'البناء الضوئي', 'medium'],
            ['essay', 'علل: تُعد الغابات الاستوائية رئة الأرض.', null, 'لأنها تنتج كميات كبيرة من الأكسجين وتمتص ثاني أكسيد الكربون.', 'medium'],
            ['essay', 'قارن بين الخلية النباتية والخلية الحيوانية من حيث الجدار الخلوي والبلاستيدات.', null, null, 'hard'],
        ];

        $ids = [];
        foreach ($items as $row) {
            [$type, $text, $options, $answer, $difficulty] = $row;
            $ids[] = Question::create([
                'type' => $type, 'text' => $text, 'options' => $options, 'answer' => $answer,
                'difficulty' => $difficulty, 'language' => $row[5] ?? 'ar', 'topic' => 'علوم عامة',
            ])->id;
        }

        $exam = Exam::create([
            'title' => 'اختبار تجريبي - العلوم العامة',
            'subject' => 'العلوم', 'grade' => 'الصف السادس', 'term' => 'الفترة الأولى', 'duration' => 'ساعة واحدة',
            'instructions' => "اقرأ الأسئلة جيداً قبل الإجابة.\nأجب عن جميع الأسئلة.",
        ]);
        $exam->appendQuestions($ids);
        $exam->questions()->updateExistingPivot($ids, ['marks' => 2]);
    }
}
