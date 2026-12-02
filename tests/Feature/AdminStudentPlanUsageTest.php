<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AiLog;
use App\Models\AiSession;
use App\Models\EssaySubmission;
use App\Models\ExamSession;
use App\Models\Flashcard;
use App\Models\FlashcardSet;
use App\Models\MyBook;
use App\Models\Plan;
use App\Models\Student;
use App\Models\StudentSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminStudentPlanUsageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Plan Admin',
            'email' => 'plan-admin-'.uniqid().'@sikhun.test',
            'password' => 'password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    private function student(array $overrides = []): Student
    {
        return Student::create(array_merge([
            'name' => 'Test Student',
            'email' => 'student-'.uniqid().'@sikhun.test',
            'password' => 'password',
            'type' => 'admission',
            'status' => 'active',
            'referral_code' => 'REF'.strtoupper(uniqid()),
        ], $overrides));
    }

    public function test_admin_student_show_includes_active_plan_limits_and_remaining_counts(): void
    {
        $admin = $this->admin();
        $student = $this->student();

        $plan = Plan::create([
            'name' => 'Pro Monthly',
            'slug' => 'pro-monthly-'.uniqid(),
            'price_monthly' => 299,
            'ai_chat_minutes' => 300,
            'ai_exam_count' => 25,
            'ai_vision_limit' => 50,
            'upload_book_limit' => 5,
            'monthly_reupload_limit' => 10,
            'ai_explanation_count' => 100,
            'monthly_ai_cost_limit_usd' => 2.50,
            'is_active' => true,
            'is_free' => false,
        ]);

        StudentSubscription::create([
            'student_id' => $student->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'ai_chat_minutes_remaining' => 180,
            'ai_exam_count_remaining' => 18,
            'ai_vision_remaining' => 35,
            'monthly_reuploads_remaining' => 7,
            'started_at' => now()->subDays(5),
            'expires_at' => now()->addDays(25),
        ]);

        MyBook::create([
            'student_id' => $student->id,
            'title' => 'My Physics Notes',
            'file_path' => 'uploads/physics.pdf',
            'status' => 'ready',
        ]);

        $response = $this->actingAs($admin, 'admin')->get("/admin/students/{$student->id}");

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Students/Show')
            ->where('planUsage.plan_name', 'Pro Monthly')
            ->where('planUsage.status', 'active')
            ->where('planUsage.has_active_subscription', true)
            ->where('planUsage.ai_explain_enabled', true)
            ->where('planUsage.ai_explanation_limit', 100)
            ->where('planUsage.monthly_ai_cost.limit_usd', 2.5)
            ->where('planUsage.quotas.0.key', 'ai_chat_minutes')
            ->where('planUsage.quotas.0.limit', 300)
            ->where('planUsage.quotas.0.used', 120)
            ->where('planUsage.quotas.0.remaining', 180)
            ->where('planUsage.quotas.1.key', 'ai_exam_count')
            ->where('planUsage.quotas.1.limit', 25)
            ->where('planUsage.quotas.1.used', 7)
            ->where('planUsage.quotas.1.remaining', 18)
            ->where('planUsage.quotas.2.key', 'ai_vision')
            ->where('planUsage.quotas.2.limit', 50)
            ->where('planUsage.quotas.2.used', 15)
            ->where('planUsage.quotas.2.remaining', 35)
            ->where('planUsage.quotas.3.key', 'upload_book_slots')
            ->where('planUsage.quotas.3.limit', 5)
            ->where('planUsage.quotas.3.used', 1)
            ->where('planUsage.quotas.3.remaining', 4)
            ->where('planUsage.quotas.4.key', 'monthly_reuploads')
            ->where('planUsage.quotas.4.limit', 10)
            ->where('planUsage.quotas.4.used', 3)
            ->where('planUsage.quotas.4.remaining', 7)
        );
    }

    public function test_admin_student_show_includes_trial_limits_when_no_subscription(): void
    {
        $admin = $this->admin();
        $student = $this->student([
            'ai_trial_minutes_used' => 4,
            'ai_trial_vision_used' => 2,
            'trial_ends_at' => now()->addDays(5),
        ]);

        $response = $this->actingAs($admin, 'admin')->get("/admin/students/{$student->id}");

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Students/Show')
            ->where('planUsage.plan_name', 'Free Trial')
            ->where('planUsage.status', 'trial')
            ->where('planUsage.has_active_subscription', false)
            ->where('planUsage.quotas.0.limit', 10)
            ->where('planUsage.quotas.0.used', 4)
            ->where('planUsage.quotas.0.remaining', 6)
            ->where('planUsage.quotas.2.limit', 10)
            ->where('planUsage.quotas.2.used', 2)
            ->where('planUsage.quotas.2.remaining', 8)
            ->where('planUsage.quotas.3.limit', 1)
            ->where('planUsage.quotas.3.remaining', 1)
            ->where('planUsage.quotas.4.limit', 2)
            ->where('planUsage.quotas.4.remaining', 2)
        );
    }

    public function test_admin_student_show_includes_activity_history_logs(): void
    {
        $admin = $this->admin();
        $student = $this->student();

        ExamSession::create([
            'student_id' => $student->id,
            'title' => 'Physics Chapter 1 MCQ',
            'source_type' => 'book',
            'config' => ['type' => 'mcq'],
            'questions' => [],
            'mode' => 'practice',
            'status' => 'completed',
            'score' => 8,
            'total' => 10,
            'percentage' => 80.00,
            'time_taken_seconds' => 145,
        ]);

        $set = FlashcardSet::create([
            'student_id' => $student->id,
            'title' => 'Vector Formulas',
            'source_label' => 'HSC Physics',
            'generation_status' => 'completed',
            'is_public' => false,
        ]);
        Flashcard::create([
            'flashcard_set_id' => $set->id,
            'front' => 'Dot product formula',
            'back' => 'A·B = |A||B|cosθ',
        ]);

        AiSession::create([
            'student_id' => $student->id,
            'source_type' => 'general',
            'title' => 'Newton Laws Doubt',
            'messages' => [
                ['role' => 'user', 'content' => 'Explain Newton second law'],
                ['role' => 'assistant', 'content' => 'F = ma relates force, mass, and acceleration.'],
            ],
            'tokens_used' => 420,
        ]);

        AiLog::create([
            'student_id' => $student->id,
            'use_case' => 'ai_chat',
            'provider_name' => 'Gemini',
            'model_name' => 'gemini-2.5-flash',
            'status' => 'success',
            'input_tokens' => 120,
            'output_tokens' => 300,
            'total_tokens' => 420,
            'cost' => 0.0012,
            'latency_ms' => 640,
            'prompt' => 'Explain Newton second law',
        ]);

        EssaySubmission::create([
            'student_id' => $student->id,
            'grading_type' => 'hsc_english',
            'essay_text' => 'Education plays a vital role in national development.',
            'result' => ['score' => 7.5],
            'status' => 'completed',
        ]);

        $response = $this->actingAs($admin, 'admin')->get("/admin/students/{$student->id}");

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Students/Show')
            ->where('activityHistory.counts.exams', 1)
            ->where('activityHistory.counts.flashcards', 1)
            ->where('activityHistory.counts.chats', 1)
            ->where('activityHistory.counts.ai_logs', 1)
            ->where('activityHistory.counts.essays', 1)
            ->where('activityHistory.counts.total', 5)
            ->where('activityHistory.exams.0.title', 'Physics Chapter 1 MCQ')
            ->where('activityHistory.exams.0.score', 8)
            ->where('activityHistory.flashcards.0.title', 'Vector Formulas')
            ->where('activityHistory.flashcards.0.cards_count', 1)
            ->where('activityHistory.chats.0.title', 'Newton Laws Doubt')
            ->where('activityHistory.chats.0.message_count', 2)
            ->where('activityHistory.ai_logs.0.use_case', 'ai_chat')
            ->where('activityHistory.essays.0.score', 7.5)
        );
    }
}
