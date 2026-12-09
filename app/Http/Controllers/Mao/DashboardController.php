<?php

namespace App\Http\Controllers\Mao;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Services\AdoptionAnalyticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected AdoptionAnalyticsService $analytics
    ) {}

    /**
     * Display the Municipal Animal Welfare & Compliance analytical dashboard.
     */
    public function index(Request $request): Response
    {
        $pipeline = $this->analytics->getApplicationPipelineStats();
        $inventory = $this->analytics->getPetInventoryStats();
        $shelters = $this->analytics->getShelterComparison();
        $monthlyTrends = $this->analytics->getMonthlyVelocity(6);

        $totalApplications = $pipeline['total_applications'];
        $approvedCount = $pipeline['approved_adoptions'];
        $rejectedCount = $pipeline['rejected_applications'];

        $passRate = $totalApplications > 0
            ? round(($approvedCount / $totalApplications) * 100, 1)
            : 0;

        $rejectionRate = $totalApplications > 0
            ? round(($rejectedCount / $totalApplications) * 100, 1)
            : 0;

        $avgDssScore = round((float) Application::whereNotNull('dss_score')->avg('dss_score'), 1);

        $speciesStats = $inventory['species_stats'];

        return Inertia::render('mao/dashboard', [
            'metrics' => [
                'total_applications' => $totalApplications,
                'pending_audits_count' => $pipeline['mao_audit_applications'],
                'approved_count' => $approvedCount,
                'rejected_count' => $rejectedCount,
                'pass_rate' => $passRate,
                'rejection_rate' => $rejectionRate,
                'avg_dss_score' => $avgDssScore,
                'total_pets_available' => $inventory['pets_available'],
                'total_pets_adopted' => $inventory['pets_adopted'],
                'total_pets_archived' => $inventory['pets_archived'],
                'total_pets' => $inventory['total_pets'],
                'dogs_available' => $speciesStats['dogs_available'],
                'cats_available' => $speciesStats['cats_available'],
            ],
            'monthlyTrends' => $monthlyTrends,
            'statusDistribution' => $pipeline['status_distribution'],
            'shelters' => $shelters,
            'speciesStats' => $speciesStats,
            'dssScoreDistribution' => $pipeline['dss_score_distribution'],
        ]);
    }
}
