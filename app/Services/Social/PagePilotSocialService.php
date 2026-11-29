<?php

namespace App\Services\Social;

use App\Models\AdmissionNotice;
use App\Models\BlogPost;
use App\Models\Course;
use App\Models\JobCircular;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PagePilotSocialService
{
    public function __construct(
        protected SocialCardGeneratorService $cardGenerator
    ) {}
    public function getWebhookUrl(): ?string
    {
        return SiteSetting::where('key', 'pagepilot_webhook_url')->value('value')
            ?: config('services.pagepilot.webhook_url', 'https://pagepilotbd.com/api/v1/pages/1299709296552706/trigger');
    }

    public function getApiKey(): ?string
    {
        return SiteSetting::where('key', 'pagepilot_api_key')->value('value')
            ?: config('services.pagepilot.api_key', 'pp_sec_44350dm0rtZ3kshrDTYM9CcmXS1VaPH2y2sh');
    }

    public function isAutoPublishEnabled(): bool
    {
        $val = SiteSetting::where('key', 'pagepilot_auto_publish')->value('value');
        if ($val === null) {
            return true; // default enabled
        }

        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    public function sendPost(array $payload): array
    {
        $url = $this->getWebhookUrl();
        $key = $this->getApiKey();

        if (empty($url) || empty($key)) {
            return [
                'success' => false,
                'message' => 'PagePilotBD API Webhook URL বা API Key কনফিগার করা নেই।',
            ];
        }

        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'X-PagePilot-Key' => $key,
                    'Accept' => 'application/json',
                ])
                ->post($url, $payload);

            if ($response->successful()) {
                return $response->json();
            }

            Log::error('PagePilotSocialService: Trigger failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return [
                'success' => false,
                'message' => $response->json('message') ?? ('PagePilot API Error (HTTP ' . $response->status() . ')'),
            ];
        } catch (\Throwable $e) {
            Log::error('PagePilotSocialService: Exception', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'message' => 'সার্ভার সংযোগে ত্রুটি: ' . $e->getMessage(),
            ];
        }
    }

    protected function isFacebookImageUrl(?string $url): bool
    {
        if (! $url) {
            return false;
        }

        $path = strtolower((string) parse_url($url, PHP_URL_PATH));
        if ($path === '') {
            return false;
        }

        return (bool) preg_match('/\.(jpe?g|png|gif|webp|tiff?|heif)$/i', $path);
    }

    public function publishAdmissionNotice(AdmissionNotice $notice): array
    {
        $imageUrl = $notice->featured_image_url ?: $notice->notice_image_url;
        if (! $imageUrl && $notice->featured_image) {
            $imageUrl = str_starts_with($notice->featured_image, 'http')
                ? $notice->featured_image
                : asset('storage/' . $notice->featured_image);
        }

        // If no Facebook-compatible image is available (e.g. PDF notice), generate a PNG social card
        if (! $this->isFacebookImageUrl($imageUrl)) {
            $imageUrl = $this->cardGenerator->generateAdmissionCard($notice);
        }

        $summary = "ভর্তি সংক্রান্ত গুরুত্বপূর্ণ সময়সূচি:\n"
            . ($notice->application_start_text ? "• আবেদন শুরু: {$notice->application_start_text}\n" : "")
            . ($notice->application_deadline_text ? "• শেষ তারিখ: {$notice->application_deadline_text}\n" : "")
            . ($notice->application_fee ? "• আবেদন ফি: {$notice->application_fee}\n" : "");

        return $this->sendPost([
            'title' => $notice->title,
            'url' => url('/admission-notice/' . $notice->slug),
            'type' => 'admission',
            'category' => $notice->institution_name ?? 'বিশ্ববিদ্যালয় ভর্তি',
            'summary' => $summary,
            'image_url' => $imageUrl,
        ]);
    }

    public function publishJobCircular(JobCircular $job): array
    {
        $imageUrl = $job->image_url
            ? (str_starts_with($job->image_url, 'http') ? $job->image_url : asset('storage/' . $job->image_url))
            : null;

        // Teletalk & BPSC store circular PDFs in image_url; Facebook /photos requires JPG/PNG/GIF/WebP
        if (! $this->isFacebookImageUrl($imageUrl)) {
            $imageUrl = $this->cardGenerator->generateJobCard($job);
        }

        $summary = "প্রতিষ্ঠানের নাম: {$job->organization}\n"
            . ($job->job_type ? "ধরন: {$job->job_type} | " : "")
            . ($job->vacancy ? "পদসংখ্যা: {$job->vacancy} | " : "")
            . ($job->deadline ? "আবেদনের শেষ তারিখ: " . $job->deadline->format('d/m/Y') : "");

        return $this->sendPost([
            'title' => $job->title,
            'url' => url('/job-news/' . $job->slug),
            'type' => 'job',
            'category' => $job->category ?? 'চাকরির খবর',
            'summary' => $summary,
            'image_url' => $imageUrl,
        ]);
    }

    public function publishBlogPost(BlogPost $post): array
    {
        $imageUrl = $post->featured_image_url;

        // If no Facebook-compatible image is available, generate a PNG social card
        if (! $this->isFacebookImageUrl($imageUrl)) {
            $imageUrl = $this->cardGenerator->generateBlogCard($post);
        }

        return $this->sendPost([
            'title' => $post->title,
            'url' => url('/blog/' . $post->slug),
            'type' => 'blog',
            'category' => $post->category?->name ?? 'শিক্ষা ও ক্যারিয়ার',
            'summary' => $post->excerpt,
            'image_url' => $imageUrl,
        ]);
    }

    public function publishCourse(Course $course): array
    {
        $imageUrl = $course->cover_image
            ? (str_starts_with($course->cover_image, 'http') ? $course->cover_image : asset('storage/' . $course->cover_image))
            : null;

        // If no image is available, generate an SVG / photo card
        if (! $imageUrl) {
            $imageUrl = $this->cardGenerator->generateCourseCard($course);
        }

        $priceText = $course->price ? '৳' . number_format($course->price) : 'ফ্রি';
        $summary = "কোর্সের বিবরণ:\n"
            . "• ইন্সট্রাক্টর: " . ($course->mentor?->name ?: 'শিখুন মেন্টরশিপ টিম') . "\n"
            . "• কোর্স ফি: {$priceText}" . ($course->original_price ? " (পূর্বমূল্য ৳" . number_format($course->original_price) . ")" : "") . "\n"
            . "• লেভেল: " . ($course->level ?: 'সকল লেভেলের জন্য') . "\n"
            . ($course->short_description ? strip_tags($course->short_description) : '');

        return $this->sendPost([
            'title' => $course->title,
            'url' => url('/courses/' . $course->slug),
            'type' => 'course',
            'category' => $course->category?->name ?? 'অনলাইন কোর্স',
            'summary' => $summary,
            'image_url' => $imageUrl,
        ]);
    }

    public function testConnection(): array
    {
        // Generate a sample SVG/PNG card for test
        $dummyNotice = new AdmissionNotice([
            'id' => 999,
            'title' => 'শিখুন (Sikhun.com) x PagePilotBD স্বয়ংক্রিয় ফেসবুক পোস্ট টেস্ট',
            'slug' => 'test-integration',
            'institution_name' => 'শিখুন একাডেমি',
            'application_deadline_text' => now()->addDays(30)->format('d M Y'),
            'application_fee' => 'ফ্রি / Free',
        ]);
        $testImageUrl = $this->cardGenerator->generateAdmissionCard($dummyNotice);

        return $this->sendPost([
            'title' => 'শিখুন (Sikhun.com) x PagePilotBD স্বয়ংক্রিয় ইন্টিগ্রেশন টেস্ট',
            'url' => 'https://sikhun.com',
            'type' => 'general',
            'category' => 'সিস্টেম টেস্ট',
            'summary' => 'এটি একটি টেস্ট পোস্ট। শিখুন.কম ওয়েবসাইট ও ফেসবুক পেজ স্বয়ংক্রিয়ভাবে সংযুক্ত হয়েছে।',
            'image_url' => $testImageUrl,
        ]);
    }
}
