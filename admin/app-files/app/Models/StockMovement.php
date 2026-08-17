<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public const TYPES = [
        'entrada'   => 'Entrada',
        'saida'     => 'Saída',
        'ajuste'    => 'Ajuste de inventário',
        'devolucao' => 'Devolução',
        'perda'     => 'Perda / avaria',
    ];

    protected $guarded = ['id'];

    public function part(): BelongsTo         { return $this->belongsTo(Part::class); }
    public function user(): BelongsTo         { return $this->belongsTo(User::class); }
    public function supplier(): BelongsTo     { return $this->belongsTo(Supplier::class); }
    public function serviceOrder(): BelongsTo { return $this->belongsTo(ServiceOrder::class); }
}
