<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shelter;
use App\Models\User;
use App\Services\AdoptionAnalyticsService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected AdoptionAnalyticsService $analytics
    ) {}

    /**
     * Display the Admin panel dashboard overview with statistics and analytics graphs.
     */
    public function index(): Response
    {
        $pipeline = $this->analytics->getApplicationPipelineStats();
        $inventory = $this->analytics->getPetInventoryStats();
        $monthlyTrends = $this->analytics->getMonthlyVelocity(6);
        $shelterComparison = $this->analytics->getShelterComparison();

        return Inertia::render('admin/dashboard', [
            'metrics' => [
                'total_applications' => $pipeline['total_applications'],
                'pending_applications' => $pipeline['pending_applications'],
                'under_review_applications' => $pipeline['under_review_applications'],
                'mao_audit_applications' => $pipeline['mao_audit_applications'],
                'approved_adoptions' => $pipeline['approved_adoptions'],
                'pets_available' => $inventory['pets_available'],
                'pets_adopted' => $inventory['pets_adopted'],
                'pets_archived' => $inventory['pets_archived'],
                'total_pets' => $inventory['total_pets'],
                'total_users' => User::count(),
                'total_shelters' => Shelter::count(),
            ],
            'monthlyTrends' => $monthlyTrends,
            'statusDistribution' => $pipeline['status_distribution'],
            'speciesStats' => $inventory['species_stats'],
            'shelterComparison' => $shelterComparison,
            'dssScoreDistribution' => $pipeline['dss_score_distribution'],
        ]);
    }
}
