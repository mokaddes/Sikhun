<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ExamSession;
use App\Models\QuestionBank;
use App\Models\QuestionSubject;
use App\Services\AccessGrantService;
use App\Services\Questions\QuestionAiStructuringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class QuestionBankPracticeController extends Controller
{
    /**
     * Display student question bank practice index with filters and counts.
     */
    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        $student = auth('web')->user();
        $studentType = $student->type ?? 'admission';

        // Available sector counts in QuestionBank
        $sectorCounts = [
            'admission' => QuestionBank::published()->where('segment', 'admission')->count(),
            'job' => QuestionBank::published()->where('segment', 'job')->count(),
            'hsc' => QuestionBank::published()->where('segment', 'hsc')->count(),
            'ssc' => QuestionBank::published()->where('segment', 'ssc')->count(),
        ];

        // Determine active sector without locking out any student goal
        $validSectors = ['admission', 'job', 'hsc', 'ssc'];
        $requestedSector = $request->input('sector');

        if ($requestedSector && in_array($requestedSector, $validSectors, true)) {
            $activeSector = $requestedSector;
        } elseif ($student && in_array($studentType, $validSectors, true) && ($sectorCounts[$studentType] ?? 0) > 0) {
            $activeSector = $studentType;
        } else {
            $fallbackOrder = $studentType === 'ssc'
                ? ['hsc', 'admission', 'job', 'ssc']
                : ['admission', 'hsc', 'job', 'ssc'];

            $activeSector = 'admission';
            foreach ($fallbackOrder as $candidate) {
                if (($sectorCounts[$candidate] ?? 0) > 0) {
                    $activeSector = $candidate;
                    break;
                }
            }
        }

        // Check if student is a paid subscriber
        $isPaid = (bool) ($student?->activeSubscription || ($student && app(AccessGrantService::class)->hasActiveAccess($student)));

        $mode = $request->input('mode');
        $activeType = ($request->filled('type') && in_array($request->input('type'), ['mcq', 'cq'], true))
            ? $request->input('type')
            : null;
        $activeSubjectId = $request->filled('subject_id') ? (int) $request->input('subject_id') : null;
        $activeOriginTag = $request->filled('origin_tag') ? trim((string) $request->input('origin_tag')) : null;
        $activeTopicId = $request->filled('topic_id') ? (int) $request->input('topic_id') : null;
        $activeExamName = (! $activeOriginTag && $request->filled('exam_name'))
            ? trim((string) $request->input('exam_name'))
            : null;
        $activeSearch = $request->filled('search') ? trim((string) $request->input('search')) : null;

        // If a subject is selected alongside an exam (origin_tag) that does not exist under that subject
        // (for that type if active), drop the incompatible exam filter so switching subjects works seamlessly.
        if ($activeSubjectId && $activeOriginTag) {
            $pairExists = QuestionBank::published()
                ->where('segment', $activeSector)
                ->where('subject_id', $activeSubjectId)
                ->where('origin_tag', $activeOriginTag)
                ->when($activeType, fn ($q) => $q->where('question_type', $activeType))
                ->exists();

            if (! $pairExists) {
                $activeOriginTag = null;
            }
        }

        $applySearch = function ($builder) use ($activeSearch) {
            if (! $activeSearch) {
                return $builder;
            }

            return $builder->where(function ($q) use ($activeSearch) {
                $q->where('question_text', 'like', "%{$activeSearch}%")
                    ->orWhere('origin_tag', 'like', "%{$activeSearch}%")
                    ->orWhere('institution', 'like', "%{$activeSearch}%")
                    ->orWhere('exam_name', 'like', "%{$activeSearch}%");
            });
        };

        $query = QuestionBank::query()
            ->with(['subject', 'topic'])
            ->published()
            ->where('segment', $activeSector); // Strictly isolated by sector

        if ($activeSubjectId) {
            $query->where('subject_id', $activeSubjectId);
        }
        if ($activeTopicId) {
            $query->where('topic_id', $activeTopicId);
        }
        if ($activeOriginTag) {
            $query->where('origin_tag', $activeOriginTag);
        } elseif ($activeExamName) {
            $query->where('exam_name', $activeExamName);
        }
        if ($activeType) {
            $query->where('question_type', $activeType);
        }
        $applySearch($query);

        $questions = $query->latest('id')->paginate(20)->withQueryString();

        // Enforce server-side Free vs Pro CQ answer gating:
        // - ক & খ saved answers are always free.
        // - গ & ঘ answers, full model explanation, & alternative answers require Pro ($isPaid).
        $questions->getCollection()->transform(function (QuestionBank $q) use ($isPaid) {
            if (($q->question_type ?? 'mcq') !== 'cq') {
                return $q;
            }

            $parts = is_array($q->options) ? $q->options : [];
            $hasAnySaved = ! empty($q->explanation);
            $sanitizedParts = [];

            foreach ($parts as $idx => $part) {
                if (! is_array($part)) {
                    continue;
                }
                $key = $part['key'] ?? ['ক', 'খ', 'গ', 'ঘ'][$idx] ?? '';
                $hasAns = isset($part['answer']) && trim((string) $part['answer']) !== '';
                if ($hasAns) {
                    $hasAnySaved = true;
                }
                $isProPart = in_array($key, ['গ', 'ঘ'], true);
                $sanitizedParts[] = [
                    'key' => $key,
                    'marks' => (int) ($part['marks'] ?? ($idx + 1)),
                    'question' => (string) ($part['question'] ?? ''),
                    'answer' => ($isProPart && ! $isPaid) ? null : ($hasAns ? (string) $part['answer'] : null),
                    'has_answer' => $hasAns,
                    'is_pro' => $isProPart,
                    'locked' => $isProPart && ! $isPaid,
                ];
            }

            $meta = is_array($q->meta) ? $q->meta : [];
            $q->setAttribute('options', $sanitizedParts);
            $q->setAttribute('has_saved_answers', $hasAnySaved);
            $q->setAttribute('answer_source', $meta['answer_source'] ?? ($hasAnySaved ? 'drive' : 'none'));
            $q->setAttribute('alternative_answers', $isPaid ? ($meta['alternative_cq_answers'] ?? []) : []);

            if (! $isPaid) {
                $q->setAttribute('explanation', null);
                unset($meta['alternative_cq_answers']);
                $q->setAttribute('meta', $meta);
            }

            return $q;
        });

        $sectorHasCq = QuestionBank::published()
            ->where('segment', $activeSector)
            ->where('question_type', 'cq')
            ->exists();

        // Type counts scoped by active subject, exam, and search filters
        $typeCountBase = QuestionBank::published()
            ->where('segment', $activeSector)
            ->when($activeSubjectId, fn ($q) => $q->where('subject_id', $activeSubjectId))
            ->when($activeTopicId, fn ($q) => $q->where('topic_id', $activeTopicId))
            ->when($activeOriginTag, fn ($q) => $q->where('origin_tag', $activeOriginTag))
            ->when(! $activeOriginTag && $activeExamName, fn ($q) => $q->where('exam_name', $activeExamName));
        $applySearch($typeCountBase);

        $typeCountsRaw = (clone $typeCountBase)
            ->selectRaw('question_type, COUNT(*) as cnt')
            ->groupBy('question_type')
            ->pluck('cnt', 'question_type');

        $typeCounts = [
            'mcq' => (int) ($typeCountsRaw['mcq'] ?? 0),
            'cq' => (int) ($typeCountsRaw['cq'] ?? 0),
        ];

        // Available subjects scoped by active type (mcq/cq), exam, and search filters
        $subjectScope = function ($q) use ($activeSector, $activeType, $activeOriginTag, $activeExamName, $applySearch) {
            $q->published()
                ->where('segment', $activeSector)
                ->when($activeType, fn ($b) => $b->where('question_type', $activeType))
                ->when($activeOriginTag, fn ($b) => $b->where('origin_tag', $activeOriginTag))
                ->when(! $activeOriginTag && $activeExamName, fn ($b) => $b->where('exam_name', $activeExamName));
            $applySearch($q);
        };

        $subjects = QuestionSubject::active()
            ->whereHas('questions', $subjectScope)
            ->withCount(['questions' => $subjectScope])
            ->orderByDesc('questions_count')
            ->get(['id', 'name_bn', 'name_en', 'slug', 'segment', 'icon', 'order']);

        // Available exams scoped by active subject, type (mcq/cq), and search filters
        $examsQuery = QuestionBank::published()
            ->where('segment', $activeSector)
            ->whereNotNull('origin_tag')
            ->when($activeType, fn ($q) => $q->where('question_type', $activeType))
            ->when($activeSubjectId, fn ($q) => $q->where('subject_id', $activeSubjectId))
            ->when($activeTopicId, fn ($q) => $q->where('topic_id', $activeTopicId));
        $applySearch($examsQuery);

        $exams = $examsQuery
            ->selectRaw('origin_tag, exam_name, institution, year, count(*) as count')
            ->groupBy('origin_tag', 'exam_name', 'institution', 'year')
            ->having('count', '>', 0)
            ->orderByDesc('year')
            ->orderByDesc('count')
            ->get();

        return Inertia::render('Student/QuestionBank/Index', [
            'questions' => $questions,
            'subjects' => $subjects,
            'exams' => $exams,
            'filters' => [
                'mode' => $mode,
                'subject_id' => $activeSubjectId ? (string) $activeSubjectId : null,
                'origin_tag' => $activeOriginTag,
                'search' => $activeSearch,
                'type' => $activeType,
                'sector' => $activeSector,
            ],
            'typeCounts' => $typeCounts,
            'hasCqInSector' => $sectorHasCq,
            'isPaid' => $isPaid,
            'studentType' => $studentType,
            'lockedToGoal' => false,
            'studentGoal' => $student?->type,
            'activeSector' => $activeSector,
            'sectorCounts' => $sectorCounts,
            'isUnavailable' => false,
        ]);
    }

    /**
     * Fetch or auto-generate AI explanation for a question.
     */
    public function aiExplain(Request $request, int $id): JsonResponse
    {
        $question = QuestionBank::with('subject')->findOrFail($id);

        // If question already has an explanation in meta['ai_explanation'] or in explanation field, return it.
        if (!empty($question->meta['ai_explanation'])) {
            return response()->json([
                'success' => true,
                'explanation' => $question->meta['ai_explanation'],
            ]);
        }

        if (!empty($question->explanation)) {
            return response()->json([
                'success' => true,
                'explanation' => $question->explanation,
            ]);
        }

        $explanation = app(QuestionAiStructuringService::class)->generateAiExplanation(
            $question->question_text,
            $question->options ?? [],
            $question->correct_option ?? '',
            $question->subject?->name_bn
        );

        $meta = $question->meta ?? [];
        $meta['ai_explanation'] = $explanation;
        $question->meta = $meta;
        $question->save();

        return response()->json([
            'success' => true,
            'explanation' => $explanation,
        ]);
    }

    /**
     * Fetch cached/Drive CQ answers or generate on-demand via AI and persist in DB.
     * Supports "Try Another Answer" (regenerate: true) exclusively for Pro subscribers.
     * Free users receive ক & খ answers; গ & ঘ remain Pro-gated.
     */
    public function cqAnswer(Request $request, int $id): JsonResponse
    {
        $student = auth('web')->user();
        $isPaid = (bool) ($student?->activeSubscription || ($student && app(AccessGrantService::class)->hasActiveAccess($student)));
        $regenerate = $request->boolean('regenerate');

        if ($regenerate && ! $isPaid) {
            return response()->json([
                'success' => false,
                'requires_upgrade' => true,
                'message' => 'অন্য পদ্ধতিতে বিকল্প উত্তর (Try Another Answer) দেখার সুবিধাটি শুধুমাত্র প্রো (Pro) শিক্ষার্থীদের জন্য।',
            ], 403);
        }

        $question = QuestionBank::with('subject')->findOrFail($id);
        abort_unless(($question->question_type ?? 'mcq') === 'cq', 422, 'Selected question is not a Creative Question (CQ).');

        $parts = is_array($question->options) ? $question->options : [];
        $hasCachedParts = collect($parts)->contains(fn ($p) => is_array($p) && ! empty($p['answer']));
        $meta = is_array($question->meta) ? $question->meta : [];

        // Return DB/Drive-cached answers without calling AI unless Pro explicitly clicked "Try Another Answer"
        if (! $regenerate && ($hasCachedParts || ! empty($question->explanation))) {
            return response()->json([
                'success' => true,
                'source' => $meta['answer_source'] ?? 'drive',
                'parts' => $this->sanitizeCqPartsForResponse($parts, $isPaid),
                'explanation' => $isPaid ? $question->explanation : null,
                'alternative_answers' => $isPaid ? ($meta['alternative_cq_answers'] ?? []) : [],
            ]);
        }

        try {
            $previousAnswers = [];
            foreach ($parts as $p) {
                if (is_array($p) && ! empty($p['key']) && ! empty($p['answer'])) {
                    $previousAnswers[$p['key']] = $p['answer'];
                }
            }

            $generated = app(QuestionAiStructuringService::class)->generateCqAnswer(
                $question,
                $question->subject?->name_bn,
                $regenerate,
                $previousAnswers
            );

            if ($regenerate) {
                $altList = is_array($meta['alternative_cq_answers'] ?? null) ? $meta['alternative_cq_answers'] : [];
                $altList[] = [
                    'created_at' => now()->toIso8601String(),
                    'answers' => $generated,
                ];
                // Keep last 5 alternative versions
                $meta['alternative_cq_answers'] = array_slice($altList, -5);
                $question->meta = $meta;
                $question->save();

                return response()->json([
                    'success' => true,
                    'source' => 'ai_alternative',
                    'parts' => $this->sanitizeCqPartsForResponse($parts, $isPaid),
                    'explanation' => $question->explanation,
                    'alternative_answers' => $meta['alternative_cq_answers'],
                ]);
            }

            // Persist initial AI-generated answers into DB so all future learners get instant DB cache
            $updatedParts = [];
            foreach ($parts as $idx => $p) {
                if (! is_array($p)) {
                    continue;
                }
                $key = $p['key'] ?? (['ক', 'খ', 'গ', 'ঘ'][$idx] ?? '');
                $existingAns = isset($p['answer']) && trim((string) $p['answer']) !== '' ? $p['answer'] : null;
                $p['answer'] = $existingAns ?? ($generated[$key] ?? null);
                $updatedParts[] = $p;
            }

            $question->options = $updatedParts;
            $meta['answer_source'] = ($meta['answer_source'] ?? null) === 'drive' ? 'drive+ai' : 'ai_cached';
            $meta['has_answers'] = true;
            $meta['ai_answered_at'] = now()->toIso8601String();
            $question->meta = $meta;
            $question->save();

            return response()->json([
                'success' => true,
                'source' => $meta['answer_source'],
                'parts' => $this->sanitizeCqPartsForResponse($updatedParts, $isPaid),
                'explanation' => $isPaid ? $question->explanation : null,
                'alternative_answers' => $isPaid ? ($meta['alternative_cq_answers'] ?? []) : [],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'AI দিয়ে সৃজনশীল উত্তর তৈরি করতে সাময়িক সমস্যা হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।',
            ], 500);
        }
    }

    /**
     * Strip গ & ঘ answers for non-Pro students.
     *
     * @param  array<int, array<string, mixed>>  $parts
     * @return array<int, array<string, mixed>>
     */
    private function sanitizeCqPartsForResponse(array $parts, bool $isPaid): array
    {
        $out = [];
        foreach ($parts as $idx => $p) {
            if (! is_array($p)) {
                continue;
            }
            $key = $p['key'] ?? (['ক', 'খ', 'গ', 'ঘ'][$idx] ?? '');
            $hasAns = isset($p['answer']) && trim((string) $p['answer']) !== '';
            $isProPart = in_array($key, ['গ', 'ঘ'], true);
            $out[] = [
                'key' => $key,
                'marks' => (int) ($p['marks'] ?? ($idx + 1)),
                'question' => (string) ($p['question'] ?? ''),
                'answer' => ($isProPart && ! $isPaid) ? null : ($hasAns ? (string) $p['answer'] : null),
                'has_answer' => $hasAns,
                'is_pro' => $isProPart,
                'locked' => $isProPart && ! $isPaid,
            ];
        }

        return $out;
    }

    /**
     * Generate custom mock test from QuestionBank.
     */
    public function generateTest(Request $request): JsonResponse
    {
        $student = auth('web')->user();
        if (!$student) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $studentType = $student->type ?? '';

        // Check paid access
        if (!$student->activeSubscription && !app(AccessGrantService::class)->hasActiveAccess($student)) {
            return response()->json([
                'success' => false,
                'requires_upgrade' => true,
                'message' => 'প্রশ্নব্যাংক থেকে আনলিমিটেড মক টেস্ট তৈরি করতে Sikhun প্রিমিয়াম প্ল্যানে আপগ্রেড করুন।'
            ], 403);
        }

        // Validate params
        $validated = $request->validate([
            'sector' => ['nullable', 'string', 'in:admission,job,hsc,ssc'],
            'subject_id' => ['nullable', 'integer'],
            'origin_tag' => ['nullable', 'string'],
            'question_count' => ['nullable', 'integer', 'min:5', 'max:100'],
            'duration_minutes' => ['nullable', 'integer', 'min:1'],
            'negative_marking' => ['nullable', 'boolean'],
        ]);

        $count = (int) ($validated['question_count'] ?? 20);
        $durationMinutes = (int) ($validated['duration_minutes'] ?? 20);
        $negativeMarking = $request->has('negative_marking') ? $request->boolean('negative_marking') : true;

        $segment = $validated['sector'] ?? (in_array($studentType, ['admission', 'job', 'hsc', 'ssc'], true) ? $studentType : null);

        // Query random MCQ questions matching criteria
        $query = QuestionBank::query()
            ->with('subject')
            ->published()
            ->where('question_type', 'mcq');
        if ($segment) {
            $query->where('segment', $segment);
        }

        $subjectName = null;
        if (!empty($validated['subject_id'])) {
            $query->where('subject_id', (int) $validated['subject_id']);
            $subject = QuestionSubject::find($validated['subject_id']);
            $subjectName = $subject?->name_bn ?? $subject?->name_en;
        }

        $examName = null;
        if (!empty($validated['origin_tag'])) {
            $query->where('origin_tag', $validated['origin_tag']);
            $firstMatched = (clone $query)->first();
            $examName = $firstMatched?->exam_name ?? $validated['origin_tag'];
        }

        $questions = $query->inRandomOrder()->limit($count)->get();

        if ($questions->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'নির্বাচিত ফিল্টারে কোনো প্রশ্ন পাওয়া যায়নি।'
            ], 422);
        }

        $formattedQuestions = $questions->values()->map(function ($q, $index) {
            $options = $q->options ?? [];
            $optionTexts = [];
            $keys = [];
            $correctAnswerText = null;

            if (is_array($options)) {
                foreach ($options as $opt) {
                    if (is_array($opt)) {
                        $key = $opt['key'] ?? '';
                        $text = $opt['text'] ?? '';
                        $keys[] = $key;
                        $optionTexts[] = $text;
                        if (strtoupper(trim($key)) === strtoupper(trim($q->correct_option ?? ''))) {
                            $correctAnswerText = $text;
                        }
                    } else {
                        $optionTexts[] = (string) $opt;
                    }
                }
            }

            if (!$correctAnswerText) {
                $correctAnswerText = $q->correct_option_text ?? $q->correct_option;
            }

            return [
                'id' => $index + 1,
                'question_bank_id' => $q->id,
                'question' => $q->question_text,
                'question_text' => $q->question_text,
                'type' => $q->question_type ?? 'mcq',
                'keys' => !empty($keys) ? $keys : ['A', 'B', 'C', 'D'],
                'options' => !empty($optionTexts) ? $optionTexts : $options,
                'options_data' => $options,
                'correct_option' => $q->correct_option,
                'correct_answer' => $correctAnswerText,
                'marks' => (float) ($q->marks ?? 1.0),
                'negative_marks' => (float) ($q->negative_marks ?? 0.25),
                'explanation' => $q->meta['ai_explanation'] ?? $q->explanation,
                'subject_id' => $q->subject_id,
                'origin_tag' => $q->origin_tag,
                'exam_name' => $q->exam_name,
            ];
        })->all();

        $title = "কাস্টম মক টেস্ট - " . ($subjectName ?? $examName ?? 'প্রশ্নব্যাংক');

        $session = ExamSession::create([
            'student_id' => $student->id,
            'mode' => 'exam',
            'title' => $title,
            'source_type' => 'topic',
            'is_ai_generated' => false,
            'quota_charged' => false,
            'config' => [
                'title' => $title,
                'origin' => 'question_bank',
                'type' => 'mcq',
                'count' => count($formattedQuestions),
                'duration' => $durationMinutes,
                'duration_seconds' => $durationMinutes * 60,
                'mode' => 'exam',
                'negative_marking' => $negativeMarking,
                'subject_id' => $validated['subject_id'] ?? null,
                'origin_tag' => $validated['origin_tag'] ?? null,
            ],
            'questions' => $formattedQuestions,
            'total' => count($formattedQuestions),
            'duration_seconds' => $durationMinutes * 60,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);

        $redirectUrl = Route::has('exams.take')
            ? route('exams.take', $session->id)
            : route('exams.show', $session->id);

        return response()->json([
            'success' => true,
            'exam_id' => $session->id,
            'redirect_url' => $redirectUrl,
        ]);
    }
}
