<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AiLog;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminAiLogsFilterAndCostTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Logs Admin',
            'email' => 'logs-admin-'.uniqid().'@sikhun.test',
            'password' => 'password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    private function student(string $name): Student
    {
        return Student::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'.'.uniqid().'@sikhun.test',
            'password' => 'password',
            'type' => 'admission',
            'status' => 'active',
            'referral_code' => 'LOG'.strtoupper(uniqid()),
        ]);
    }

    public function test_stats_update_dynamically_with_filters_and_calculate_specific_user_cost(): void
    {
        $admin = $this->admin();
        $studentA = $this->student('Mahfuz Mubasshir');
        $studentB = $this->student('Nusrat Jahan');

        // Student A: 2 calls (1 exam_gen, 1 book_chat)
        AiLog::create([
            'student_id' => $studentA->id,
            'user_type' => 'student',
            'user_name' => $studentA->name,
            'user_email' => $studentA->email,
            'use_case' => 'exam_gen',
            'model_name' => 'deepseek-v4-flash',
            'status' => 'success',
            'total_tokens' => 3000,
            'cost' => 0.0010,
            'latency_ms' => 2000,
        ]);

        AiLog::create([
            'student_id' => $studentA->id,
            'user_type' => 'student',
            'user_name' => $studentA->name,
            'user_email' => $studentA->email,
            'use_case' => 'book_chat',
            'model_name' => 'deepseek-v4-flash',
            'status' => 'failed',
            'total_tokens' => 500,
            'cost' => 0.0005,
            'latency_ms' => 1000,
        ]);

        // Student B: 1 call
        AiLog::create([
            'student_id' => $studentB->id,
            'user_type' => 'student',
            'user_name' => $studentB->name,
            'user_email' => $studentB->email,
            'use_case' => 'flashcard_gen',
            'model_name' => 'gemini-2.5-flash',
            'status' => 'success',
            'total_tokens' => 1500,
            'cost' => 0.0020,
            'latency_ms' => 4000,
        ]);

        // Admin call
        AiLog::create([
            'admin_id' => $admin->id,
            'user_type' => 'admin',
            'user_name' => $admin->name,
            'user_email' => $admin->email,
            'use_case' => 'blog_rewrite',
            'model_name' => 'gemini-2.5-pro',
            'status' => 'success',
            'total_tokens' => 5000,
            'cost' => 0.0100,
            'latency_ms' => 6000,
        ]);

        // 1. Filter by user_type=student -> stats reflect only the 3 student logs
        $this->actingAs($admin, 'admin')
            ->get('/admin/ai-logs?user_type=student')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AiLogs/Index')
                ->where('stats.total_calls', 3)
                ->where('stats.successful_calls', 2)
                ->where('stats.failed_calls', 1)
                ->where('stats.total_tokens', 5000)
                ->where('stats.total_cost', 0.0035)
                ->where('stats.avg_latency_ms', 3000)
                ->where('selectedUserCost', null)
                ->has('topUserCosts', 2)
            );

        // 2. Filter by specific student_id -> stats & selectedUserCost reflect only Student A
        $this->actingAs($admin, 'admin')
            ->get("/admin/ai-logs?student_id={$studentA->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AiLogs/Index')
                ->where('stats.total_calls', 2)
                ->where('stats.successful_calls', 1)
                ->where('stats.failed_calls', 1)
                ->where('stats.total_tokens', 3500)
                ->where('stats.total_cost', 0.0015)
                ->where('stats.avg_latency_ms', 2000)
                ->where('selectedUserCost.type', 'student')
                ->where('selectedUserCost.id', $studentA->id)
                ->where('selectedUserCost.name', 'Mahfuz Mubasshir')
                ->where('selectedUserCost.total_calls', 2)
                ->where('selectedUserCost.total_cost', 0.0015)
                ->has('selectedUserCost.by_use_case', 2)
                ->where('selectedUserCost.by_use_case.0.use_case', 'exam_gen')
                ->where('selectedUserCost.by_use_case.0.cost', 0.001)
            );
    }
}
