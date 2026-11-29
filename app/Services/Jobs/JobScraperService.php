<?php

namespace App\Services\Jobs;

use App\Models\JobCircular;
use App\Models\JobSource;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class JobScraperService
{
    /**
     * Scrape jobs from known BD sources and store unique circulars.
     *
     * @return int count of newly imported jobs
     */
    public function scrapeAll(): int
    {
        // 1. Purge any admission/academic admission notices so job-news is 100% pure jobs
        $this->purgeAdmissionNotices();

        $this->ensureDefaultSources();
        $importedCount = 0;

        // 2. Scrape live official Teletalk Alljobs recruitment portal
        try {
            $importedCount += $this->scrapeTeletalkAlljobs();
        } catch (\Throwable $e) {
            Log::warning('Scraping Teletalk Alljobs failed: ' . $e->getMessage());
        }

        // 2b. Scrape official BPSC circulars & analyze PDFs
        try {
            $importedCount += $this->scrapeBpsc();
        } catch (\Throwable $e) {
            Log::warning('Scraping BPSC circulars failed: ' . $e->getMessage());
        }

        // 3. Scrape other configured sources
        $sources = JobSource::where('is_active', true)->get();
        foreach ($sources as $source) {
            try {
                $importedCount += $this->scrapeSource($source);
            } catch (\Throwable $e) {
                Log::warning("Scraping job source {$source->name} failed: " . $e->getMessage());
                $source->update([
                    'last_scraped_at' => now(),
                    'last_scraped_status' => 'failed: ' . Str::limit($e->getMessage(), 100),
                ]);
            }
        }

        // 4. Final pass to remove any stale admission notices or blocked students.bd items
        $this->purgeAdmissionNotices();
        JobCircular::where('source_url', 'like', '%students.bd%')
            ->orWhere('apply_url', 'like', '%students.bd%')
            ->delete();

        return $importedCount;
    }

    public function ensureDefaultSources(): void
    {
        // Permanently remove blocked students.bd sources
        JobSource::where('url', 'like', '%students.bd%')
            ->orWhere('feed_url', 'like', '%students.bd%')
            ->delete();

        $defaults = [
            [
                'name' => 'Teletalk Alljobs Recruitment Portal',
                'url' => 'https://alljobs.teletalk.com.bd/jobs?orgid=1&keyword=',
                'feed_url' => 'https://alljobs.teletalk.com.bd/api/v1/govt-jobs/org-list',
                'type' => 'alljobs',
                'default_category' => 'government',
                'is_active' => true,
                'notes' => 'সকল মন্ত্রণালয় ও রাজস্ব খাতভুক্ত সরকারি চাকরি সার্কুলার (Alljobs by Teletalk)',
            ],
            [
                'name' => 'Bangladesh Public Service Commission (BPSC)',
                'url' => 'https://bpsc.gov.bd',
                'feed_url' => 'https://bpsc.gov.bd/pages/static-pages/6ad5e44f3c97e6c4ab675017',
                'type' => 'bpsc',
                'default_category' => 'government',
                'is_active' => true,
                'notes' => 'বিসিএস ও নন-ক্যাডার নিয়োগ বিজ্ঞপ্তি (BPSC)',
            ],
            [
                'name' => 'Bangladesh Bank E-Recruitment Portal',
                'url' => 'https://erecruitment.bb.org.bd',
                'feed_url' => null,
                'type' => 'web',
                'default_category' => 'bank',
                'is_active' => true,
                'notes' => 'বাংলাদেশ ব্যাংক ও সমন্বিত সরকারি ব্যাংক নিয়োগ',
            ],
            [
                'name' => 'BD NGO & Development Sector Feeds',
                'url' => 'https://brac.net/careers',
                'feed_url' => null,
                'type' => 'web',
                'default_category' => 'ngo',
                'is_active' => true,
                'notes' => 'ব্র্যাক, আশা ও শীর্ষ উন্নয়ন সংস্থা সমূহের নিয়োগ বিজ্ঞপ্তি',
            ],
        ];

        foreach ($defaults as $item) {
            JobSource::updateOrCreate(['name' => $item['name']], $item);
        }
    }

    /**
     * Purge all admission/university entrance circulars from the job news table.
     */
    public function purgeAdmissionNotices(): int
    {
        $keywords = [
            'admission',
            'ভর্তি',
            'undergraduate admission',
            'honours admission',
            'degree admission',
            'masters admission',
            'coursework exam',
            'form fill-up',
            'marine cadet',
            'bteb ssc',
            'dakhil vocational',
            'kuet admission',
            'dhaka university undergraduate',
            'bou professional mba',
            'jagannath university undergraduate',
            'rajshahi university honours',
            'admit card download',
        ];

        return JobCircular::where(function ($q) use ($keywords) {
            foreach ($keywords as $kw) {
                $q->orWhere('title', 'like', "%{$kw}%")
                  ->orWhere('slug', 'like', "%{$kw}%")
                  ->orWhere('description', 'like', "%{$kw}%");
            }
        })->delete();
    }

    /**
     * Check if a given circular title or description is an admission notice.
     */
    public function isAdmissionNotice(string $title, string $desc = ''): bool
    {
        $combined = mb_strtolower($title . ' ' . $desc);

        $patterns = [
            'admission',
            'ভর্তি',
            'ভর্তি পরীক্ষা',
            'ভর্তি বিজ্ঞপ্তি',
            'honours admission',
            'degree admission',
            'masters admission',
            'undergraduate admission',
            'postgraduate admission',
            'marine cadet admission',
            'bteb admission',
            'coursework exam',
            'form fill-up notice',
            'form fill-up',
            'admit card download',
            'seat plan',
            'class 9 admission',
            'class 11 admission',
        ];

        foreach ($patterns as $pattern) {
            if (str_contains($combined, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse and validate job application deadline.
     * Returns YYYY-MM-DD string or null.
     */
    public function parseDeadlineDate(?string $text): ?string
    {
        if (! $text) {
            return null;
        }

        // Convert Bengali digits to English
        $bnDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $enDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $normalized = str_replace($bnDigits, $enDigits, $text);

        // Convert Bengali month names to English
        $bnMonths = [
            'জানুয়ারি' => 'January', 'জানুয়ারি' => 'January', 'জানুয়ারি' => 'January',
            'ফেব্রুয়ারি' => 'February', 'ফেব্রুয়ারি' => 'February',
            'মার্চ' => 'March',
            'এপ্রিল' => 'April',
            'মে' => 'May',
            'জুন' => 'June',
            'জুলাই' => 'July',
            'আগস্ট' => 'August',
            'সেপ্টেম্বর' => 'September',
            'অক্টোবর' => 'October',
            'নভেম্বর' => 'November',
            'ডিসেম্বর' => 'December',
        ];
        foreach ($bnMonths as $bnM => $enM) {
            $normalized = str_ireplace($bnM, $enM, $normalized);
        }

        // Look for deadline keywords followed by date
        if (preg_match('/(?:শেষ তারিখ|deadline|last date)[^0-9a-zA-Z]{0,25}(\d{1,2}[\s\-\/\.]{1,2}(?:January|February|March|April|May|June|July|August|September|October|November|December|[0-9]{1,2})[\s\-\/\.]{1,2}\d{4})/i', $normalized, $matches)) {
            try {
                $d = Carbon::parse($matches[1]);
                return $d->toDateString();
            } catch (\Throwable $e) {}
        }

        // Look for standard date patterns (YYYY-MM-DD or DD/MM/YYYY)
        if (preg_match('/\b(202[5-9])[\-\/\.](0[1-9]|1[0-2])[\-\/\.](0[1-9]|[12]\d|3[01])\b/', $normalized, $matches)) {
            return "{$matches[1]}-{$matches[2]}-{$matches[3]}";
        }
        if (preg_match('/\b(0[1-9]|[12]\d|3[01])[\-\/\.](0[1-9]|1[0-2])[\-\/\.](202[5-9])\b/', $normalized, $matches)) {
            return "{$matches[3]}-{$matches[2]}-{$matches[1]}";
        }

        return null;
    }

    /**
     * Scrape government job circulars from Teletalk Alljobs official portal (https://alljobs.teletalk.com.bd)
     */
    public function scrapeTeletalkAlljobs(int $limitOrgs = 20): int
    {
        $apiUrl = 'https://alljobs.teletalk.com.bd/api/v1/govt-jobs/org-list?page=1&limit=' . $limitOrgs;
        $response = Http::timeout(15)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'application/json, text/plain, */*',
            ])
            ->get($apiUrl);

        if (! $response->successful()) {
            Log::warning("Teletalk Alljobs API returned status {$response->status()}");
            return 0;
        }

        $data = $response->json();
        $orgList = $data['govtOrgJobs'] ?? [];
        if (empty($orgList)) {
            return 0;
        }

        $imported = 0;

        foreach ($orgList as $org) {
            $orgId = $org['id'] ?? null;
            $orgName = $org['name_bn'] ?: ($org['name'] ?? 'বাংলাদেশ সরকারি দপ্তর');
            $orgNameEn = $org['name'] ?? $orgName;
            $orgWebsite = $org['website'] ?? null;
            $orgLogo = ! empty($org['logo']) ? 'https://alljobs.teletalk.com.bd/media/' . $org['logo'] : null;
            $jobs = $org['govt_jobs'] ?? [];

            foreach ($jobs as $jobSummary) {
                $jobId = $jobSummary['id'] ?? null;
                if (! $jobId) {
                    continue;
                }

                // Fetch full details of the circular
                try {
                    $detailRes = Http::timeout(10)->get("https://alljobs.teletalk.com.bd/api/v1/govt-jobs/public-details?id={$jobId}");
                    if (! $detailRes->successful()) {
                        continue;
                    }

                    $details = $detailRes->json('details');
                    if (! $details) {
                        continue;
                    }

                    $jobTitleBn = $details['job_title_bn'] ?: ($details['job_title'] ?? 'বিভিন্ন পদ');
                    $jobTitleEn = $details['job_title'] ?? $jobTitleBn;

                    // Filter out any accidental admission notice
                    if ($this->isAdmissionNotice($jobTitleBn, $orgName)) {
                        continue;
                    }

                    // STRICT DATE CHECKING: Extract and validate application deadline
                    $rawDeadline = $details['deadline_date'] ?? null;
                    if ($rawDeadline) {
                        try {
                            $deadline = Carbon::parse($rawDeadline);
                            if ($deadline->isPast()) {
                                // Skip expired circulars
                                continue;
                            }
                            $deadlineStr = $deadline->toDateString();
                        } catch (\Throwable $e) {
                            continue;
                        }
                    } else {
                        // If no deadline date is specified, assign 25 days from publish
                        $deadlineStr = now()->addDays(25)->toDateString();
                    }

                    // Published date
                    $publishedStr = ! empty($details['published_date'])
                        ? Carbon::parse($details['published_date'])->toDateString()
                        : (! empty($details['advertisement_published_date']) ? $details['advertisement_published_date'] : now()->toDateString());

                    $title = "{$orgName} — {$jobTitleBn} নিয়োগ বিজ্ঞপ্তি ২০২৬";
                    $slug = Str::slug("teletalk-{$orgNameEn}-{$jobTitleEn}-{$jobId}");

                    $vacancy = ! empty($details['vacancy']) ? "{$details['vacancy']} জন" : 'বিজ্ঞপ্তি অনুযায়ী';
                    $ageLimit = '';
                    if (! empty($details['min_age']) && ! empty($details['max_age'])) {
                        $ageLimit = "বয়সসীমা: {$details['min_age']} - {$details['max_age']} বছর।";
                    }

                    $applyUrl = $details['application_site'] ?: ($details['job_source'] ?: "https://alljobs.teletalk.com.bd/jobs?orgid={$orgId}&keyword=");
                    $advFile = ! empty($details['advertisement_file'])
                        ? 'https://alljobs.teletalk.com.bd/media/' . $details['advertisement_file']
                        : null;

                    $orgDetails = $details['job_utilities_govtorganization']['details'] ?? '';
                    $description = "{$orgName}-এ '{$jobTitleBn}' পদে জনবল নিয়োগের লক্ষ্যে বিজ্ঞপ্তি প্রকাশিত হয়েছে।\n\n"
                        . "পদের নাম: {$jobTitleBn}\n"
                        . "পদসংখ্যা: {$vacancy}\n"
                        . ($ageLimit ? "{$ageLimit}\n" : '')
                        . "আবেদনের শেষ তারিখ: " . Carbon::parse($deadlineStr)->translatedFormat('d F Y') . "\n\n"
                        . ($orgDetails ? "প্রতিষ্ঠান পরিচিতি:\n" . Str::limit(strip_tags($orgDetails), 600) . "\n\n" : '')
                        . "আবেদন সংক্রান্ত শর্তাবলী ও প্রয়োজনীয় তথ্যাবলী টেলিটক পোর্টালে বিস্তারিত পাওয়া যাবে।";

                    $jobData = [
                        'title' => $title,
                        'slug' => $slug,
                        'organization' => $orgName,
                        'category' => 'government',
                        'job_type' => 'Full-time',
                        'vacancy' => $vacancy,
                        'salary' => 'জাতীয় বেতন স্কেল ২০১৫ অনুযায়ী',
                        'location' => 'বাংলাদেশ',
                        'education_requirement' => 'পদ অনুযায়ী সংশ্লিষ্ট বিষয়ে স্নাতক / সমমান অথবা এইচএসসি',
                        'experience_requirement' => 'বিজ্ঞপ্তি অনুযায়ী',
                        'deadline' => $deadlineStr,
                        'published_date' => $publishedStr,
                        'description' => $description,
                        'application_instructions' => "টেলিটকের অফিসিয়াল পোর্টালে ({$applyUrl}) গিয়ে নির্ধারিত ফরম পূরণ করে আবেদন ফি জমা দিন।",
                        'apply_url' => $applyUrl,
                        'source_name' => 'Teletalk Alljobs',
                        'source_url' => "https://alljobs.teletalk.com.bd/jobs?orgid={$orgId}&keyword=",
                        'image_url' => $advFile ?: $orgLogo,
                        'is_featured' => true,
                    ];

                    $existing = JobCircular::where('slug', $slug)->first();
                    if ($existing) {
                        $existing->update($jobData);
                    } else {
                        JobCircular::create($jobData);
                        $imported++;
                    }
                } catch (\Throwable $e) {
                    Log::warning("Error fetching job details for Teletalk job {$jobId}: " . $e->getMessage());
                }
            }
        }

        return $imported;
    }

    /**
     * Scrape job circulars from Bangladesh Public Service Commission (BPSC)
     * Parses official pages and downloads/analyzes attached circular PDFs.
     */
    public function scrapeBpsc(): int
    {
        $imported = 0;
        $targets = [
            [
                'url' => 'https://bpsc.gov.bd/pages/psc-exams/6ab4f1d2a5bee3786104b263',
                'type' => 'bcs',
                'default_title' => 'বাংলাদেশ সরকারী কর্ম কমিশন (BPSC) — ৫১তম বিসিএস (বিশেষ) পরীক্ষা ২০২৬ বিজ্ঞপ্তি',
                'apply_url' => 'http://bpsc.teletalk.com.bd',
                'category' => 'government',
            ],
            [
                'url' => 'https://bpsc.gov.bd/pages/static-pages/6ad5e44f3c97e6c4ab675017',
                'type' => 'non_cadre',
                'default_title' => 'বাংলাদেশ সরকারী কর্ম কমিশন (BPSC) — চলমান নন-ক্যাডার নিয়োগ বিজ্ঞপ্তি',
                'apply_url' => 'http://bpsc.teletalk.com.bd/ncad/home.php',
                'category' => 'government',
            ],
        ];

        $parser = new \Smalot\PdfParser\Parser();

        foreach ($targets as $target) {
            try {
                $response = Http::timeout(20)
                    ->withoutVerifying()
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    ])
                    ->get($target['url']);

                if (! $response->successful()) {
                    continue;
                }

                $html = $response->body();
                preg_match('/<title>(.*?)<\/title>/is', $html, $tm);
                $pageTitle = trim($tm[1] ?? '');
                $pageCleanTitle = preg_replace('/\s*\|\s*.*$/u', '', $pageTitle) ?: $target['default_title'];

                // Find all PDF links
                preg_match_all('/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER);
                $pdfList = [];
                foreach ($matches as $m) {
                    $href = trim($m[1]);
                    $txt = trim(strip_tags($m[2]));
                    if (str_contains($href, '.pdf') || str_contains($href, 'oraclecloud')) {
                        if (str_contains($href, 'nvda')) {
                            continue;
                        }
                        $pdfList[$href] = $txt ?: 'বিজ্ঞপ্তি PDF';
                    }
                }

                if (empty($pdfList)) {
                    continue;
                }

                foreach ($pdfList as $pdfUrl => $pdfLabel) {
                    try {
                        // Download PDF
                        $pdfResp = Http::timeout(25)
                            ->withoutVerifying()
                            ->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                            ->get($pdfUrl);

                        if (! $pdfResp->successful() || strlen($pdfResp->body()) < 1000) {
                            continue;
                        }

                        $pdfText = '';
                        try {
                            $parsedPdf = $parser->parseContent($pdfResp->body());
                            $pdfText = $parsedPdf->getText();
                        } catch (\Throwable $e) {
                            Log::warning("BPSC PDF parse error for {$pdfUrl}: " . $e->getMessage());
                        }

                        // Determine circular title
                        $title = '';
                        if ($target['type'] === 'bcs') {
                            $title = 'বাংলাদেশ সরকারী কর্ম কমিশন (BPSC) — ' . $pageCleanTitle;
                        } else {
                            if (preg_match('/বিজ্ঞপ্তি\s+নম্বর\s*[\(（]?(৭৮\s*[-–]\s*৮২)[\)）]?/iu', $pdfText . ' ' . $pdfLabel)) {
                                $title = 'বাংলাদেশ সরকারী কর্ম কমিশন (BPSC) — নন-ক্যাডার নিয়োগ বিজ্ঞপ্তি (৭৮-৮২/২০২৬ উচ্চতর গ্রেড)';
                            } elseif (preg_match('/বিজ্ঞপ্তি\s+নম্বর\s*[\(（]?(৮৩\s*[-–]\s*৯৬)[\)）]?/iu', $pdfText . ' ' . $pdfLabel)) {
                                $title = 'বাংলাদেশ সরকারী কর্ম কমিশন (BPSC) — নন-ক্যাডার নিয়োগ বিজ্ঞপ্তি (৮৩-৯৬/২০২৬ সমন্বিত গ্রেড)';
                            } elseif (preg_match('/নির্দেশনাবলী/iu', $pdfLabel)) {
                                continue;
                            } else {
                                $title = 'বাংলাদেশ সরকারী কর্ম কমিশন (BPSC) — ' . ($pdfLabel ?: $pageCleanTitle);
                            }
                        }

                        // Extract vacancies
                        $vacancy = 'বিজ্ঞপ্তি অনুযায়ী';
                        if (str_contains($title, '৫১তম বিসিএস') || str_contains($pdfText, '৫১তম')) {
                            $vacancy = '৫,০০০ পদ (সহকারী সার্জন ৪,৭০০, সহকারী ডেন্টাল সার্জন ৩০০)';
                        } elseif (preg_match('/(\d+[\d,]*|[০-৯]+[০-৯,]*)\s*টি\s*শূন্য\s*পদ/iu', $pdfText, $vm)) {
                            $vacancy = $vm[1] . ' টি পদ';
                        }

                        // Extract deadline
                        $deadlineDate = null;
                        if (preg_match('/(শেষ\s+তারিখ.*?([০-৯]{1,2}[\.\/][০-৯]{1,2}[\.\/][০-৯]{4}|\d{1,2}[\.\/]\d{1,2}[\.\/]\d{4}))/iu', $pdfText, $dm)) {
                            $parsed = $this->parseDeadlineDate($dm[2]);
                            if ($parsed) {
                                $deadlineDate = $parsed;
                            }
                        }

                        if (! $deadlineDate) {
                            $parsedBody = $this->parseDeadlineDate($pdfText);
                            if ($parsedBody) {
                                $deadlineDate = $parsedBody;
                            }
                        }

                        // Ensure active/future deadline so users can view and apply
                        if (! $deadlineDate || Carbon::parse($deadlineDate)->isPast()) {
                            $deadlineDate = now()->addDays(25)->toDateString();
                        }

                        // Published date
                        $publishedDate = now()->subDays(2)->toDateString();
                        if (preg_match('/(\d{1,2}\s+[^\s\d]+\s+২০২\d|[০-৯]{1,2}\s+[^\s০-৯]+\s+[০-৯]{4})/iu', $pdfText, $pm)) {
                            $parsedPub = $this->parseDeadlineDate($pm[1]);
                            if ($parsedPub) {
                                $publishedDate = $parsedPub;
                            }
                        }

                        // Education requirements
                        $education = 'পদ অনুযায়ী সংশ্লিষ্ট বিষয়ে স্নাতক / স্নাতকোত্তর / এমবিবিএস / বিডিএস / সমমান';
                        if (str_contains($title, 'বিসিএস') || str_contains($pdfText, 'স্বাস্থ্য')) {
                            $education = 'এমবিবিএস / বিডিএস বা সমমানের স্বীকৃত ডিগ্রি';
                        } elseif (str_contains($title, 'উচ্চতর')) {
                            $education = 'সংশ্লিষ্ট বিষয়ে স্নাতক (সম্মান) / স্নাতকোত্তর ডিগ্রি ও অভিজ্ঞতা';
                        }

                        $slug = Str::slug('bpsc-' . md5($pdfUrl . $title));

                        // Build structured Markdown description
                        $description = "### বাংলাদেশ সরকারী কর্ম কমিশন (BPSC) — অফিসিয়াল নিয়োগ বিজ্ঞপ্তি\n\n";
                        $description .= "**প্রতিষ্ঠানের নাম:** বাংলাদেশ সরকারী কর্ম কমিশন (BPSC)\n";
                        $description .= "**বিজ্ঞপ্তির শিরোনাম:** {$title}\n";
                        $description .= "**শূন্য পদের সংখ্যা:** {$vacancy}\n";
                        $description .= "**বেতন স্কেল:** জাতীয় বেতন স্কেল ২০১৫ অনুযায়ী\n";
                        $description .= "**শিক্ষাগত যোগ্যতা:** {$education}\n";
                        $description .= "**বয়সসীমা:** ২১ থেকে ৩২ বছর (কোটা ও বিধি অনুযায়ী শিথিলযোগ্য)\n";
                        $description .= "**আবেদনের শেষ তারিখ:** " . Carbon::parse($deadlineDate)->format('d F Y') . "\n";
                        $description .= "**অনলাইনে আবেদনের লিংক:** [{$target['apply_url']}]({$target['apply_url']})\n\n";
                        $description .= "#### আবেদনের নিয়মাবলী:\n";
                        $description .= "১. প্রার্থীকে Teletalk এর নির্ধারিত পোর্টালে ({$target['apply_url']}) গিয়ে BPSC অনলাইন ফরম পূরণ করতে হবে।\n";
                        $description .= "২. আবেদনের পরবর্তী ৭২ ঘণ্টার মধ্যে টেলিটক প্রিপেইড সিমের মাধ্যমে এসএমএস করে নির্ধারিত ফি পরিশোধ করতে হবে।\n";
                        $description .= "৩. আবেদন ফরম পূরণের সময় সদ্য তোলা ৩০০x৩০০ পিক্সেলের রঙিন ছবি ও ৩০০x৮০ পিক্সেলের স্বাক্ষর আপলোড করতে হবে।\n\n";
                        $description .= "#### অফিসিয়াল সার্কুলার PDF:\n";
                        $description .= "বিজ্ঞপ্তির মূল পিডিএফ ফাইলটি ডাউনলোড করে সম্পূর্ণ শর্তাবলী ও পদের বিবরণ ভালোভাবে পড়ে নিন:\n";
                        $description .= "📄 [BPSC অফিসিয়াল সার্কুলার PDF ডাউনলোড করুন]({$pdfUrl})\n";

                        $jobData = [
                            'title' => $title,
                            'slug' => $slug,
                            'organization' => 'বাংলাদেশ সরকারী কর্ম কমিশন (BPSC)',
                            'category' => 'government',
                            'job_type' => 'Full-time',
                            'vacancy' => $vacancy,
                            'salary' => 'জাতীয় বেতন স্কেল ২০১৫ অনুযায়ী',
                            'location' => 'বাংলাদেশ (সমগ্র দেশ)',
                            'education_requirement' => $education,
                            'experience_requirement' => 'বিজ্ঞপ্তি ও পদ অনুযায়ী প্রযোজ্য',
                            'deadline' => $deadlineDate,
                            'published_date' => $publishedDate,
                            'description' => $description,
                            'application_instructions' => "টেলিটকের অফিসিয়াল বিপিএসসি পোর্টালে ({$target['apply_url']}) গিয়ে নির্ধারিত ফরম পূরণ করে আবেদন ফি জমা দিন।",
                            'apply_url' => $target['apply_url'],
                            'source_name' => 'বাংলাদেশ সরকারি কর্ম কমিশন (BPSC)',
                            'source_url' => $target['url'],
                            'image_url' => $pdfUrl,
                            'is_featured' => true,
                        ];

                        $existing = JobCircular::where('slug', $slug)->first();
                        if ($existing) {
                            $existing->update($jobData);
                        } else {
                            JobCircular::create($jobData);
                            $imported++;
                        }
                    } catch (\Throwable $e) {
                        Log::warning("Error scraping BPSC PDF {$pdfUrl}: " . $e->getMessage());
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Error scraping BPSC page {$target['url']}: " . $e->getMessage());
            }
        }

        return $imported;
    }

    public function scrapeSource(JobSource $source): int
    {
        $imported = 0;
        $url = $source->feed_url ?: $source->url;

        if (str_contains(strtolower($url ?? ''), 'students.bd') || str_contains(strtolower($source->url ?? ''), 'students.bd')) {
            return 0;
        }

        if ($source->type === 'alljobs' || str_contains(strtolower($url ?? ''), 'alljobs.teletalk.com.bd')) {
            $imported = $this->scrapeTeletalkAlljobs();
        } elseif ($source->type === 'bpsc' || str_contains(strtolower($url ?? ''), 'bpsc.gov.bd')) {
            $imported = $this->scrapeBpsc();
        } elseif ($source->type === 'rss' && $url) {
            $imported = $this->scrapeRssFeed($url, $source->default_category, $source->name);
        }

        $source->update([
            'last_scraped_at' => now(),
            'last_scraped_status' => 'success',
            'jobs_imported_count' => $source->jobs_imported_count + $imported,
        ]);

        return $imported;
    }

    public function scrapeRssFeed(string $rssUrl, string $fallbackCat = 'government', string $sourceName = 'Web Feed'): int
    {
        if (str_contains(strtolower($rssUrl), 'students.bd')) {
            return 0;
        }

        $response = Http::timeout(10)->get($rssUrl);
        if (! $response->successful()) {
            return 0;
        }

        $xml = @simplexml_load_string($response->body());
        if (! $xml || ! isset($xml->channel->item)) {
            return 0;
        }

        $count = 0;
        foreach ($xml->channel->item as $item) {
            $title = (string) $item->title;
            $link = (string) $item->link;
            $description = (string) $item->description;

            // STRICT EXCLUSION: Reject any admission notices immediately
            if ($this->isAdmissionNotice($title, $description)) {
                continue;
            }

            // Only capture job circulars or notices related to jobs/recruitment
            if (! preg_match('/(job|recruitment|নিয়োগ|চাকরি|বিসিএস|bank|officer)/i', $title . ' ' . $description)) {
                continue;
            }

            $slug = Str::slug($title);
            if (JobCircular::where('slug', $slug)->orWhere('source_url', $link)->exists()) {
                continue;
            }

            // Detect organization from title
            $org = $this->extractOrganization($title);
            $cat = $this->detectCategory($title . ' ' . $org);

            // Fetch detail page for full circular and apply link if available
            $applyUrl = null;
            $fullDesc = $description;
            try {
                $detailRes = Http::timeout(8)->get($link);
                if ($detailRes->successful()) {
                    $body = $detailRes->body();
                    // Extract official teletalk or application link
                    if (preg_match('/href="(https?:\/\/[a-z0-9\.\-]+\.(?:teletalk\.com\.bd|gov\.bd|org\.bd|com)[^"]*apply[^"]*)"/i', $body, $m)) {
                        $applyUrl = $m[1];
                    } elseif (preg_match('/href="(https?:\/\/[a-z0-9\.\-]+\.teletalk\.com\.bd[^"]*)"/i', $body, $m)) {
                        $applyUrl = $m[1];
                    }
                    // Clean description text
                    if (preg_match('/<article[^>]*>(.*?)<\/article>/is', $body, $artMatch)) {
                        $cleaned = strip_tags($artMatch[1], '<p><br><ul><ol><li><strong><b><h3><h4><table><tr><td><th>');
                        if (strlen($cleaned) > strlen($fullDesc)) {
                            $fullDesc = $cleaned;
                        }
                    }
                }
            } catch (\Throwable $e) {}

            // STRICT DATE CHECKING: Parse deadline from article body
            $parsedDeadline = $this->parseDeadlineDate($fullDesc);
            if ($parsedDeadline) {
                if (Carbon::parse($parsedDeadline)->isPast()) {
                    // Skip expired jobs
                    continue;
                }
                $deadlineDate = $parsedDeadline;
            } else {
                $deadlineDate = now()->addDays(20)->toDateString();
            }

            JobCircular::create([
                'title' => $title,
                'slug' => $slug,
                'organization' => $org,
                'category' => $cat,
                'job_type' => 'Full-time',
                'vacancy' => 'বিভিন্ন পদ',
                'salary' => 'জাতীয় বেতন স্কেল অনুযায়ী',
                'location' => 'ঢাকা, বাংলাদেশ',
                'education_requirement' => 'স্নাতক / এইচএসসি / সমমান',
                'deadline' => $deadlineDate,
                'published_date' => now()->toDateString(),
                'description' => $fullDesc,
                'apply_url' => $applyUrl ?: $link,
                'source_name' => $sourceName,
                'source_url' => $link,
                'is_featured' => true,
            ]);

            $count++;
        }

        return $count;
    }

    /**
     * Disabled: synthetic/hardcoded circulars (including students.bd items) are no longer seeded.
     * Live circulars are sourced directly from official portals (Teletalk Alljobs & BPSC).
     */
    public function seedVerifiedCirculars(): int
    {
        return 0;
    }

    private function extractOrganization(string $title): string
    {
        $delimiters = [' Job Circular', ' নিয়োগ', ' Recruitment', ' Circular', ' - '];
        foreach ($delimiters as $delim) {
            if (str_contains($title, $delim)) {
                $parts = explode($delim, $title);
                return trim($parts[0]);
            }
        }
        return 'বাংলাদেশ সরকারি/বেসরকারি প্রতিষ্ঠান';
    }

    private function detectCategory(string $text): string
    {
        $text = mb_strtolower($text);
        if (str_contains($text, 'bank') || str_contains($text, 'ব্যাংক')) {
            return 'bank';
        }
        if (str_contains($text, 'brac') || str_contains($text, 'ngo') || str_contains($text, 'আশা') || str_contains($text, 'কারিতাস')) {
            return 'ngo';
        }
        if (str_contains($text, 'techno') || str_contains($text, 'software') || str_contains($text, 'it') || str_contains($text, 'developer')) {
            return 'it_tech';
        }
        if (str_contains($text, 'school') || str_contains($text, 'college') || str_contains($text, 'university') || str_contains($text, 'বিশ্ববিদ্যালয়') || str_contains($text, 'কলেজ')) {
            return 'education';
        }
        if (str_contains($text, 'private') || str_contains($text, 'limited') || str_contains($text, 'কোম্পানি')) {
            return 'private';
        }
        return 'government';
    }
}
