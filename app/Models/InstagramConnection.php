<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstagramConnection extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['page_access_token'];

    protected function casts(): array
    {
        return ['page_access_token' => 'encrypted', 'verified_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function facebookConnection(): BelongsTo
    {
        return $this->belongsTo(FacebookConnection::class);
    }
}
