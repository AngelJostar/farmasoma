<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiReplyDraft extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime', 'interactive' => 'array', 'attachment' => 'array', 'agent_snapshot' => 'array'];
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }
}
