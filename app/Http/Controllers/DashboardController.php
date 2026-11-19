<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\User;
use App\RequestStatus;
use App\Role;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Builds the role-aware dashboard indicators. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('dashboard', $user?->hasRole(Role::ADMIN->value)
            ? $this->administratorData()
            : $this->personalData($user));
    }

    /**
     * @return array<string, mixed>
     */
    private function administratorData(): array
    {
        $openStatuses = [
            RequestStatus::PENDING_REVIEW->value,
            RequestStatus::NEEDS_INFORMATION->value,
            RequestStatus::QUOTED->value,
            RequestStatus::AWAITING_CUSTOMER->value,
            RequestStatus::CONFIRMED->value,
            RequestStatus::SCHEDULED->value,
            RequestStatus::IN_PROGRESS->value,
            RequestStatus::AWAITING_APPROVAL->value,
        ];

        $userStats = User::query()
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(is_active = 1), 0) AS active')
            ->first();
        $quotationStats = Quotation::query()
            ->selectRaw("
                COALESCE(SUM(status IN ('draft', 'sent')), 0) AS pending,
                COALESCE(SUM(CASE WHEN status = 'accepted' THEN total ELSE 0 END), 0) AS accepted_total
            ")
            ->first();
        $requestsByStatus = ServiceRequest::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->orderByDesc('total')
            ->get()
            ->map(static fn (ServiceRequest $row): array => [
                'status' => $row->status,
                'total' => (int) $row->getAttribute('total'),
            ])
            ->all();

        return [
            'scope' => 'admin',
            'stats' => [
                'users' => (int) $userStats?->getAttribute('total'),
                'active_users' => (int) $userStats?->getAttribute('active'),
                'customers' => Customer::query()->count(),
                'technicians' => Technician::query()->where('is_active', true)->count(),
                'branches' => Branch::query()->where('is_active', true)->count(),
                'open_requests' => collect($requestsByStatus)
                    ->whereIn('status', $openStatuses)
                    ->sum('total'),
                'pending_quotations' => (int) $quotationStats?->getAttribute('pending'),
                'accepted_total' => (float) $quotationStats?->getAttribute('accepted_total'),
                'scheduled_visits' => ServiceVisit::query()
                    ->where('status', 'scheduled')
                    ->count(),
            ],
            'requestsByStatus' => $requestsByStatus,
            'recentQuotations' => $this->recentQuotations(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function personalData(?User $user): array
    {
        if (! $user instanceof User) {
            return ['scope' => 'guest', 'stats' => [], 'requestsByStatus' => [], 'recentQuotations' => []];
        }

        if ($user->hasRole(Role::TECHNICIAN->value)) {
            $technician = $user->technician;
            $visitStats = $technician?->visits()
                ->selectRaw("
                    COALESCE(SUM(status = 'scheduled'), 0) AS scheduled,
                    COALESCE(SUM(status = 'in_progress'), 0) AS in_progress,
                    COALESCE(SUM(status = 'completed'), 0) AS completed
                ")
                ->first();

            return [
                'scope' => 'technician',
                'stats' => [
                    'scheduled_visits' => (int) $visitStats?->getAttribute('scheduled'),
                    'in_progress_visits' => (int) $visitStats?->getAttribute('in_progress'),
                    'completed_visits' => (int) $visitStats?->getAttribute('completed'),
                ],
                'requestsByStatus' => [],
                'recentQuotations' => [],
            ];
        }

        $customer = $user->customer;
        $requestStats = $customer?->serviceRequests()
            ->selectRaw("COUNT(*) AS total, COALESCE(SUM(status NOT IN ('completed', 'delivered', 'cancelled')), 0) AS open")
            ->first();
        $quotationStats = $customer?->quotations()
            ->selectRaw("COUNT(*) AS total, COALESCE(SUM(status IN ('draft', 'sent')), 0) AS pending")
            ->first();

        return [
            'scope' => 'customer',
            'stats' => [
                'requests' => (int) $requestStats?->getAttribute('total'),
                'open_requests' => (int) $requestStats?->getAttribute('open'),
                'quotations' => (int) $quotationStats?->getAttribute('total'),
                'pending_quotations' => (int) $quotationStats?->getAttribute('pending'),
            ],
            'requestsByStatus' => [],
            'recentQuotations' => $customer === null
                ? []
                : $this->recentQuotations($customer->id),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentQuotations(?int $customerId = null): array
    {
        return array_values(
            Quotation::query()
                ->with('customer:id,name')
                ->when($customerId !== null, fn ($query) => $query->where('customer_id', $customerId))
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(static fn (Quotation $quotation): array => [
                    'id' => $quotation->id,
                    'code' => $quotation->code,
                    'customer' => $quotation->customer?->name,
                    'status' => $quotation->status,
                    'total' => (float) $quotation->total,
                    'currency' => $quotation->currency,
                    'created_at' => $quotation->created_at,
                ])
                ->all(),
        );
    }
}
