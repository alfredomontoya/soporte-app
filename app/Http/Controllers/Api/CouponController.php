<?php

namespace App\Http\Controllers\Api;

use App\Actions\Promotions\SaveCouponAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Promotions\StoreCouponRequest;
use App\Http\Requests\Promotions\UpdateCouponRequest;
use App\Http\Resources\CouponResource;
use App\Models\Coupon;
use Illuminate\Http\JsonResponse;

class CouponController extends Controller
{
    public function index(): JsonResponse
    {
        $coupons = Coupon::query()
            ->with(['services', 'redemptions'])
            ->orderByDesc('id')
            ->get();

        return CouponResource::collection($coupons)->response();
    }

    public function store(StoreCouponRequest $request, SaveCouponAction $action): JsonResponse
    {
        $coupon = $action->handle($request->validated());

        return (new CouponResource($coupon))->response()->setStatusCode(201);
    }

    public function update(UpdateCouponRequest $request, Coupon $coupon, SaveCouponAction $action): JsonResponse
    {
        $coupon = $action->handle($request->validated(), $coupon);

        return (new CouponResource($coupon))->response();
    }

    public function destroy(Coupon $coupon): JsonResponse
    {
        $coupon->update(['is_active' => false]);

        return (new CouponResource($coupon->load(['services', 'redemptions'])))->response();
    }
}
