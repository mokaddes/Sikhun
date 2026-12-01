<?php

use App\Models\SiteSetting;
use App\Services\SiteSettingService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            'site_email' => 'info@sikhun.com',
            'site_phone' => '+8801521478130',
            'site_whatsapp' => '+8801521478130',
            'social_facebook' => 'https://www.facebook.com/sikhun.page',
            'social_youtube' => 'https://www.youtube.com/channel/UCH9OZfiw80Ex6CSJhIOeGqQ',
        ];

        $service = app(SiteSettingService::class);

        foreach ($defaults as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $value]);
            $service->forget($key);
        }
    }

    public function down(): void
    {
        // Non-destructive contact setting seed.
    }
};
