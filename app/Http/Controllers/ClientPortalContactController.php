<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientPortalContact;
use App\Models\User;
use App\Services\ClientPortalMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class ClientPortalContactController extends Controller
{
    private const MAX_CONTACTS_PER_CLIENT = 50;

    public function __construct(private readonly ClientPortalMailer $mailer) {}

    public function index(Client $client): Response
    {
        return response()
            ->view('clients.portal', [
                'client' => $client,
                'contacts' => $client->portalContacts()->with('invitedBy:id,name')->orderByRaw('revoked_at is not null')->orderBy('name')->get(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Client $client): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $input = ['name' => trim((string) $request->input('name')), 'email' => mb_strtolower(trim((string) $request->input('email')))];
        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ], [
            'name.required' => '請輸入聯絡人姓名。',
            'name.max' => '姓名不得超過 80 個字。',
            'email.required' => '請輸入 Email。',
            'email.email' => 'Email 格式無效。',
            'email.max' => 'Email 不得超過 255 個字。',
        ]);
        $validator->after(function ($validator) use ($client, $input): void {
            if ($client->portalContacts()->active()->count() >= self::MAX_CONTACTS_PER_CLIENT) {
                $validator->errors()->add('email', '每個客戶最多可邀請 '.self::MAX_CONTACTS_PER_CLIENT.' 位聯絡人。');
            }

            if ($client->portalContacts()->active()->where('email', $input['email'])->exists()) {
                $validator->errors()->add('email', '此 Email 已經是客戶專區聯絡人。');
            }
        });

        if ($validator->fails()) {
            return redirect()->route('clients.portal.index', $client)->withErrors($validator)->withInput();
        }

        $contact = $client->portalContacts()->updateOrCreate(
            ['email' => $input['email']],
            ['name' => $input['name'], 'invited_by_user_id' => $user->getKey(), 'revoked_at' => null],
        );
        $this->mailer->sendLoginLink($contact, true);

        return redirect()
            ->route('clients.portal.index', $client)
            ->with('status', "已寄出客戶專區邀請給 {$contact->email}。");
    }

    public function resend(Client $client, ClientPortalContact $portalContact): RedirectResponse
    {
        abort_unless($portalContact->isActive(), 404);

        $this->mailer->sendLoginLink($portalContact, false);

        return redirect()
            ->route('clients.portal.index', $client)
            ->with('status', "已重新寄出登入連結給 {$portalContact->email}。");
    }

    public function destroy(Client $client, ClientPortalContact $portalContact): RedirectResponse
    {
        $portalContact->forceFill(['revoked_at' => now(), 'login_token_hash' => null, 'login_token_expires_at' => null])->save();

        return redirect()
            ->route('clients.portal.index', $client)
            ->with('status', "已停用 {$portalContact->email} 的客戶專區權限。");
    }

    public function updateBrand(Request $request, Client $client): RedirectResponse
    {
        $validated = $request->validate([
            'portal_brand_name' => ['nullable', 'string', 'max:80'],
        ], [
            'portal_brand_name.max' => '品牌名稱不得超過 80 個字。',
        ]);
        $brandName = trim((string) ($validated['portal_brand_name'] ?? ''));

        $client->forceFill(['portal_brand_name' => $brandName === '' ? null : $brandName])->save();

        return redirect()
            ->route('clients.portal.index', $client)
            ->with('status', '已更新客戶專區品牌名稱。');
    }
}
