<?php

namespace App\Services;

use App\Models\AdmissionNotice;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Book;
use App\Models\Course;
use App\Models\CustomPage;
use App\Models\JobCircular;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Single source of truth for SEO metadata + JSON-LD structured data across Sikhun.com.
 *
 * Provides authoritative metadata for both server-rendered initial HTML (app.blade.php)
 * and Inertia client-side page transitions (SeoHead.vue).
 */
class SeoService
{
    private string $siteName;

    private string $siteUrl;

    public function __construct(private readonly SiteSettingService $settings)
    {
        $this->siteName = $settings->get('site_name', 'Sikhun.com') ?: 'Sikhun.com';
        $this->siteUrl = rtrim(config('app.url', 'https://sikhun.com'), '/');
    }

    /**
     * Resolves the configured social share image URL.
     */
    public function socialImage(string $fallback = 'images/og-default.png'): string
    {
        $seoImage = $this->settings->get('seo_image');

        return $seoImage ? asset('storage/'.$seoImage) : asset($fallback);
    }

    private function sectionSocialImage(string $key): string
    {
        $image = $this->settings->get($key);

        if ($image) {
            return asset('storage/'.$image);
        }

        $fallbackMap = [
            'seo_admission_image' => 'images/og-admission.png',
            'seo_job_image' => 'images/og-job.png',
            'seo_blog_image' => 'images/og-blog.png',
        ];

        $fallback = $fallbackMap[$key] ?? 'images/og-default.png';

        return file_exists(public_path($fallback)) ? asset($fallback) : $this->socialImage();
    }

    private function absoluteImage(?string $image, string $fallback): string
    {
        if (! $image) return $fallback;
        if (Str::startsWith($image, ['https://', 'http://'])) return $image;
        if (Str::startsWith($image, '/')) return url($image);
        return asset('storage/'.ltrim($image, '/'));
    }

    /**
     * Resolves the official site logo URL.
     */
    public function logoUrl(): string
    {
        $logo = $this->settings->get('site_logo');

        return $logo ? asset('storage/'.$logo) : asset('images/logo.png');
    }

    /**
     * Homepage SEO metadata + WebSite & EducationalOrganization JSON-LD.
     */
    public function forHome(): array
    {
        return [
            'title' => "{$this->siteName} — বাংলাদেশের প্রথম AI-চালিত শিক্ষা প্ল্যাটফর্ম",
            'description' => 'ডিজিটালি বই পড়ুন, AI-এর সাথে চ্যাট করুন, পরীক্ষা দিন এবং ফ্ল্যাশকার্ড তৈরি করুন। HSC, SSC, বিশ্ববিদ্যালয় ভর্তি ও চাকরির প্রস্তুতির জন্য।',
            'og_image' => $this->socialImage(),
            'canonical' => $this->siteUrl.'/',
            'keywords' => 'sikhun, শিখুন, HSC, SSC, Bangladesh education, AI learning, digital books, ভর্তি প্রস্তুতি, প্রশ্নব্যাংক',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'WebSite',
                        '@id' => $this->siteUrl.'/#website',
                        'url' => $this->siteUrl,
                        'name' => $this->siteName,
                        'description' => 'AI-powered learning and academic preparation platform for Bangladeshi students',
                        'inLanguage' => ['bn-BD', 'en-US'],
                        'potentialAction' => [
                            '@type' => 'SearchAction',
                            'target' => [
                                '@type' => 'EntryPoint',
                                'urlTemplate' => $this->siteUrl.'/library?search={search_term_string}',
                            ],
                            'query-input' => 'required name=search_term_string',
                        ],
                    ],
                    [
                        '@type' => ['EducationalOrganization', 'Organization'],
                        '@id' => $this->siteUrl.'/#organization',
                        'name' => $this->siteName,
                        'alternateName' => ['শিখুন', 'Sikhun'],
                        'url' => $this->siteUrl,
                        'logo' => [
                            '@type' => 'ImageObject',
                            'url' => $this->logoUrl(),
                        ],
                        'description' => 'First AI-powered digital learning ecosystem in Bangladesh for HSC, SSC, University Admission, and Competitive Exams.',
                        'address' => [
                            '@type' => 'PostalAddress',
                            'addressLocality' => 'Dhaka',
                            'addressRegion' => 'Dhaka Division',
                            'addressCountry' => 'BD',
                        ],
                        'sameAs' => array_values(array_filter([
                            $this->settings->get('social_facebook') ?: 'https://www.facebook.com/sikhun.page',
                            $this->settings->get('social_youtube') ?: 'https://www.youtube.com/channel/UCH9OZfiw80Ex6CSJhIOeGqQ',
                            $this->settings->get('social_linkedin'),
                            $this->settings->get('playstore_url'),
                        ])),
                        'contactPoint' => [
                            '@type' => 'ContactPoint',
                            'contactType' => 'customer support',
                            'email' => $this->settings->get('site_email') ?: 'info@sikhun.com',
                            'telephone' => $this->settings->get('site_whatsapp') ?: ($this->settings->get('site_phone') ?: '+8801521478130'),
                            'areaServed' => 'BD',
                            'availableLanguage' => ['Bengali', 'English'],
                        ],
                        'knowsAbout' => [
                            'HSC Preparation Bangladesh',
                            'SSC Preparation Bangladesh',
                            'University Admission Test Bangladesh (DU, RU, BUET, GST, Medical)',
                            'BCS and Bank Job Preparation',
                            'AI-Powered Book Tutoring and Question Banks',
                        ],
                        'inLanguage' => ['bn', 'en'],
                        'areaServed' => [
                            '@type' => 'Country',
                            'name' => 'Bangladesh',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * University Admission Notices Archive SEO.
     */
    public function forAdmissionIndex(?string $type = null): array
    {
        $typeLabel = match ($type) {
            'public' => 'পাবলিক বিশ্ববিদ্যালয়',
            'guccho' => 'গুচ্ছ বিশ্ববিদ্যালয়',
            'private' => 'বেসরকারি বিশ্ববিদ্যালয়',
            default => 'সকল বিশ্ববিদ্যালয়',
        };

        $title = $type
            ? "{$typeLabel} ভর্তি বিজ্ঞপ্তি ২০২৬-২০২৭ — সার্কুলার ও রুটিন | {$this->siteName}"
            : "বিশ্ববিদ্যালয় ভর্তি বিজ্ঞপ্তি ২০২৬-২০২৭ — সার্কুলার, রুটিন ও প্রশ্নব্যাংক | {$this->siteName}";

        $description = 'পাবলিক, গুচ্ছ ও মেডিকেল বিশ্ববিদ্যালয়ের সর্বশেষ ভর্তি বিজ্ঞপ্তি ২০২৬-২০২৭। ঢাকা বিশ্ববিদ্যালয়, রাজশাহী বিশ্ববিদ্যালয়, বুয়েট সহ সকল সার্কুলার, আবেদন নিয়ম ও বিগত বছরের প্রশ্নব্যাংক।';
        $canonical = $this->siteUrl.'/admission-notice';

        return [
            'title' => $title,
            'description' => $description,
            'og_image' => $this->sectionSocialImage('seo_admission_image'),
            'canonical' => $canonical,
            'keywords' => 'বিশ্ববিদ্যালয় ভর্তি বিজ্ঞপ্তি, ভর্তি সার্কুলার ২০২৬, ঢাবি ভর্তি, রাবি ভর্তি, গুচ্ছ ভর্তি, BUET admission circular, sikhun admission',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => $title,
                'description' => $description,
                'url' => $canonical,
                'inLanguage' => ['bn', 'en'],
                'isPartOf' => ['@type' => 'WebSite', 'name' => $this->siteName, 'url' => $this->siteUrl],
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'ভর্তি বিজ্ঞপ্তি', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Individual Admission Notice SEO + SpecialAnnouncement Schema.
     */
    public function forAdmissionNotice(AdmissionNotice $notice): array
    {
        $metaTitle = "{$notice->institution_name} স্নাতক ভর্তি বিজ্ঞপ্তি ২০২৬-২০২৭ | {$this->siteName}";

        $descText = strip_tags($notice->description ?? '');
        $metaDescription = Str::limit($descText ?: "{$notice->institution_name} ২০২৬-২০২৭ শিক্ষাবর্ষে স্নাতক প্রথম বর্ষে ভর্তির অফিসিয়াল বিজ্ঞপ্তি, যোগ্যতা, ইউনিট ও আবেদনের নিয়মাবলী।", 155);
        $canonical = $this->siteUrl.'/admission-notice/'.$notice->slug;
        $fallbackImage = $this->sectionSocialImage('seo_admission_image');
        $image = $this->absoluteImage($notice->featured_image_url ?: $notice->notice_image_url, $fallbackImage);

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'SpecialAnnouncement',
            'name' => $notice->title,
            'text' => Str::limit($descText, 300),
            'url' => $canonical,
            'image' => $image,
            'datePosted' => ($notice->created_at ?? now())->toIso8601String(),
            'inLanguage' => 'bn',
            'category' => 'https://schema.org/EducationalOccupationalCredential',
            'spatialCoverage' => [
                '@type' => 'Country',
                'name' => 'Bangladesh',
            ],
            'publisher' => [
                '@type' => 'EducationalOrganization',
                'name' => $this->siteName,
                'url' => $this->siteUrl,
                'logo' => ['@type' => 'ImageObject', 'url' => $this->logoUrl()],
            ],
        ];

        if ($notice->application_deadline) {
            $schema['expires'] = $notice->application_deadline->toIso8601String();
        }

        if ($notice->apply_url) {
            $schema['webVerification'] = $notice->apply_url;
        }

        $deadlineStr = $notice->application_deadline
            ? $notice->application_deadline->format('d F Y')
            : 'অফিসিয়াল বিজ্ঞপ্তি দেখুন';

        $faqJsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => "{$notice->institution_name} ভর্তি পরীক্ষার আবেদনের শেষ তারিখ কবে?",
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => "{$notice->institution_name} ২০২৬-২০২৭ শিক্ষাবর্ষের ভর্তির আবেদনের শেষ তারিখ {$deadlineStr}।",
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => "{$notice->institution_name} ভর্তি পরীক্ষার বিগত বছরের প্রশ্ন কোথায় প্র্যাকটিস করব?",
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => "Sikhun.com-এর ফ্রি পাবলিক প্রশ্নব্যাংকে ({$this->siteUrl}/questions) {$notice->institution_name} সহ বাংলাদেশের সকল বিশ্ববিদ্যালয়ের বিগত বছরের আসল MCQ প্রশ্ন ও ব্যাখ্যা প্র্যাকটিস করা যায়।",
                    ],
                ],
            ],
        ];

        $noscriptHtml = sprintf(
            '<section><h2>%s</h2><p><strong>প্রতিষ্ঠান:</strong> %s | <strong>আবেদনের শেষ তারিখ:</strong> %s</p><p>%s</p></section>',
            e($notice->title),
            e($notice->institution_name),
            e($deadlineStr),
            e(Str::limit($descText, 600))
        );

        return [
            'title' => $metaTitle,
            'description' => $metaDescription,
            'og_image' => $image,
            'og_type' => 'article',
            'canonical' => $canonical,
            'keywords' => implode(', ', array_filter([
                $notice->institution_name,
                'ভর্তি বিজ্ঞপ্তি ২০২৬',
                'Admission Circular',
                $notice->university_type,
                'Sikhun',
            ])),
            'json_ld' => $schema,
            'faq_json_ld' => $faqJsonLd,
            'noscript_html' => $noscriptHtml,
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'ভর্তি বিজ্ঞপ্তি', 'url' => $this->siteUrl.'/admission-notice'],
                ['name' => $notice->institution_name, 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Digital Book SEO.
     */
    public function forBook(Book $book): array
    {
        $canonical = $this->siteUrl.'/library/'.$book->slug;
        $coverImage = $this->absoluteImage($book->cover_image_url, $this->socialImage());

        return [
            'title' => "{$book->title} — {$this->levelLabel($book->level)} | {$this->siteName}",
            'description' => Str::limit(strip_tags($book->description ?? ''), 155) ?: "{$book->title} ডিজিটাল বই সরাসরি অনলাইনে পড়ুন এবং AI স্টাডি সহকারীর সাথে আলোচনা করুন।",
            'og_image' => $coverImage,
            'canonical' => $canonical,
            'keywords' => implode(', ', array_filter([$book->title, $book->subject, $book->level, 'ডিজিটাল বই', 'পাঠ্যবই', 'Sikhun'])),
            'json_ld' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Book',
                'name' => $book->title,
                'description' => Str::limit(strip_tags($book->description ?? ''), 200) ?: "{$book->title} digital academic textbook on {$this->siteName}.",
                'image' => $coverImage,
                'author' => $book->author ? ['@type' => 'Person', 'name' => $book->author->name] : null,
                'publisher' => $book->publication
                    ? ['@type' => 'Organization', 'name' => $book->publication->name]
                    : ['@type' => 'Organization', 'name' => $this->siteName, 'url' => $this->siteUrl],
                'inLanguage' => 'bn',
                'educationalLevel' => $this->levelLabel($book->level),
                'about' => $book->subject ?: null,
                'numberOfPages' => $book->total_pages ?: null,
                'bookFormat' => 'https://schema.org/EBook',
                'offers' => [
                    '@type' => 'Offer',
                    'price' => $book->is_free ? '0' : (string) ((float) ($book->price ?? 0)),
                    'priceCurrency' => 'BDT',
                    'availability' => 'https://schema.org/InStock',
                    'url' => $canonical,
                ],
                'url' => $canonical,
            ]),
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'Library', 'url' => $this->siteUrl.'/library'],
                ['name' => $book->title, 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Course SEO.
     */
    public function forCourse(Course $course): array
    {
        $canonical = $this->siteUrl.'/courses/'.$course->slug;
        $coverImage = $this->absoluteImage($course->cover_image_url, $this->socialImage());

        return [
            'title' => "{$course->title} | {$this->siteName}",
            'description' => Str::limit(strip_tags($course->description ?? ''), 155) ?: "{$course->title} অনলাইন কোর্সে অভিজ্ঞ মেন্টর ও লাইভ ক্লাসের মাধ্যমে প্রস্তুতি নিন।",
            'og_image' => $coverImage,
            'canonical' => $canonical,
            'keywords' => implode(', ', [$course->title, 'কোর্স', 'শিখুন', 'Sikhun', 'অনলাইন ক্লাস']),
            'json_ld' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Course',
                'name' => $course->title,
                'description' => Str::limit(strip_tags($course->description ?? ''), 200) ?: "{$course->title} online course on {$this->siteName}.",
                'image' => $coverImage,
                'inLanguage' => 'bn',
                'educationalLevel' => $course->level ? $this->levelLabel($course->level) : null,
                'provider' => [
                    '@type' => 'EducationalOrganization',
                    'name' => $this->siteName,
                    'url' => $this->siteUrl,
                ],
                'hasCourseInstance' => array_filter([
                    '@type' => 'CourseInstance',
                    'courseMode' => 'online',
                    'instructor' => $course->mentor ? ['@type' => 'Person', 'name' => $course->mentor->name] : null,
                ]),
                'offers' => [
                    '@type' => 'Offer',
                    'price' => (string) ((float) ($course->price ?? 0)),
                    'priceCurrency' => 'BDT',
                    'availability' => 'https://schema.org/InStock',
                    'category' => (float) ($course->price ?? 0) === 0.0 ? 'Free' : 'Paid',
                    'url' => $canonical,
                ],
                'url' => $canonical,
            ]),
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'Courses', 'url' => $this->siteUrl.'/courses'],
                ['name' => $course->title, 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Library Catalog Index SEO.
     */
    public function forLibrary(): array
    {
        $canonical = $this->siteUrl.'/library';

        return [
            'title' => "ডিজিটাল লাইব্রেরি — {$this->siteName}",
            'description' => 'HSC, SSC ও বিশ্ববিদ্যালয়ের ডিজিটাল বই — সরাসরি ব্রাউজারে পড়ুন, AI-এর সাথে বই নিয়ে আলোচনা করুন, ফ্ল্যাশকার্ড তৈরি করুন।',
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => 'ডিজিটাল লাইব্রেরি, অনলাইন বই, HSC বই, SSC বই, পড়ার বই, sikhun library, AI book reader',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => "ডিজিটাল লাইব্রেরি | {$this->siteName}",
                'url' => $canonical,
                'inLanguage' => ['bn', 'en'],
                'isPartOf' => ['@type' => 'WebSite', 'name' => $this->siteName, 'url' => $this->siteUrl],
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'Library', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Courses Catalog Index SEO.
     */
    public function forCourses(): array
    {
        $canonical = $this->siteUrl.'/courses';

        return [
            'title' => "অনলাইন কোর্সসমূহ — {$this->siteName}",
            'description' => 'অভিজ্ঞ মেন্টরদের সাথে লাইভ কোর্স: HSC, SSC, বিশ্ববিদ্যালয় ভর্তি ও চাকরির প্রস্তুতি। ঘরে বসেই সম্পূর্ণ কোর্স শেষ করুন।',
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => 'অনলাইন কোর্স, লাইভ ক্লাস, HSC কোর্স, SSC কোর্স, ভর্তি প্রস্তুতি, sikhun courses',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => "লাইভ কোর্সসমূহ | {$this->siteName}",
                'url' => $canonical,
                'inLanguage' => ['bn', 'en'],
                'isPartOf' => ['@type' => 'WebSite', 'name' => $this->siteName, 'url' => $this->siteUrl],
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'Courses', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Blog Archive Index SEO.
     */
    public function forBlogIndex(?BlogCategory $category = null): array
    {
        $title = $category
            ? "{$category->name_bn} — ব্লগ | {$this->siteName}"
            : "ব্লগ — বিজ্ঞান, প্রযুক্তি, AI ও শিক্ষা | {$this->siteName}";

        $canonical = $category
            ? "{$this->siteUrl}/blog/category/{$category->slug}"
            : "{$this->siteUrl}/blog";

        $crumbs = [
            ['name' => 'Home', 'url' => $this->siteUrl],
            ['name' => 'Blog', 'url' => $this->siteUrl.'/blog'],
        ];
        if ($category) {
            $crumbs[] = ['name' => $category->name_bn, 'url' => $canonical];
        }

        return [
            'title' => $title,
            'description' => 'বিজ্ঞান, প্রযুক্তি, কৃত্রিম বুদ্ধিমত্তা (AI) এবং একাডেমিক প্রস্তুতি নিয়ে বাংলা শিক্ষামূলক ব্লগ ও আর্টিকেল।',
            'og_image' => $this->sectionSocialImage('seo_blog_image'),
            'canonical' => $canonical,
            'keywords' => 'বাংলা ব্লগ, প্রযুক্তি ব্লগ, AI ব্লগ, বিজ্ঞান আর্টিকেল, শিক্ষা ব্লগ, Sikhun blog',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'Blog',
                'name' => $title,
                'url' => $canonical,
                'inLanguage' => ['bn', 'en'],
                'publisher' => ['@type' => 'Organization', 'name' => $this->siteName, 'url' => $this->siteUrl],
            ],
            'breadcrumb' => $this->breadcrumb($crumbs),
        ];
    }

    /**
     * Individual Blog Article SEO + Article Schema.
     */
    public function forBlogPost(BlogPost $post): array
    {
        $metaTitle = $post->meta_title ?: "{$post->title} | {$this->siteName}";
        $metaDescription = $post->meta_description ?: Str::limit(strip_tags($post->excerpt ?: $post->content), 155);
        $canonical = "{$this->siteUrl}/blog/{$post->slug}";
        $image = $this->absoluteImage($post->featured_image_url, $this->sectionSocialImage('seo_blog_image'));

        $crumbs = [
            ['name' => 'Home', 'url' => $this->siteUrl],
            ['name' => 'Blog', 'url' => $this->siteUrl.'/blog'],
        ];
        if ($post->category) {
            $crumbs[] = [
                'name' => $post->category->name_bn,
                'url' => "{$this->siteUrl}/blog/category/{$post->category->slug}",
            ];
        }
        $crumbs[] = ['name' => $post->title, 'url' => $canonical];

        return [
            'title' => $metaTitle,
            'description' => $metaDescription,
            'og_image' => $image,
            'og_type' => 'article',
            'canonical' => $canonical,
            'keywords' => implode(', ', array_filter([$post->title, $post->category?->name_bn, 'ব্লগ', 'Sikhun'])),
            'json_ld' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'headline' => Str::limit($post->title, 110, ''),
                'description' => $metaDescription,
                'image' => [$image],
                'datePublished' => ($post->published_at ?? $post->created_at)?->toIso8601String(),
                'dateModified' => $post->updated_at?->toIso8601String(),
                'inLanguage' => 'bn',
                'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
                'author' => ['@type' => 'Organization', 'name' => $this->siteName, 'url' => $this->siteUrl],
                'publisher' => [
                    '@type' => 'Organization',
                    'name' => $this->siteName,
                    'url' => $this->siteUrl,
                    'logo' => ['@type' => 'ImageObject', 'url' => $this->logoUrl()],
                ],
                'articleSection' => $post->category?->name_bn ?: $post->category?->name_en,
                'wordCount' => str_word_count(strip_tags((string) $post->content)) ?: null,
            ]),
            'breadcrumb' => $this->breadcrumb($crumbs),
        ];
    }

    /**
     * Job News Archive SEO.
     */
    public function forJobIndex(): array
    {
        $canonical = $this->siteUrl.'/job-news';

        return [
            'title' => "চাকরির খবর ও নিয়োগ বিজ্ঞপ্তি ২০২৬ | {$this->siteName}",
            'description' => 'সরকারি, ব্যাংক ও বেসরকারি চাকরির সর্বশেষ নিয়োগ বিজ্ঞপ্তি, আবেদন প্রক্রিয়া, পরীক্ষার রুটিন ও প্রস্তুতি সহায়িকা।',
            'og_image' => $this->sectionSocialImage('seo_job_image'),
            'canonical' => $canonical,
            'keywords' => 'চাকরির খবর, নিয়োগ বিজ্ঞপ্তি ২০২৬, সরকারি চাকরি, ব্যাংক জব, job circular bangladesh, sikhun jobs',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => "চাকরির খবর ও সার্কুলার ২০২৬ | {$this->siteName}",
                'url' => $canonical,
                'inLanguage' => ['bn', 'en'],
                'isPartOf' => ['@type' => 'WebSite', 'name' => $this->siteName, 'url' => $this->siteUrl],
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'চাকরির খবর', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Individual Job Circular SEO.
     */
    public function forJobCircular(JobCircular $job): array
    {
        $canonical = $this->siteUrl.'/job-news/'.$job->slug;
        $metaDescription = Str::limit(strip_tags($job->description ?? ''), 155) ?: "{$job->title} চাকরির নিয়োগ বিজ্ঞপ্তি, আবেদনের যোগ্যতা ও বিস্তারিত।";

        $deadlineStr = $job->deadline ? $job->deadline->format('d F Y') : 'সার্কুলার দেখুন';
        $orgName = $job->organization ?: 'সরকারি/বেসরকারি প্রতিষ্ঠান';

        $faqJsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => "{$job->title} আবেদনের শেষ তারিখ কবে?",
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => "{$orgName}-এর {$job->title} পদে আবেদনের শেষ তারিখ {$deadlineStr}।",
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name' => "{$orgName} নিয়োগ পরীক্ষার প্রস্তুতি ও বিগত বছরের প্রশ্ন কোথায় পাওয়া যাবে?",
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => "Sikhun.com-এর ফ্রি প্রশ্নব্যাংকে ({$this->siteUrl}/questions) ২৪,৭০০+ সরকারি চাকরি, বিসিএস, প্রাইমারি ও ব্যাংক জবের বিগত বছরের MCQ প্রশ্ন ও ব্যাখ্যা প্র্যাকটিস করা যায়।",
                    ],
                ],
            ],
        ];

        $noscriptHtml = sprintf(
            '<section><h2>%s</h2><table><tr><th>প্রতিষ্ঠান</th><td>%s</td></tr><tr><th>আবেদনের শেষ তারিখ</th><td>%s</td></tr><tr><th>কর্মস্থল</th><td>%s</td></tr></table><p>%s</p></section>',
            e($job->title),
            e($orgName),
            e($deadlineStr),
            e($job->location ?: 'বাংলাদেশ'),
            e(Str::limit(strip_tags($job->description ?? ''), 600))
        );

        return [
            'title' => "{$job->title} | {$this->siteName}",
            'description' => $metaDescription,
            'og_image' => $this->absoluteImage($job->image_url, $this->sectionSocialImage('seo_job_image')),
            'og_type' => 'article',
            'canonical' => $canonical,
            'keywords' => implode(', ', array_filter([$job->title, $job->organization, 'চাকরির খবর', 'Sikhun'])),
            'json_ld' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'JobPosting',
                'title' => $job->title,
                'description' => Str::limit(strip_tags($job->description ?? ''), 400) ?: $metaDescription,
                'datePosted' => ($job->published_date ?? $job->created_at ?? now())->toIso8601String(),
                'validThrough' => $job->deadline?->toIso8601String(),
                'employmentType' => $job->job_type ? strtoupper(str_replace(' ', '_', (string) $job->job_type)) : 'FULL_TIME',
                'directApply' => (bool) $job->apply_url,
                'identifier' => [
                    '@type' => 'PropertyValue',
                    'name' => $this->siteName,
                    'value' => (string) $job->id,
                ],
                'hiringOrganization' => [
                    '@type' => 'Organization',
                    'name' => $job->organization ?: $this->siteName,
                ],
                'jobLocation' => [
                    '@type' => 'Place',
                    'address' => array_filter([
                        '@type' => 'PostalAddress',
                        'addressLocality' => $job->location ?: 'Dhaka',
                        'addressCountry' => 'BD',
                    ]),
                ],
                'url' => $canonical,
            ]),
            'faq_json_ld' => $faqJsonLd,
            'noscript_html' => $noscriptHtml,
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'চাকরির খবর', 'url' => $this->siteUrl.'/job-news'],
                ['name' => $job->title, 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Student Tools Hub SEO.
     */
    public function forToolsIndex(): array
    {
        $canonical = $this->siteUrl.'/tools';

        return [
            'title' => "স্মার্ট স্টুডেন্ট টুলস হাব — সূত্র ব্যাংক PDF, GPA, রুটিন ও কনভার্টার | {$this->siteName}",
            'description' => 'শিক্ষার্থীদের জন্য ১০০% ফ্রি স্মার্ট টুলস: বিজ্ঞান ও গণিত সূত্র ব্যাংক (PDF ডাউনলোড), একক কনভার্টার, জিপিএ ও ভর্তি যোগ্যতা যাচাই, পড়ার রুটিন মেকার, ছবি-স্বাক্ষর স্টুডিও, বয়স ও নেগেটিভ মার্কিং ক্যালকুলেটর।',
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => 'স্টুডেন্ট টুলস, বিজ্ঞান ও গণিত সূত্র pdf, একক কনভার্টার, GPA ক্যালকুলেটর, বয়স ক্যালকুলেটর, ছবি ও স্বাক্ষর রিসাইজার, নেগেটিভ মার্কিং ক্যালকুলেটর, sikhun tools',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => "স্মার্ট স্টুডেন্ট টুলস হাব | {$this->siteName}",
                'url' => $canonical,
                'inLanguage' => ['bn-BD', 'en-US'],
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'স্টুডেন্ট টুলস', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Individual Student Tool SEO (/tools/{toolSlug}).
     */
    public function forSpecificTool(string $toolSlug): array
    {
        $catalog = [
            'bangladesh-map' => [
                'name' => 'বাংলাদেশের ইন্টারেক্টিভ মানচিত্র — ৮ বিভাগ, ৬৪ জেলা, ৩০ নদ-নদী ও ৬৩ পাবলিক বিশ্ববিদ্যালয়',
                'desc' => 'বিসিএস, সরকারি চাকরি ও বিশ্ববিদ্যালয় ভর্তি প্রস্তুতির জন্য বাংলাদেশের ৮টি বিভাগ, ৬৪টি জেলা, ৩০টি প্রধান নদ-নদী ও ৬৩টি পাবলিক বিশ্ববিদ্যালয়সহ ৮০টি গুরুত্বপূর্ণ স্থানের ইন্টারেক্টিভ মানচিত্র, AI প্রশ্ন জেনারেটর, ম্যাপ কুইজ ও PDF।',
                'kw' => 'বাংলাদেশের মানচিত্র, বাংলাদেশের ৬৪ জেলার মানচিত্র, বাংলাদেশের ৮টি বিভাগ, বাংলাদেশের নদ-নদী মানচিত্র, বাংলাদেশের সকল পাবলিক বিশ্ববিদ্যালয়ের তালিকা, BCS Bangladesh map, Bangladesh division district map, list of rivers of Bangladesh map, public universities in Bangladesh map, BBS 2022 population Bangladesh',
            ],
            'formula-sheet' => [
                'name' => 'বিজ্ঞান ও গণিত সূত্র ব্যাংক এবং একক কনভার্টার (PDF ডাউনলোড)',
                'desc' => 'SSC, HSC, বিশ্ববিদ্যালয় ভর্তি ও চাকরি পরীক্ষার পদার্থবিজ্ঞান, গণিত ও রসায়নের গুরুত্বপূর্ণ সূত্রাবলি, লাইভ সলভার, একক কনভার্টার এবং ফ্রি A4 PDF চিটশিট ডাউনলোড।',
                'kw' => 'বিজ্ঞান ও গণিত সূত্র pdf, physics math formula sheet bangla, একক কনভার্টার, HSC formula pdf',
            ],
            'gpa-calculator' => [
                'name' => 'জিপিএ ক্যালকুলেটর ও বিশ্ববিদ্যালয় যোগ্যতা যাচাই (GPA & CGPA)',
                'desc' => 'বিজ্ঞান, মানবিক ও ব্যবসায় শিক্ষা বিভাগের ৪র্থ বিষয়সহ SSC/HSC বোর্ড GPA, ভার্সিটি ভর্তি যোগ্যতা যাচাই ও অনার্স CGPA ক্যালকুলেটর এবং মার্কশিট PDF।',
                'kw' => 'GPA calculator bangladesh, SSC HSC GPA calculator, CGPA calculator, ভার্সিটি যোগ্যতা যাচাই',
            ],
            'study-routine' => [
                'name' => 'দৈনিক পড়ার রুটিন ও স্টাডি প্ল্যানার মেকার (A4 PDF)',
                'desc' => 'নিজের পড়ার সময়সূচি সাজান এবং ১-ক্লিকে প্রিন্ট-রেডি A4 স্টাডি রুটিন PDF ডাউনলোড করুন।',
                'kw' => 'পড়ার রুটিন pdf, daily study routine maker bangla, student planner pdf',
            ],
            'photo-resizer' => [
                'name' => 'ছবি ও স্বাক্ষর স্টুডিও (Photo & Signature Resizer Pro)',
                'desc' => 'যেকোনো অনলাইন ফরম ও ডকুমেন্টের জন্য ছবি (300x300 px) ও স্বাক্ষর (300x80 px) বা কাস্টম মাপে রিসাইজ ও কমপ্রেস করুন।',
                'kw' => 'photo and signature resizer, 300x300 photo resizer, 300x80 signature resizer, ছবি রিসাইজার',
            ],
            'age-calculator' => [
                'name' => 'বয়স ক্যালকুলেটর (Age Calculator)',
                'desc' => 'জন্মতারিখ থেকে আজকের দিন বা যেকোনো নির্দিষ্ট তারিখ পর্যন্ত নির্ভুল বছর, মাস, দিন, সপ্তাহ, জন্মবার ও পরবর্তী জন্মদিনের হিসাব ও PDF রিপোর্ট।',
                'kw' => 'age calculator bangla, বয়স ক্যালকুলেটর, exact age calculator',
            ],
            'negative-marking' => [
                'name' => 'ওএমআর ও নেগেটিভ মার্কিং স্কোর ক্যালকুলেটর',
                'desc' => 'MCQ পরীক্ষায় ভুল উত্তরের নেগেটিভ নম্বর (-০.২৫ বা -০.৫০) বাদ দিয়ে আসল নেট নম্বর, সঠিকতার হার ও কাট-মার্ক সেফ জোন হিসাব করুন।',
                'kw' => 'negative marking calculator, নেগেটিভ মার্কিং ক্যালকুলেটর, MCQ score calculator',
            ],
            'image-to-pdf' => [
                'name' => 'নোটের ছবি থেকে পিডিএফ মেকার (Image to PDF)',
                'desc' => 'খাতার নোট বা একাধিক ছবি (JPG, PNG, WebP) যুক্ত করে ব্রাউজারেই ১-ক্লিকে পরিচ্ছন্ন A4 PDF তৈরি ও ডাউনলোড করুন।',
                'kw' => 'image to pdf converter, ছবি থেকে পিডিএফ, notes to pdf',
            ],
            'pomodoro-timer' => [
                'name' => 'পোমোডোরো স্টাডি ফোকাস টাইমার',
                'desc' => '২৫ মিনিট মনোযোগী পড়াশোনা ও ৫ মিনিট বিরতির পোমোডোরো টাইমার, সাথে বৃষ্টির শব্দ ও ফোকাস ট্র্যাকার।',
                'kw' => 'pomodoro study timer, স্টাডি টাইমার, focus timer online',
            ],
        ];

        $meta = $catalog[$toolSlug] ?? $catalog['formula-sheet'];
        $canonical = "{$this->siteUrl}/tools/{$toolSlug}";

        return [
            'title' => "{$meta['name']} | {$this->siteName}",
            'description' => $meta['desc'],
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => $meta['kw'],
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'WebApplication',
                'name' => $meta['name'],
                'description' => $meta['desc'],
                'applicationCategory' => 'EducationalApplication',
                'operatingSystem' => 'All',
                'offers' => [
                    '@type' => 'Offer',
                    'price' => '0',
                    'priceCurrency' => 'BDT',
                ],
                'url' => $canonical,
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'স্টুডেন্ট টুলস', 'url' => $this->siteUrl.'/tools'],
                ['name' => $meta['name'], 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Programmatic SEO for Bangladesh Interactive Map clean URLs:
     * /tools/bangladesh-map, /tools/bangladesh-map/{layer}, /tools/bangladesh-map/{layer}/{region}.
     */
    public function forBangladeshMap(?string $layer = null, ?string $region = null): array
    {
        if ($layer === null) {
            return $this->forSpecificTool('bangladesh-map');
        }

        $catalog = app(BangladeshMapCatalog::class);
        $layerMeta = $catalog->layerMeta($layer);
        $baseMapUrl = "{$this->siteUrl}/tools/bangladesh-map";
        $layerUrl = "{$baseMapUrl}/{$layer}";

        if ($region === null) {
            return [
                'title' => "{$layerMeta['title']} | {$this->siteName}",
                'description' => $layerMeta['desc'],
                'og_image' => $this->socialImage(),
                'canonical' => $layerUrl,
                'keywords' => $layerMeta['kw'],
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => $layerMeta['title'],
                    'description' => $layerMeta['desc'],
                    'url' => $layerUrl,
                    'inLanguage' => ['bn-BD', 'en-US'],
                ],
                'breadcrumb' => $this->breadcrumb([
                    ['name' => 'Home', 'url' => $this->siteUrl],
                    ['name' => 'স্টুডেন্ট টুলস', 'url' => "{$this->siteUrl}/tools"],
                    ['name' => 'বাংলাদেশের মানচিত্র', 'url' => $baseMapUrl],
                    ['name' => $layerMeta['bn'], 'url' => $layerUrl],
                ]),
            ];
        }

        $item = $catalog->findItem($layer, $region);
        if (! $item) {
            return $this->forBangladeshMap($layer);
        }

        $canonical = "{$layerUrl}/{$region}";
        $nameBn = $item['nameBn'] ?? $region;
        $nameEn = $item['nameEn'] ?? $region;
        $faqs = $catalog->faqsFor($layer, $item);

        if ($layer === 'divisions') {
            $area = $catalog->formatBnNumber($item['areaKm2'] ?? null);
            $pop = $catalog->formatBnNumber($item['population'] ?? null);
            $distCount = $catalog->toBn($item['districtCount'] ?? null);
            $upazilaCount = $catalog->toBn($item['upazilaCount'] ?? null);
            $title = "{$nameBn} ({$nameEn}) — মানচিত্র, {$distCount} জেলা, আয়তন, জনসংখ্যা ও বিসিএস তথ্য | {$this->siteName}";
            $desc = "{$nameBn} ({$nameEn})-এর ইন্টারেক্টিভ মানচিত্র, {$distCount}টি জেলা ও {$upazilaCount}টি উপজেলা, আয়তন {$area} বর্গ কি.মি., বিবিএস ২০২২ জনসংখ্যা {$pop}, ইতিহাস, বিখ্যাত স্থান ও বিসিএস-ভর্তি পরীক্ষার সাধারণ জ্ঞান।";
            $kw = "{$nameBn}, {$nameEn}, {$nameBn} মানচিত্র, {$nameBn} জেলা কয়টি, {$nameBn} আয়তন ও জনসংখ্যা, {$nameEn} map Bangladesh, BCS GK {$nameBn}";
            $schemaType = 'AdministrativeArea';
        } elseif ($layer === 'districts') {
            $div = $catalog->data()['divisions'][$item['divisionKey'] ?? ''] ?? null;
            $divNameBn = $div['nameBn'] ?? '';
            $area = $catalog->formatBnNumber($item['areaKm2'] ?? null);
            $pop = $catalog->formatBnNumber($item['population'] ?? null);
            $upazila = $catalog->toBn($item['upazilaCount'] ?? null);
            $title = "{$nameBn} ({$nameEn}) — মানচিত্র, {$upazila} উপজেলা, আয়তন, ইতিহাস ও বিসিএস তথ্য | {$this->siteName}";
            $desc = "{$divNameBn}-এর {$nameBn} ({$nameEn})-এর ইন্টারেক্টিভ মানচিত্র, আয়তন {$area} বর্গ কি.মি., জনসংখ্যা {$pop}, {$upazila}টি উপজেলা, বিখ্যাত পরিচিতি ({$item['famousBn']}) ও বিসিএস-ভর্তি পরীক্ষার গুরুত্বপূর্ণ সাধারণ জ্ঞান।";
            $kw = "{$nameBn}, {$nameEn}, {$nameBn} মানচিত্র, {$nameBn} উপজেলা কয়টি, {$nameBn} কিসের জন্য বিখ্যাত, {$nameEn} district map Bangladesh";
            $schemaType = 'AdministrativeArea';
        } elseif ($layer === 'rivers') {
            $len = $item['lengthKm'] ?? '';
            $title = "{$nameBn} ({$nameEn}) — মানচিত্র, উৎপত্তি, দৈর্ঘ্য ({$len}), মোহনা ও বিসিএস তথ্য | {$this->siteName}";
            $desc = "{$nameBn} ({$nameEn})-এর মানচিত্র ও বিস্তারিত তথ্য: উৎপত্তি {$item['originBn']}, মোহনা {$item['mouthBn']}, দৈর্ঘ্য {$len}, প্রবাহিত জেলা ({$item['districtsBn']}) এবং বিসিএস পরীক্ষার গুরুত্বপূর্ণ প্রশ্নোত্তর।";
            $kw = "{$nameBn}, {$nameEn}, {$nameBn} উৎপত্তি ও মোহনা, {$nameBn} দৈর্ঘ্য, বাংলাদেশের নদ-নদী মানচিত্র, {$nameEn} map";
            $schemaType = 'RiverBodyOfWater';
        } else {
            $dist = $catalog->data()['districts'][$item['districtKey'] ?? ''] ?? null;
            $distNameBn = $dist['nameBn'] ?? 'বাংলাদেশ';
            $title = "{$nameBn} ({$nameEn}) — অবস্থান, ইতিহাস, মানচিত্র ও ভর্তি-বিসিএস তথ্য | {$this->siteName}";
            $desc = "{$distNameBn}-এ অবস্থিত {$nameBn} ({$nameEn})-এর মানচিত্র, প্রতিষ্ঠাকাল, পরিচিতি এবং বিসিএস ও বিশ্ববিদ্যালয় ভর্তি পরীক্ষার গুরুত্বপূর্ণ সাধারণ জ্ঞান।";
            $kw = "{$nameBn}, {$nameEn}, {$nameBn} কোথায় অবস্থিত, {$nameBn} ইতিহাস, Bangladesh map landmarks";
            $schemaType = 'Place';
        }

        $placeNode = array_filter([
            '@type' => $schemaType,
            'name' => $nameBn,
            'alternateName' => $nameEn,
            'description' => $desc,
            'url' => $canonical,
            'sameAs' => $item['govUrl'] ?? null,
            'containedInPlace' => [
                '@type' => 'Country',
                'name' => 'Bangladesh',
            ],
        ]);

        $graph = [$placeNode];
        if (! empty($faqs)) {
            $graph[] = [
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn ($faq) => [
                    '@type' => 'Question',
                    'name' => $faq['q'],
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $faq['a'],
                    ],
                ], $faqs),
            ];
        }

        return [
            'title' => $title,
            'description' => $desc,
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => $kw,
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@graph' => $graph,
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'স্টুডেন্ট টুলস', 'url' => "{$this->siteUrl}/tools"],
                ['name' => 'বাংলাদেশের মানচিত্র', 'url' => $baseMapUrl],
                ['name' => $layerMeta['bn'], 'url' => $layerUrl],
                ['name' => $nameBn, 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Board & Admission Result Checker Page SEO.
     */
    public function forResults(): array
    {
        $canonical = $this->siteUrl.'/results';

        return [
            'title' => "পরীক্ষার ফলাফল অনুসন্ধান (SSC, HSC ও ভর্তি রেজাল্ট) | {$this->siteName}",
            'description' => 'বাংলাদেশ শিক্ষা বোর্ডের SSC, HSC, দাখিল, আলিম ও বিশ্ববিদ্যালয় ভর্তি পরীক্ষার ফলাফল সহজেই জানুন।',
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => 'SSC result, HSC result, বোর্ড রেজাল্ট, পরীক্ষার ফলাফল, educationboardresults, sikhun results',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'name' => "পরীক্ষার ফলাফল অনুসন্ধান | {$this->siteName}",
                'url' => $canonical,
                'inLanguage' => ['bn', 'en'],
                'isPartOf' => ['@type' => 'WebSite', 'name' => $this->siteName, 'url' => $this->siteUrl],
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'টুলস', 'url' => $this->siteUrl.'/tools'],
                ['name' => 'ফলাফল অনুসন্ধান', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Subscription Plans & Pricing SEO.
     */
    public function forPlans(): array
    {
        $canonical = $this->siteUrl.'/plans';

        return [
            'title' => "সাবস্ক্রিপশন প্ল্যান ও প্রাইসিং | {$this->siteName}",
            'description' => 'HSC, SSC, বিশ্ববিদ্যালয় ভর্তি এবং BCS ও ব্যাংক জব প্রস্তুতির জন্য সাশ্রয়ী AI স্টাডি প্ল্যান ও প্যাকেজসমূহ।',
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => 'sikhun plans, AI study subscription, admission pass, BCS pass, শিখুন সাবস্ক্রিপশন',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'name' => "সাবস্ক্রিপশন প্ল্যানসমূহ | {$this->siteName}",
                'url' => $canonical,
                'inLanguage' => ['bn', 'en'],
                'isPartOf' => ['@type' => 'WebSite', 'name' => $this->siteName, 'url' => $this->siteUrl],
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'প্ল্যানসমূহ', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Contact Us Page SEO.
     */
    public function forContact(): array
    {
        $canonical = $this->siteUrl.'/contact';

        return [
            'title' => "যোগাযোগ করুন | {$this->siteName}",
            'description' => 'Sikhun.com-এর সাথে যেকোনো শিক্ষা বিষয়ক পরামর্শ, কোর্স বা কারিগরি সহায়তায় যোগাযোগ করুন।',
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => 'যোগাযোগ, sikhun contact, কাস্টমার সাপোর্ট, শিখুন সাপোর্ট',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'ContactPage',
                'name' => "যোগাযোগ করুন | {$this->siteName}",
                'url' => $canonical,
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'যোগাযোগ', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * FAQ Page SEO with FAQPage Schema.
     */
    public function forFaq(array $qaPairs): array
    {
        $canonical = $this->siteUrl.'/p/faq';

        return [
            'title' => "প্রশ্নোত্তর (FAQ) | {$this->siteName}",
            'description' => 'Sikhun.com প্ল্যাটফর্ম, বই পড়া, কোর্স এবং AI স্টাডি টুল সম্পর্কিত সচরাচর জিজ্ঞাসিত প্রশ্নের উত্তর।',
            'canonical' => $canonical,
            'og_image' => $this->socialImage(),
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => collect($qaPairs)->map(fn ($qa) => [
                    '@type' => 'Question',
                    'name' => $qa['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa['answer']],
                ])->all(),
            ],
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'FAQ', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Public Question Bank Hub SEO (/questions).
     */
    public function forQuestionsHub(int $totalQuestions, array $collections = []): array
    {
        $canonical = $this->siteUrl.'/questions';
        $formatted = number_format($totalQuestions);
        $title = "ফ্রি প্রশ্নব্যাংক ও সমাধান ({$formatted}+ বিসিএস, ভার্সিটি ও জব MCQ) | {$this->siteName}";
        $description = "বাংলাদেশের সকল বিশ্ববিদ্যালয় ভর্তি (ঢাবি, রাবি, গুচ্ছ, বুয়েট) ও সরকারি চাকরির (বিসিএস, প্রাইমারি, ব্যাংক, NTRCA) {$formatted}+ বিগত বছরের আসল MCQ প্রশ্ন ও ব্যাখ্যা ফ্রিতে প্র্যাকটিস করুন।";

        $listHtml = '<ul>';
        foreach ($collections as $c) {
            $listHtml .= sprintf(
                '<li><a href="%s">%s</a> (%s টি প্রশ্ন)</li>',
                e("{$this->siteUrl}/questions/{$c['slug']}"),
                e($c['title_bn']),
                number_format((int) ($c['count'] ?? 0))
            );
        }
        $listHtml .= '</ul>';

        return [
            'title' => $title,
            'description' => $description,
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => 'প্রশ্নব্যাংক, বিসিএস প্রশ্ন সমাধান, ঢাবি ভর্তি প্রশ্ন, প্রাইমারি শিক্ষক প্রশ্নব্যাংক, bangladesh mcq question bank, sikhun questions',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => $title,
                'description' => $description,
                'url' => $canonical,
                'inLanguage' => ['bn-BD', 'en-US'],
                'isPartOf' => ['@type' => 'WebSite', 'name' => $this->siteName, 'url' => $this->siteUrl],
            ],
            'noscript_html' => $listHtml,
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'প্রশ্নব্যাংক', 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Public Question Bank Collection SEO (/questions/{slug}).
     */
    public function forQuestionCollection(array $collection, int $totalCount, array $questions = []): array
    {
        $canonical = $this->siteUrl.'/questions/'.$collection['slug'];
        $title = "{$collection['title_bn']} | {$this->siteName}";
        $description = $collection['description_bn'];

        $faqJsonLd = null;
        if (! empty($collection['faqs'])) {
            $faqJsonLd = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => collect($collection['faqs'])->map(fn ($qa) => [
                    '@type' => 'Question',
                    'name' => $qa['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa['answer']],
                ])->all(),
            ];
        }

        $noscriptHtml = sprintf(
            '<section><h2>%s (%s+ MCQ)</h2><p>%s</p><ol>',
            e($collection['title_bn']),
            number_format($totalCount),
            e($description)
        );
        foreach (array_slice($questions, 0, 15) as $q) {
            $ansText = $q['correct_option_text'] ?? $q['correct_option'] ?? '';
            $noscriptHtml .= sprintf(
                '<li><strong>%s</strong><br>উত্তর: %s%s</li>',
                e($q['question_text'] ?? ''),
                e($ansText),
                ! empty($q['explanation']) ? ' — '.e(Str::limit((string) $q['explanation'], 220)) : ''
            );
        }
        $noscriptHtml .= '</ol></section>';

        return [
            'title' => $title,
            'description' => $description,
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => $collection['keywords'] ?? 'প্রশ্নব্যাংক, MCQ সমাধান, Sikhun',
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'Quiz',
                'name' => $collection['title_bn'],
                'about' => $collection['institution_bn'] ?? $collection['short_bn'],
                'description' => $description,
                'inLanguage' => 'bn-BD',
                'educationalAlignment' => [
                    '@type' => 'AlignmentObject',
                    'alignmentType' => 'educationalSubject',
                    'targetName' => $collection['short_bn'] ?? $collection['title_en'],
                ],
                'provider' => [
                    '@type' => 'EducationalOrganization',
                    'name' => $this->siteName,
                    'url' => $this->siteUrl,
                ],
                'url' => $canonical,
            ],
            'faq_json_ld' => $faqJsonLd,
            'noscript_html' => $noscriptHtml,
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'প্রশ্নব্যাংক', 'url' => $this->siteUrl.'/questions'],
                ['name' => $collection['short_bn'] ?? $collection['title_bn'], 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Public Question Bank Subject SEO (/questions/subject/{slug}).
     */
    public function forQuestionSubject(object $subject, int $totalCount, array $questions = []): array
    {
        $canonical = $this->siteUrl.'/questions/subject/'.$subject->slug;
        $nameBn = $subject->name_bn ?: $subject->name_en;
        $title = "{$nameBn} MCQ প্রশ্নব্যাংক ও সমাধান ({$subject->name_en}) | {$this->siteName}";
        $description = "{$nameBn} বিষয়ের ".number_format($totalCount)."টি বিগত বছরের বিশ্ববিদ্যালয় ভর্তি, বিসিএস ও সরকারি চাকরির আসল MCQ প্রশ্ন, উত্তর ও ব্যাখ্যা ফ্রিতে প্র্যাকটিস করুন।";

        $noscriptHtml = sprintf('<section><h2>%s (%s+ MCQ)</h2><ol>', e($nameBn), number_format($totalCount));
        foreach (array_slice($questions, 0, 15) as $q) {
            $ansText = $q['correct_option_text'] ?? $q['correct_option'] ?? '';
            $noscriptHtml .= sprintf('<li><strong>%s</strong> — উত্তর: %s</li>', e($q['question_text'] ?? ''), e($ansText));
        }
        $noscriptHtml .= '</ol></section>';

        return [
            'title' => $title,
            'description' => $description,
            'og_image' => $this->socialImage(),
            'canonical' => $canonical,
            'keywords' => implode(', ', array_filter([$nameBn, $subject->name_en, 'MCQ প্রশ্নব্যাংক', 'প্রশ্ন সমাধান', 'Sikhun'])),
            'json_ld' => [
                '@context' => 'https://schema.org',
                '@type' => 'Quiz',
                'name' => "{$nameBn} MCQ প্রশ্নব্যাংক",
                'about' => $nameBn,
                'description' => $description,
                'inLanguage' => 'bn-BD',
                'url' => $canonical,
            ],
            'noscript_html' => $noscriptHtml,
            'breadcrumb' => $this->breadcrumb([
                ['name' => 'Home', 'url' => $this->siteUrl],
                ['name' => 'প্রশ্নব্যাংক', 'url' => $this->siteUrl.'/questions'],
                ['name' => $nameBn, 'url' => $canonical],
            ]),
        ];
    }

    /**
     * Dynamic Central Resolver for Server-Side Blade Rendering.
     *
     * Ensures every single request (public or private) gets safe, escaped,
     * accurate meta tags, canonical link, and appropriate robots directive.
     */
    public function resolveForRequest(Request $request, ?array $seoProps = null): array
    {
        $path = trim($request->path(), '/');

        // Check if the current route is private and must not be indexed
        $isPrivate = $this->isPrivateRoute($path, $request);

        if ($isPrivate) {
            return [
                'title' => $this->siteName,
                'description' => 'Sikhun.com — AI-powered learning platform',
                'canonical' => $this->siteUrl.'/'.$path,
                'robots' => 'noindex, nofollow',
                'site_name' => $this->siteName,
                'og_image' => null,
                'keywords' => null,
                'json_ld' => null,
                'breadcrumb' => null,
            ];
        }

        $isFilteredQuery = $this->hasFilterQueryParams($request);
        $defaultRobots = $isFilteredQuery ? 'noindex, follow' : 'index, follow';

        // If controller passed an explicit 'seo' prop, use it
        if (! empty($seoProps) && is_array($seoProps)) {
            return [
                'title' => $seoProps['title'] ?? $this->siteName,
                'description' => $seoProps['description'] ?? 'Sikhun.com — AI-powered learning platform in Bangladesh.',
                'canonical' => $seoProps['canonical'] ?? ($this->siteUrl.($path ? '/'.$path : '/')),
                'robots' => $seoProps['robots'] ?? $defaultRobots,
                'site_name' => $this->siteName,
                'og_image' => $seoProps['og_image'] ?? $this->socialImage(),
                'og_type' => $seoProps['og_type'] ?? 'website',
                'keywords' => $seoProps['keywords'] ?? null,
                'json_ld' => $seoProps['json_ld'] ?? null,
                'faq_json_ld' => $seoProps['faq_json_ld'] ?? null,
                'noscript_html' => $seoProps['noscript_html'] ?? null,
                'breadcrumb' => $seoProps['breadcrumb'] ?? null,
            ];
        }

        // Automatic path-based fallback for public routes where controller didn't supply seo
        $fallback = match (true) {
            $path === '' || $path === '/' => $this->forHome(),
            $path === 'library' => $this->forLibrary(),
            $path === 'courses' => $this->forCourses(),
            $path === 'blog' => $this->forBlogIndex(),
            $path === 'admission-notice' => $this->forAdmissionIndex(),
            $path === 'job-news' => $this->forJobIndex(),
            $path === 'plans' => $this->forPlans(),
            $path === 'tools' => $this->forToolsIndex(),
            $path === 'results' => $this->forResults(),
            $path === 'contact' => $this->forContact(),
            default => [
                'title' => "{$this->siteName} — AI-চালিত শিক্ষা প্ল্যাটফর্ম",
                'description' => 'HSC, SSC, বিশ্ববিদ্যালয় ভর্তি ও চাকরির প্রস্তুতির জন্য বাংলাদেশের শীর্ষস্থানীয় AI শিক্ষা প্ল্যাটফর্ম।',
                'canonical' => $this->siteUrl.'/'.$path,
                'robots' => $defaultRobots,
                'site_name' => $this->siteName,
                'og_image' => $this->socialImage(),
                'keywords' => 'sikhun, শিক্ষা, বই, কোর্স, মডেল টেস্ট',
                'json_ld' => null,
                'breadcrumb' => null,
            ],
        };

        $fallback['site_name'] = $this->siteName;
        $fallback['robots'] = $defaultRobots;

        return $fallback;
    }

    /**
     * Determines whether a request has high-cardinality search/filter query params
     * that should be noindexed (while keeping follow) to protect crawl budget.
     */
    public function hasFilterQueryParams(Request $request): bool
    {
        $filterKeys = ['search', 'sort', 'tag', 'level', 'subject', 'category_id', 'free', 'category', 'type'];
        foreach ($filterKeys as $key) {
            if ($request->filled($key) && $request->input($key) !== 'all') {
                return true;
            }
        }

        return false;
    }

    /**
     * Determines whether a given path is an authenticated/private route.
     */
    public function isPrivateRoute(string $path, ?Request $request = null): bool
    {
        $privatePrefixes = [
            'admin',
            'dashboard',
            'bookshelf',
            'my-books',
            'wallet',
            'invoices',
            'ai',
            'exams',
            'flashcards',
            'essays',
            'schedules',
            'leaderboard',
            'referrals',
            'r',
            'profile',
            'notifications',
            'reader',
            'mistakes',
            'question-bank',
            'support',
            'feedback',
            'onboarding',
            'access',
            'email',
            'api',
            'sanctum',
            'horizon',
            'login',
            'register',
            'forgot-password',
            'reset-password',
            'verify-email',
            'two-factor',
        ];

        foreach ($privatePrefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    private function breadcrumb(array $items): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($items)->values()->map(fn ($item, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ])->all(),
        ];
    }

    private function levelLabel(?string $level): string
    {
        return match ($level) {
            'hsc' => 'HSC',
            'ssc' => 'SSC',
            'university' => 'বিশ্ববিদ্যালয়',
            'job' => 'চাকরির প্রস্তুতি',
            default => 'সাধারণ',
        };
    }
}
