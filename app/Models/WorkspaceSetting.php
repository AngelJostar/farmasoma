<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkspaceSetting extends Model
{
    protected $table = 'workspace_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    public static function preferences(): array
    {
        return self::find('preferences')?->value ?? ['workspace_name' => 'Central de marketing', 'timezone' => 'America/Mexico_City'];
    }
}
