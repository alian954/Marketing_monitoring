<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\IntegrationStatusReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class IntegrationStatusController extends Controller
{
    public function __invoke(Request $request, IntegrationStatusReport $report): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()
            ->view('integrations.status', ['rows' => $report->build($user, CarbonImmutable::now())])
            ->header('Cache-Control', 'private, no-store');
    }
}
