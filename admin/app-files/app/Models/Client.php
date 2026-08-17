<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPES = ['pf' => 'Pessoa física', 'pj' => 'Pessoa jurídica'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }

    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** CPF/CNPJ formatado para exibição. */
    public function getDocumentFormattedAttribute(): ?string
    {
        $d = preg_replace('/\D/', '', (string) $this->document);
        if (strlen($d) === 11) {
            return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $d);
        }
        if (strlen($d) === 14) {
            return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $d);
        }
        return $this->document;
    }

    public function getWhatsappLinkAttribute(): ?string
    {
        $n = preg_replace('/\D/', '', (string) ($this->whatsapp ?: $this->phone));
        return $n ? 'https://wa.me/55' . $n : null;
    }
}
