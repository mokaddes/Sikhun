<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\QuestionBank;
use App\Models\QuestionSubject;
use App\Models\Student;
use App\Models\StudentSubscription;
use App\Services\Questions\QuestionAiStructuringService;
use App\Services\Questions\QuestionJsonImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

class CqQuestionBankTest extends TestCase
{
    use RefreshDatabase;

    private function createStudent(bool $pro = false): Student
    {
        $student = Student::create([
            'name' => $pro ? 'Pro CQ Student' : 'Free CQ Student',
            'email' => ($pro ? 'pro-cq-' : 'free-cq-') . uniqid() . '@example.com',
            'password' => Hash::make('password123'),
            'type' => 'hsc',
            'status' => 'active',
            'referral_code' => strtoupper(substr(md5(uniqid()), 0, 8)),
        ]);

        if ($pro) {
            $plan = Plan::create([
                'name' => 'Pro Scholar',
                'slug' => 'pro-' . uniqid(),
                'price_monthly' => 199,
                'price_total' => 199,
                'duration_months' => 1,
                'is_active' => true,
                'is_free' => false,
            ]);

            StudentSubscription::create([
                'student_id' => $student->id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'started_at' => now()->subDay(),
                'expires_at' => now()->addMonth(),
            ]);
        }

        return $student;
    }

    public function test_cq_json_import_persists_structured_parts_and_drive_answer_flags(): void
    {
        $payload = json_encode([
            'series' => 'hsc-cq-bank',
            'subject' => 'জীববিজ্ঞান',
            'exams' => [
                [
                    'id' => 'hsc-bio-cq-1',
                    'title' => 'HSC জীববিজ্ঞান — ঢাকা বোর্ড ২০২৩ (সৃজনশীল)',
                    'questions' => [
                        [
                            'index' => 1,
                            'question_type' => 'cq',
                            'subject' => 'জীববিজ্ঞান',
                            'topic' => 'কোষ ও এর গঠন',
                            'question' => 'রাফি অণুবীক্ষণ যন্ত্রে একটি উদ্ভিদ কোষ পর্যবেক্ষণ করল।',
                            'parts' => [
                                ['key' => 'ক', 'marks' => 1, 'question' => 'কোষ কী?', 'answer' => 'জীবদেহের গঠন ও কাজের একককে কোষ বলে।'],
                                ['key' => 'খ', 'marks' => 2, 'question' => 'মাইটোকন্ড্রিয়াকে কোষের পাওয়ার হাউস বলা হয় কেন?', 'answer' => 'শক্তি উৎপাদন করে।'],
                                ['key' => 'গ', 'marks' => 3, 'question' => 'পর্যবেক্ষিত কোষটির চিহ্নিত চিত্র অঙ্কন করো।', 'answer' => 'উদ্ভিদ কোষে কোষপ্রাচীর ও ক্লোরোপ্লাস্ট থাকে।'],
                                ['key' => 'ঘ', 'marks' => 4, 'question' => 'উদ্দীপকের অঙ্গাণুটির গুরুত্ব বিশ্লেষণ করো।', 'answer' => 'সালোকসংশ্লেষণ ছাড়া জীবজগৎ অচল।'],
                            ],
                        ],
                    ],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $importer = app(QuestionJsonImportService::class);
        $result = $importer->importJsonContent($payload, ['segment' => 'hsc', 'status' => 'active']);

        $this->assertEquals(1, $result['total_inserted']);

        $q = QuestionBank::first();
        $this->assertNotNull($q);
        $this->assertEquals('cq', $q->question_type);
        $this->assertEquals('CQ', $q->correct_option);
        $this->assertEquals(10.00, (float) $q->marks);
        $this->assertEquals('drive', $q->meta['answer_source'] ?? null);
        $this->assertCount(4, $q->options);
    }

    public function test_free_student_sees_ka_kha_drive_answers_and_ga_gha_are_locked(): void
    {
        $free = $this->createStudent(false);
        $pro = $this->createStudent(true);
        $subject = QuestionSubject::create([
            'name_bn' => 'পদার্থবিজ্ঞান',
            'name_en' => 'Physics',
            'slug' => 'physics',
            'segment' => 'hsc',
            'is_active' => true,
        ]);

        QuestionBank::create([
            'segment' => 'hsc',
            'subject_id' => $subject->id,
            'exam_name' => 'HSC Physics Dhaka 2024',
            'origin_tag' => 'HSC-PHY-2024',
            'question_text' => 'একটি গাড়ি 10 m/s বেগে চলছে।',
            'question_type' => 'cq',
            'options' => [
                ['key' => 'ক', 'marks' => 1, 'question' => 'ত্বরণ কী?', 'answer' => 'বেগ পরিবর্তনের হার।'],
                ['key' => 'খ', 'marks' => 2, 'question' => 'সুষম বেগ ব্যাখ্যা করো।', 'answer' => 'বেগের মান ও দিক অপরিবর্তিত।'],
                ['key' => 'গ', 'marks' => 3, 'question' => 'অতিক্রান্ত দূরত্ব নির্ণয় করো।', 'answer' => 'প্রো উত্তর গ'],
                ['key' => 'ঘ', 'marks' => 4, 'question' => 'গতির প্রকৃতি বিশ্লেষণ করো।', 'answer' => 'প্রো উত্তর ঘ'],
            ],
            'correct_option' => 'CQ',
            'marks' => 10.00,
            'status' => 'active',
            'is_public_to_all' => true,
            'meta' => ['answer_source' => 'drive', 'has_answers' => true],
        ]);

        // Free user check: ক & খ intact, গ & ঘ stripped and locked
        $this->actingAs($free, 'web')
            ->get('/question-bank?sector=hsc&type=cq')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('isPaid', false)
                ->where('questions.data.0.options.0.answer', 'বেগ পরিবর্তনের হার।')
                ->where('questions.data.0.options.1.answer', 'বেগের মান ও দিক অপরিবর্তিত।')
                ->where('questions.data.0.options.2.answer', null)
                ->where('questions.data.0.options.2.locked', true)
                ->where('questions.data.0.options.3.answer', null)
                ->where('questions.data.0.options.3.locked', true)
            );

        // Pro user check: all 4 answers unlocked
        $this->actingAs($pro, 'web')
            ->get('/question-bank?sector=hsc&type=cq')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('isPaid', true)
                ->where('questions.data.0.options.2.answer', 'প্রো উত্তর গ')
                ->where('questions.data.0.options.2.locked', false)
                ->where('questions.data.0.options.3.answer', 'প্রো উত্তর ঘ')
                ->where('questions.data.0.options.3.locked', false)
            );
    }

    public function test_unanswered_cq_caches_ai_answer_in_db_and_gates_try_another_for_pro(): void
    {
        $free = $this->createStudent(false);
        $pro = $this->createStudent(true);
        $subject = QuestionSubject::create([
            'name_bn' => 'রসায়ন',
            'name_en' => 'Chemistry',
            'slug' => 'chemistry',
            'segment' => 'hsc',
            'is_active' => true,
        ]);

        $cq = QuestionBank::create([
            'segment' => 'hsc',
            'subject_id' => $subject->id,
            'exam_name' => 'HSC Chemistry Sylhet 2024',
            'origin_tag' => 'HSC-CHEM-2024',
            'question_text' => 'পাত্র-ক তে 0.1 M NaOH আছে।',
            'question_type' => 'cq',
            'options' => [
                ['key' => 'ক', 'marks' => 1, 'question' => 'মোলারিটি কী?', 'answer' => null],
                ['key' => 'খ', 'marks' => 2, 'question' => 'তাপমাত্রায় মোলারিটি বদলায় কেন?', 'answer' => null],
                ['key' => 'গ', 'marks' => 3, 'question' => 'pH নির্ণয় করো।', 'answer' => null],
                ['key' => 'ঘ', 'marks' => 4, 'question' => 'প্রশমন বিক্রিয়া বিশ্লেষণ করো।', 'answer' => null],
            ],
            'correct_option' => 'CQ',
            'marks' => 10.00,
            'status' => 'active',
            'is_public_to_all' => true,
            'meta' => ['answer_source' => 'none', 'has_answers' => false],
        ]);

        $mock = Mockery::mock(QuestionAiStructuringService::class);
        $mock->shouldReceive('generateCqAnswer')
            ->once()
            ->with(Mockery::any(), 'রসায়ন', false, [])
            ->andReturn([
                'ক' => 'প্রতি লিটার দ্রবণে দ্রবীভূত দ্রবের মোল সংখ্যা।',
                'খ' => 'আয়তন তাপমাত্রার সাথে পরিবর্তিত হয়।',
                'গ' => 'pOH = 1, সুতরাং pH = 13।',
                'ঘ' => 'তীব্র ক্ষার ও এসিডের প্রশমন বিশ্লেষণ।',
            ]);
        $mock->shouldReceive('generateCqAnswer')
            ->once()
            ->with(Mockery::any(), 'রসায়ন', true, Mockery::type('array'))
            ->andReturn([
                'ক' => 'বিকল্প সংজ্ঞা ক।',
                'খ' => 'বিকল্প ব্যাখ্যা খ।',
                'গ' => 'বিকল্প সমাধান গ।',
                'ঘ' => 'বিকল্প বিশ্লেষণ ঘ।',
            ]);
        $this->app->instance(QuestionAiStructuringService::class, $mock);

        // 1. Free user clicks "Generate AI Answer" -> caches all 4 in DB, returns ক & খ free (গ & ঘ locked)
        $this->actingAs($free, 'web')
            ->postJson("/question-bank/{$cq->id}/cq-answer", ['regenerate' => false])
            ->assertStatus(200)
            ->assertJsonPath('source', 'ai_cached')
            ->assertJsonPath('parts.0.answer', 'প্রতি লিটার দ্রবণে দ্রবীভূত দ্রবের মোল সংখ্যা।')
            ->assertJsonPath('parts.2.answer', null)
            ->assertJsonPath('parts.2.locked', true);

        // 2. Free user tries "Try Another Answer" -> 403 Pro required
        $this->actingAs($free, 'web')
            ->postJson("/question-bank/{$cq->id}/cq-answer", ['regenerate' => true])
            ->assertStatus(403)
            ->assertJsonPath('requires_upgrade', true);

        // 3. Pro user clicks "Try Another Answer" -> generates alternative answer & saves in meta
        $this->actingAs($pro, 'web')
            ->postJson("/question-bank/{$cq->id}/cq-answer", ['regenerate' => true])
            ->assertStatus(200)
            ->assertJsonPath('source', 'ai_alternative')
            ->assertJsonPath('alternative_answers.0.answers.গ', 'বিকল্প সমাধান গ।');

        $cq->refresh();
        $this->assertEquals('ai_cached', $cq->meta['answer_source'] ?? null);
        $this->assertCount(1, $cq->meta['alternative_cq_answers'] ?? []);
    }
}
