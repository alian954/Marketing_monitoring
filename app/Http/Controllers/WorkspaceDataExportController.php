<?php

namespace App\Http\Controllers;

use App\Models\PlatformAuditAction;
use App\Models\User;
use App\Services\PlatformAuditLogger;
use App\Services\WorkspaceDataExporter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WorkspaceDataExportController extends Controller
{
    public function show(): Response
    {
        return response()->view('workspace-access.data-export')->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request, WorkspaceDataExporter $exporter, PlatformAuditLogger $auditLogger): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $export = $exporter->export();
        $auditLogger->record(PlatformAuditAction::WorkspaceDataExported, null, ['files' => $export['files']], $user->workspaceOwnerId());

        return response()
            ->download($export['path'], 'workspace-export-'.now('Asia/Taipei')->format('Ymd-His').'.zip', [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'private, no-store',
            ])
            ->deleteFileAfterSend();
    }
}
