<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\JobCircular;
use App\Models\Student;
use App\Services\AccessGrantService;
use App\Services\BangladeshMapCatalog;
use App\Services\SeoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ToolController extends Controller
{
    public const SLUG_MAP = [
        'bangladesh-map' => 'bd_map',
        'formula-sheet' => 'formulas',
        'gpa-calculator' => 'gpa',
        'study-routine' => 'routine',
        'photo-resizer' => 'resizer',
        'age-calculator' => 'age',
        'negative-marking' => 'negative_marking',
        'image-to-pdf' => 'image_to_pdf',
        'pomodoro-timer' => 'pomodoro',
    ];

    public function __construct(
        private readonly SeoService $seo,
        private readonly AccessGrantService $accessGrant,
        private readonly BangladeshMapCatalog $mapCatalog
    ) {}

    public function tools(Request $request, ?string $toolSlug = null): Response|RedirectResponse
    {
        // 301 redirect legacy query-string Bangladesh Map links (?layer=...&region=...) to clean SEO path URLs
        if ($toolSlug === 'bangladesh-map') {
            $queryLayer = $request->query('layer');
            $queryRegion = $request->query('region');
            if (is_string($queryLayer) && $this->mapCatalog->isValidLayer($queryLayer)) {
                $target = "/tools/bangladesh-map/{$queryLayer}";
                if (is_string($queryRegion) && $this->mapCatalog->findItem($queryLayer, $queryRegion) !== null) {
                    $target .= "/{$queryRegion}";
                }

                return redirect($target, 301);
            }
        }

        $initialTool = 'catalog';
        if ($toolSlug !== null) {
            abort_unless(isset(self::SLUG_MAP[$toolSlug]), 404);
            $initialTool = self::SLUG_MAP[$toolSlug];
        }

        return $this->renderToolsPage(
            initialTool: $initialTool,
            seo: $toolSlug
                ? ($toolSlug === 'bangladesh-map' ? $this->seo->forBangladeshMap() : $this->seo->forSpecificTool($toolSlug))
                : $this->seo->forToolsIndex(),
        );
    }

    public function bangladeshMap(string $layer, ?string $region = null): Response
    {
        abort_unless($this->mapCatalog->isValidLayer($layer), 404);

        if ($region !== null) {
            abort_if($this->mapCatalog->findItem($layer, $region) === null, 404);
        }

        return $this->renderToolsPage(
            initialTool: 'bd_map',
            seo: $this->seo->forBangladeshMap($layer, $region),
            initialMapLayer: $layer,
            initialMapRegion: $region,
        );
    }

    private function renderToolsPage(
        string $initialTool,
        array $seo,
        ?string $initialMapLayer = null,
        ?string $initialMapRegion = null,
    ): Response {
        $student = auth('web')->user();
        $isAuthenticated = $student instanceof Student;
        $isPaid = $isAuthenticated && (
            $student->activeSubscription !== null
            || $this->accessGrant->hasActiveAccess($student)
        );

        return Inertia::render('Public/Tools/Index', [
            'initialTool' => $initialTool,
            'initialMapLayer' => $initialMapLayer,
            'initialMapRegion' => $initialMapRegion,
            'isPaid' => $isPaid,
            'isAuthenticated' => $isAuthenticated,
            'recentJobs' => JobCircular::where('deadline', '>=', now())
                ->latest('published_date')
                ->take(3)
                ->get(['id', 'title', 'slug', 'organization', 'deadline']),
            'seo' => $seo,
        ]);
    }

    public function calculators(): Response
    {
        return $this->tools();
    }

    public function results(): Response
    {
        return Inertia::render('Public/Tools/ResultChecker', [
            'recentJobs' => JobCircular::where('deadline', '>=', now())
                ->latest('published_date')
                ->take(3)
                ->get(['id', 'title', 'slug', 'organization', 'deadline']),
            'seo' => $this->seo->forResults(),
        ]);
    }
}
