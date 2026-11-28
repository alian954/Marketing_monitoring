<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AppLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountLocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(AppLocale::codes())],
        ], [
            'locale.*' => __('請選擇介面語言。'),
        ]);

        $user->forceFill(['locale' => $validated['locale']])->save();
        app()->setLocale($validated['locale']);

        return redirect()
            ->route('account.password.edit')
            ->with('status', __('介面語言已更新。'));
    }
}
