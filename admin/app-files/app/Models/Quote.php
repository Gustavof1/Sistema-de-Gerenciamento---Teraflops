<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Quote extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'rascunho'   => 'Rascunho',
        'enviado'    => 'Enviado',
        'aprovado'   => 'Aprovado',
        'recusado'   => 'Recusado',
        'expirado'   => 'Expirado',
        'convertido' => 'Convertido em OS',
    ];

    public const STATUS_COLORS = [
        'rascunho' => 'gray', 'enviado' => 'info', 'aprovado' => 'success',
        'recusado' => 'danger', 'expirado' => 'warning', 'convertido' => 'success',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'valid_until'  => 'date',
            'sent_at'      => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $q) {
            $q->number ??= self::nextNumber();
            $q->created_by_id ??= auth()->id();
            // Preço de GPU e memória muda semana a semana.
            $q->valid_until ??= now()->addDays(7);
        });
    }

    public static function nextNumber(): string
    {
        $prefix = 'ORC-' . now()->format('Y') . '-';

        return DB::transaction(function () use ($prefix) {
            $last = static::withTrashed()->where('number', 'like', $prefix . '%')
                ->orderByDesc('number')->value('number');
            $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
            return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function client(): BelongsTo       { return $this->belongsTo(Client::class); }
    public function createdBy(): BelongsTo    { return $this->belongsTo(User::class, 'created_by_id'); }
    public function serviceOrder(): BelongsTo { return $this->belongsTo(ServiceOrder::class); }
    public function items(): HasMany          { return $this->hasMany(QuoteItem::class); }

    public function recalculateTotals(): void
    {
        $subtotal = $this->items()->sum('total_cents');
        $this->subtotal_cents = $subtotal;
        $this->total_cents    = max(0, $subtotal - (int) $this->discount_cents);
        $this->saveQuietly();
    }

    public function isExpired(): bool
    {
        return $this->valid_until?->isPast()
            && in_array($this->status, ['rascunho', 'enviado'], true);
    }

    /** Transforma o orçamento aprovado numa OS, copiando os itens. */
    public function convertToServiceOrder(): ServiceOrder
    {
        return DB::transaction(function () {
            $os = ServiceOrder::create([
                'client_id'        => $this->client_id,
                'service_type'     => 'montagem',
                'status'           => 'aprovada',
                'reported_problem' => $this->title,
                'internal_notes'   => "Gerada a partir do orçamento {$this->number}.",
                'discount_cents'   => $this->discount_cents,
                'approved_at'      => now(),
            ]);

            foreach ($this->items as $item) {
                $os->items()->create([
                    'part_id'          => $item->part_id,
                    'type'             => $item->type,
                    'description'      => $item->description,
                    'quantity'         => $item->quantity,
                    'unit_price_cents' => $item->unit_price_cents,
                    'unit_cost_cents'  => $item->unit_cost_cents,
                    'sort_order'       => $item->sort_order,
                ]);
            }

            $os->recalculateTotals();
            $this->forceFill([
                'status'           => 'convertido',
                'service_order_id' => $os->id,
                'responded_at'     => now(),
            ])->save();

            return $os;
        });
    }
}
