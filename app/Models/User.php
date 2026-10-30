<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const MIN_PASSWORD_LENGTH = 10;

    public const ROLES = ['superadmin' => 'Superadministrador', 'admin' => 'Administrador', 'asesor' => 'Asesor', 'viewer' => 'Consulta'];

    protected $fillable = ['name', 'username', 'email', 'password', 'role', 'active', 'source_key'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean', 'email_verified_at' => 'datetime'];
    }

    public function canManage(): bool
    {
        return $this->active && in_array($this->role, ['superadmin', 'admin'], true);
    }

    public function canEditLeads(): bool
    {
        return $this->canManage() || ($this->active && $this->role === 'asesor');
    }
}
