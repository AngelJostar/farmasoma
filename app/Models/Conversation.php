<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['referral' => 'array', 'last_message_at' => 'datetime'];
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
        return $this->hasMany(Message::class)->orderBy('sent_at')->orderBy('id');
    }

    public function previewMessages()
    {
        return $this->hasMany(Message::class)->orderByDesc('sent_at')->orderByDesc('id')->limit(1);
    }

    public function scopeForCampaign($query, $id)
    {
        return $query->when($id, fn ($q) => $q->where(fn ($s) => $s->where('campaign_id', $id)->orWhereHas('messages', fn ($m) => $m->where('campaign_id', $id))));
    }
}
