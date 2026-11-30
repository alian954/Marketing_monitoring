<?php

namespace App\Models;

use Database\Factories\ClientReportShareFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'report_brand_name', 'token_hash', 'campaign_target_ids', 'report_sections', 'report_starts_on', 'report_ends_on', 'compare_previous_period', 'expires_at', 'revoked_at', 'locale'])]
#[Hidden(['token_hash'])]
class ClientReportShare extends Model
{
    public const SECTION_PUBLIC_ENGAGEMENT = 'public_engagement';

    public const SECTION_GOOGLE_ANALYTICS = 'google_analytics';

    public const SECTION_META_MARKETING = 'meta_marketing';

    public const SECTION_GOOGLE_ADS = 'google_ads';

    public const SECTION_ESTIMATED_PROFITABILITY = 'estimated_profitability';

    public const SECTION_AI_INSIGHT = 'ai_insight';

    public const SECTION_KEYWORD_RANKINGS = 'keyword_rankings';

    /** @var list<string> */
    public const DEFAULT_REPORT_SECTIONS = [
        self::SECTION_PUBLIC_ENGAGEMENT,
        self::SECTION_GOOGLE_ANALYTICS,
        self::SECTION_META_MARKETING,
        self::SECTION_GOOGLE_ADS,
    ];

    /** @var array<string, string> */
    public const REPORT_SECTION_LABELS = [
        self::SECTION_PUBLIC_ENGAGEMENT => '公開互動',
        self::SECTION_GOOGLE_ANALYTICS => 'GA4 分析',
        self::SECTION_META_MARKETING => 'Meta Ads',
        self::SECTION_GOOGLE_ADS => 'Google Ads',
        self::SECTION_ESTIMATED_PROFITABILITY => '估算獲利',
        self::SECTION_AI_INSIGHT => 'AI 洞察',
        self::SECTION_KEYWORD_RANKINGS => '關鍵字排名',
    ];

    /** @use HasFactory<ClientReportShareFactory> */
    use HasFactory;

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(ClientReportSnapshot::class)->latest('created_at')->latest('id');
    }

    /** @return list<string> */
    public function selectedReportSections(): array
    {
        if (! is_array($this->report_sections)) {
            return self::DEFAULT_REPORT_SECTIONS;
        }

        return array_values(array_filter(
            array_keys(self::REPORT_SECTION_LABELS),
            fn (string $section): bool => in_array($section, $this->report_sections, true),
        ));
    }

    protected function casts(): array
    {
        return [
            'campaign_target_ids' => 'array',
            'report_sections' => 'array',
            'report_starts_on' => 'immutable_date',
            'report_ends_on' => 'immutable_date',
            'compare_previous_period' => 'boolean',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
