<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class ServiceOrder extends Model
{
    use SoftDeletes;

    /** Rótulos exibidos no painel. A chave é o que vai no banco. */
    public const STATUSES = [
        'aberta'               => 'Aberta',
        'em_diagnostico'       => 'Em diagnóstico',
        'aguardando_aprovacao' => 'Aguardando aprovação',
        'aprovada'             => 'Aprovada',
        'aguardando_peca'      => 'Aguardando peça',
        'em_execucao'          => 'Em execução',
        'pronta'               => 'Pronta para retirada',
        'entregue'             => 'Entregue',
        'cancelada'            => 'Cancelada',
        'recusada'             => 'Orçamento recusado',
    ];

    public const STATUS_COLORS = [
        'aberta'               => 'gray',
        'em_diagnostico'       => 'info',
        'aguardando_aprovacao' => 'warning',
        'aprovada'             => 'info',
        'aguardando_peca'      => 'warning',
        'em_execucao'          => 'primary',
        'pronta'               => 'success',
        'entregue'             => 'success',
        'cancelada'            => 'danger',
        'recusada'             => 'danger',
    ];

    /** OS nestes estados ainda ocupam a bancada. */
    public const OPEN_STATUSES = [
        'aberta', 'em_diagnostico', 'aguardando_aprovacao',
        'aprovada', 'aguardando_peca', 'em_execucao', 'pronta',
    ];

    public const PRIORITIES = [
        'baixa' => 'Baixa', 'normal' => 'Normal',
        'alta'  => 'Alta',  'urgente' => 'Urgente',
    ];

    public const SERVICE_TYPES = [
        'montagem'          => 'Montagem',
        'manutencao'        => 'Manutenção',
        'upgrade'           => 'Upgrade',
        'formatacao'        => 'Formatação',
        'conserto'          => 'Conserto',
        'recuperacao_dados' => 'Recuperação de dados',
        'orcamento'         => 'Orçamento',
        'garantia'          => 'Garantia',
        'contrato'          => 'Contrato',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'received_at'     => 'datetime',
            'diagnosed_at'    => 'datetime',
            'quoted_at'       => 'datetime',
            'approved_at'     => 'datetime',
            'promised_at'     => 'datetime',
            'finished_at'     => 'datetime',
            'delivered_at'    => 'datetime',
            'warranty_until'  => 'date',
            'pickup_required' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $os) {
            $os->number      ??= self::nextNumber();
            $os->received_at ??= now();
            $os->created_by_id ??= auth()->id();
        });

        // Registra cada mudança de status na linha do tempo, sem
        // depender de ninguém lembrar de fazer isso na tela.
        static::updating(function (self $os) {
            if ($os->isDirty('status')) {
                $os->events()->create([
                    'user_id'     => auth()->id(),
                    'type'        => 'status',
                    'from_status' => $os->getOriginal('status'),
                    'to_status'   => $os->status,
                    'description' => sprintf(
                        'Status alterado de "%s" para "%s"',
                        self::STATUSES[$os->getOriginal('status')] ?? '—',
                        self::STATUSES[$os->status] ?? $os->status
                    ),
                ]);

                if ($os->status === 'entregue' && ! $os->delivered_at) {
                    $os->delivered_at  = now();
                    $os->warranty_until = now()->addDays((int) $os->warranty_days);
                }
                if ($os->status === 'pronta' && ! $os->finished_at) {
                    $os->finished_at = now();
                }
            }
        });
    }

    /** OS-2026-0001, sequencial por ano. */
    public static function nextNumber(): string
    {
        $year   = now()->format('Y');
        $prefix = "OS-{$year}-";

        return DB::transaction(function () use ($prefix) {
            $last = static::withTrashed()
                ->where('number', 'like', $prefix . '%')
                ->orderByDesc('number')
                ->value('number');

            $seq = $last ? ((int) substr($last, -4)) + 1 : 1;

            return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        });
    }

    // ---------- Relacionamentos ----------

    public function client(): BelongsTo     { return $this->belongsTo(Client::class); }
    public function equipment(): BelongsTo  { return $this->belongsTo(Equipment::class); }
    public function technician(): BelongsTo { return $this->belongsTo(User::class, 'technician_id'); }
    public function createdBy(): BelongsTo  { return $this->belongsTo(User::class, 'created_by_id'); }

    public function items(): HasMany        { return $this->hasMany(ServiceOrderItem::class); }
    public function events(): HasMany       { return $this->hasMany(ServiceOrderEvent::class)->latest(); }
    public function invoices(): HasMany     { return $this->hasMany(Invoice::class); }
    public function appointments(): HasMany { return $this->hasMany(Appointment::class); }
    public function stockMovements(): HasMany { return $this->hasMany(StockMovement::class); }

    // ---------- Regras de negócio ----------

    /**
     * Recalcula os totais a partir dos itens. Os valores ficam
     * gravados na OS porque o preço da peça muda depois — o
     * histórico tem que refletir o que foi cobrado na época.
     */
    public function recalculateTotals(): void
    {
        $items = $this->items()->get();

        $parts = $items->where('type', 'peca')->sum('total_cents');
        $labor = $items->whereIn('type', ['servico', 'deslocamento', 'outro'])->sum('total_cents');

        $this->parts_cents = $parts;
        $this->labor_cents = $labor;
        $this->total_cents = max(0, $parts + $labor - (int) $this->discount_cents);
        $this->saveQuietly();
    }

    /** Margem em centavos: quanto sobrou depois do custo das peças. */
    public function getMarginCentsAttribute(): int
    {
        $cost = $this->items->sum(fn ($i) => $i->unit_cost_cents * $i->quantity);
        return (int) $this->total_cents - (int) $cost;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isLate(): bool
    {
        return $this->isOpen()
            && $this->promised_at !== null
            && $this->promised_at->isPast();
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
