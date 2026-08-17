<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Appointment extends Model
{
    use SoftDeletes;

    public const TYPES = [
        'coleta'       => 'Coleta',
        'entrega'      => 'Entrega',
        'visita'       => 'Visita técnica',
        'atendimento'  => 'Atendimento',
        'interno'      => 'Interno',
    ];

    public const STATUSES = [
        'agendado'  => 'Agendado',
        'confirmado' => 'Confirmado',
        'concluido' => 'Concluído',
        'cancelado' => 'Cancelado',
        'faltou'    => 'Cliente faltou',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function client(): BelongsTo       { return $this->belongsTo(Client::class); }
    public function serviceOrder(): BelongsTo { return $this->belongsTo(ServiceOrder::class); }
    public function user(): BelongsTo         { return $this->belongsTo(User::class); }

    public function scopeUpcoming($q)
    {
        return $q->where('starts_at', '>=', now())
                 ->whereIn('status', ['agendado', 'confirmado'])
                 ->orderBy('starts_at');
    }
}
