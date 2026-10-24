<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['channels' => 'array', 'social_networks' => 'array', 'meta_ad_ids' => 'array', 'tags' => 'array', 'start_date' => 'date', 'end_date' => 'date', 'budget' => 'decimal:2'];
    }

    public const STATUSES = ['draft' => 'Borrador', 'active' => 'Activa', 'paused' => 'Pausada', 'ended' => 'Finalizada'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }
}
