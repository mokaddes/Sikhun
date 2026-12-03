<?php

namespace App\Services;

use App\Models\ExamSession;
use App\Models\Plan;
use App\Models\Student;
use App\Models\StudentSubscription;
use Illuminate\Support\Facades\DB;

class AiExamQuotaService
{
    public function __construct(private AccessGrantService $accessGrantService) {}

    /**
     * Atomically reserve 1 AI exam credit before dispatching AI generation.
     *
     * @return array{allowed: bool, charged: bool, source: ?string, subscription_id: ?int}
     */
    public function reserve(Student $student): array
    {
        if ($this->accessGrantService->hasActiveAccess($student)) {
            return [
                'allowed' => true,
                'charged' => false,
                'source' => 'grant',
                'subscription_id' => null,
            ];
        }

        $sub = $student->activeSubscription()->first();
        if ($sub && $sub->expires_at && $sub->expires_at->isFuture()) {
            $updated = StudentSubscription::query()
                ->whereKey($sub->id)
                ->where('ai_exam_count_remaining', '>', 0)
                ->decrement('ai_exam_count_remaining');

            if ($updated === 1) {
                return [
                    'allowed' => true,
                    'charged' => true,
                    'source' => 'subscription',
                    'subscription_id' => (int) $sub->id,
                ];
            }

            return [
                'allowed' => false,
                'charged' => false,
                'source' => 'subscription',
                'subscription_id' => (int) $sub->id,
            ];
        }

        $trialLimit = (int) (Plan::where('is_active', true)->max('trial_ai_minutes') ?: 10);
        $canUseTrial = $student->isInTrial() || ! Plan::where('is_free', true)->exists();

        if ($canUseTrial) {
            $updated = Student::query()
                ->whereKey($student->id)
                ->where('ai_trial_minutes_used', '<', $trialLimit)
                ->increment('ai_trial_minutes_used');

            if ($updated === 1) {
                return [
                    'allowed' => true,
                    'charged' => true,
                    'source' => 'trial',
                    'subscription_id' => null,
                ];
            }
        }

        return [
            'allowed' => false,
            'charged' => false,
            'source' => null,
            'subscription_id' => null,
        ];
    }

    /**
     * Refund a raw reservation if creating/dispatching the exam fails before queueing.
     *
     * @param  array{allowed: bool, charged: bool, source: ?string, subscription_id: ?int}  $reservation
     */
    public function refundReservation(Student $student, array $reservation): void
    {
        if (! ($reservation['charged'] ?? false)) {
            return;
        }

        if (($reservation['source'] ?? null) === 'subscription' && ! empty($reservation['subscription_id'])) {
            StudentSubscription::query()
                ->whereKey($reservation['subscription_id'])
                ->increment('ai_exam_count_remaining');

            return;
        }

        if (($reservation['source'] ?? null) === 'trial') {
            Student::query()
                ->whereKey($student->id)
                ->where('ai_trial_minutes_used', '>', 0)
                ->decrement('ai_trial_minutes_used');
        }
    }

    /**
     * Idempotently refund a charged ExamSession when generation failed before calling the AI provider.
     */
    public function refundSession(ExamSession $session): void
    {
        DB::transaction(function () use ($session): void {
            $flipped = ExamSession::query()
                ->whereKey($session->id)
                ->where('is_ai_generated', true)
                ->where('quota_charged', true)
                ->update(['quota_charged' => false]);

            if ($flipped !== 1) {
                return;
            }

            $student = $session->student;
            if (! $student) {
                return;
            }

            $config = $session->config ?? [];
            $source = $config['quota_source'] ?? null;
            $subId = $config['quota_subscription_id'] ?? null;

            if ($source === 'subscription' && $subId) {
                StudentSubscription::query()
                    ->whereKey($subId)
                    ->increment('ai_exam_count_remaining');

                return;
            }

            if ($source === 'trial') {
                Student::query()
                    ->whereKey($student->id)
                    ->where('ai_trial_minutes_used', '>', 0)
                    ->decrement('ai_trial_minutes_used');

                return;
            }

            $sub = $student->activeSubscription()->first();
            if ($sub && $sub->expires_at && $sub->expires_at->isFuture()) {
                StudentSubscription::query()
                    ->whereKey($sub->id)
                    ->increment('ai_exam_count_remaining');
            }
        });
    }
}
