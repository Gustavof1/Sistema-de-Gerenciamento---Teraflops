<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceOrderEvent extends Model
{
    public const TYPES = [
        'status'          => 'Mudança de status',
        'nota'            => 'Anotação',
        'contato_cliente' => 'Contato com cliente',
        'anexo'           => 'Anexo',
        'pagamento'       => 'Pagamento',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_visible_to_client' => 'boolean'];
    }

    public function serviceOrder(): BelongsTo { return $this->belongsTo(ServiceOrder::class); }
    public function user(): BelongsTo         { return $this->belongsTo(User::class); }
}
