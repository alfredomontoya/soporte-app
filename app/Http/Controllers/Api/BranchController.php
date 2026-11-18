<?php

namespace App\Http\Controllers\Api;

use App\Actions\Admin\SaveBranchAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBranchRequest;
use App\Http\Requests\Admin\UpdateBranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Branch::class);

        $search = trim((string) $request->input('search'));

        $branches = Branch::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%");
                });
            })
            ->when(
                ! $request->user()?->can('manage branches'),
                fn ($query) => $query->where('is_active', true),
            )
            ->orderBy('name')
            ->get();

        return BranchResource::collection($branches)->response();
    }

    public function store(StoreBranchRequest $request, SaveBranchAction $action): JsonResponse
    {
        $branch = $action->handle($request->validated());

        return (new BranchResource($branch))->response()->setStatusCode(201);
    }

    public function update(
        UpdateBranchRequest $request,
        Branch $branch,
        SaveBranchAction $action,
    ): JsonResponse {
        $this->authorize('update', $branch);

        $branch = $action->handle($request->validated(), $branch);

        return (new BranchResource($branch))->response();
    }

    public function destroy(Branch $branch, SaveBranchAction $action): JsonResponse
    {
        $this->authorize('delete', $branch);

        $branch = $action->handle(['is_active' => false], $branch);

        return (new BranchResource($branch))->response();
    }
}
