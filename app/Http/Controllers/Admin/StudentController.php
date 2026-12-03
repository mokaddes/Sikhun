<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignSubscriptionRequest;
use App\Http\Requests\Admin\GrantAccessRequest;
use App\Http\Requests\Admin\WalletAdjustRequest;
use App\Mail\AdminStudentActionMail;
use App\Models\AiLog;
use App\Models\Book;
use App\Models\BookShelf;
use App\Models\Coupon;
use App\Models\MyBook;
use App\Models\Plan;
use App\Models\ReadingSession;
use App\Models\Student;
use App\Services\AccessGrantService;
use App\Services\Ai\AiCostGovernanceService;
use App\Services\NotificationService;
use App\Services\SubscriptionService;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $isTrashed = $request->status === 'trashed';

        $query = $isTrashed ? Student::onlyTrashed() : Student::query();

        $students = $query
            ->when($request->search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($request->type, fn ($q) => $q->where('type', $request->type))
            ->when(! $isTrashed && $request->status === 'unverified', fn ($q) => $q->whereNull('email_verified_at'))
            ->when(! $isTrashed && in_array($request->status, ['active', 'inactive'], true), fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Admin/Students/Index', [
            'students' => $students,
            'filters' => $request->only('search', 'type', 'status'),
            'trashedCount' => Student::onlyTrashed()->count(),
            'unverifiedCount' => Student::whereNull('email_verified_at')->count(),
        ]);
    }

    public function show(Student $student, AccessGrantService $grants, AiCostGovernanceService $costGovernance): Response
    {
        $student->load([
            'activeSubscription.plan',
            'subscriptions' => fn ($q) => $q->with('plan:id,name,price_monthly')->latest()->limit(20),
            'walletTransactions' => fn ($q) => $q->latest()->limit(50),
            'orders' => fn ($q) => $q->latest()->limit(50),
            'invoices' => fn ($q) => $q->latest()->limit(30),
            'bookShelf' => fn ($q) => $q->with('book:id,title,slug,price,is_free')->latest('added_at'),
            'myBooks' => fn ($q) => $q->latest(),
            'courseEnrollments' => fn ($q) => $q->with('course:id,title,slug,price')->latest(),
            'ownedChapters' => fn ($q) => $q->with('chapter:id,book_id,title,price', 'chapter.book:id,title,slug')->latest(),
        ]);

        return Inertia::render('Admin/Students/Show', [
            'student' => array_merge($student->toArray(), [
                'is_trashed' => $student->trashed(),
                'days_until_purge' => $student->trashed() ? $student->daysUntilPurge() : null,
            ]),
            'plans' => Plan::where('is_active', true)->get(['id', 'name', 'price_monthly']),
            'allBooks' => Book::orderBy('title')->get(['id', 'title', 'slug', 'price']),
            'access' => $grants->accessSummary($student),
            'planUsage' => $this->buildPlanUsageSummary($student, $grants, $costGovernance),
            'activityHistory' => $this->buildActivityHistory($student),
        ]);
    }

    /**
     * Collect recent student activity logs across exams, flashcards, AI chats,
     * AI API logs, essay submissions, and reading sessions.
     */
    private function buildActivityHistory(Student $student): array
    {
        $aiExamsCount = $student->examSessions()->aiGenerated()->count();
        $questionBankExamsCount = $student->examSessions()->questionBank()->count();
        $examsCount = $aiExamsCount + $questionBankExamsCount;
        $flashcardsCount = $student->flashcardSets()->count();
        $chatsCount = $student->aiSessions()->count();
        $aiLogsCount = AiLog::where('student_id', $student->id)->count();
        $essaysCount = $student->essaySubmissions()->count();
        $readingCount = ReadingSession::where('student_id', $student->id)->count();

        $exams = $student->examSessions()
            ->with('book:id,title')
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'title' => $e->display_title,
                'source_type' => $e->source_type,
                'is_ai_generated' => (bool) $e->is_ai_generated,
                'quota_charged' => (bool) $e->quota_charged,
                'origin' => $e->config['origin'] ?? ($e->is_ai_generated ? 'ai' : 'question_bank'),
                'mode' => $e->mode,
                'status' => $e->status,
                'score' => $e->score,
                'total' => $e->total ?? (is_array($e->questions) ? count($e->questions) : 0),
                'percentage' => $e->percentage !== null ? (float) $e->percentage : null,
                'time_taken_seconds' => $e->time_taken_seconds,
                'created_at' => $e->created_at?->toIso8601String(),
                'completed_at' => $e->completed_at?->toIso8601String(),
            ])
            ->values();

        $flashcards = $student->flashcardSets()
            ->withCount('flashcards')
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn ($f) => [
                'id' => $f->id,
                'title' => $f->title ?: "Flashcard Set #{$f->id}",
                'source_label' => $f->source_label,
                'cards_count' => (int) $f->flashcards_count,
                'generation_status' => $f->generation_status ?? 'ready',
                'is_public' => (bool) $f->is_public,
                'created_at' => $f->created_at?->toIso8601String(),
            ])
            ->values();

        $chats = $student->aiSessions()
            ->with(['book:id,title', 'myBook:id,title'])
            ->latest('updated_at')
            ->limit(30)
            ->get()
            ->map(function ($c) {
                $messages = is_array($c->messages) ? $c->messages : [];
                $recentMessages = collect($messages)
                    ->slice(-4)
                    ->map(fn ($m) => [
                        'role' => is_array($m) ? ($m['role'] ?? 'user') : 'user',
                        'content' => Str::limit(
                            is_array($m) ? (string) ($m['content'] ?? $m['text'] ?? '') : (string) $m,
                            220
                        ),
                    ])
                    ->values();

                return [
                    'id' => $c->id,
                    'title' => $c->title ?: ($c->book?->title ?? $c->myBook?->title ?? "AI Chat #{$c->id}"),
                    'source_type' => $c->source_type,
                    'source_name' => $c->book?->title ?? $c->myBook?->title,
                    'message_count' => count($messages),
                    'tokens_used' => (int) ($c->tokens_used ?? 0),
                    'recent_messages' => $recentMessages,
                    'created_at' => $c->created_at?->toIso8601String(),
                    'updated_at' => $c->updated_at?->toIso8601String(),
                ];
            })
            ->values();

        $aiLogs = AiLog::query()
            ->where('student_id', $student->id)
            ->latest()
            ->limit(40)
            ->get([
                'id', 'use_case', 'provider_name', 'model_name', 'status',
                'error_message', 'input_tokens', 'output_tokens', 'total_tokens',
                'cost', 'latency_ms', 'prompt', 'created_at',
            ])
            ->map(fn ($l) => [
                'id' => $l->id,
                'use_case' => $l->use_case ?: 'general',
                'provider_name' => $l->provider_name,
                'model_name' => $l->model_name,
                'status' => $l->status,
                'error_message' => $l->error_message ? Str::limit($l->error_message, 180) : null,
                'total_tokens' => (int) ($l->total_tokens ?? 0),
                'cost' => (float) ($l->cost ?? 0),
                'latency_ms' => $l->latency_ms,
                'prompt_preview' => $l->prompt ? Str::limit((string) $l->prompt, 240) : null,
                'created_at' => $l->created_at?->toIso8601String(),
            ])
            ->values();

        $essays = $student->essaySubmissions()
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'grading_type' => $e->grading_type ?: 'essay',
                'status' => $e->status,
                'score' => is_array($e->result) ? ($e->result['score'] ?? $e->result['band'] ?? $e->result['overall_score'] ?? null) : null,
                'excerpt' => Str::limit((string) $e->essay_text, 140),
                'created_at' => $e->created_at?->toIso8601String(),
            ])
            ->values();

        $readingSessions = ReadingSession::query()
            ->where('student_id', $student->id)
            ->with('book:id,title')
            ->latest('last_activity_at')
            ->limit(20)
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'book_title' => $r->book?->title ?? "Book #{$r->book_id}",
                'pages_read' => (int) ($r->pages_read ?? 0),
                'last_page' => (int) ($r->last_page ?? 0),
                'duration_seconds' => (int) ($r->duration_seconds ?? 0),
                'last_activity_at' => ($r->last_activity_at ?? $r->created_at)?->toIso8601String(),
            ])
            ->values();

        return [
            'counts' => [
                'exams' => $examsCount,
                'ai_exams' => $aiExamsCount,
                'question_bank_exams' => $questionBankExamsCount,
                'flashcards' => $flashcardsCount,
                'chats' => $chatsCount,
                'ai_logs' => $aiLogsCount,
                'essays' => $essaysCount,
                'reading_sessions' => $readingCount,
                'total' => $examsCount + $flashcardsCount + $chatsCount + $aiLogsCount + $essaysCount + $readingCount,
            ],
            'exams' => $exams,
            'flashcards' => $flashcards,
            'chats' => $chats,
            'ai_logs' => $aiLogs,
            'essays' => $essays,
            'reading_sessions' => $readingSessions,
        ];
    }

    /**
     * Build a complete breakdown of the student's current plan, quota limits,
     * and remaining counts for the admin student detail screen.
     */
    private function buildPlanUsageSummary(
        Student $student,
        AccessGrantService $grants,
        AiCostGovernanceService $costGovernance
    ): array {
        $sub = $student->activeSubscription;
        $hasActiveSub = $sub !== null && $sub->expires_at !== null && $sub->expires_at->isFuture();
        $plan = $hasActiveSub ? $sub->plan : null;
        $hasGrant = $grants->hasActiveAccess($student);
        $inTrial = $student->isInTrial();

        $trialLimit = (int) (Plan::where('is_active', true)->max('trial_ai_minutes') ?: 10);
        $freePlanExists = Plan::where('is_free', true)->exists();
        $trialPoolAvailable = $inTrial || ! $freePlanExists;

        // 1. AI Chat Minutes
        if ($hasActiveSub) {
            $chatRemaining = max(0, (int) $sub->ai_chat_minutes_remaining);
            $chatLimit = max((int) ($plan?->ai_chat_minutes ?? 0), $chatRemaining);
            $chatUsed = max(0, $chatLimit - $chatRemaining);
        } else {
            $chatLimit = $trialPoolAvailable ? $trialLimit : 0;
            $chatUsed = max(0, (int) $student->ai_trial_minutes_used);
            $chatRemaining = $trialPoolAvailable ? max(0, $chatLimit - $chatUsed) : 0;
        }

        // 2. AI Exam Count
        if ($hasActiveSub) {
            $examRemaining = max(0, (int) $sub->ai_exam_count_remaining);
            $examLimit = max((int) ($plan?->ai_exam_count ?? 0), $examRemaining);
            $examUsed = max(0, $examLimit - $examRemaining);
        } else {
            $examLimit = $trialPoolAvailable ? $trialLimit : 0;
            $examUsed = max(0, (int) $student->ai_trial_minutes_used);
            $examRemaining = $trialPoolAvailable ? max(0, $examLimit - $examUsed) : 0;
        }

        // 3. AI Vision / Image Questions
        if ($hasActiveSub) {
            $visionRemaining = max(0, (int) $sub->ai_vision_remaining);
            $visionLimit = max((int) ($plan?->ai_vision_limit ?? 0), $visionRemaining);
            $visionUsed = max(0, $visionLimit - $visionRemaining);
        } else {
            $visionLimit = $inTrial ? 10 : 3;
            $visionUsed = max(0, (int) $student->ai_trial_vision_used);
            $visionRemaining = max(0, $visionLimit - $visionUsed);
        }

        // 4. Uploaded Book Slots (concurrent personal PDFs)
        $uploadSlotLimit = $student->maxUploadBookSlots();
        $uploadSlotUsed = $student->myBooks->count();
        $uploadSlotRemaining = max(0, $uploadSlotLimit - $uploadSlotUsed);

        // 5. Monthly Book Re-uploads
        if ($hasActiveSub) {
            $reuploadRemaining = max(0, (int) $sub->monthly_reuploads_remaining);
            $reuploadLimit = max((int) ($plan?->monthly_reupload_limit ?? 0), $reuploadRemaining);
            $reuploadUsed = max(0, $reuploadLimit - $reuploadRemaining);
        } else {
            $reuploadLimit = 2;
            $currentMonth = now()->format('Y-m');
            $reuploadUsed = $student->trial_reuploads_month === $currentMonth
                ? max(0, (int) $student->trial_reuploads_count)
                : 0;
            $reuploadRemaining = max(0, $reuploadLimit - $reuploadUsed);
        }

        // 6. Monthly AI Cost Governance (USD)
        $spentUsd = round($costGovernance->monthlySpendUsd($student), 4);
        $limitUsd = $costGovernance->monthlyLimitUsd($student);
        $remainingUsd = $limitUsd !== null ? round(max(0, $limitUsd - $spentUsd), 4) : null;

        $status = $hasActiveSub
            ? 'active'
            : ($hasGrant ? 'grant' : ($inTrial ? 'trial' : 'none'));

        $planName = $hasActiveSub
            ? ($plan?->name ?? 'Active Plan')
            : ($inTrial ? 'Free Trial' : 'Free (No Active Plan)');

        return [
            'plan_name' => $planName,
            'plan_slug' => $plan?->slug,
            'is_free' => $hasActiveSub ? (bool) ($plan?->is_free ?? false) : true,
            'price_monthly' => $hasActiveSub ? (float) ($plan?->price_monthly ?? 0) : 0.0,
            'status' => $status,
            'has_active_subscription' => $hasActiveSub,
            'has_access_grant' => $hasGrant,
            'started_at' => $hasActiveSub ? $sub->started_at?->toIso8601String() : null,
            'expires_at' => $hasActiveSub
                ? $sub->expires_at?->toIso8601String()
                : ($inTrial ? ($student->trial_ends_at ?? $student->created_at?->copy()->addDays(7))?->toIso8601String() : null),
            'days_remaining' => $hasActiveSub
                ? (int) max(0, ceil(now()->floatDiffInDays($sub->expires_at, false)))
                : ($inTrial ? $student->trialDaysRemaining() : 0),
            'ai_explain_enabled' => $student->canUseAiExplain() || $hasGrant,
            'ai_explanation_limit' => (int) ($plan?->ai_explanation_count ?? 0),
            'monthly_ai_cost' => [
                'spent_usd' => $spentUsd,
                'limit_usd' => $limitUsd !== null ? round($limitUsd, 4) : null,
                'remaining_usd' => $remainingUsd,
            ],
            'quotas' => [
                [
                    'key' => 'ai_chat_minutes',
                    'label' => 'AI Chat Minutes',
                    'limit' => $chatLimit,
                    'used' => $chatUsed,
                    'remaining' => $chatRemaining,
                    'unit' => 'mins',
                    'unlimited_via_grant' => $hasGrant,
                    'note' => ! $hasActiveSub && $trialPoolAvailable ? 'Trial pool' : null,
                ],
                [
                    'key' => 'ai_exam_count',
                    'label' => 'AI Exams',
                    'limit' => $examLimit,
                    'used' => $examUsed,
                    'remaining' => $examRemaining,
                    'unit' => $hasActiveSub ? 'exams' : 'trial mins',
                    'unlimited_via_grant' => $hasGrant,
                    'note' => ! $hasActiveSub && $trialPoolAvailable ? 'Shared with trial AI pool' : null,
                ],
                [
                    'key' => 'ai_vision',
                    'label' => 'AI Vision (Image Q&A)',
                    'limit' => $visionLimit,
                    'used' => $visionUsed,
                    'remaining' => $visionRemaining,
                    'unit' => 'images',
                    'unlimited_via_grant' => $hasGrant,
                    'note' => ! $hasActiveSub ? ($inTrial ? 'Trial limit' : 'Free limit') : null,
                ],
                [
                    'key' => 'upload_book_slots',
                    'label' => 'Uploaded Book Slots',
                    'limit' => $uploadSlotLimit,
                    'used' => $uploadSlotUsed,
                    'remaining' => $uploadSlotRemaining,
                    'unit' => 'books',
                    'unlimited_via_grant' => false,
                    'note' => $hasGrant ? 'Expanded to 50 via Access Grant' : 'Concurrent personal PDFs',
                ],
                [
                    'key' => 'monthly_reuploads',
                    'label' => 'Monthly Book Re-uploads',
                    'limit' => $reuploadLimit,
                    'used' => $reuploadUsed,
                    'remaining' => $reuploadRemaining,
                    'unit' => '/mo',
                    'unlimited_via_grant' => $hasGrant,
                    'note' => ! $hasActiveSub ? 'Resets monthly' : null,
                ],
            ],
        ];
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('students', 'email')->ignore($student->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'type' => ['required', 'in:ssc,hsc,admission,university,job'],
            'status' => ['required', 'in:active,inactive'],
        ]);

        $student->update($validated);

        return back()->with('success', 'Student profile updated successfully.');
    }

    public function destroy(Student $student): RedirectResponse
    {
        $student->tokens()->delete();
        $student->pushSubscriptions()->delete();
        $student->scheduleDeletion(30);

        $this->notifyStudent(
            $student,
            'Your Sikhun account is scheduled for deletion',
            'Account Scheduled for Deletion (30-Day Recovery)',
            'Your Sikhun account has been deactivated and scheduled for permanent deletion in 30 days. You can log back in within 30 days to restore your account.',
            ['Recovery Window' => '30 days']
        );

        return redirect()->route('admin.students.index')->with('success', 'Student moved to deleted accounts (recoverable for 30 days).');
    }

    public function restore(Student $student): RedirectResponse
    {
        $student->restoreFromDeletion();

        $this->notifyStudent(
            $student,
            'Your Sikhun account has been restored',
            'Account Restored',
            'An administrator has restored your Sikhun student account. You can now log in normally.',
            ['Account Status' => 'Active']
        );

        return back()->with('success', 'Student account restored successfully.');
    }

    public function verifyEmail(Student $student, NotificationService $notifications): RedirectResponse
    {
        if (! $student->hasVerifiedEmail()) {
            $student->forceFill(['email_verified_at' => now()])->save();
        }

        $notifications->send(
            student: $student,
            type: 'admin_broadcast',
            title: 'ইমেইল ভেরিফিকেশন সম্পন্ন হয়েছে',
            body: 'অ্যাডমিন আপনার ইমেইল সফলভাবে অনুমোদন করেছেন। এখন আপনি সব ফিচার ব্যবহার করতে পারবেন।',
            data: ['url' => '/dashboard'],
            mandatory: true
        );

        $this->notifyStudent(
            $student,
            'Your Sikhun email has been verified',
            'Email Approved & Verified',
            'An administrator has manually verified your email address on Sikhun.com. Your account is now fully active.',
            ['Email' => (string) $student->email]
        );

        return back()->with('success', 'Student email manually verified & approved.');
    }

    public function toggleStatus(Student $student): RedirectResponse
    {
        $newStatus = $student->status === 'active' ? 'inactive' : 'active';
        $student->update(['status' => $newStatus]);

        $this->notifyStudent(
            $student,
            $newStatus === 'active' ? 'Your Sikhun account has been activated' : 'Your Sikhun account status was updated',
            $newStatus === 'active' ? 'Account Activated' : 'Account Status Updated',
            $newStatus === 'active'
                ? 'An administrator has activated your Sikhun student account. You can now access all your learning tools.'
                : 'An administrator has changed your Sikhun student account status to inactive.',
            ['Account Status' => ucfirst($newStatus)]
        );

        return back()->with('success', 'Student status updated.');
    }

    public function adjustWallet(WalletAdjustRequest $request, Student $student, WalletService $wallet): RedirectResponse
    {
        $method = $request->type === 'credit' ? 'credit' : 'debit';

        try {
            $wallet->{$method}($student, (float) $request->amount, 'admin_'.$method, null, $request->notes);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $student->refresh();
        $actionLabel = $method === 'credit' ? 'Credited' : 'Debited';
        $details = [
            'Action' => $actionLabel,
            'Amount' => '৳'.number_format((float) $request->amount, 2),
            'New Wallet Balance' => '৳'.number_format((float) $student->wallet_balance, 2),
        ];
        if ($request->filled('notes')) {
            $details['Reason'] = (string) $request->notes;
        }

        $this->notifyStudent(
            $student,
            "Wallet {$actionLabel}: ৳".number_format((float) $request->amount, 2),
            "Wallet {$actionLabel}",
            "An administrator has {$actionLabel} your Sikhun wallet.",
            $details
        );

        return back()->with('success', 'Wallet updated.');
    }

    public function assignSubscription(AssignSubscriptionRequest $request, Student $student, SubscriptionService $subscriptions): RedirectResponse
    {
        $plan = Plan::findOrFail($request->plan_id);
        $subscription = $subscriptions->assign($student, $plan, (int) $request->months);

        $this->notifyStudent(
            $student,
            "Subscription Assigned: {$plan->name}",
            'Subscription Updated',
            "An administrator has assigned the {$plan->name} subscription to your account.",
            [
                'Plan' => $plan->name,
                'Duration' => ((int) $request->months).' month(s)',
                'Expires At' => $subscription->expires_at?->format('M d, Y') ?? 'Active',
            ]
        );

        return back()->with('success', 'Subscription assigned.');
    }

    public function grantAccess(GrantAccessRequest $request, Student $student, AccessGrantService $grants, NotificationService $notifications): RedirectResponse
    {
        $label = $request->name ?: "Access grant for {$student->name}";
        $coupon = Coupon::create([
            'name' => $label,
            'description' => $request->notes,
            'student_id' => $student->id,
            'duration_days' => $request->duration_days,
            'is_active' => true,
        ]);

        $redemption = $grants->assign($student, $coupon);

        $details = [
            'Access Pass' => $label,
            'Duration' => ((int) $request->duration_days).' day(s)',
            'Expires At' => $redemption->expires_at?->format('M d, Y') ?? 'Active',
        ];
        if ($request->filled('notes')) {
            $details['Notes'] = (string) $request->notes;
        }

        $notifications->send(
            student: $student,
            type: 'plan_update',
            title: "ফ্রি ফুল অ্যাক্সেস যুক্ত হয়েছে ({$request->duration_days} দিন)",
            body: "অ্যাডমিন আপনার অ্যাকাউন্টে {$request->duration_days} দিনের জন্য সব বই, কোর্স ও AI টুল আনলক করেছেন।",
            data: ['url' => '/dashboard'],
            mandatory: true
        );

        $this->notifyStudent(
            $student,
            "Free Full Access Granted ({$request->duration_days} days)",
            'Full Access Granted',
            'An administrator has granted you full access to Sikhun books, courses, and AI tools.',
            $details
        );

        return back()->with('success', 'Full access granted to student.');
    }

    public function sendOffer(Request $request, Student $student, NotificationService $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:1500'],
            'action_url' => ['nullable', 'string', 'max:500'],
            'send_push' => ['nullable', 'boolean'],
            'send_email' => ['nullable', 'boolean'],
        ]);

        $sendPush = $request->has('send_push') ? $request->boolean('send_push') : true;
        $sendEmail = $request->has('send_email') ? $request->boolean('send_email') : true;

        if (! $sendPush && ! $sendEmail) {
            return back()->withErrors([
                'channels' => 'Please select at least one delivery channel (Push Notification or Email).',
            ]);
        }

        if ($sendEmail && empty($student->email)) {
            if (! $sendPush) {
                return back()->withErrors([
                    'channels' => 'This student does not have an email address on file.',
                ]);
            }
            $sendEmail = false;
        }

        $actionUrl = trim((string) ($validated['action_url'] ?? '')) ?: '/dashboard';

        if ($sendPush) {
            $notifications->send(
                student: $student,
                type: 'special_offer',
                title: $validated['title'],
                body: $validated['body'],
                data: ['url' => $actionUrl],
                mandatory: true
            );
        }

        if ($sendEmail) {
            $this->notifyStudent(
                $student,
                $validated['title'],
                $validated['title'],
                $validated['body'],
                ['Link' => str_starts_with($actionUrl, 'http') ? $actionUrl : url($actionUrl)]
            );
        }

        $channels = [];
        if ($sendPush) {
            $channels[] = 'In-App & Firebase Push';
        }
        if ($sendEmail) {
            $channels[] = 'Email';
        }

        return back()->with('success', 'Personal offer sent via '.implode(' & ', $channels).'.');
    }

    public function addBookToShelf(Request $request, Student $student, NotificationService $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'exists:books,id'],
        ]);

        $book = Book::findOrFail($validated['book_id']);

        BookShelf::updateOrCreate(
            ['student_id' => $student->id, 'book_id' => $book->id],
            ['source' => 'admin', 'added_at' => now()]
        );

        $notifications->send(
            student: $student,
            type: 'plan_update',
            title: "নতুন বই বুকশেলফে যুক্ত হয়েছে: {$book->title}",
            body: "অ্যাডমিন '{$book->title}' বইটি আপনার বুকশেলফে যুক্ত করেছেন। এখনই পড়া শুরু করুন!",
            data: ['url' => '/library/'.$book->slug, 'book_id' => $book->id],
            mandatory: true
        );

        return back()->with('success', "Book '{$book->title}' added to student's bookshelf.");
    }

    public function removeBookFromShelf(Student $student, Book $book): RedirectResponse
    {
        BookShelf::where('student_id', $student->id)->where('book_id', $book->id)->delete();

        return back()->with('success', "Book '{$book->title}' removed from student's bookshelf.");
    }

    public function deleteUploadedBook(Student $student, MyBook $myBook): RedirectResponse
    {
        abort_unless((int) $myBook->student_id === (int) $student->id, 404);
        $myBook->delete();

        return back()->with('success', 'Uploaded personal book removed.');
    }

    /**
     * Send an email notification to the student without blocking the admin action on mail errors.
     *
     * @param  array<string, string>  $details
     */
    private function notifyStudent(Student $student, string $subject, string $heading, string $summary, array $details = []): void
    {
        if (empty($student->email)) {
            return;
        }

        try {
            Mail::to($student->email)->send(new AdminStudentActionMail($student, $subject, $heading, $summary, $details));
        } catch (\Throwable $e) {
            Log::warning('Failed to send admin student action email', [
                'student_id' => $student->id,
                'email' => $student->email,
                'subject' => $subject,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
