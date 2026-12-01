<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;
use App\Services\SiteSettingService;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $student = auth('web')->user();
        $admin = auth('admin')->user();
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'locale' => $locale,
            'translations' => $this->loadTranslations($locale),
            'site' => $this->siteSettings(),
            'csrf_token' => csrf_token(),
            'auth' => [
                'student' => $student ? [
                    'id' => $student->id,
                    'name' => $student->name,
                    'email' => $student->email,
                    'phone' => $student->phone,
                    'type' => $student->type,
                    'education_type' => $student->type,
                    'avatar' => $student->avatar,
                    'theme_mode' => $student->theme_mode,
                    'email_verified' => $student->hasVerifiedEmail(),
                    'phone_verified' => (bool) $student->phone_verified_at,
                    'wallet_balance' => $student->wallet_balance,
                    'has_active_subscription' => (bool) $student->activeSubscription,
                    'is_in_trial' => $student->isInTrial(),
                    'trial_days_remaining' => $student->trialDaysRemaining(),
                ] : null,
                'admin' => $admin ? [
                    'id' => $admin->id,
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'role' => $admin->role,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * Dynamic branding + SEO assets from Site Settings, shared on every page
     * so all three layouts can render the admin-uploaded logo/favicon and
     * SeoHead can fall back to the configured social image.
     */
    private function siteSettings(): array
    {
        $settings = app(SiteSettingService::class);
        $all = $settings->all();

        return [
            'name' => $all['site_name'] ?? 'Sikhun.com',
            'name_en' => $all['site_name'] ?? 'Sikhun.com',
            'name_bn' => $all['site_name_bn'] ?? 'শিখুন',
            'tagline' => $all['site_tagline'] ?? null,
            'tagline_en' => $all['site_tagline'] ?? 'YOUR AI STUDY DESK',
            'tagline_bn' => $all['site_tagline_bn'] ?? 'আপনার এআই পড়ার টেবিল',
            'email' => ! empty($all['site_email']) ? $all['site_email'] : 'info@sikhun.com',
            'phone' => ! empty($all['site_phone']) ? $all['site_phone'] : '+8801521478130',
            'whatsapp' => ! empty($all['site_whatsapp']) ? $all['site_whatsapp'] : '+8801521478130',
            'facebook_url' => ! empty($all['social_facebook']) ? $all['social_facebook'] : 'https://www.facebook.com/sikhun.page',
            'youtube_url' => ! empty($all['social_youtube']) ? $all['social_youtube'] : 'https://www.youtube.com/channel/UCH9OZfiw80Ex6CSJhIOeGqQ',
            'logo_url' => $this->publicAsset($all['site_logo'] ?? null),
            'favicon_url' => $this->publicAsset($all['site_favicon'] ?? null),
            'seo_image_url' => $this->publicAsset($all['seo_image'] ?? null),
            'sms_otp_enabled' => filter_var($all['sms_otp_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'oauth_google_enabled' => filter_var($all['oauth_google_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'oauth_facebook_enabled' => filter_var($all['oauth_facebook_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'payment_methods' => app(\App\Services\Payment\PaymentGatewayResolver::class)->enabledMethods(),
            'fcm' => app(\App\Services\PushNotificationService::class)->webConfig(),
        ];
    }

    private function publicAsset(?string $path): ?string
    {
        return $path ? asset('storage/'.$path) : null;
    }

    /**
     * Loads the frontend translation dictionary for the given locale from
     * lang/{locale}.json and caches it (translations rarely change at
     * runtime, so a long TTL is safe).
     *
     * The file's mtime is part of the cache key, so editing a translation file
     * takes effect on the next request. Without it, a newly added key renders
     * as its own raw name until the TTL lapses — which looks exactly like a
     * broken translation.
     */
    private function loadTranslations(string $locale): array
    {
        $path = base_path("lang/{$locale}.json");

        if (! file_exists($path)) {
            return [];
        }

        $version = filemtime($path) ?: 0;

        return Cache::remember("translations:{$locale}:{$version}", 3600, function () use ($path) {
            return json_decode(file_get_contents($path), true) ?? [];
        });
    }
}
