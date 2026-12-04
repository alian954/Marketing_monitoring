<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OrganizationUsageReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OrganizationUsageController extends Controller
{
    public function __invoke(Request $request, OrganizationUsageReport $report): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()
            ->view('workspace-access.usage', $report->build($user, CarbonImmutable::now()))
            ->header('Cache-Control', 'private, no-store');
    }
}
