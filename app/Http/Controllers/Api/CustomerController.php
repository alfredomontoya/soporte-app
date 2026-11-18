<?php

namespace App\Http\Controllers\Api;

use App\Actions\Admin\SaveCustomerAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCustomerRequest;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        $search = trim((string) $request->input('search'));
        $status = trim((string) $request->input('status'));

        $customers = Customer::query()
            ->with(['user', 'addresses'])
            ->withCount('serviceRequests')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('document_number', 'like', "%{$search}%");
                });
            })
            ->when($status === 'with_account', fn ($query) => $query->whereNotNull('user_id'))
            ->when($status === 'without_account', fn ($query) => $query->whereNull('user_id'))
            ->orderBy('name')
            ->paginate(min(100, max(5, $request->integer('per_page', 15))))
            ->withQueryString();

        return CustomerResource::collection($customers)->response();
    }

    public function store(StoreCustomerRequest $request, SaveCustomerAction $action): JsonResponse
    {
        $customer = $action->handle($request->validated());

        return (new CustomerResource($customer))->response()->setStatusCode(201);
    }

    public function update(
        UpdateCustomerRequest $request,
        Customer $customer,
        SaveCustomerAction $action,
    ): JsonResponse {
        $this->authorize('update', $customer);

        $customer = $action->handle($request->validated(), $customer);

        return (new CustomerResource($customer))->response();
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $this->authorize('delete', $customer);

        $customer->delete();

        return response()->json(null, 204);
    }
}
