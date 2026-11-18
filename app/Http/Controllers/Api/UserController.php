<?php

namespace App\Http\Controllers\Api;

use App\Actions\Admin\SaveUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $search = trim((string) $request->input('search'));
        $role = trim((string) $request->input('role'));
        $status = trim((string) $request->input('status'));

        $users = User::query()
            ->with(['roles', 'customer', 'technician'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($role !== '', fn ($query) => $query->role($role))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return UserResource::collection($users)->response();
    }

    public function store(StoreUserRequest $request, SaveUserAction $action): JsonResponse
    {
        $user = $action->handle($request->validated(), null, $request->user());

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function update(
        UpdateUserRequest $request,
        User $user,
        SaveUserAction $action,
    ): JsonResponse {
        $this->authorize('update', $user);

        $user = $action->handle($request->validated(), $user, $request->user());

        return (new UserResource($user))->response();
    }

    public function destroy(Request $request, User $user, SaveUserAction $action): JsonResponse
    {
        $this->authorize('delete', $user);

        $user = $action->handle(['is_active' => false], $user, $request->user());

        return (new UserResource($user))->response();
    }

    private function perPage(Request $request): int
    {
        return min(100, max(5, $request->integer('per_page', 15)));
    }
}
