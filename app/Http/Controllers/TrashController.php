<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientApproval;
use App\Models\ClientContract;
use App\Models\ClientTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Deleted tasks, approvals and contracts stay here for 30 days before they are purged for good.
 */
class TrashController extends Controller
{
    public const RETENTION_DAYS = 30;

    /** @var array<string, array{model: class-string<Model>, label: string, permission: string}> */
    private const TYPES = [
        'tasks' => ['model' => ClientTask::class, 'label' => '工作任務', 'permission' => 'tasks'],
        'approvals' => ['model' => ClientApproval::class, 'label' => '素材審核', 'permission' => 'client_portal'],
        'contracts' => ['model' => ClientContract::class, 'label' => '合約', 'permission' => 'contracts'],
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $groups = [];

        foreach (self::TYPES as $type => $definition) {
            if (! $user->canViewWorkspaceArea($definition['permission'])) {
                continue;
            }

            $groups[$type] = [
                'label' => $definition['label'],
                'items' => $definition['model']::onlyTrashed()
                    ->whereIn('client_id', Client::query()->select('id'))
                    ->with(['client:id,name', 'deletedBy:id,name'])
                    ->orderByDesc('deleted_at')
                    ->limit(200)
                    ->get(),
            ];
        }

        return response()
            ->view('trash.index', [
                'groups' => $groups,
                'retentionDays' => self::RETENTION_DAYS,
                'canManage' => ! $user->isReadOnlyWorkspaceMember(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function restore(Request $request, string $type, int $item): RedirectResponse
    {
        $model = $this->trashedItem($request, $type, $item);
        $model->restore();
        $model->forceFill(['deleted_by_user_id' => null])->saveQuietly();

        return redirect()->route('trash.index')->with('status', '已還原「'.$model->getAttribute('title').'」。');
    }

    public function destroy(Request $request, string $type, int $item): RedirectResponse
    {
        $model = $this->trashedItem($request, $type, $item);
        $model->forceDelete();

        return redirect()->route('trash.index')->with('status', '已永久刪除「'.$model->getAttribute('title').'」。');
    }

    private function trashedItem(Request $request, string $type, int $item): Model
    {
        $user = $request->user();
        $definition = self::TYPES[$type] ?? null;
        abort_unless($user instanceof User && $definition !== null, 404);
        abort_unless($user->hasWorkspacePermission($definition['permission']), 403, '你的角色沒有這項功能的權限。');

        return $definition['model']::onlyTrashed()
            ->whereIn('client_id', Client::query()->select('id'))
            ->findOrFail($item);
    }
}
