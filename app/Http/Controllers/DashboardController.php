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

        return [
            'scope' => 'admin',
            'stats' => [
                'users' => User::query()->count(),
                'active_users' => User::query()->where('is_active', true)->count(),
                'customers' => Customer::query()->count(),
                'technicians' => Technician::query()->where('is_active', true)->count(),
                'branches' => Branch::query()->where('is_active', true)->count(),
                'open_requests' => ServiceRequest::query()->whereIn('status', $openStatuses)->count(),
                'pending_quotations' => Quotation::query()
                    ->whereIn('status', ['draft', 'sent'])
                    ->count(),
                'accepted_total' => (float) Quotation::query()
                    ->where('status', 'accepted')
                    ->sum('total'),
                'scheduled_visits' => ServiceVisit::query()
                    ->where('status', 'scheduled')
                    ->count(),
            ],
            'requestsByStatus' => ServiceRequest::query()
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->orderByDesc('total')
                ->get()
                ->map(static fn (ServiceRequest $row): array => [
                    'status' => $row->status,
                    'total' => (int) $row->getAttribute('total'),
                ])
                ->all(),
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

            return [
                'scope' => 'technician',
                'stats' => [
                    'scheduled_visits' => $technician === null
                        ? 0
                        : $technician->visits()->where('status', 'scheduled')->count(),
                    'in_progress_visits' => $technician === null
                        ? 0
                        : $technician->visits()->where('status', 'in_progress')->count(),
                    'completed_visits' => $technician === null
                        ? 0
                        : $technician->visits()->where('status', 'completed')->count(),
                ],
                'requestsByStatus' => [],
                'recentQuotations' => [],
            ];
        }

        $customer = $user->customer;

        return [
            'scope' => 'customer',
            'stats' => [
                'requests' => $customer === null ? 0 : $customer->serviceRequests()->count(),
                'open_requests' => $customer === null
                    ? 0
                    : $customer->serviceRequests()
                        ->whereNotIn('status', ['completed', 'delivered', 'cancelled'])
                        ->count(),
                'quotations' => $customer === null ? 0 : $customer->quotations()->count(),
                'pending_quotations' => $customer === null
                    ? 0
                    : $customer->quotations()->whereIn('status', ['draft', 'sent'])->count(),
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
