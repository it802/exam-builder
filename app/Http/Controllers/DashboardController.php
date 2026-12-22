<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Exam;
use App\Models\Question;

class DashboardController extends Controller
{
    public function __invoke()
    {
        return view('dashboard', [
            'stats' => [
                'documents' => Document::count(),
                'questions' => Question::count(),
                'exams' => Exam::count(),
                'failed' => Document::where('status', 'failed')->count(),
            ],
            'byType' => Question::selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
            'documents' => Document::withCount('questions')->latest()->take(5)->get(),
            'exams' => Exam::withCount('questions')->latest()->take(5)->get(),
            'geminiReady' => filled(config('services.gemini.key')),
        ]);
    }
}
