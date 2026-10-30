<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ai_settings' => 'array', 'channels' => 'array', 'social_networks' => 'array', 'meta_ad_ids' => 'array', 'tags' => 'array', 'start_date' => 'date', 'end_date' => 'date', 'budget' => 'decimal:2'];
    }

    public const STATUSES = ['draft' => 'Borrador', 'active' => 'Activa', 'paused' => 'Pausada', 'ended' => 'Finalizada'];

    public function aiAttentionMode(): string
    {
        $mode = $this->ai_settings['attention_mode'] ?? 'per_conversation';

        return in_array($mode, ['per_conversation', 'automatic', 'supervised', 'off'], true) ? $mode : 'per_conversation';
    }
    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function resources()
    {
        return $this->hasMany(CampaignResource::class);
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
