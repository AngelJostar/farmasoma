<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignResource;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CampaignResourceController extends Controller
{
    public function index(Request $request, Campaign $campaign)
    {
        $this->authorizeManager($request);
        return response()->json($this->catalog($campaign));
    }

    public function store(Request $request, Campaign $campaign)
    {
        $this->authorizeManager($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:1000'],
            'enabled' => ['required', 'boolean'], 'auto_send' => ['sometimes', 'boolean'], 'send_condition' => ['nullable', 'string', 'max:1000'], 'request_id' => ['sometimes', 'nullable', 'uuid'],
            'file' => ['required', 'file', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:'.CampaignResource::MAX_FILE_KB],
        ], ['file.mimetypes' => 'Selecciona un archivo PDF, JPG o PNG.', 'file.max' => 'El archivo no puede superar 10 MB.']);
        $file = $request->file('file');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $extension = strtolower($file->getClientOriginalExtension());
        $extensions = ['application/pdf' => ['pdf'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png']];
        if (! in_array($extension, $extensions[$mime] ?? [], true)
            || ($mime !== 'application/pdf' && @getimagesize($file->getRealPath()) === false)) {
            throw ValidationException::withMessages(['file' => 'El contenido del archivo debe corresponder a su extensión PDF, JPG o PNG.']);
        }
        $data['auto_send'] = (bool) ($data['auto_send'] ?? false);
        $data['send_condition'] = trim($data['send_condition'] ?? '');
        $this->validateSending($data['auto_send'], $data['send_condition'], $mime, (int) $file->getSize());
        $size = (int) $file->getSize();
        $checksum = hash_file('sha256', $file->getRealPath());
        $requestId = strtolower($data['request_id'] ?? (string) Str::uuid());
        $created = false;
        $path = null;
        try {
            $this->locked($request, $campaign, function (Campaign $current) use ($data, $file, $mime, $extension, $size, $checksum, $requestId, &$created, &$path, $request) {
                if ($existing = CampaignResource::withTrashed()->where('campaign_id', $current->id)->where('request_id', $requestId)->first()) {
                    abort_unless($existing->checksum === $checksum && $existing->name === trim($data['name'])
                        && $existing->auto_send === $data['auto_send'] && ($existing->send_condition ?? '') === $data['send_condition']
                        && ($existing->description ?? '') === trim($data['description'] ?? '') && $existing->enabled === (bool) $data['enabled'],
                        409, 'La referencia de carga ya se utilizó para otro archivo o contenido.');
                    return;
                }
                $this->checkCapacity($current, $size);
                $path = 'campaign-resources/'.$current->id.'/'.Str::uuid().'.'.$extension;
                $stored = Storage::disk('local')->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'private']);
                if ($stored !== $path) {
                    throw ValidationException::withMessages(['file' => 'No se pudo guardar el archivo. Vuelve a intentarlo.']);
                }
                CampaignResource::create([
                    'campaign_id' => $current->id, 'created_by' => $request->user()->id, 'request_id' => $requestId,
                    'name' => trim($data['name']), 'description' => trim($data['description'] ?? ''), 'enabled' => (bool) $data['enabled'],
                    'original_name' => $this->safeFilename($file->getClientOriginalName(), $extension),
                    'mime_type' => $mime, 'size' => $size, 'path' => $path,
                    'auto_send' => $data['auto_send'], 'send_condition' => $data['send_condition'],
                    'checksum' => $checksum,
                ]);
                $created = true;
            });
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
        return response()->json($this->catalog($campaign) + ['message' => 'Recurso guardado.'], $created ? 201 : 200);
    }

    public function update(Request $request, Campaign $campaign, CampaignResource $resource)
    {
        $this->authorizeManager($request);
        $this->assertScope($campaign, $resource);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'enabled' => ['sometimes', 'required', 'boolean'],
            'auto_send' => ['sometimes', 'required', 'boolean'],
            'send_condition' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $this->locked($request, $campaign, function (Campaign $current) use ($resource, $data) {
            $item = $this->lockResource($current, $resource);
            $changes = $data;
            if (array_key_exists('name', $changes)) { $changes['name'] = trim($changes['name']); }
            if (array_key_exists('description', $changes)) { $changes['description'] = trim($changes['description'] ?? ''); }
            if (array_key_exists('send_condition', $changes)) { $changes['send_condition'] = trim($changes['send_condition'] ?? ''); }
            $this->validateSending((bool) ($changes['auto_send'] ?? $item->auto_send), (string) ($changes['send_condition'] ?? $item->send_condition), $item->mime_type, (int) $item->size);
            $item->fill($changes);
            if ($item->isDirty()) {
                $item->save();

            }
        });
        return response()->json($this->catalog($campaign) + ['message' => 'Recurso actualizado.']);
    }

    public function destroy(Request $request, Campaign $campaign, CampaignResource $resource)
    {
        $this->authorizeManager($request);
        $this->assertScope($campaign, $resource);
        $this->locked($request, $campaign, function (Campaign $current) use ($resource) {
            $this->lockResource($current, $resource)->delete();

        });
        return response()->json($this->catalog($campaign) + ['message' => 'Recurso archivado. Puedes restaurarlo desde Archivados.']);
    }

    public function restore(Request $request, Campaign $campaign, CampaignResource $resource)
    {
        $this->authorizeManager($request);
        $this->assertScope($campaign, $resource);
        $this->locked($request, $campaign, function (Campaign $current) use ($resource) {
            $item = CampaignResource::withTrashed()->where('campaign_id', $current->id)->lockForUpdate()->findOrFail($resource->id);
            if ($item->trashed()) {
                $this->checkCapacity($current, 0);
                $item->restore();

            }
        });
        return response()->json($this->catalog($campaign) + ['message' => 'Recurso restaurado.']);
    }

    public function download(Request $request, Campaign $campaign, CampaignResource $resource)
    {
        $this->authorizeManager($request);
        $this->assertScope($campaign, $resource);
        abort_unless(preg_match('#^campaign-resources/'.$campaign->id.'/[a-f0-9-]{36}\.(pdf|jpg|jpeg|png)$#D', $resource->path), 404);
        abort_unless(Storage::disk('local')->exists($resource->path), 404);
        return Storage::disk('local')->download($resource->path, $resource->original_name, [
            'Content-Type' => $resource->mime_type, 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function validateSending(bool $autoSend, string $condition, string $mime, int $size): void
    {
        if (! $autoSend) { return; }
        if (trim($condition) === '') {
            throw ValidationException::withMessages(['send_condition' => 'Indica cuándo debe enviar este archivo la IA.']);
        }
        if (str_starts_with($mime, 'image/') && $size > 5 * 1024 * 1024) {
            throw ValidationException::withMessages(['auto_send' => 'Para enviarla por WhatsApp, la imagen no puede superar 5 MB.']);
        }
    }

    private function authorizeManager(Request $request): void
    {
        abort_unless($request->user()?->canManage(), 403);
    }

    private function assertScope(Campaign $campaign, CampaignResource $resource): void
    {
        abort_unless((int) $resource->campaign_id === (int) $campaign->id, 404);
    }

    private function locked(Request $request, Campaign $campaign, callable $callback): void
    {
        DB::transaction(function () use ($request, $campaign, $callback) {
            $company = Company::whereKey($campaign->company_id)->lockForUpdate()->firstOrFail();
            $current = Campaign::whereKey($campaign->id)->where('company_id', $company->id)->lockForUpdate()->firstOrFail();
            abort_unless($request->user()?->fresh()?->canManage(), 403);
            $callback($current);
        });
    }

    private function lockResource(Campaign $campaign, CampaignResource $resource): CampaignResource
    {
        return CampaignResource::where('campaign_id', $campaign->id)->lockForUpdate()->findOrFail($resource->id);
    }

    private function checkCapacity(Campaign $campaign, int $additionalBytes): void
    {
        if ($campaign->resources()->count() >= CampaignResource::MAX_FILES) {
            throw ValidationException::withMessages(['file' => 'Puedes conservar hasta 20 recursos sin archivar por campaña.']);
        }
        if (CampaignResource::withTrashed()->where('campaign_id', $campaign->id)->sum('size') + $additionalBytes > CampaignResource::MAX_TOTAL_KB * 1024) {
            throw ValidationException::withMessages(['file' => 'Los archivos de esta campaña alcanzaron el límite de 100 MB, incluidos los archivados.']);
        }
    }

    private function safeFilename(string $original, string $extension): string
    {
        $name = basename(str_replace('\\', '/', $original));
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $stem = trim(preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*%]/u', '_', $stem) ?? 'recurso', '. ');
        return mb_substr($stem === '' ? 'recurso' : $stem, 0, 170).'.'.$extension;
    }

    private function catalog(Campaign $campaign): array
    {
        return ['resources' => CampaignResource::withTrashed()->where('campaign_id', $campaign->id)->latest('id')->get()->map->presentation()->values(),
            'limits' => CampaignResource::limits()];
    }
}
