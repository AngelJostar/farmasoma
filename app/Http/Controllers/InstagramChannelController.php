<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FacebookConnection;
use App\Models\InstagramConnection;
use App\Models\WorkspaceSetting;
use App\Services\FacebookPageClient;
use App\Services\InstagramAccountClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class InstagramChannelController extends Controller
{
    public function show(Request $request, Company $company)
    {
        $this->authorizeManager($request);
        $scope = ['company_id' => $company->id, 'campaign_id' => 'all'];
        $request->session()->put($scope);
        $connection = InstagramConnection::where('company_id', $company->id)->first([
            'id', 'company_id', 'facebook_connection_id', 'page_id', 'instagram_user_id', 'username', 'name',
            'status', 'verified_at', 'last_error', 'created_at', 'updated_at',
        ]);
        $facebookConnection = FacebookConnection::where('company_id', $company->id)
            ->first(['id', 'company_id', 'page_id', 'page_name', 'status', 'verified_at']);
        $bindingIsCurrent = $connection && $facebookConnection && $facebookConnection->status === 'connected'
            && $facebookConnection->verified_at && $connection->facebook_connection_id === $facebookConnection->id
            && $connection->page_id === $facebookConnection->page_id;

        return view('marketing.instagram-channel', compact('company', 'scope', 'connection', 'facebookConnection', 'bindingIsCurrent') + [
            'companies' => Company::withCount(['campaigns', 'leads', 'conversations'])->orderBy('name')->get(),
            'campaigns' => $company->campaigns()->orderBy('name')->get(), 'campaign' => null,
            'preferences' => WorkspaceSetting::preferences(), 'canManage' => true,
        ]);
    }

    public function connect(Request $request, Company $company, FacebookPageClient $facebookClient, InstagramAccountClient $client)
    {
        $this->authorizeManager($request);
        $this->assertActive($company);
        $data = $request->validate([
            'credential_type' => ['sometimes', 'required', 'string', 'in:stored,system,page'],
            'meta_access_token' => ['required_if:credential_type,system,page', 'nullable', 'string', 'max:8192', 'not_regex:/[\s\x00-\x1f\x7f]/'],
        ]);
        $facebook = $this->readyFacebook($company);
        $facebookSnapshot = $this->facebookSnapshot($facebook);
        $existing = InstagramConnection::where('company_id', $company->id)->first();
        $instagramSnapshot = $this->instagramSnapshot($existing);
        $type = $data['credential_type'] ?? 'stored';
        $pageToken = $type === 'stored' ? $this->token($facebook) : $data['meta_access_token'];
        unset($data['meta_access_token']);

        if ($type !== 'stored') {
            $pageResult = $type === 'system' ? $facebookClient->importSystemToken($facebook->page_id, $pageToken)
                : $facebookClient->verify($facebook->page_id, $pageToken);
            if ($type === 'system') {
                $pageToken = $pageResult['page_access_token'] ?? '';
                unset($pageResult['page_access_token']);
            }
            if (! $pageResult['ok']) {
                throw ValidationException::withMessages(['meta_access_token' => $pageResult['error']]);
            }
        }
        $result = $client->verify($facebook->page_id, $pageToken);
        if (! $result['ok']) {
            throw ValidationException::withMessages(['connection' => $result['error']]);
        }
        if ($existing && $existing->instagram_user_id !== $result['instagram_user_id']) {
            throw ValidationException::withMessages(['connection' => 'La página está vinculada a otra cuenta de Instagram. Revisa la vinculación en Meta; la cuenta guardada no se ha reemplazado.']);
        }

        DB::transaction(function () use ($company, $facebookSnapshot, $instagramSnapshot, $result, $pageToken) {
            $current = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $this->assertActive($current);
            $facebook = $this->unchangedFacebook($current, $facebookSnapshot);
            $this->unchangedInstagram($current, $instagramSnapshot);
            InstagramConnection::updateOrCreate(['company_id' => $current->id], [
                'facebook_connection_id' => $facebook->id, 'page_id' => $facebook->page_id,
                'instagram_user_id' => $result['instagram_user_id'], 'username' => $result['username'], 'name' => $result['name'],
                'page_access_token' => $pageToken, 'status' => 'connected', 'verified_at' => now(), 'last_error' => null,
            ]);
            $this->syncPublicMetadata($current, $result);
        });

        return $this->redirect($company)->with('status', 'Cuenta de Instagram verificada y conexión guardada.');
    }

    public function verify(Request $request, Company $company, InstagramAccountClient $client)
    {
        $this->authorizeManager($request);
        $this->assertActive($company);
        $facebook = $this->readyFacebook($company);
        $connection = InstagramConnection::where('company_id', $company->id)->firstOrFail();
        $facebookSnapshot = $this->facebookSnapshot($facebook);
        $instagramSnapshot = $this->instagramSnapshot($connection);
        if ($connection->facebook_connection_id !== $facebook->id || $connection->page_id !== $facebook->page_id) {
            $result = ['ok' => false, 'error' => 'La página de Facebook cambió. Actualiza la conexión de Instagram desde la página actual.'];
        } else {
            $result = $client->verify($connection->page_id, $this->token($connection));
            if ($result['ok'] && $result['instagram_user_id'] !== $connection->instagram_user_id) {
                $result = ['ok' => false, 'error' => 'Meta vinculó otra cuenta de Instagram a esta página. Revisa la vinculación; la cuenta guardada no se ha reemplazado.'];
            }
        }

        DB::transaction(function () use ($company, $facebookSnapshot, $instagramSnapshot, $result) {
            $current = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $this->assertActive($current);
            $this->unchangedFacebook($current, $facebookSnapshot);
            $saved = $this->unchangedInstagram($current, $instagramSnapshot);
            $saved->update($result['ok'] ? [
                'username' => $result['username'], 'name' => $result['name'],
                'status' => 'connected', 'verified_at' => now(), 'last_error' => null,
            ] : ['status' => 'needs_attention', 'last_error' => $result['error']]);
            if ($result['ok']) {
                $this->syncPublicMetadata($current, $result);
            }
        });

        return $result['ok'] ? $this->redirect($company)->with('status', 'Meta confirmó la identidad de la cuenta de Instagram vinculada.')
            : $this->redirect($company)->withErrors(['connection' => $result['error']]);
    }

    private function authorizeManager(Request $request): void
    {
        abort_unless($request->user()?->canManage(), 403);
    }

    private function assertActive(Company $company): void
    {
        abort_unless($company->status === 'active', 409, 'Activa la empresa antes de modificar su conexión.');
    }

    private function readyFacebook(Company $company): FacebookConnection
    {
        $facebook = FacebookConnection::where('company_id', $company->id)->first();
        if (! $facebook || $facebook->status !== 'connected' || ! $facebook->verified_at) {
            throw ValidationException::withMessages(['connection' => 'Conecta y verifica primero la página de Facebook de esta empresa.']);
        }

        return $facebook;
    }

    private function facebookSnapshot(FacebookConnection $connection): array
    {
        return array_intersect_key($connection->getRawOriginal(), array_flip([
            'id', 'company_id', 'page_id', 'page_access_token', 'status', 'verified_at', 'updated_at',
        ]));
    }

    private function instagramSnapshot(?InstagramConnection $connection): ?array
    {
        return $connection ? array_intersect_key($connection->getRawOriginal(), array_flip([
            'id', 'company_id', 'facebook_connection_id', 'page_id', 'instagram_user_id', 'username', 'name',
            'page_access_token', 'status', 'verified_at', 'last_error', 'updated_at',
        ])) : null;
    }

    private function unchangedFacebook(Company $company, array $snapshot): FacebookConnection
    {
        $current = FacebookConnection::where('company_id', $company->id)->lockForUpdate()->first();
        abort_unless($current && $this->facebookSnapshot($current) === $snapshot, 409,
            'La conexión de Facebook cambió durante la verificación. Verifica Instagram de nuevo.');

        return $current;
    }

    private function unchangedInstagram(Company $company, ?array $snapshot): ?InstagramConnection
    {
        $current = InstagramConnection::where('company_id', $company->id)->lockForUpdate()->first();
        abort_unless($this->instagramSnapshot($current) === $snapshot, 409,
            'La conexión de Instagram cambió durante la verificación. Verifica de nuevo.');

        return $current;
    }

    private function token(FacebookConnection|InstagramConnection $connection): string
    {
        try {
            return (string) $connection->page_access_token;
        } catch (Throwable) {
            return '';
        }
    }

    private function syncPublicMetadata(Company $company, array $result): void
    {
        $channels = $company->channels ?? [];
        $channels['instagram'] = ['account_name' => $result['name'] ?: '@'.$result['username'],
            'account_identifier' => $result['instagram_user_id'],
            'profile_url' => 'https://www.instagram.com/'.$result['username'].'/', 'network' => 'Instagram'];
        $company->update(['channels' => $channels]);
    }

    private function redirect(Company $company)
    {
        return redirect()->route('marketing.instagram.show', [
            'company' => $company->id, 'company_id' => $company->id, 'campaign_id' => 'all',
        ]);
    }
}
