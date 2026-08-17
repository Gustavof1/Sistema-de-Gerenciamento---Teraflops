<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'rascunho'  => 'Rascunho',
        'aberta'    => 'Em aberto',
        'parcial'   => 'Parcialmente paga',
        'paga'      => 'Paga',
        'vencida'   => 'Vencida',
        'cancelada' => 'Cancelada',
    ];

    public const STATUS_COLORS = [
        'rascunho' => 'gray', 'aberta' => 'info', 'parcial' => 'warning',
        'paga' => 'success', 'vencida' => 'danger', 'cancelada' => 'gray',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'due_on' => 'date', 'paid_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $i) {
            $i->number    ??= self::nextNumber();
            $i->issued_on ??= now()->toDateString();
        });
    }

    public static function nextNumber(): string
    {
        $prefix = 'FAT-' . now()->format('Y') . '-';

        return DB::transaction(function () use ($prefix) {
            $last = static::withTrashed()->where('number', 'like', $prefix . '%')
                ->orderByDesc('number')->value('number');
            $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
            return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function client(): BelongsTo       { return $this->belongsTo(Client::class); }
    public function serviceOrder(): BelongsTo { return $this->belongsTo(ServiceOrder::class); }
    public function quote(): BelongsTo        { return $this->belongsTo(Quote::class); }
    public function contract(): BelongsTo     { return $this->belongsTo(Contract::class); }
    public function payments(): HasMany       { return $this->hasMany(Payment::class); }

    /** Soma os pagamentos e ajusta o status sozinho. */
    public function refreshPaymentStatus(): void
    {
        $paid = (int) $this->payments()->sum('amount_cents');
        $this->paid_cents = $paid;

        if ($this->status !== 'cancelada') {
            if ($paid >= $this->total_cents && $this->total_cents > 0) {
                $this->status  = 'paga';
                $this->paid_on = $this->payments()->max('paid_at')
                    ? date('Y-m-d', strtotime((string) $this->payments()->max('paid_at')))
                    : now()->toDateString();
            } elseif ($paid > 0) {
                $this->status = 'parcial';
            } elseif ($this->due_on && $this->due_on->isPast()) {
                $this->status = 'vencida';
            } else {
                $this->status = 'aberta';
            }
        }

        $this->saveQuietly();
    }

    public function getBalanceCentsAttribute(): int
    {
        return max(0, (int) $this->total_cents - (int) $this->paid_cents);
    }
}
