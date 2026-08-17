<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable, SoftDeletes;

    public const ROLES = [
        'admin'        => 'Administrador',
        'gerente'      => 'Gerente',
        'tecnico'      => 'Técnico',
        'atendimento'  => 'Atendimento',
        'financeiro'   => 'Financeiro',
    ];

    protected $fillable = [
        'name', 'email', 'password', 'role', 'phone', 'document',
        'hourly_rate_cents', 'is_active', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'hourly_rate_cents' => 'integer',
        ];
    }

    /** Só colaborador ativo entra no painel. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->deleted_at === null;
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'gerente'], true);
    }

    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class, 'technician_id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
