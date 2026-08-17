<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    protected $guarded = ['id'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function scopeFor($q, string $type, int $id)
    {
        return $q->where('attachable_type', $type)->where('attachable_id', $id);
    }
}
