<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FacebookConnection;
use App\Models\FacebookPublication;
use App\Models\WorkspaceSetting;
use App\Services\FacebookPageClient;
use App\Support\Marketing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class FacebookChannelController extends Controller
{
    public function show(Request $request, Company $company)
    {
        $this->authorizeManager($request);
        $scope = ['company_id' => $company->id, 'campaign_id' => 'all'];
        $request->session()->put($scope);
        // Do not even load the encrypted secret into the view's model.
        $connection = FacebookConnection::where('company_id', $company->id)
            ->first(['id', 'company_id', 'page_id', 'page_name', 'status', 'verified_at', 'last_error', 'created_at', 'updated_at']);
        $publications = FacebookPublication::where('company_id', $company->id)->latest('id')->limit(20)->get();

        return view('marketing.facebook-channel', compact('company', 'scope', 'connection', 'publications') + [
            'companies' => Company::withCount(['campaigns', 'leads', 'conversations'])->orderBy('name')->get(),
            'campaigns' => $company->campaigns()->orderBy('name')->get(),
            'campaign' => null,
            'preferences' => WorkspaceSetting::preferences(),
            'canManage' => true,
        ]);
    }

    public function connect(Request $request, Company $company, FacebookPageClient $client)
    {
        $this->authorizeManager($request);
        $this->assertActive($company);
        $data = $request->validate([
            'page_id' => ['required', 'string', 'regex:/^[0-9]{1,40}$/D'],
            'meta_access_token' => ['required', 'string', 'max:8192', 'not_regex:/[\s\x00-\x1f\x7f]/'],
            'credential_type' => ['sometimes', 'required', 'string', 'in:page,system'],
        ]);
        // Verify before replacing anything: rejected credentials never erase a working connection.
        $pageToken = $data['meta_access_token'];
        unset($data['meta_access_token']);
        if (($data['credential_type'] ?? 'page') === 'system') {
            $result = $client->importSystemToken($data['page_id'], $pageToken);
            $pageToken = $result['page_access_token'] ?? '';
            unset($result['page_access_token']);
        } else {
            $result = $client->verify($data['page_id'], $pageToken);
        }
        if (! $result['ok']) {
            throw ValidationException::withMessages(['meta_access_token' => $result['error']]);
        }

        DB::transaction(function () use ($company, $data, $result, $pageToken) {
            $current = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $this->assertActive($current);
            $this->assertNoPublicationInFlight($current);
            FacebookConnection::updateOrCreate(['company_id' => $current->id], [
                'page_id' => $data['page_id'], 'page_name' => $result['page_name'],
                'page_access_token' => $pageToken, 'status' => 'connected',
                'verified_at' => now(), 'last_error' => null,
            ]);
            $this->syncPublicMetadata($current, $data['page_id'], $result['page_name']);
        });

        return $this->redirect($company)->with('status', 'Página verificada y conexión guardada. Ya puedes preparar un borrador.');
    }

    public function verify(Request $request, Company $company, FacebookPageClient $client)
    {
        $this->authorizeManager($request);
        $this->assertActive($company);
        $connection = FacebookConnection::where('company_id', $company->id)->firstOrFail();
        $ciphertext = $connection->getRawOriginal('page_access_token');
        $result = $client->verify($connection->page_id, $this->token($connection));

        DB::transaction(function () use ($company, $connection, $ciphertext, $result) {
            $current = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $this->assertActive($current);
            $this->assertNoPublicationInFlight($current);
            $saved = FacebookConnection::where('company_id', $current->id)->lockForUpdate()->firstOrFail();
            abort_unless($saved->id === $connection->id && $saved->page_id === $connection->page_id
                && $saved->getRawOriginal('page_access_token') === $ciphertext,
                409, 'La conexión cambió durante la verificación. Verifica de nuevo.');
            $saved->update($result['ok'] ? [
                'page_name' => $result['page_name'], 'status' => 'connected', 'verified_at' => now(), 'last_error' => null,
            ] : ['status' => 'needs_attention', 'last_error' => $result['error']]);
            if ($result['ok']) {
                $this->syncPublicMetadata($current, $saved->page_id, $result['page_name']);
            }
        });

        return $result['ok']
            ? $this->redirect($company)->with('status', 'Facebook confirmó la identidad de la página.')
            : $this->redirect($company)->withErrors(['connection' => $result['error']]);
    }

    public function draft(Request $request, Company $company)
    {
        $this->authorizeManager($request);
        $this->assertActive($company);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'link' => ['nullable', 'string', 'max:2000', 'url:http,https', function ($attribute, $value, $fail) {
                if (Marketing::safeUrl($value) === null) {
                    $fail('Escribe un enlace HTTP o HTTPS sin usuario ni contraseña.');
                }
            }],
        ]);
        $message = trim($data['message']);
        if ($message === '') {
            throw ValidationException::withMessages(['message' => 'Escribe el texto de la publicación.']);
        }

        $publication = DB::transaction(function () use ($company, $request, $data, $message) {
            $current = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $this->assertActive($current);
            $connection = $this->readyConnection($current);

            return FacebookPublication::create([
                'company_id' => $current->id, 'facebook_connection_id' => $connection->id,
                'page_id' => $connection->page_id, 'created_by' => $request->user()->id,
                'message' => $message, 'link' => $data['link'] ?? null, 'status' => 'draft',
            ]);
        });

        return $this->redirect($company)->withFragment('publication-'.$publication->id)
            ->with('status', 'Borrador guardado. Revisa el contenido y confirma cuando quieras publicarlo.');
    }

    public function publish(Request $request, Company $company, FacebookPublication $publication, FacebookPageClient $client)
    {
        $this->authorizeManager($request);
        abort_unless((int) $publication->company_id === (int) $company->id, 404);
        $this->assertActive($company);
        $request->validate(['confirmed' => ['required', 'accepted']]);

        [$reserved, $connection] = DB::transaction(function () use ($company, $publication, $request) {
            $current = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $this->assertActive($current);
            $saved = FacebookPublication::where('company_id', $current->id)->lockForUpdate()->findOrFail($publication->id);
            abort_unless($saved->status === 'draft', 409, 'Este borrador ya se envió o tiene un resultado pendiente de revisar. No se volverá a enviar.');
            $connection = $this->readyConnection($current);
            abort_unless((int) $saved->facebook_connection_id === (int) $connection->id && $saved->page_id === $connection->page_id,
                409, 'La página conectada cambió. Crea un nuevo borrador para la página actual.');
            $claimed = FacebookPublication::whereKey($saved->id)->where('status', 'draft')->update([
                'status' => 'publishing', 'published_by' => $request->user()->id, 'last_error' => null, 'updated_at' => now(),
            ]);
            abort_unless($claimed === 1, 409, 'Este borrador ya está en proceso de envío.');

            return [$saved, $connection];
        });

        // No database lock is held during the network request. Connection replacements are
        // blocked while this reservation is publishing, and HTTP retries are disabled.
        $result = $client->publish($reserved->page_id, $this->token($connection), $reserved->message, $reserved->link);

        DB::transaction(function () use ($company, $reserved, $connection, $result) {
            Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            FacebookPublication::whereKey($reserved->id)->where('status', 'publishing')->update([
                'status' => $result['status'], 'provider_post_id' => $result['post_id'],
                'published_at' => $result['status'] === 'published' ? now() : null,
                'last_error' => $result['error'], 'updated_at' => now(),
            ]);
            if ($result['invalid_token']) {
                FacebookConnection::whereKey($connection->id)->where('page_id', $connection->page_id)->update([
                    'status' => 'needs_attention', 'last_error' => FacebookPageClient::INVALID_TOKEN, 'updated_at' => now(),
                ]);
            }
        });

        return $result['status'] === 'published'
            ? $this->redirect($company)->with('status', 'Publicación confirmada por Facebook.')
            : $this->redirect($company)->withErrors(['publication' => $result['error']]);
    }

    private function authorizeManager(Request $request): void
    {
        abort_unless($request->user()?->canManage(), 403);
    }

    private function assertActive(Company $company): void
    {
        abort_unless($company->status === 'active', 409, 'Activa la empresa antes de modificar su conexión o publicar.');
    }

    private function assertNoPublicationInFlight(Company $company): void
    {
        abort_if(FacebookPublication::where('company_id', $company->id)->where('status', 'publishing')->exists(),
            409, 'Hay una publicación en proceso. Espera su resultado antes de cambiar la conexión.');
    }

    private function readyConnection(Company $company): FacebookConnection
    {
        $connection = FacebookConnection::where('company_id', $company->id)->lockForUpdate()->first();
        if (! $connection || $connection->status !== 'connected' || ! $connection->verified_at) {
            throw ValidationException::withMessages(['connection' => 'Conecta y verifica la página de Facebook de esta empresa.']);
        }

        return $connection;
    }

    private function token(FacebookConnection $connection): string
    {
        try {
            return (string) $connection->page_access_token;
        } catch (Throwable) {
            return '';
        }
    }

    private function syncPublicMetadata(Company $company, string $pageId, string $pageName): void
    {
        $channels = $company->channels ?? [];
        $channels['facebook'] = [
            'account_name' => $pageName, 'account_identifier' => $pageId,
            'profile_url' => 'https://www.facebook.com/'.$pageId, 'network' => 'Facebook',
        ];
        $company->update(['channels' => $channels]);
    }

    private function redirect(Company $company)
    {
        return redirect()->route('marketing.facebook.show', [
            'company' => $company->id, 'company_id' => $company->id, 'campaign_id' => 'all',
        ]);
    }
}
