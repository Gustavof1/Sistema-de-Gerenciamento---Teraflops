<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Equipment extends Model
{
    use SoftDeletes;

    public const TYPES = [
        'desktop'    => 'Desktop',
        'notebook'   => 'Notebook',
        'all_in_one' => 'All-in-one',
        'monitor'    => 'Monitor',
        'impressora' => 'Impressora',
        'servidor'   => 'Servidor',
        'console'    => 'Console',
        'outro'      => 'Outro',
    ];

    protected $guarded = ['id'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }

    public function getLabelAttribute(): string
    {
        return trim(sprintf(
            '%s %s %s',
            self::TYPES[$this->type] ?? $this->type,
            $this->brand,
            $this->model
        ));
    }
}
