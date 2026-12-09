<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Pet;
use App\Models\Shelter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdoptionAnalyticsService
{
    /**
     * Statuses considered approved/finalized adoptions in the application workflow.
     *
     * @var array<int, string>
     */
    public const APPROVED_STATUSES = ['approved', 'completed'];

    /**
     * Statuses considered rejected/closed in the application workflow.
     *
     * @var array<int, string>
     */
    public const REJECTED_STATUSES = ['rejected', 'unclaimed', 'closed'];

    /**
     * Statuses considered in-progress in the application workflow.
     *
     * @var array<int, string>
     */
    public const ACTIVE_STATUSES = ['pending', 'under_review', 'mao_audit'];

    /**
     * Compute consistent application pipeline counts and DSS score tiers.
     *
     * @return array<string, mixed>
     */
    public function getApplicationPipelineStats(): array
    {
        $pending = Application::where('status', 'pending')->count();
        $underReview = Application::where('status', 'under_review')->count();
        $maoAudit = Application::where('status', 'mao_audit')->count();
        $approved = Application::whereIn('status', self::APPROVED_STATUSES)->count();
        $rejected = Application::whereIn('status', self::REJECTED_STATUSES)->count();
        $total = $pending + $underReview + $maoAudit + $approved + $rejected;

        return [
            'total_applications' => $total,
            'pending_applications' => $pending,
            'under_review_applications' => $underReview,
            'mao_audit_applications' => $maoAudit,
            'approved_adoptions' => $approved,
            'rejected_applications' => $rejected,
            'status_distribution' => [
                'pending' => $pending,
                'under_review' => $underReview,
                'mao_audit' => $maoAudit,
                'approved' => $approved,
                'rejected' => $rejected,
            ],
            'dss_score_distribution' => [
                'high' => Application::where('dss_score', '>=', 80)->count(),
                'medium' => Application::whereBetween('dss_score', [50, 79.99])->count(),
                'low' => Application::where('dss_score', '<', 50)->whereNotNull('dss_score')->count(),
            ],
        ];
    }

    /**
     * Compute consistent pet inventory & species demographics across all pet statuses.
     *
     * @return array<string, mixed>
     */
    public function getPetInventoryStats(?int $shelterId = null, ?string $species = null): array
    {
        $baseQuery = Pet::query()
            ->when($shelterId, fn ($q) => $q->where('shelter_id', $shelterId))
            ->when($species && $species !== 'all', fn ($q) => $q->where('species', $species));

        $dogsAvailable = (clone $baseQuery)->where('species', 'dog')->where('status', 'available')->count();
        $dogsAdopted = (clone $baseQuery)->where('species', 'dog')->where('status', 'adopted')->count();
        $dogsArchived = (clone $baseQuery)->where('species', 'dog')->where('status', 'archived')->count();

        $catsAvailable = (clone $baseQuery)->where('species', 'cat')->where('status', 'available')->count();
        $catsAdopted = (clone $baseQuery)->where('species', 'cat')->where('status', 'adopted')->count();
        $catsArchived = (clone $baseQuery)->where('species', 'cat')->where('status', 'archived')->count();

        $petsAvailable = $dogsAvailable + $catsAvailable;
        $petsAdopted = $dogsAdopted + $catsAdopted;
        $petsArchived = $dogsArchived + $catsArchived;
        $totalPets = (clone $baseQuery)->count();

        return [
            'pets_available' => $petsAvailable,
            'pets_adopted' => $petsAdopted,
            'pets_archived' => $petsArchived,
            'total_pets' => $totalPets,
            'species_stats' => [
                'dogs_available' => $dogsAvailable,
                'dogs_adopted' => $dogsAdopted,
                'dogs_archived' => $dogsArchived,
                'cats_available' => $catsAvailable,
                'cats_adopted' => $catsAdopted,
                'cats_archived' => $catsArchived,
            ],
            'pet_status_breakdown' => [
                'available' => $petsAvailable,
                'adopted' => $petsAdopted,
                'archived' => $petsArchived,
            ],
        ];
    }

    /**
     * Compute 6-month velocity across applications submitted, applications approved/completed,
     * pets adopted (including direct status updates), and rejected/closed applications.
     *
     * @return Collection<int, array{month: string, submitted: int, approved: int, adopted: int, rejected: int}>
     */
    public function getMonthlyVelocity(int $monthsCount = 6): Collection
    {
        $subDateExpr = $this->monthFormatSql('submitted_at');
        $appDateExpr = $this->monthFormatSql('COALESCE(released_at, resolved_at, updated_at)');
        $rejDateExpr = $this->monthFormatSql('COALESCE(resolved_at, closed_at, updated_at)');
        $petDateExpr = $this->monthFormatSql('COALESCE(adopted_at, updated_at, created_at)');

        $months = collect(range($monthsCount - 1, 0))->map(function (int $i): string {
            return Carbon::now()->subMonths($i)->format('Y-m');
        });

        $submissionsByMonth = Application::selectRaw("{$subDateExpr} as month, count(*) as count")
            ->whereNotNull('submitted_at')
            ->groupBy('month')
            ->pluck('count', 'month');

        $approvalsByMonth = Application::selectRaw("{$appDateExpr} as month, count(*) as count")
            ->whereIn('status', self::APPROVED_STATUSES)
            ->groupBy('month')
            ->pluck('count', 'month');

        $rejectionsByMonth = Application::selectRaw("{$rejDateExpr} as month, count(*) as count")
            ->whereIn('status', self::REJECTED_STATUSES)
            ->groupBy('month')
            ->pluck('count', 'month');

        $adoptedPetsByMonth = Pet::selectRaw("{$petDateExpr} as month, count(*) as count")
            ->where('status', 'adopted')
            ->groupBy('month')
            ->pluck('count', 'month');

        return $months->map(function (string $m) use ($submissionsByMonth, $approvalsByMonth, $adoptedPetsByMonth, $rejectionsByMonth): array {
            $formattedMonth = Carbon::createFromFormat('Y-m', $m)->format('M Y');

            return [
                'month' => $formattedMonth,
                'submitted' => (int) ($submissionsByMonth[$m] ?? 0),
                'approved' => (int) ($approvalsByMonth[$m] ?? 0),
                'adopted' => (int) ($adoptedPetsByMonth[$m] ?? 0),
                'rejected' => (int) ($rejectionsByMonth[$m] ?? 0),
            ];
        })->values();
    }

    /**
     * Retrieve shelter capacity and placement breakdown matching global pet inventory.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getShelterComparison(?int $limit = null): Collection
    {
        $query = Shelter::withCount([
            'pets as total_pets_count',
            'pets as active_pets_count' => function ($q): void {
                $q->where('status', 'available');
            },
            'pets as adopted_pets_count' => function ($q): void {
                $q->where('status', 'adopted');
            },
            'pets as archived_pets_count' => function ($q): void {
                $q->where('status', 'archived');
            },
        ]);

        if ($limit !== null) {
            $query->take($limit);
        }

        return $query->get()->map(function (Shelter $shelter): array {
            return [
                'id' => $shelter->id,
                'name' => $shelter->name,
                'location' => $shelter->location,
                'status' => $shelter->status,
                'active_pets_count' => $shelter->active_pets_count ?? 0,
                'adopted_pets_count' => $shelter->adopted_pets_count ?? 0,
                'archived_pets_count' => $shelter->archived_pets_count ?? 0,
                'total_pets_count' => $shelter->total_pets_count ?? 0,
            ];
        });
    }

    /**
     * Retrieve recent finalized adoptions combining approved/completed applications and
     * directly-adopted pets (pets marked adopted without an approved/completed application).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getRecentFinalizedAdoptions(int $limit = 12): Collection
    {
        $finalizedApps = Application::with(['adopter', 'pet.shelter'])
            ->whereIn('status', self::APPROVED_STATUSES)
            ->orderByDesc(DB::raw('COALESCE(released_at, resolved_at, updated_at)'))
            ->take($limit)
            ->get();

        $coveredPetIds = $finalizedApps->pluck('pet_id')->filter()->unique()->all();

        $appRecords = $finalizedApps->map(function (Application $app): array {
            $finalizedAt = $app->released_at ?? $app->resolved_at ?? $app->updated_at ?? $app->submitted_at;

            return [
                'id' => $app->id,
                'reference_number' => $app->reference_number,
                'status' => $app->status,
                'dss_score' => $app->dss_score,
                'submitted_at' => $app->submitted_at?->toIso8601String(),
                'resolved_at' => $finalizedAt?->toIso8601String(),
                'sort_timestamp' => $finalizedAt?->timestamp ?? 0,
                'adopter' => $app->adopter ? [
                    'name' => $app->adopter->name,
                    'email' => $app->adopter->email,
                ] : null,
                'pet' => $app->pet ? [
                    'name' => $app->pet->name,
                    'species' => $app->pet->species,
                    'shelter' => $app->pet->shelter ? [
                        'name' => $app->pet->shelter->name,
                    ] : null,
                ] : null,
            ];
        });

        $directAdoptedPets = Pet::with('shelter')
            ->where('status', 'adopted')
            ->when($coveredPetIds !== [], fn ($q) => $q->whereNotIn('id', $coveredPetIds))
            ->whereDoesntHave('applications', fn ($q) => $q->whereIn('status', self::APPROVED_STATUSES))
            ->orderByDesc(DB::raw('COALESCE(adopted_at, updated_at, created_at)'))
            ->take($limit)
            ->get()
            ->map(function (Pet $pet): array {
                $adoptedAt = $pet->adopted_at ?? $pet->updated_at ?? $pet->created_at;

                return [
                    'id' => 'pet-'.$pet->id,
                    'reference_number' => 'DIRECT-'.str_pad((string) $pet->id, 4, '0', STR_PAD_LEFT),
                    'status' => 'direct_adopted',
                    'dss_score' => null,
                    'submitted_at' => $adoptedAt?->toIso8601String(),
                    'resolved_at' => $adoptedAt?->toIso8601String(),
                    'sort_timestamp' => $adoptedAt?->timestamp ?? 0,
                    'adopter' => [
                        'name' => 'Direct / Walk-in Adoption',
                        'email' => '',
                    ],
                    'pet' => [
                        'name' => $pet->name,
                        'species' => $pet->species,
                        'shelter' => $pet->shelter ? [
                            'name' => $pet->shelter->name,
                        ] : null,
                    ],
                ];
            });

        return $appRecords
            ->concat($directAdoptedPets)
            ->sortByDesc('sort_timestamp')
            ->take($limit)
            ->map(function (array $record): array {
                unset($record['sort_timestamp']);

                return $record;
            })
            ->values();
    }

    private function monthFormatSql(string $columnExpr): string
    {
        $driver = DB::connection()->getDriverName();

        return $driver === 'sqlite'
            ? "strftime('%Y-%m', {$columnExpr})"
            : "DATE_FORMAT({$columnExpr}, '%Y-%m')";
    }
}
