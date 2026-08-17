<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceEntry extends Model
{
    use SoftDeletes;

    public const KINDS = ['receita' => 'Receita', 'despesa' => 'Despesa'];

    public const STATUSES = [
        'previsto'  => 'Previsto',
        'pago'      => 'Pago',
        'atrasado'  => 'Atrasado',
        'cancelado' => 'Cancelado',
    ];

    public const RECURRENCES = [
        'mensal' => 'Mensal', 'trimestral' => 'Trimestral',
        'semestral' => 'Semestral', 'anual' => 'Anual',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'paid_on' => 'date', 'is_recurring' => 'boolean'];
    }

    public function category(): BelongsTo { return $this->belongsTo(FinanceCategory::class, 'category_id'); }
    public function client(): BelongsTo   { return $this->belongsTo(Client::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function invoice(): BelongsTo  { return $this->belongsTo(Invoice::class); }
    public function user(): BelongsTo     { return $this->belongsTo(User::class); }

    public function scopeReceitas($q)  { return $q->where('kind', 'receita'); }
    public function scopeDespesas($q)  { return $q->where('kind', 'despesa'); }
    public function scopePagas($q)     { return $q->where('status', 'pago'); }

    public function scopeInPeriod($q, string $from, string $to)
    {
        return $q->whereBetween('due_on', [$from, $to]);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'previsto' && $this->due_on?->isPast();
    }
}
