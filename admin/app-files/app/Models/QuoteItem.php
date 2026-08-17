<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteItem extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(fn (self $i) => $i->total_cents = $i->quantity * $i->unit_price_cents);

        $sync = fn (self $i) => $i->quote?->recalculateTotals();
        static::saved($sync);
        static::deleted($sync);
    }

    public function quote(): BelongsTo { return $this->belongsTo(Quote::class); }
    public function part(): BelongsTo  { return $this->belongsTo(Part::class); }
}
