<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Exam extends Model
{
    protected $fillable = [
        'title', 'subject', 'grade', 'term', 'duration', 'total_marks', 'instructions',
        'show_student_fields', 'group_by_type', 'show_title', 'show_info_table', 'top_spacing', 'show_solutions', 'show_cover',
    ];

    protected $attributes = [
        'group_by_type' => false, // الأسئلة بترتيب اختيار المستخدم
        'show_title' => true,
        'show_info_table' => true,
    ];

    protected $casts = [
        'show_title' => 'boolean',
        'show_info_table' => 'boolean',
        'top_spacing' => 'float',
        'show_solutions' => 'boolean',
        'show_cover' => 'boolean',
        'show_student_fields' => 'boolean',
        'group_by_type' => 'boolean',
    ];

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class)
            ->withPivot(['position', 'marks'])
            ->orderByPivot('position');
    }

    /** يضيف أسئلة في آخر الترتيب مع تجاهل المكرر */
    /**
     * امتحان جديد اتعمل من أسئلة محلولة (من ملف فيه الإجابات) ← ينزل ورقة محلولة تلقائياً.
     * بيرجع true لو اتفعّلت.
     */
    public function solveIfAnswered(): bool
    {
        $answered = $this->questions()->whereNotNull('answer')->where('answer', '!=', '')->exists();
        if ($answered && ! $this->show_solutions) {
            $this->update(['show_solutions' => true]);

            return true;
        }

        return false;
    }

    public function appendQuestions(array $ids): int
    {
        $existing = $this->questions()->pluck('questions.id')->all();
        $position = (int) $this->questions()->max('exam_question.position');
        $added = 0;

        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if (in_array($id, $existing, true)) {
                continue;
            }
            $this->questions()->attach($id, ['position' => ++$position]);
            $added++;
        }

        return $added;
    }

    /** الأسئلة مجمّعة حسب النوع بترتيب ثابت (للـ PDF) */
    public function sections(): array
    {
        $questions = $this->questions;

        if (! $this->group_by_type) {
            return [['type' => null, 'title' => null, 'questions' => $questions]];
        }

        // ترتيب المجموعات حسب أول ظهور لكل نوع في ترتيب المستخدم، والأسئلة جوه كل مجموعة بنفس ترتيبها
        $sections = [];
        foreach ($questions->pluck('type')->unique() as $type) {
            $sections[] = [
                'type' => $type,
                'title' => Question::TYPES[$type] ?? Question::TYPES['other'],
                'questions' => $questions->where('type', $type)->values(),
            ];
        }

        return $sections;
    }
}
