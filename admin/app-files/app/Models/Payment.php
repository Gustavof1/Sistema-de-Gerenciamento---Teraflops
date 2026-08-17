<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const METHODS = [
        'pix'           => 'Pix',
        'dinheiro'      => 'Dinheiro',
        'debito'        => 'Cartão de débito',
        'credito'       => 'Cartão de crédito',
        'boleto'        => 'Boleto',
        'transferencia' => 'Transferência',
        'outro'         => 'Outro',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $p) => $p->user_id ??= auth()->id());

        // Um pagamento lançado atualiza a fatura e o fluxo de caixa.
        static::saved(function (self $p) {
            $p->invoice?->refreshPaymentStatus();
            $p->syncFinanceEntry();
        });

        static::deleted(fn (self $p) => $p->invoice?->refreshPaymentStatus());
    }

    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function user(): BelongsTo    { return $this->belongsTo(User::class); }

    /** Espelha o recebimento no financeiro, sem duplicar. */
    public function syncFinanceEntry(): void
    {
        $invoice = $this->invoice;
        if (! $invoice) {
            return;
        }

        FinanceEntry::updateOrCreate(
            ['invoice_id' => $invoice->id, 'notes' => 'payment:' . $this->id],
            [
                'kind'         => 'receita',
                'status'       => 'pago',
                'description'  => "Recebimento fatura {$invoice->number}",
                'amount_cents' => $this->amount_cents,
                'due_on'       => $this->paid_at->toDateString(),
                'paid_on'      => $this->paid_at->toDateString(),
                'method'       => $this->method,
                'client_id'    => $invoice->client_id,
                'user_id'      => $this->user_id,
            ]
        );
    }
}
