<?php

namespace App\Actions\ServiceRequests;

use App\Models\Branch;
use App\Models\Channel;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Modality;
use App\Models\RequestStatusHistory;
use App\Models\ServiceRequest;
use App\RequestStatus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates the operational request that groups the selected services.
 * Amounts are not stored here: the quotation engine owns every price.
 */
class CreateServiceRequestAction
{
    /**
     * @param  list<array{service_id: int, quantity: int}>  $items
     */
    public function handle(
        Customer $customer,
        Channel $channel,
        Modality $modality,
        ?Branch $branch = null,
        ?CustomerAddress $address = null,
        ?float $distanceKm = null,
        array $items = [],
        ?string $notes = null,
        ?string $historyNote = null,
    ): ServiceRequest {
        return DB::transaction(function () use ($customer, $channel, $modality, $branch, $address, $distanceKm, $items, $notes, $historyNote): ServiceRequest {
            $request = ServiceRequest::query()->create([
                'code' => $this->generateCode(),
                'customer_id' => $customer->id,
                'branch_id' => $branch?->id,
                'channel_id' => $channel->id,
                'modality_id' => $modality->id,
                'customer_address_id' => $address?->id,
                'status' => RequestStatus::PENDING_REVIEW->value,
                'distance_km' => $distanceKm,
                'notes' => $notes,
                'requested_at' => Date::now(),
            ]);

            $this->syncItems($request, $items);

            RequestStatusHistory::query()->create([
                'service_request_id' => $request->id,
                'from_status' => null,
                'to_status' => RequestStatus::PENDING_REVIEW->value,
                'changed_by' => null,
                'note' => $historyNote ?? 'Solicitud creada desde el chat web.',
            ]);

            return $request->load('items');
        });
    }

    /**
     * @param  list<array{service_id: int, quantity: int}>  $items
     */
    public function syncItems(ServiceRequest $request, array $items): void
    {
        $request->items()->delete();

        foreach ($items as $item) {
            $request->items()->create([
                'service_id' => $item['service_id'],
                'combo_id' => null,
                'quantity' => max(1, $item['quantity']),
            ]);
        }
    }

    private function generateCode(): string
    {
        do {
            $code = sprintf('SOL-%d-%s', Date::now()->year, Str::upper(Str::random(6)));
        } while (ServiceRequest::query()->where('code', $code)->exists());

        return $code;
    }
}
