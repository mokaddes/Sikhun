<?php

namespace App\Http\Controllers\Api;

use App\Services\SiteSettingService;
use Illuminate\Http\JsonResponse;

class SettingController extends BaseApiController
{
    public function index(SiteSettingService $settings): JsonResponse
    {
        $all = $settings->all();

        return $this->success([
            'site_name' => $all['site_name'] ?? 'Sikhun.com',
            'site_name_bn' => $all['site_name_bn'] ?? 'শিখুন',
            'site_tagline' => $all['site_tagline'] ?? 'YOUR AI STUDY DESK',
            'site_tagline_bn' => $all['site_tagline_bn'] ?? 'আপনার এআই পড়ার টেবিল',
            'logo_url' => !empty($all['site_logo']) ? asset('storage/'.$all['site_logo']) : null,
            'favicon_url' => !empty($all['site_favicon']) ? asset('storage/'.$all['site_favicon']) : null,
            'seo_image_url' => !empty($all['seo_image']) ? asset('storage/'.$all['seo_image']) : null,
            'site_email' => $all['site_email'] ?? 'info@sikhun.com',
            'site_phone' => $all['site_phone'] ?? '+8801521478130',
            'site_whatsapp' => $all['site_whatsapp'] ?? ($all['site_phone'] ?? '+8801521478130'),
            'facebook_url' => $all['social_facebook'] ?? ($all['facebook_url'] ?? 'https://www.facebook.com/sikhun.page'),
            'youtube_url' => $all['social_youtube'] ?? ($all['youtube_url'] ?? 'https://www.youtube.com/channel/UCH9OZfiw80Ex6CSJhIOeGqQ'),
            'app_version' => '2.2.0',
        ]);
    }
}
