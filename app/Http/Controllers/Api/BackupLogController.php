<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BackupLogResource;
use App\Models\BackupLog;
use App\Models\BackupRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BackupLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', BackupRecord::class);

        $action = trim((string) $request->input('action'));
        $status = trim((string) $request->input('status'));

        $logs = BackupLog::query()
            ->with(['executor', 'record', 'schedule'])
            ->when($action !== '', fn ($query) => $query->where('action', $action))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(min(100, max(5, $request->integer('per_page', 20))))
            ->withQueryString();

        return BackupLogResource::collection($logs)->response();
    }
}
