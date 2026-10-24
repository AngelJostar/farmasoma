<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'referral' => 'array', 'value' => 'decimal:2'];
    }

    public const STATUSES = ['nuevo' => 'Nuevo', 'interesado' => 'Interesado', 'calificado' => 'Calificado', 'seguimiento' => 'Seguimiento', 'convertido' => 'Convertido', 'descartado' => 'Descartado'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public function advisor()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }
}
