<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file attached to a task, such as a creative draft or a screenshot, kept on the private disk.
 */
#[Fillable(['user_id', 'original_name', 'path', 'mime_type', 'size_bytes'])]
#[Hidden(['path'])]
class ClientTaskAttachment extends Model
{
    public const UPDATED_AT = null;

    public const DISK = 'local';

    public const MAX_KILOBYTES = 10240;

    public const MAX_PER_TASK = 20;

    /** @var list<string> */
    public const ALLOWED_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'csv', 'txt', 'docx', 'xlsx', 'pptx', 'zip'];

    protected static function booted(): void
    {
        static::deleted(static fn (ClientTaskAttachment $attachment) => Storage::disk(self::DISK)->delete($attachment->path));
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ClientTask::class, 'client_task_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sizeLabel(): string
    {
        return $this->size_bytes >= 1048576
            ? number_format($this->size_bytes / 1048576, 1).' MB'
            : number_format(max(1, $this->size_bytes / 1024)).' KB';
    }

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }
}
