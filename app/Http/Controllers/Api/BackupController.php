<?php

namespace App\Http\Controllers\Api;

use App\BackupStatus;
use App\Exceptions\BackupException;
use App\Http\Controllers\Controller;
use App\Http\Resources\BackupLogResource;
use App\Http\Resources\BackupRecordResource;
use App\Models\BackupRecord;
use App\Models\BackupSchedule;
use App\Services\Backup\BackupManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', BackupRecord::class);

        $search = trim((string) $request->input('search'));
        $status = trim((string) $request->input('status'));

        $backups = BackupRecord::query()
            ->with('creator')
            ->when($search !== '', fn ($query) => $query->where('filename', 'like', "%{$search}%"))
            ->when(
                in_array($status, $this->statuses(), true),
                fn ($query) => $query->where('status', $status),
            )
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return BackupRecordResource::collection($backups)->response();
    }

    public function summary(): JsonResponse
    {
        $this->authorize('viewAny', BackupRecord::class);

        $counts = BackupRecord::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $last = BackupRecord::query()
            ->where('status', BackupStatus::COMPLETED->value)
            ->latest('finished_at')
            ->first();

        $next = BackupSchedule::query()
            ->where('is_active', true)
            ->whereNotNull('next_run_at')
            ->orderBy('next_run_at')
            ->first();

        return response()->json([
            'total' => (int) $counts->sum(),
            'completed' => (int) ($counts[BackupStatus::COMPLETED->value] ?? 0),
            'failed' => (int) ($counts[BackupStatus::FAILED->value] ?? 0),
            'running' => (int) ($counts[BackupStatus::RUNNING->value] ?? 0),
            'total_size_bytes' => (int) BackupRecord::query()
                ->where('status', BackupStatus::COMPLETED->value)
                ->sum('size_bytes'),
            'retention_days' => (int) config('support.backup.retention_days', 30),
            'last_backup_at' => $last?->finished_at,
            'next_scheduled_at' => $next?->next_run_at,
        ]);
    }

    public function store(Request $request, BackupManager $manager): JsonResponse
    {
        $this->authorize('create', BackupRecord::class);

        $record = $manager->create($request->user());

        if ($record->status === BackupStatus::FAILED->value) {
            $message = $record->logs()->latest('id')->value('message')
                ?? 'No se pudo crear el respaldo.';

            return response()->json([
                'message' => $message,
                'errors' => ['backup' => [$message]],
                'backup' => (new BackupRecordResource($record))->resolve($request),
            ], 422);
        }

        return (new BackupRecordResource($record))->response()->setStatusCode(201);
    }

    public function download(BackupRecord $backupRecord): StreamedResponse
    {
        $this->authorize('download', $backupRecord);

        $disk = Storage::disk($backupRecord->disk);

        abort_unless(
            $disk->exists($backupRecord->path),
            404,
            'El archivo del respaldo no está disponible.',
        );

        return $disk->download($backupRecord->path, $backupRecord->filename);
    }

    public function restore(
        Request $request,
        BackupRecord $backupRecord,
        BackupManager $manager,
    ): JsonResponse {
        $this->authorize('restore', $backupRecord);

        try {
            $log = $manager->restore($backupRecord, $request->user());
        } catch (BackupException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['backup' => [$exception->getMessage()]],
            ], 422);
        }

        $log->load(['executor', 'record', 'schedule']);

        return response()->json([
            'message' => 'Respaldo restaurado correctamente.',
            'log' => (new BackupLogResource($log))->resolve($request),
        ]);
    }

    public function destroy(
        Request $request,
        BackupRecord $backupRecord,
        BackupManager $manager,
    ): Response {
        $this->authorize('delete', $backupRecord);

        $manager->delete($backupRecord, $request->user());

        return response()->noContent();
    }

    private function perPage(Request $request): int
    {
        return min(100, max(5, $request->integer('per_page', 15)));
    }

    /** @return list<string> */
    private function statuses(): array
    {
        return array_map(
            static fn (BackupStatus $status): string => $status->value,
            BackupStatus::cases(),
        );
    }
}
