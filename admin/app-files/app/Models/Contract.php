<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Contract extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'rascunho' => 'Rascunho', 'ativo' => 'Ativo', 'suspenso' => 'Suspenso',
        'encerrado' => 'Encerrado', 'cancelado' => 'Cancelado',
    ];

    public const CYCLES = [
        'mensal' => 'Mensal', 'trimestral' => 'Trimestral',
        'semestral' => 'Semestral', 'anual' => 'Anual',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'auto_renew' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $c) => $c->number ??= self::nextNumber());
    }

    public static function nextNumber(): string
    {
        $prefix = 'CTR-' . now()->format('Y') . '-';

        return DB::transaction(function () use ($prefix) {
            $last = static::withTrashed()->where('number', 'like', $prefix . '%')
                ->orderByDesc('number')->value('number');
            $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
            return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        });
    }

    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function invoices(): HasMany { return $this->hasMany(Invoice::class); }
}
