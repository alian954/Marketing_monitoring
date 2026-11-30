<?php

namespace App\Models;

use Database\Factories\ClientAdCampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A campaign that spent money in the client's ad account during the latest scan window, managed here or not.
 */
#[Fillable(['source', 'account_id', 'campaign_id', 'campaign_name', 'currency_code', 'spend_amount', 'spend_from_on', 'spend_to_on'])]
class ClientAdCampaign extends Model
{
    /**
     * The campaign target column that holds each platform's campaign ID.
     *
     * @var array<string, string>
     */
    public const TARGET_COLUMNS = [
        'google_ads' => 'google_ads_campaign_id',
        'meta_marketing' => 'meta_campaign_id',
    ];

    /** @use HasFactory<ClientAdCampaignFactory> */
    use HasFactory;

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function isIgnored(): bool
    {
        return $this->ignored_at !== null;
    }

    public function targetColumn(): string
    {
        return self::TARGET_COLUMNS[$this->source];
    }

    protected function casts(): array
    {
        return [
            'spend_amount' => 'decimal:4',
            'spend_from_on' => 'immutable_date',
            'spend_to_on' => 'immutable_date',
            'ignored_at' => 'immutable_datetime',
        ];
    }
}
