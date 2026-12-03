<?php

namespace Tests\Feature;

use App\Mail\AdminStudentActionMail;
use App\Models\Admin;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdminSendOfferChannelTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Offer Admin',
            'email' => 'offer-admin-'.uniqid().'@sikhun.test',
            'password' => 'password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    private function student(): Student
    {
        return Student::create([
            'name' => 'Offer Student',
            'email' => 'offer-student-'.uniqid().'@sikhun.test',
            'password' => 'password',
            'type' => 'hsc',
            'status' => 'active',
            'referral_code' => 'OF'.strtoupper(uniqid()),
        ]);
    }

    public function test_can_send_push_only_without_email(): void
    {
        Mail::fake();
        Queue::fake();
        $admin = $this->admin();
        $student = $this->student();

        $this->actingAs($admin, 'admin')
            ->post("/admin/students/{$student->id}/send-offer", [
                'title' => 'Push Only Offer',
                'body' => 'Special push-only alert.',
                'action_url' => '/subscription/plans',
                'send_push' => true,
                'send_email' => false,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Personal offer sent via In-App & Firebase Push.');

        $this->assertSame(1, $student->notifications()->count());
        Mail::assertNothingSent();
    }

    public function test_can_send_email_only_without_push(): void
    {
        Mail::fake();
        Queue::fake();
        $admin = $this->admin();
        $student = $this->student();

        $this->actingAs($admin, 'admin')
            ->post("/admin/students/{$student->id}/send-offer", [
                'title' => 'Email Only Offer',
                'body' => 'Special email-only alert.',
                'action_url' => '/subscription/plans',
                'send_push' => false,
                'send_email' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Personal offer sent via Email.');

        $this->assertSame(0, $student->notifications()->count());
        Mail::assertSent(AdminStudentActionMail::class, fn ($m) => $m->hasTo($student->email));
    }

    public function test_can_send_both_push_and_email(): void
    {
        Mail::fake();
        Queue::fake();
        $admin = $this->admin();
        $student = $this->student();

        $this->actingAs($admin, 'admin')
            ->post("/admin/students/{$student->id}/send-offer", [
                'title' => 'Both Channels Offer',
                'body' => 'Sent via both.',
                'action_url' => '/subscription/plans',
                'send_push' => true,
                'send_email' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Personal offer sent via In-App & Firebase Push & Email.');

        $this->assertSame(1, $student->notifications()->count());
        Mail::assertSent(AdminStudentActionMail::class, fn ($m) => $m->hasTo($student->email));
    }

    public function test_rejects_sending_when_neither_channel_is_selected(): void
    {
        Mail::fake();
        Queue::fake();
        $admin = $this->admin();
        $student = $this->student();

        $this->actingAs($admin, 'admin')
            ->post("/admin/students/{$student->id}/send-offer", [
                'title' => 'No Channel Offer',
                'body' => 'Should fail validation.',
                'send_push' => false,
                'send_email' => false,
            ])
            ->assertSessionHasErrors('channels');

        $this->assertSame(0, $student->notifications()->count());
        Mail::assertNothingSent();
    }
}
