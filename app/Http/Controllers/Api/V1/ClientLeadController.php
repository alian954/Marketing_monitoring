<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Client;
use App\Models\User;
use App\Services\ClientLeadImporter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Receives leads pushed by a CRM, form tool or automation platform (Zapier, Make, n8n), so the lead
 * funnel stays current without waiting for a CSV export.
 */
class ClientLeadController extends Controller
{
    public const MAX_LEADS_PER_REQUEST = 500;

    /** @var array<string, string> API field => importer field */
    private const FIELD_MAP = [
        'id' => 'reference',
        'email' => 'email',
        'phone' => 'phone',
        'created_at' => 'date',
        'source' => 'source',
        'campaign' => 'campaign',
        'status' => 'status',
        'deal_value' => 'deal_value',
        'won_at' => 'won_date',
        'gclid' => 'gclid',
        'currency' => 'currency',
    ];

    public function store(Request $request, Client $client, ClientLeadImporter $importer): JsonResponse
    {
        $token = $request->attributes->get(ApiToken::class);
        $user = $request->user();

        if (! $token instanceof ApiToken || ! $token->allows_lead_writes || ! $user instanceof User || ! $user->canManageWorkspace()) {
            return response()->json(['message' => '此 API 金鑰沒有寫入名單的權限，請建立勾選「允許寫入名單」的金鑰。'], 403);
        }

        $validator = Validator::make($request->all(), [
            'leads' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_LEADS_PER_REQUEST],
            'leads.*' => ['required', 'array'],
            'leads.*.deal_value' => ['nullable', 'numeric'],
            ...collect(array_keys(self::FIELD_MAP))
                ->reject(static fn (string $field): bool => $field === 'deal_value')
                ->mapWithKeys(static fn (string $field): array => ['leads.*.'.$field => ['nullable', static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
                        $fail('名單欄位必須是文字或數字。');
                    } elseif (mb_strlen((string) $value) > 255) {
                        $fail('名單欄位不可超過 255 個字。');
                    }
                }]])
                ->all(),
        ], [
            'leads.required' => '請在 leads 欄位傳送名單陣列。',
            'leads.array' => 'leads 必須是陣列。',
            'leads.list' => 'leads 必須是陣列。',
            'leads.min' => '請至少傳送一筆名單。',
            'leads.max' => '每次最多傳送 '.self::MAX_LEADS_PER_REQUEST.' 筆名單。',
            'leads.*.required' => '每筆名單必須是物件。',
            'leads.*.array' => '每筆名單必須是物件。',
            'leads.*.deal_value.numeric' => 'deal_value 必須是數字。',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $leads = array_map(static function (array $lead): array {
            $cells = [];

            foreach (self::FIELD_MAP as $apiField => $importerField) {
                if (isset($lead[$apiField]) && (is_string($lead[$apiField]) || is_int($lead[$apiField]) || is_float($lead[$apiField]))) {
                    $cells[$importerField] = (string) $lead[$apiField];
                }
            }

            return $cells;
        }, $validator->validated()['leads']);

        $result = $importer->importFromApi($client, $leads, $client->reporting_currency_code ?? 'TWD');

        return response()->json(['data' => $result], $result['imported'] === 0 ? 422 : 200);
    }
}
