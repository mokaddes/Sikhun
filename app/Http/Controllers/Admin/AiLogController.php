<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AiLog;
use App\Models\AiProvider;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AiLogController extends Controller
{
    public function index(Request $request): Response
    {
        $baseQuery = AiLog::query();

        // Filter: according use type
        if ($request->filled('use_case')) {
            $baseQuery->where('use_case', $request->input('use_case'));
        }

        // Filter: according user type
        if ($request->filled('user_type')) {
            $baseQuery->where('user_type', $request->input('user_type'));
        }

        // Filter: according specific student
        if ($request->filled('student_id')) {
            $baseQuery->where('student_id', (int) $request->input('student_id'));
        }

        // Filter: according specific admin
        if ($request->filled('admin_id')) {
            $baseQuery->where('admin_id', (int) $request->input('admin_id'));
        }

        // Filter: according provider
        if ($request->filled('provider_id')) {
            $baseQuery->where('provider_id', (int) $request->input('provider_id'));
        }

        // Filter: status
        if ($request->filled('status')) {
            $baseQuery->where('status', $request->input('status'));
        }

        // Filter: Search across user, model, prompt, response
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $baseQuery->where(function ($q) use ($search) {
                $q->where('user_name', 'like', "%{$search}%")
                    ->orWhere('user_email', 'like', "%{$search}%")
                    ->orWhere('model_name', 'like', "%{$search}%")
                    ->orWhere('use_case', 'like', "%{$search}%")
                    ->orWhere('prompt', 'like', "%{$search}%")
                    ->orWhere('response', 'like', "%{$search}%");
            });
        }

        // Date range
        if ($request->filled('date_from')) {
            $baseQuery->whereDate('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $baseQuery->whereDate('created_at', '<=', $request->input('date_to'));
        }

        $logs = (clone $baseQuery)
            ->with(['student:id,name,email', 'admin:id,name,email', 'provider:id,name,type'])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        // Calculate overview stats dynamically from the filtered query
        $totalCalls = (clone $baseQuery)->count();
        $successfulCalls = (clone $baseQuery)->where('status', 'success')->count();
        $failedCalls = (clone $baseQuery)->where('status', 'failed')->count();
        $totalTokens = (int) (clone $baseQuery)->sum('total_tokens');
        $avgLatencyMs = (int) round((float) (clone $baseQuery)->where('status', 'success')->avg('latency_ms'));
        $totalCost = (float) (clone $baseQuery)->sum('cost');

        $stats = [
            'total_calls' => $totalCalls,
            'successful_calls' => $successfulCalls,
            'failed_calls' => $failedCalls,
            'total_tokens' => $totalTokens,
            'avg_latency_ms' => $avgLatencyMs,
            'total_cost' => round($totalCost, 4),
            'total_cost_formatted' => '$' . number_format($totalCost, 4),
            'total_cost_bdt' => round($totalCost * 122, 2),
        ];

        // Available use cases for dropdown filter
        $availableUseCases = [
            'book_chat' => 'AI Chat with Books',
            'exam_gen' => 'Exam Generation',
            'question_analysis' => 'Question Analysis & Explanation',
            'question_structure' => 'Question PDF/Text Structuring',
            'question_gen' => 'Question Bank Batch Generation',
            'flashcard_gen' => 'Flashcard Generation',
            'essay_grade' => 'Essay Grading',
            'schedule_gen' => 'Study Schedule Generation',
            'notification_gen' => 'Daily AI Notifications',
            'support_bot' => 'Support Chat Bot',
            'book_ocr' => 'Book OCR / Document Processing',
            'book_retrieval' => 'Book RAG / Retrieval',
            'book_structure' => 'Book Chapter / Structure Detection',
            'blog_translate' => 'Blog Translation',
            'blog_rewrite' => 'Blog AI Rewriting',
        ];

        // Students who have AI logs (for specific-user cost selector)
        $studentStatsMap = AiLog::query()
            ->whereNotNull('student_id')
            ->select(
                'student_id',
                DB::raw('COUNT(*) as total_calls'),
                DB::raw('COALESCE(SUM(cost), 0) as total_cost')
            )
            ->groupBy('student_id')
            ->orderByDesc('total_cost')
            ->limit(200)
            ->get()
            ->keyBy('student_id');

        $studentModels = Student::withTrashed()
            ->whereIn('id', $studentStatsMap->keys())
            ->get(['id', 'name', 'email'])
            ->keyBy('id');

        $loggedStudents = $studentStatsMap->map(function ($row) use ($studentModels) {
            $student = $studentModels->get($row->student_id);
            $cost = (float) $row->total_cost;

            return [
                'id' => (int) $row->student_id,
                'name' => $student?->name ?? "Student #{$row->student_id}",
                'email' => $student?->email,
                'total_calls' => (int) $row->total_calls,
                'total_cost' => round($cost, 4),
            ];
        })->values();

        // Top users by cost within the current filtered scope
        $topUserCosts = (clone $baseQuery)
            ->whereNotNull('student_id')
            ->select(
                'student_id',
                DB::raw('MAX(user_name) as user_name'),
                DB::raw('MAX(user_email) as user_email'),
                DB::raw('COUNT(*) as total_calls'),
                DB::raw('COALESCE(SUM(total_tokens), 0) as total_tokens'),
                DB::raw('COALESCE(SUM(cost), 0) as total_cost')
            )
            ->groupBy('student_id')
            ->orderByDesc('total_cost')
            ->limit(5)
            ->get()
            ->map(function ($row) use ($studentModels) {
                $student = $studentModels->get($row->student_id);
                $cost = (float) $row->total_cost;

                return [
                    'student_id' => (int) $row->student_id,
                    'name' => $student?->name ?: ($row->user_name ?: "Student #{$row->student_id}"),
                    'email' => $student?->email ?: $row->user_email,
                    'total_calls' => (int) $row->total_calls,
                    'total_tokens' => (int) $row->total_tokens,
                    'total_cost' => round($cost, 4),
                    'total_cost_formatted' => '$' . number_format($cost, 4),
                    'total_cost_bdt' => round($cost * 122, 2),
                ];
            })
            ->values();

        // Specific user cost summary & breakdown when student_id or admin_id is selected
        $selectedUserCost = null;
        if ($request->filled('student_id') || $request->filled('admin_id')) {
            $isStudent = $request->filled('student_id');
            $targetId = (int) ($isStudent ? $request->input('student_id') : $request->input('admin_id'));
            $model = $isStudent
                ? Student::withTrashed()->find($targetId, ['id', 'name', 'email'])
                : Admin::find($targetId, ['id', 'name', 'email']);

            $byUseCase = (clone $baseQuery)
                ->select(
                    'use_case',
                    DB::raw('COUNT(*) as calls'),
                    DB::raw('COALESCE(SUM(total_tokens), 0) as tokens'),
                    DB::raw('COALESCE(SUM(cost), 0) as cost')
                )
                ->groupBy('use_case')
                ->orderByDesc('cost')
                ->get()
                ->map(function ($row) use ($availableUseCases) {
                    $c = (float) $row->cost;

                    return [
                        'use_case' => $row->use_case ?: 'general',
                        'label' => $availableUseCases[$row->use_case] ?? ucwords(str_replace('_', ' ', (string) ($row->use_case ?: 'general'))),
                        'calls' => (int) $row->calls,
                        'tokens' => (int) $row->tokens,
                        'cost' => round($c, 4),
                        'cost_formatted' => '$' . number_format($c, 4),
                        'cost_bdt' => round($c * 122, 2),
                    ];
                })
                ->values();

            $avgCostPerCall = $totalCalls > 0 ? $totalCost / $totalCalls : 0.0;

            $selectedUserCost = [
                'type' => $isStudent ? 'student' : 'admin',
                'id' => $targetId,
                'name' => $model?->name ?? ($isStudent ? "Student #{$targetId}" : "Admin #{$targetId}"),
                'email' => $model?->email,
                'total_calls' => $totalCalls,
                'successful_calls' => $successfulCalls,
                'failed_calls' => $failedCalls,
                'total_tokens' => $totalTokens,
                'total_cost' => round($totalCost, 4),
                'total_cost_formatted' => '$' . number_format($totalCost, 4),
                'total_cost_bdt' => round($totalCost * 122, 2),
                'avg_cost_per_call_formatted' => '$' . number_format($avgCostPerCall, 5),
                'by_use_case' => $byUseCase,
            ];
        }

        return Inertia::render('Admin/AiLogs/Index', [
            'logs' => $logs,
            'filters' => $request->only(['use_case', 'user_type', 'student_id', 'admin_id', 'provider_id', 'status', 'search', 'date_from', 'date_to']),
            'stats' => $stats,
            'useCases' => $availableUseCases,
            'providers' => AiProvider::orderBy('name')->get(['id', 'name', 'type']),
            'loggedStudents' => $loggedStudents,
            'topUserCosts' => $topUserCosts,
            'selectedUserCost' => $selectedUserCost,
        ]);
    }

    public function show(AiLog $aiLog): \Illuminate\Http\JsonResponse
    {
        $aiLog->load(['student', 'admin', 'provider']);
        return response()->json($aiLog);
    }

    public function clear(Request $request): RedirectResponse
    {
        if ($request->boolean('all') || $request->input('days') === 'all') {
            AiLog::truncate();
            return back()->with('success', 'সকল এআই লগ সফলভাবে মুছে ফেলা হয়েছে।');
        }

        if ($request->filled('days')) {
            $days = (int) $request->input('days');
            if ($days > 0) {
                $deleted = AiLog::where('created_at', '<', now()->subDays($days))->delete();
                return back()->with('success', "বিগত {$days} দিনের পূর্বের {$deleted}টি এআই লগ মুছে ফেলা হয়েছে।");
            }
        }

        return back()->with('error', 'সঠিক ক্লিয়ার অপশন নির্বাচন করুন।');
    }
}
