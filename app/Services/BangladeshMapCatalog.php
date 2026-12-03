<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class BangladeshMapCatalog
{
    public const VALID_LAYERS = ['divisions', 'districts', 'rivers', 'landmarks'];

    private const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public function data(): array
    {
        $path = resource_path('data/bangladesh-map-seo.json');
        $mtime = file_exists($path) ? (filemtime($path) ?: 0) : 0;

        return Cache::remember("bd_map_seo_catalog:{$mtime}", 3600, function () use ($path) {
            if (! file_exists($path)) {
                return ['divisions' => [], 'districts' => [], 'rivers' => [], 'landmarks' => []];
            }

            $raw = json_decode(file_get_contents($path), true) ?: [];

            // Index rivers and landmarks by id for O(1) lookup
            $riversById = [];
            foreach ($raw['rivers'] ?? [] as $r) {
                if (! empty($r['id'])) {
                    $riversById[$r['id']] = $r;
                }
            }

            $landmarksById = [];
            foreach ($raw['landmarks'] ?? [] as $l) {
                if (! empty($l['id'])) {
                    $landmarksById[$l['id']] = $l;
                }
            }

            return [
                'divisions' => $raw['divisions'] ?? [],
                'districts' => $raw['districts'] ?? [],
                'rivers' => $riversById,
                'landmarks' => $landmarksById,
            ];
        });
    }

    public function isValidLayer(?string $layer): bool
    {
        return $layer !== null && in_array($layer, self::VALID_LAYERS, true);
    }

    public function findItem(string $layer, string $region): ?array
    {
        if (! $this->isValidLayer($layer)) {
            return null;
        }

        $items = $this->data()[$layer] ?? [];

        return $items[$region] ?? null;
    }

    public function layerMeta(string $layer): array
    {
        return match ($layer) {
            'divisions' => [
                'bn' => 'বিভাগসমূহ',
                'en' => 'Divisions',
                'title' => 'বাংলাদেশের ৮টি বিভাগ — ইন্টারেক্টিভ মানচিত্র, আয়তন, জনসংখ্যা ও বিসিএস তথ্য',
                'desc' => 'বাংলাদেশের ৮টি বিভাগ (ঢাকা, চট্টগ্রাম, রাজশাহী, খুলনা, বরিশাল, সিলেট, রংপুর ও ময়মনসিংহ)-এর মানচিত্র, বিবিএস ২০২২ জনসংখ্যা, আয়তন, জেলা তালিকা ও বিসিএস সাধারণ জ্ঞান।',
                'kw' => 'বাংলাদেশের ৮টি বিভাগ, Bangladesh 8 divisions map, বিভাগ মানচিত্র, BCS division GK, BBS 2022 division population',
            ],
            'districts' => [
                'bn' => '৬৪ জেলা',
                'en' => '64 Districts',
                'title' => 'বাংলাদেশের ৬৪ জেলার মানচিত্র — আয়তন, জনসংখ্যা, উপজেলা, ইতিহাস ও বিসিএস নোটস',
                'desc' => 'বাংলাদেশের ৬৪টি জেলার ইন্টারেক্টিভ মানচিত্র, প্রতিষ্ঠাকাল, আয়তন, বিবিএস ২০২২ জনসংখ্যা, উপজেলা সংখ্যা, সংসদীয় আসন, বিখ্যাত পরিচিতি ও বিসিএস-ভর্তি পরীক্ষার তথ্য।',
                'kw' => 'বাংলাদেশের ৬৪ জেলার মানচিত্র, Bangladesh 64 districts map, জেলার আয়তন ও জনসংখ্যা, ৬৪ জেলার পরিচিতি ও বিখ্যাত স্থান',
            ],
            'rivers' => [
                'bn' => 'নদ-নদী',
                'en' => 'Major Rivers',
                'title' => 'বাংলাদেশের ৩০টি প্রধান নদ-নদী — মানচিত্র, উৎপত্তি, দৈর্ঘ্য ও বিসিএস সাধারণ জ্ঞান',
                'desc' => 'পদ্মা, মেঘনা, যমুনা, ব্রহ্মপুত্রসহ বাংলাদেশের ৩০টি প্রধান নদ-নদীর ইন্টারেক্টিভ মানচিত্র, উৎপত্তিস্থল, মোহনা, দৈর্ঘ্য, উপনদী ও বিসিএস পরীক্ষার গুরুত্বপূর্ণ তথ্য।',
                'kw' => 'বাংলাদেশের নদ-নদী মানচিত্র, list of rivers of Bangladesh map, পদ্মা মেঘনা যমুনা নদী তথ্য, BCS river GK',
            ],
            'landmarks' => [
                'bn' => 'বিশ্ববিদ্যালয় ও গুরুত্বপূর্ণ স্থান',
                'en' => 'Universities & Landmarks',
                'title' => 'বাংলাদেশের ৬৩ পাবলিক বিশ্ববিদ্যালয় ও ৮০টি গুরুত্বপূর্ণ স্থানের মানচিত্র',
                'desc' => 'বাংলাদেশের ৬৩টি পাবলিক বিশ্ববিদ্যালয়, সমুদ্রবন্দর, আন্তর্জাতিক বিমানবন্দর, মেগা প্রকল্প, ইউনেস্কো বিশ্ব ঐতিহ্য ও ঐতিহাসিক স্থানের ইন্টারেক্টিভ মানচিত্র ও ভর্তি তথ্য।',
                'kw' => 'বাংলাদেশের সকল পাবলিক বিশ্ববিদ্যালয়ের তালিকা, public universities in Bangladesh map, বাংলাদেশের ঐতিহাসিক স্থান ও মেগা প্রকল্প',
            ],
            default => [
                'bn' => 'বাংলাদেশের মানচিত্র',
                'en' => 'Bangladesh Map',
                'title' => 'বাংলাদেশের ইন্টারেক্টিভ মানচিত্র — ৮ বিভাগ, ৬৪ জেলা, ৩০ নদ-নদী ও ৮০ গুরুত্বপূর্ণ স্থান',
                'desc' => 'বিসিএস, সরকারি চাকরি ও বিশ্ববিদ্যালয় ভর্তি প্রস্তুতির জন্য বাংলাদেশের ইন্টারেক্টিভ মানচিত্র।',
                'kw' => 'বাংলাদেশের মানচিত্র, Bangladesh interactive map',
            ],
        };
    }

    /**
     * All clean SEO paths for XML Sitemap generation.
     *
     * @return array<int, array{path: string, priority: string, changefreq: string}>
     */
    public function sitemapEntries(): array
    {
        $entries = [];
        $data = $this->data();

        foreach (self::VALID_LAYERS as $layer) {
            $entries[] = [
                'path' => "/tools/bangladesh-map/{$layer}",
                'priority' => '0.85',
                'changefreq' => 'monthly',
            ];

            $priority = match ($layer) {
                'divisions' => '0.85',
                'districts' => '0.80',
                default => '0.75',
            };

            foreach (array_keys($data[$layer] ?? []) as $key) {
                $entries[] = [
                    'path' => "/tools/bangladesh-map/{$layer}/{$key}",
                    'priority' => $priority,
                    'changefreq' => 'monthly',
                ];
            }
        }

        return $entries;
    }

    public function toBn(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return preg_replace_callback('/\d/', fn ($m) => self::BN_DIGITS[(int) $m[0]], (string) $value);
    }

    public function formatBnNumber(int|float|null $num): string
    {
        if ($num === null) {
            return '—';
        }

        return $this->toBn(number_format($num));
    }

    /**
     * Auto-generates structured FAQs (for both JSON-LD FAQPage & visible accordion)
     * tailored to the selected layer/region.
     *
     * @return array<int, array{q: string, a: string}>
     */
    public function faqsFor(string $layer, array $item): array
    {
        $nameBn = $item['nameBn'] ?? '';
        $nameEn = $item['nameEn'] ?? '';

        if ($layer === 'divisions') {
            $area = $this->formatBnNumber($item['areaKm2'] ?? null);
            $pop = $this->formatBnNumber($item['population'] ?? null);
            $distCount = $this->toBn($item['districtCount'] ?? null);
            $upazilaCount = $this->toBn($item['upazilaCount'] ?? null);
            $seats = $this->toBn($item['parliamentSeats'] ?? null);

            return [
                [
                    'q' => "{$nameBn} ({$nameEn})-এর আয়তন ও জনসংখ্যা কত?",
                    'a' => "বিবিএস জনশুমারি ২০২২ অনুযায়ী {$nameBn}-এর মোট আয়তন {$area} বর্গ কিলোমিটার এবং মোট জনসংখ্যা {$pop} জন।",
                ],
                [
                    'q' => "{$nameBn}-এ মোট কয়টি জেলা, উপজেলা ও সংসদীয় আসন রয়েছে?",
                    'a' => "{$nameBn}-এ মোট {$distCount}টি জেলা, {$upazilaCount}টি উপজেলা এবং {$seats}টি সংসদীয় আসন রয়েছে। এর বিভাগীয় সদর দপ্তর {$item['hqBn']}।",
                ],
                [
                    'q' => "{$nameBn} কীসের জন্য বিখ্যাত?",
                    'a' => "{$nameBn} মূলত {$item['famousBn']}-এর জন্য সুপরিচিত।",
                ],
                [
                    'q' => "{$nameBn}-এর ইতিহাস ও প্রতিষ্ঠাকাল কী?",
                    'a' => $item['historyBn'] ?? '',
                ],
            ];
        }

        if ($layer === 'districts') {
            $div = $this->data()['divisions'][$item['divisionKey'] ?? ''] ?? null;
            $divName = $div['nameBn'] ?? '';
            $area = $this->formatBnNumber($item['areaKm2'] ?? null);
            $pop = $this->formatBnNumber($item['population'] ?? null);
            $upazila = $this->toBn($item['upazilaCount'] ?? null);
            $seats = $this->toBn($item['parliamentSeats'] ?? null);
            $est = $this->toBn($item['established'] ?? null);

            return [
                [
                    'q' => "{$nameBn} কোন বিভাগে অবস্থিত এবং এর আয়তন ও জনসংখ্যা কত?",
                    'a' => "{$nameBn} ({$nameEn}) {$divName}-এর অন্তর্গত। বিবিএস ২০২২ অনুযায়ী এর আয়তন {$area} বর্গ কি.মি. এবং জনসংখ্যা {$pop} জন।",
                ],
                [
                    'q' => "{$nameBn}-এ কয়টি উপজেলা ও সংসদীয় আসন আছে?",
                    'a' => "{$nameBn}-এ মোট {$upazila}টি উপজেলা ও {$seats}টি জাতীয় সংসদীয় আসন রয়েছে। জেলাটি {$est} সালে প্রতিষ্ঠিত হয়।",
                ],
                [
                    'q' => "{$nameBn} কীসের জন্য বিখ্যাত?",
                    'a' => "{$nameBn} মূলত {$item['famousBn']}-এর জন্য বিখ্যাত।",
                ],
                [
                    'q' => "{$nameBn} সম্পর্কে বিসিএস ও ভর্তি পরীক্ষায় কী ধরনের প্রশ্ন আসে?",
                    'a' => implode(' • ', array_slice($item['examPointsBn'] ?? [], 0, 3)),
                ],
            ];
        }

        if ($layer === 'rivers') {
            return [
                [
                    'q' => "{$nameBn} ({$nameEn})-এর উৎপত্তিস্থল ও মোহনা কোথায়?",
                    'a' => "{$nameBn}-এর উৎপত্তিস্থল {$item['originBn']} এবং এটি {$item['mouthBn']}-এ পতিত হয়েছে।",
                ],
                [
                    'q' => "{$nameBn}-এর দৈর্ঘ্য কত এবং এটি কোন কোন জেলার ওপর দিয়ে প্রবাহিত?",
                    'a' => "{$nameBn}-এর দৈর্ঘ্য প্রায় {$item['lengthKm']}। এটি প্রধানত {$item['districtsBn']} জেলার মধ্য দিয়ে প্রবাহিত হয়েছে।",
                ],
                [
                    'q' => "{$nameBn}-এর প্রধান উপনদী ও শাখানদী কী কী?",
                    'a' => "{$nameBn}-এর উল্লেখযোগ্য উপনদী ও শাখানদীগুলো হলো: {$item['tributariesBn']}।",
                ],
            ];
        }

        // Landmarks
        $dist = $this->data()['districts'][$item['districtKey'] ?? ''] ?? null;
        $distName = $dist['nameBn'] ?? 'বাংলাদেশ';
        $est = $this->toBn($item['established'] ?? null);

        return [
            [
                'q' => "{$nameBn} ({$nameEn}) কোথায় অবস্থিত এবং কবে প্রতিষ্ঠিত হয়?",
                'a' => "{$nameBn} বাংলাদেশের {$distName}-এ অবস্থিত। এটি {$est} সালে প্রতিষ্ঠিত হয়।",
            ],
            [
                'q' => "{$nameBn} কেন বিখ্যাত ও গুরুত্বপূর্ণ?",
                'a' => $item['summaryBn'] ?? '',
            ],
        ];
    }
}
