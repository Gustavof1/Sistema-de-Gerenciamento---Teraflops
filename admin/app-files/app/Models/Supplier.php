<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parts(): HasMany           { return $this->hasMany(Part::class); }
    public function stockMovements(): HasMany  { return $this->hasMany(StockMovement::class); }
    public function financeEntries(): HasMany  { return $this->hasMany(FinanceEntry::class); }
}
