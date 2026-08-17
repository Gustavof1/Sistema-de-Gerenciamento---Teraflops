<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class FinanceCategory extends Model
{
    public const KINDS = ['receita' => 'Receita', 'despesa' => 'Despesa'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(fn (self $c) => $c->slug ??= Str::slug($c->kind . '-' . $c->name));
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FinanceEntry::class, 'category_id');
    }
}
