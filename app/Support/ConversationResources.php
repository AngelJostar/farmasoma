<?php

namespace App\Support;

use App\Models\CampaignResource;
use App\Models\Conversation;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ConversationResources
{
    public static function payload(CampaignResource $resource): array
    {
        return [
            'resource_id' => (int) $resource->id, 'campaign_id' => (int) $resource->campaign_id,
            'description' => $resource->description ?? '', 'name' => $resource->name, 'original_name' => $resource->original_name,
            'mime_type' => $resource->mime_type, 'size' => (int) $resource->size,
            'checksum' => $resource->checksum, 'send_condition' => trim((string) $resource->send_condition),
        ];
    }

    public static function eligible(Conversation $conversation): array
    {
        $campaign = $conversation->agentCampaign();
        if (! $campaign) {
            return [];
        }
        $result = [];
        foreach ($campaign->resources()->where('enabled', true)->where('auto_send', true)->orderBy('id')->get() as $resource) {
            if (trim((string) $resource->send_condition) !== '' && self::deliveryProblem($resource) === null) {
                $result[(string) $resource->id] = self::payload($resource);
            }
        }
        return $result;
    }

    public static function resolve(Conversation $conversation, array $payload): CampaignResource
    {
        $campaign = $conversation->agentCampaign();
        $resource = $campaign ? $campaign->resources()->whereKey($payload['resource_id'] ?? 0)->lockForUpdate()->first() : null;
        $expected = $resource ? self::payload($resource) : [];
        ksort($expected);
        ksort($payload);
        abort_unless($resource && $resource->enabled && $resource->auto_send
            && trim((string) $resource->send_condition) !== ''
            && $expected === $payload && self::deliveryProblem($resource) === null,
            409, 'El recurso cambió o ya no está disponible para enviarlo. Genera otra sugerencia.');
        return $resource;
    }

    public static function deliveryProblem(CampaignResource $resource): ?string
    {
        if ($resource->trashed()) {
            return 'El recurso está archivado.';
        }
        $extensions = ['application/pdf' => ['pdf'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png']];
        if (! isset($extensions[$resource->mime_type])) {
            return 'WhatsApp admite PDF, JPG y PNG en esta biblioteca.';
        }
        $maximum = $resource->mime_type === 'application/pdf' ? 10 * 1024 * 1024 : 5 * 1024 * 1024;
        if ($resource->size < 1 || $resource->size > $maximum) {
            return $resource->mime_type === 'application/pdf' ? 'El PDF debe pesar hasta 10 MB.' : 'Para enviarla por WhatsApp, la imagen debe pesar hasta 5 MB.';
        }
        $pattern = '~^campaign-resources/'.preg_quote((string) $resource->campaign_id, '~').'/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.('.implode('|', $extensions[$resource->mime_type]).')$~D';
        if (! preg_match($pattern, (string) $resource->path)) {
            return 'La ubicación del recurso no es válida.';
        }
        try {
            $disk = Storage::disk('local');
            $root = realpath($disk->path(''));
            $path = realpath($disk->path($resource->path));
            $expected = str_replace('\\', '/', $disk->path($resource->path));
            $actual = $path ? str_replace('\\', '/', $path) : '';
            $prefix = $root ? rtrim(str_replace('\\', '/', $root), '/').'/' : '';
            if (! $root || ! $path || ! is_file($path) || ! is_readable($path)
                || strcasecmp($expected, $actual) !== 0 || ! str_starts_with(strtolower($actual), strtolower($prefix))) {
                return 'El archivo no está disponible en el almacenamiento privado.';
            }
            if (filesize($path) !== (int) $resource->size
                || ! hash_equals((string) $resource->checksum, (string) hash_file('sha256', $path))
                || (new \finfo(FILEINFO_MIME_TYPE))->file($path) !== $resource->mime_type
                || ($resource->mime_type !== 'application/pdf' && @getimagesize($path) === false)) {
                return 'El archivo cambió o su contenido no es válido. Vuelve a cargarlo.';
            }
        } catch (Throwable) {
            return 'No fue posible leer el archivo privado.';
        }
        return null;
    }

    public static function presentation(?array $attachment): ?array
    {
        if (! $attachment) {
            return null;
        }
        return array_intersect_key($attachment, array_flip(['resource_id', 'campaign_id', 'name', 'original_name', 'mime_type', 'size']));
    }
}