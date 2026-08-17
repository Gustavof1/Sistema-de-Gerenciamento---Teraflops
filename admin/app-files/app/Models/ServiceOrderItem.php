<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceOrderItem extends Model
{
    public const TYPES = [
        'peca'         => 'Peça',
        'servico'      => 'Mão de obra',
        'deslocamento' => 'Deslocamento',
        'outro'        => 'Outro',
    ];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // O total da linha nunca é digitado à mão.
        static::saving(function (self $item) {
            $item->total_cents = max(
                0,
                ($item->quantity * $item->unit_price_cents) - (int) $item->discount_cents
            );
        });

        $sync = fn (self $item) => $item->serviceOrder?->recalculateTotals();
        static::saved($sync);
        static::deleted($sync);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
