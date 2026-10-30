<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['marketing_opted_out_at' => 'datetime', 'referral' => 'array', 'last_message_at' => 'datetime', 'ai_paused' => 'boolean', 'ai_revision' => 'integer', 'ai_after_message_id' => 'integer', 'ai_mode_changed_at' => 'datetime'];
    }

    public function aiMode(): string
    {
        if ($this->agentCampaign()?->status === 'ended' || $this->marketing_opted_out_at || $this->ai_paused || ! ($this->agentSettings()['enabled'] ?? false)) {
            return 'off';
        }

        return in_array($this->ai_mode, ['automatic', 'supervised', 'off'], true) ? $this->ai_mode : 'supervised';
    }

    public function agentCampaign(): ?Campaign
    {
        if (! $this->campaign_id) {
            return null;
        }
        $campaign = $this->relationLoaded('campaign') ? $this->getRelation('campaign') : $this->campaign;

        return $campaign && (int) $campaign->id === (int) $this->campaign_id
            && (int) $campaign->company_id === (int) $this->company_id ? $campaign : null;
    }

    public function agentSettings(): array
    {
        return $this->agentCampaign()?->ai_settings ?? [];
    }

    public function agentAttentionMode(): string
    {
        return $this->agentCampaign()?->aiAttentionMode() ?? 'per_conversation';
    }
    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function advisor()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages()
    {
        return $this->hasMany(Message::class)->orderByRaw('COALESCE(sent_at, created_at)')->orderBy('id');
    }

    public function pendingHumanRequest()
    {
        return $this->hasOne(Message::class)->ofMany(['id' => 'max'], function ($query) {
            $query->where('direction', 'in')->where('metadata->handoff->status', 'pending');
        });
    }

    public function previewMessages()
    {
        return $this->hasMany(Message::class)
            ->where(fn ($query) => $query->where('direction', 'in')->orWhereNull('delivery_status')->orWhereIn('delivery_status', ['sent', 'delivered', 'read']))
            ->orderByDesc('sent_at')->orderByDesc('id')->limit(1);
    }

    public function scopeForCampaign($query, $id)
    {
        return $query->when($id, fn ($q) => $q->where(fn ($s) => $s->where('campaign_id', $id)->orWhereHas('messages', fn ($m) => $m->where('campaign_id', $id))));
    }
}
