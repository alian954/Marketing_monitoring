<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A marketing cost outside ad spend for one client and month, such as creative production, agency labor,
 * tools or KOL fees, so the full return on marketing investment can be calculated.
 */
#[Fillable(['month', 'category', 'currency_code', 'amount', 'note', 'created_by_user_id'])]
class ClientMonthlyCost extends Model
{
    /** @var array<string, string> */
    public const CATEGORIES = [
        'creative' => '素材與內容製作',
        'labor' => '人力與代操',
        'kol' => 'KOL 與合作',
        'tools' => '工具與軟體',
        'other' => '其他',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? self::CATEGORIES['other'];
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
