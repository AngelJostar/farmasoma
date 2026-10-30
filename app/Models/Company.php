<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['channels' => 'array', 'ai_settings' => 'array', 'is_favorite' => 'boolean'];
    }

    public const STATUSES = ['active' => 'Activa', 'inactive' => 'Inactiva'];

    public function aiAttentionMode(): string
    {
        $mode = $this->ai_settings['attention_mode'] ?? 'per_conversation';

        return in_array($mode, ['per_conversation', 'automatic', 'supervised', 'off'], true) ? $mode : 'per_conversation';
    }

    public function campaigns()
    {
        return $this->hasMany(Campaign::class);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }
}
