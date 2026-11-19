<?php

namespace App\Http\Controllers\Api;

use App\Actions\Quotations\ChangeQuotationStatusAction;
use App\Actions\Quotations\CreateQuotationAction;
use App\Actions\Quotations\ReviseQuotationAction;
use App\Data\QuotationCalculationInput;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quotations\CalculateQuotationRequest;
use App\Http\Requests\Quotations\ChangeQuotationStatusRequest;
use App\Http\Requests\Quotations\StoreQuotationRequest;
use App\Http\Resources\QuotationResource;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\Services\Pricing\QuotationEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class QuotationController extends Controller
{
    public function index(): JsonResponse
    {
        $user = auth()->user();
        $canApprove = $user?->can('approve quotations') ?? false;
        $canViewOwn = ! $canApprove
            && ($user?->can('respond quotations') || $user?->can('request quotations'));

        $quotations = Quotation::query()
            ->with(['items', 'coupon:id,code'])
            ->when($canViewOwn, fn ($query) => $query->whereHas(
                'customer',
                fn ($query) => $query->where('user_id', $user?->id),
            ))
            ->when(! $canApprove && ! $canViewOwn, fn ($query) => $query->whereRaw('1 = 0'))
            ->orderByDesc('id')
            ->get();

        return QuotationResource::collection($quotations)->response();
    }

    public function show(Quotation $quotation): JsonResponse
    {
        return (new QuotationResource($quotation->load(['items', 'approvals', 'coupon'])))->response();
    }

    public function calculate(CalculateQuotationRequest $request, QuotationEngine $engine): JsonResponse
    {
        $calculation = $engine->calculate($this->inputFrom($request));

        return response()->json($calculation->toArray());
    }

    public function store(
        StoreQuotationRequest $request,
        QuotationEngine $engine,
        CreateQuotationAction $action,
    ): JsonResponse {
        $validated = $request->validated();
        $notes = $validated['notes'] ?? null;
        $input = $this->inputFrom($request);
        $quotation = $action->handle(
            $input->request,
            $engine->calculate($input),
            $request->user()?->id,
            is_string($notes) ? $notes : null,
        );

        return (new QuotationResource($quotation))->response()->setStatusCode(201);
    }

    public function revise(Quotation $quotation, ReviseQuotationAction $action): JsonResponse
    {
        $creatorId = auth()->id();
        $revised = $action->handle($quotation, is_numeric($creatorId) ? (int) $creatorId : null);

        return (new QuotationResource($revised))->response()->setStatusCode(201);
    }

    public function send(
        ChangeQuotationStatusRequest $request,
        Quotation $quotation,
        ChangeQuotationStatusAction $action,
    ): JsonResponse {
        return $this->changeStatus($quotation, $action, 'send', $this->currentUserId(), $request->validated()['note'] ?? null);
    }

    public function accept(
        ChangeQuotationStatusRequest $request,
        Quotation $quotation,
        ChangeQuotationStatusAction $action,
    ): JsonResponse {
        return $this->changeStatus($quotation, $action, 'accept', $this->currentUserId(), $request->validated()['note'] ?? null);
    }

    public function reject(
        ChangeQuotationStatusRequest $request,
        Quotation $quotation,
        ChangeQuotationStatusAction $action,
    ): JsonResponse {
        return $this->changeStatus($quotation, $action, 'reject', $this->currentUserId(), $request->validated()['note'] ?? null);
    }

    private function changeStatus(
        Quotation $quotation,
        ChangeQuotationStatusAction $action,
        string $transition,
        int $userId,
        mixed $note,
    ): JsonResponse {
        $quotation = $action->handle($quotation, $transition, $userId, is_string($note) ? $note : null);

        return (new QuotationResource($quotation))->response();
    }

    private function currentUserId(): int
    {
        $id = auth()->id();

        if (! is_numeric($id)) {
            abort(401);
        }

        return (int) $id;
    }

    private function inputFrom(CalculateQuotationRequest $request): QuotationCalculationInput
    {
        $validated = $request->validated();
        $serviceRequest = ServiceRequest::query()->findOrFail((int) ($validated['service_request_id'] ?? 0));
        Gate::authorize('view', $serviceRequest);

        $lines = is_array($validated['services'] ?? null) ? $validated['services'] : [];
        $services = [];

        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }

            $services[] = [
                'service_id' => (int) ($line['service_id'] ?? 0),
                'quantity' => (int) ($line['quantity'] ?? 1),
            ];
        }

        $submittedCodes = is_array($validated['additional_charge_codes'] ?? null)
            ? $validated['additional_charge_codes']
            : [];
        $chargeCodes = [];

        foreach ($submittedCodes as $code) {
            if (is_string($code) && $code !== '') {
                $chargeCodes[] = $code;
            }
        }

        $manualDistance = $validated['manual_distance_km'] ?? null;
        $comboIds = [];

        foreach (is_array($validated['combo_ids'] ?? null) ? $validated['combo_ids'] : [] as $comboId) {
            if (is_numeric($comboId)) {
                $comboIds[] = (int) $comboId;
            }
        }

        $couponCode = $validated['coupon_code'] ?? null;
        $manualDiscount = $validated['manual_discount_amount'] ?? null;
        $manualReason = $validated['manual_discount_reason'] ?? null;
        $user = $request->user();
        $manualAuthorizer = is_numeric($manualDiscount) && (float) $manualDiscount > 0
            && $user !== null && $user->can('approve quotations')
                ? $user->id
                : null;

        return new QuotationCalculationInput(
            request: $serviceRequest,
            services: $services,
            includeDiagnostic: (bool) ($validated['include_diagnostic'] ?? false),
            manualDistanceKm: is_numeric($manualDistance) ? (float) $manualDistance : null,
            additionalChargeCodes: $chargeCodes,
            comboIds: $comboIds,
            couponCode: is_string($couponCode) && $couponCode !== '' ? $couponCode : null,
            manualDiscountAmount: is_numeric($manualDiscount) ? (float) $manualDiscount : null,
            manualDiscountReason: is_string($manualReason) ? $manualReason : null,
            manualDiscountAuthorizedBy: $manualAuthorizer,
        );
    }
}
