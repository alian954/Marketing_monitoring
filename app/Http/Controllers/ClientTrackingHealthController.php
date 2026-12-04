<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\User;
use App\Services\ClientConversionTrackingHealth;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ClientTrackingHealthController extends Controller
{
    public function __invoke(Request $request, Client $client, ClientConversionTrackingHealth $trackingHealth): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()
            ->view('clients.tracking-health', [
                'client' => $client,
                'health' => $trackingHealth->evaluate($client, $user, CarbonImmutable::now()),
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}
