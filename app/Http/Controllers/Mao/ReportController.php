<?php

namespace App\Http\Controllers\Mao;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Services\AdoptionAnalyticsService;
use App\Services\ReportFilterService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportFilterService $filterService,
        protected AdoptionAnalyticsService $analytics
    ) {}

    /**
     * Display system-wide reports and statistics for MAO.
     */
    public function index(Request $request): Response
    {
        $baseQuery = Application::query();
        $filteredQuery = $this->filterService->applyFilters(clone $baseQuery, $request);

        $stats = $this->filterService->computeKpis(clone $filteredQuery);
        $speciesBreakdown = $this->filterService->computeSpeciesBreakdown(clone $filteredQuery);

        $sortField = in_array($request->input('sort_by'), ['submitted_at', 'resolved_at', 'dss_score', 'status'])
            ? (string) $request->input('sort_by')
            : 'submitted_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $applications = (clone $filteredQuery)
            ->with(['adopter.adopterProfile', 'pet.shelter', 'pet.photos', 'maoOfficer'])
            ->orderBy($sortField, $sortDir)
            ->paginate(15)
            ->withQueryString();

        // Shelter statistics
        $shelters = $this->analytics->getShelterComparison();

        // Monthly adoption success rates
        $driver = DB::connection()->getDriverName();
        $dateExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', COALESCE(released_at, resolved_at, updated_at))"
            : "DATE_FORMAT(COALESCE(released_at, resolved_at, updated_at), '%Y-%m')";

        $monthlyAdoptions = Application::selectRaw("{$dateExpr} as month, count(*) as count")
            ->whereIn('status', AdoptionAnalyticsService::APPROVED_STATUSES)
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->take(12)
            ->get();

        $activeFilters = $this->filterService->getActiveFilterDescriptions($request);

        return Inertia::render('mao/reports/index', [
            'stats' => $stats,
            'speciesBreakdown' => $speciesBreakdown,
            'petMetrics' => $this->analytics->getPetInventoryStats(),
            'applications' => $applications,
            'shelters' => $shelters,
            'monthlyAdoptions' => $monthlyAdoptions,
            'filters' => $request->only([
                'search', 'status', 'shelter_id', 'species',
                'score_range', 'date_preset', 'date_from', 'date_to',
                'date_field', 'sort_by', 'sort_dir',
            ]),
            'activeFilterDescriptions' => $activeFilters,
        ]);
    }

    /**
     * Generate and download filtered PDF compliance report for MAO.
     */
    public function downloadPdf(Request $request)
    {
        $baseQuery = Application::with(['adopter', 'pet.shelter', 'maoOfficer']);
        $filteredQuery = $this->filterService->applyFilters(clone $baseQuery, $request);
        $applications = $filteredQuery->latest('submitted_at')->get();

        $kpis = $this->filterService->computeKpis(clone $filteredQuery);
        $activeFilters = $this->filterService->getActiveFilterDescriptions($request);

        $data = [
            'title' => __('Municipal Animal Office (MAO) Audit & Adoption Compliance Report'),
            'date' => now()->format('Y-m-d H:i:s'),
            'applications' => $applications,
            'kpis' => $kpis,
            'total' => $kpis['total_applications'],
            'approved' => $kpis['approved_applications'],
            'rejected' => $kpis['rejected_applications'],
            'pending' => $kpis['pending_applications'],
            'approval_rate' => $kpis['approval_rate'],
            'avg_score' => $kpis['avg_dss_score'],
            'activeFilters' => $activeFilters,
            'generated_by' => $request->user()?->name ?? 'MAO Officer',
            'user_role' => 'Municipal Animal Agriculture Officer',
        ];

        $pdf = Pdf::loadView('reports.adoption', $data);

        return $pdf->download('mao-compliance-report-'.now()->format('Y-m-d').'.pdf');
    }

    /**
     * Generate and download filtered CSV compliance report for MAO.
     */
    public function downloadExcel(Request $request): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="mao-compliance-report-'.now()->format('Y-m-d').'.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $baseQuery = Application::with(['adopter', 'pet.shelter', 'maoOfficer']);
        $filteredQuery = $this->filterService->applyFilters(clone $baseQuery, $request);
        $applications = $filteredQuery->latest('submitted_at')->get();

        $callback = function () use ($applications): void {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($file, [
                __('Reference Number'),
                __('Adopter Name'),
                __('Adopter Email'),
                __('Pet Name'),
                __('Pet Species'),
                __('Shelter Name'),
                __('DSS Score (%)'),
                __('Status'),
                __('Audit Officer'),
                __('Submitted At'),
                __('Resolved At'),
            ]);

            foreach ($applications as $app) {
                fputcsv($file, [
                    $app->reference_number,
                    $app->adopter?->name ?? 'N/A',
                    $app->adopter?->email ?? 'N/A',
                    $app->pet?->name ?? 'N/A',
                    ucfirst((string) ($app->pet?->species ?? 'N/A')),
                    $app->pet?->shelter?->name ?? 'N/A',
                    $app->dss_score,
                    ucfirst($app->status),
                    $app->maoOfficer?->name ?? 'Unassigned',
                    $app->submitted_at ? $app->submitted_at->format('Y-m-d H:i:s') : '',
                    $app->resolved_at ? $app->resolved_at->format('Y-m-d H:i:s') : '',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
