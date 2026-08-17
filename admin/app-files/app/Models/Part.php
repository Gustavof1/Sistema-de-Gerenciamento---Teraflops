<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Part extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function category(): BelongsTo       { return $this->belongsTo(PartCategory::class, 'category_id'); }
    public function supplier(): BelongsTo       { return $this->belongsTo(Supplier::class); }
    public function stockMovements(): HasMany   { return $this->hasMany(StockMovement::class)->latest(); }

    /**
     * Único caminho permitido para mexer em estoque.
     * Grava o movimento e o saldo na mesma transação, para que o
     * histórico nunca discorde do saldo consolidado.
     */
    public function moveStock(
        string $type,
        int $quantity,
        ?string $reason = null,
        ?int $serviceOrderId = null,
        ?int $unitCostCents = null,
        ?string $invoiceNumber = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('A quantidade do movimento deve ser positiva.');
        }

        return DB::transaction(function () use ($type, $quantity, $reason, $serviceOrderId, $unitCostCents, $invoiceNumber) {
            // Relê o saldo dentro da transação. No SQLite a própria
            // transação de escrita serializa os concorrentes; o
            // lockForUpdate só passa a ter efeito se um dia o banco
            // virar MariaDB/Postgres.
            $part = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            $delta = match ($type) {
                'entrada', 'devolucao' => $quantity,
                'saida', 'perda'       => -$quantity,
                'ajuste'               => $quantity - $part->stock_qty,
                default => throw new \InvalidArgumentException("Tipo de movimento inválido: {$type}"),
            };

            $balance = $part->stock_qty + $delta;

            if ($balance < 0) {
                throw new \RuntimeException(
                    "Estoque insuficiente para \"{$part->name}\": saldo {$part->stock_qty}, saída {$quantity}."
                );
            }

            $part->forceFill(['stock_qty' => $balance])->save();
            $this->stock_qty = $balance;

            return $part->stockMovements()->create([
                'user_id'          => auth()->id(),
                'type'             => $type,
                'quantity'         => $quantity,
                'unit_cost_cents'  => $unitCostCents ?? $part->cost_cents,
                'balance_after'    => $balance,
                'reason'           => $reason,
                'service_order_id' => $serviceOrderId,
                'supplier_id'      => $part->supplier_id,
                'invoice_number'   => $invoiceNumber,
            ]);
        });
    }

    public function isLowStock(): bool
    {
        return $this->stock_qty <= $this->min_stock_qty;
    }

    /** Margem percentual sobre o preço de venda. */
    public function getMarginPercentAttribute(): ?float
    {
        if (! $this->price_cents) {
            return null;
        }
        return round((($this->price_cents - $this->cost_cents) / $this->price_cents) * 100, 1);
    }

    public function scopeLowStock($query)
    {
        return $query->whereColumn('stock_qty', '<=', 'min_stock_qty')->where('is_active', true);
    }
}
