<?php

namespace Tests\Feature;

use App\Jobs\GenerateExamQuestions;
use App\Models\Admin;
use App\Models\ExamSession;
use App\Models\Plan;
use App\Models\Student;
use App\Models\StudentSubscription;
use App\Services\Ai\BookChunkRetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AiExamQuotaTest extends TestCase
{
    use RefreshDatabase;

    private function createStudentWithPlan(int $aiExamLimit = 2): array
    {
        $plan = Plan::create([
            'name' => 'Free Plan',
            'slug' => 'free-'.uniqid(),
            'price_monthly' => 0,
            'ai_chat_minutes' => 20,
            'ai_exam_count' => $aiExamLimit,
            'ai_vision_limit' => 3,
            'is_free' => true,
            'is_active' => true,
        ]);

        $student = Student::create([
            'name' => 'Quota Student',
            'email' => 'quota-'.uniqid().'@sikhun.test',
            'password' => 'password',
            'type' => 'hsc',
            'status' => 'active',
            'referral_code' => 'QT'.strtoupper(uniqid()),
        ]);

        $sub = StudentSubscription::create([
            'student_id' => $student->id,
            'plan_id' => $plan->id,
            'started_at' => now(),
            'expires_at' => now()->addYear(),
            'ai_chat_minutes_remaining' => 20,
            'ai_exam_count_remaining' => $aiExamLimit,
            'ai_vision_remaining' => 3,
            'status' => 'active',
        ]);

        return [$student, $sub, $plan];
    }

    public function test_ai_exam_quota_is_charged_immediately_on_generation_and_strictly_enforced(): void
    {
        Queue::fake();
        [$student, $sub] = $this->createStudentWithPlan(2);

        $payload = [
            'title' => 'Physics AI Test',
            'source_type' => 'topic',
            'source_text' => 'Newton laws of motion and gravitation',
            'type' => 'mcq',
            'count' => 5,
            'duration' => 10,
            'mode' => 'exam',
        ];

        // 1st AI exam -> allowed, remaining becomes 1 immediately before completion
        $this->actingAs($student, 'web')
            ->post('/exams', $payload)
            ->assertRedirect();

        $this->assertSame(1, $sub->fresh()->ai_exam_count_remaining);
        $this->assertSame(1, $student->examSessions()->aiGenerated()->count());

        // 2nd AI exam -> allowed, remaining becomes 0
        $this->actingAs($student, 'web')
            ->post('/exams', $payload)
            ->assertRedirect();

        $this->assertSame(0, $sub->fresh()->ai_exam_count_remaining);
        $this->assertSame(2, $student->examSessions()->aiGenerated()->count());

        // 3rd AI exam -> blocked with 403, no new exam session, no job dispatched
        $this->actingAs($student, 'web')
            ->post('/exams', $payload)
            ->assertForbidden();

        $this->assertSame(0, $sub->fresh()->ai_exam_count_remaining);
        $this->assertSame(2, $student->examSessions()->aiGenerated()->count());
        Queue::assertPushed(GenerateExamQuestions::class, 2);
    }

    public function test_completing_ai_exam_does_not_double_charge_quota(): void
    {
        Queue::fake();
        [$student, $sub] = $this->createStudentWithPlan(5);

        $this->actingAs($student, 'web')
            ->post('/exams', [
                'title' => 'Chemistry AI Test',
                'source_type' => 'topic',
                'source_text' => 'Organic chemistry hydrocarbons',
                'type' => 'mcq',
                'count' => 5,
                'duration' => 10,
                'mode' => 'practice',
            ])
            ->assertRedirect();

        $this->assertSame(4, $sub->fresh()->ai_exam_count_remaining);

        $exam = $student->examSessions()->latest('id')->firstOrFail();
        $exam->update([
            'status' => 'in_progress',
            'questions' => [
                ['id' => 1, 'question' => 'Formula of methane?', 'options' => ['CH4', 'C2H6'], 'correct_answer' => 'CH4'],
            ],
            'total' => 1,
        ]);

        $this->actingAs($student, 'web')
            ->post("/exams/{$exam->id}/complete", ['answers' => ['1' => 'CH4']])
            ->assertRedirect(route('exams.result', $exam));

        // Still 4 remaining — NOT decremented a second time on completion!
        $this->assertSame(4, $sub->fresh()->ai_exam_count_remaining);
        $this->assertSame('completed', $exam->fresh()->status);
    }

    public function test_free_question_bank_exam_never_consumes_ai_exam_quota(): void
    {
        [$student, $sub] = $this->createStudentWithPlan(5);

        $qbExam = ExamSession::create([
            'student_id' => $student->id,
            'title' => 'কাস্টম মক টেস্ট - বাংলা',
            'source_type' => 'topic',
            'is_ai_generated' => false,
            'quota_charged' => false,
            'config' => ['origin' => 'question_bank', 'type' => 'mcq', 'count' => 1, 'duration' => 10, 'mode' => 'exam'],
            'questions' => [
                ['id' => 1, 'question' => 'বাংলা ভাষার আদি নিদর্শন কোনটি?', 'options' => ['চর্যাপদ', 'শ্রীকৃষ্ণকীর্তন'], 'correct_answer' => 'চর্যাপদ'],
            ],
            'mode' => 'exam',
            'status' => 'in_progress',
            'total' => 1,
            'started_at' => now(),
        ]);

        $this->actingAs($student, 'web')
            ->post("/exams/{$qbExam->id}/complete", ['answers' => ['1' => 'চর্যাপদ']])
            ->assertRedirect(route('exams.result', $qbExam));

        // Quota remains untouched at 5!
        $this->assertSame(5, $sub->fresh()->ai_exam_count_remaining);
        $this->assertSame(0, $student->examSessions()->aiGenerated()->count());
        $this->assertSame(1, $student->examSessions()->questionBank()->count());
    }

    public function test_failed_generation_before_ai_call_refunds_quota(): void
    {
        [$student, $sub] = $this->createStudentWithPlan(3);

        // Simulate reserved quota (remaining 2) for a session with empty source text
        $sub->decrement('ai_exam_count_remaining');
        $exam = ExamSession::create([
            'student_id' => $student->id,
            'title' => 'Empty Source Test',
            'source_type' => 'topic',
            'is_ai_generated' => true,
            'quota_charged' => true,
            'source_text' => '',
            'config' => [
                'origin' => 'ai',
                'type' => 'mcq',
                'count' => 5,
                'quota_source' => 'subscription',
                'quota_subscription_id' => $sub->id,
            ],
            'mode' => 'practice',
            'status' => 'generating',
            'total' => 5,
        ]);

        $job = new GenerateExamQuestions($exam->id);
        $job->handle(app(BookChunkRetrievalService::class));

        // Because failure occurred before calling $provider->chat(), quota is refunded!
        $this->assertSame('failed', $exam->fresh()->status);
        $this->assertFalse($exam->fresh()->quota_charged);
        $this->assertSame(3, $sub->fresh()->ai_exam_count_remaining);
    }

    public function test_admin_student_profile_separates_ai_exams_and_question_bank_exams(): void
    {
        [$student] = $this->createStudentWithPlan(5);

        ExamSession::create([
            'student_id' => $student->id,
            'title' => 'AI Topic Exam',
            'source_type' => 'topic',
            'is_ai_generated' => true,
            'quota_charged' => true,
            'config' => ['origin' => 'ai', 'type' => 'mcq', 'count' => 10],
            'mode' => 'exam',
            'status' => 'completed',
            'total' => 10,
        ]);

        ExamSession::create([
            'student_id' => $student->id,
            'title' => 'কাস্টম মক টেস্ট - সাধারণ জ্ঞান',
            'source_type' => 'topic',
            'is_ai_generated' => false,
            'quota_charged' => false,
            'config' => ['origin' => 'question_bank'],
            'mode' => 'exam',
            'status' => 'completed',
            'total' => 20,
        ]);

        ExamSession::create([
            'student_id' => $student->id,
            'title' => 'কাস্টম মক টেস্ট - ইংরেজি',
            'source_type' => 'topic',
            'is_ai_generated' => false,
            'quota_charged' => false,
            'config' => ['origin' => 'question_bank'],
            'mode' => 'exam',
            'status' => 'completed',
            'total' => 15,
        ]);

        $admin = Admin::create([
            'name' => 'Super Admin',
            'email' => 'admin-'.uniqid().'@sikhun.test',
            'password' => 'password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->get("/admin/students/{$student->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activityHistory.counts.exams', 3)
                ->where('activityHistory.counts.ai_exams', 1)
                ->where('activityHistory.counts.question_bank_exams', 2)
            );
    }

    public function test_api_exams_index_and_settings_return_separated_stats_and_contact_info(): void
    {
        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('data.site_email', 'info@sikhun.com')
            ->assertJsonPath('data.site_whatsapp', '+8801521478130')
            ->assertJsonPath('data.facebook_url', 'https://www.facebook.com/sikhun.page');

        [$student] = $this->createStudentWithPlan(5);

        ExamSession::create([
            'student_id' => $student->id,
            'title' => 'API AI Exam',
            'source_type' => 'topic',
            'is_ai_generated' => true,
            'quota_charged' => true,
            'config' => ['origin' => 'ai', 'type' => 'mcq', 'count' => 10],
            'mode' => 'exam',
            'status' => 'completed',
            'total' => 10,
        ]);

        ExamSession::create([
            'student_id' => $student->id,
            'title' => 'কাস্টম মক টেস্ট - বাংলা',
            'source_type' => 'topic',
            'is_ai_generated' => false,
            'quota_charged' => false,
            'config' => ['origin' => 'question_bank'],
            'mode' => 'exam',
            'status' => 'completed',
            'total' => 20,
        ]);

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/exams')
            ->assertOk()
            ->assertJsonPath('meta.stats.total', 2)
            ->assertJsonPath('meta.stats.ai_exams', 1)
            ->assertJsonPath('meta.stats.question_bank_exams', 1);
    }
}
