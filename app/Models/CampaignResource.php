<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CampaignResource extends Model
{
    use SoftDeletes;

    public const MAX_FILE_KB = 10240;
    public const MAX_FILES = 20;
    public const MAX_TOTAL_KB = 102400;

    protected $guarded = ['id'];
    protected $hidden = ['path', 'checksum', 'request_id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'auto_send' => 'boolean', 'size' => 'integer'];
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public static function limits(): array
    {
        return ['max_file_kb' => self::MAX_FILE_KB, 'max_files' => self::MAX_FILES, 'max_total_kb' => self::MAX_TOTAL_KB];
    }

    public function presentation(): array
    {
        $parameters = ['campaign' => $this->campaign_id, 'resource' => $this->id];
        return [
            'id' => $this->id, 'name' => $this->name, 'description' => $this->description ?? '',
            'enabled' => $this->enabled, 'original_name' => $this->original_name,
            'auto_send' => (bool) $this->auto_send, 'send_condition' => $this->send_condition ?? '',
            'whatsapp_problem' => \App\Support\ConversationResources::deliveryProblem($this),
            'mime_type' => $this->mime_type, 'size' => $this->size, 'created_at' => $this->created_at?->toIso8601String(),
            'archived' => $this->trashed(),
            'download_url' => $this->trashed() ? null : route('marketing.campaigns.resources.download', $parameters),
            'update_url' => $this->trashed() ? null : route('marketing.campaigns.resources.update', $parameters),
            'delete_url' => $this->trashed() ? null : route('marketing.campaigns.resources.destroy', $parameters),
            'restore_url' => $this->trashed() ? route('marketing.campaigns.resources.restore', $parameters) : null,
        ];
    }
}
