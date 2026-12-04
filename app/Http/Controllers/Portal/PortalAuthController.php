<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ClientPortalContact;
use App\Services\ClientPortalMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class PortalAuthController extends Controller
{
    private const MAX_LINKS_PER_EMAIL = 5;

    public function create(): Response|RedirectResponse
    {
        if (Auth::guard('portal')->check()) {
            return redirect()->route('portal.home');
        }

        return response()->view('portal.login')->header('Cache-Control', 'private, no-store');
    }

    public function sendLink(Request $request, ClientPortalMailer $mailer): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:255']], [
            'email.required' => '請輸入 Email。',
            'email.email' => 'Email 格式無效。',
            'email.max' => 'Email 格式無效。',
        ]);

        ClientPortalContact::query()
            ->active()
            ->where('email', mb_strtolower(trim($validated['email'])))
            ->whereHas('client')
            ->with('client')
            ->limit(self::MAX_LINKS_PER_EMAIL)
            ->get()
            ->each(static fn (ClientPortalContact $contact) => $mailer->sendLoginLink($contact, false));

        // The same answer is given whether or not the email belongs to a contact.
        return redirect()->route('portal.login')->with('status', '如果這個 Email 已受邀使用客戶專區，登入連結已寄出，請在 '.ClientPortalContact::LOGIN_TOKEN_MINUTES.' 分鐘內使用。');
    }

    /**
     * Shows a confirmation button instead of signing in on GET, so mail scanners that open links do not use up the token.
     */
    public function showToken(string $token): Response
    {
        return response()
            ->view('portal.confirm-login', [
                'token' => $token,
                'isValid' => ClientPortalContact::findByLoginToken($token) !== null,
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function consumeToken(Request $request, string $token): RedirectResponse
    {
        $contact = ClientPortalContact::findByLoginToken($token);

        if ($contact === null) {
            return redirect()->route('portal.login')->withErrors(['email' => '登入連結已失效或已使用，請重新取得。']);
        }

        $contact->forceFill([
            'login_token_hash' => null,
            'login_token_expires_at' => null,
            'last_login_at' => now(),
        ])->save();
        Auth::guard('portal')->login($contact);
        $request->session()->regenerate();

        return redirect()->route('portal.home');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('portal')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('portal.login')->with('status', '已登出客戶專區。');
    }
}
