<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backups\StoreBackupScheduleRequest;
use App\Http\Requests\Backups\UpdateBackupScheduleRequest;
use App\Http\Resources\BackupScheduleResource;
use App\Models\BackupRecord;
use App\Models\BackupSchedule;
use App\Services\Backup\BackupSchedulePlanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class BackupScheduleController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', BackupRecord::class);

        return BackupScheduleResource::collection(
            BackupSchedule::query()->orderBy('time')->get(),
        )->response();
    }

    public function store(
        StoreBackupScheduleRequest $request,
        BackupSchedulePlanner $planner,
    ): JsonResponse {
        $data = $request->validated();
        $data['is_active'] = $data['is_active'] ?? true;

        $schedule = BackupSchedule::query()->create($data);
        $planner->sync($schedule);

        return (new BackupScheduleResource($schedule))->response()->setStatusCode(201);
    }

    public function update(
        UpdateBackupScheduleRequest $request,
        BackupSchedule $backupSchedule,
        BackupSchedulePlanner $planner,
    ): JsonResponse {
        $this->authorize('viewAny', BackupRecord::class);

        $backupSchedule->fill($request->validated())->save();
        $planner->sync($backupSchedule);

        return (new BackupScheduleResource($backupSchedule))->response();
    }

    public function destroy(BackupSchedule $backupSchedule): Response
    {
        $this->authorize('viewAny', BackupRecord::class);

        $backupSchedule->delete();

        return response()->noContent();
    }
}
