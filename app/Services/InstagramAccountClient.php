<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

class InstagramAccountClient
{
    public const ACCESS_ERROR = 'Meta no permitió verificar Instagram. Revisa que sea una cuenta profesional vinculada a esta página y que el token tenga los permisos de Instagram y de lectura de la página.';

    public function verify(string $pageId, #[SensitiveParameter] string $token): array
    {
        if (! $this->validId($pageId) || $token === '' || strlen($token) > 8192
            || preg_match('/[\s\x00-\x1f\x7f]/', $token)
            || ! preg_match('/^v[0-9]{1,3}\.0$/D', (string) config('facebook.api_version'))) {
            return $this->failure('Revisa la conexión de Facebook y el token para verificar Instagram.');
        }

        try {
            $response = $this->request($token)->get($this->baseUrl().'/'.$pageId, [
                'fields' => 'id,instagram_business_account',
            ] + $this->proof($token));
            $data = $response->json();
            if (! $response->successful() || ! is_array($data) || isset($data['error'])) {
                return $this->failure(self::ACCESS_ERROR, $this->invalidToken($data));
            }
            if (! is_string($data['id'] ?? null) || $data['id'] !== $pageId) {
                return $this->failure('Meta devolvió otra página. Verifica la conexión de Facebook antes de conectar Instagram.');
            }
            $instagramId = data_get($data, 'instagram_business_account.id');
            if (! is_string($instagramId) || ! $this->validId($instagramId)) {
                return $this->failure('Meta no devolvió una cuenta de Instagram vinculada. Vincula una cuenta profesional a esta página y revisa los permisos del token.');
            }

            $response = $this->request($token)->get($this->baseUrl().'/'.$instagramId, [
                'fields' => 'id,username,name',
            ] + $this->proof($token));
            $data = $response->json();
            if (! $response->successful() || ! is_array($data) || isset($data['error'])) {
                return $this->failure(self::ACCESS_ERROR, $this->invalidToken($data));
            }
            if (! is_string($data['id'] ?? null) || $data['id'] !== $instagramId
                || ! is_string($data['username'] ?? null) || ! preg_match('/^[A-Za-z0-9._]{1,30}$/D', $data['username'])
                || (isset($data['name']) && (! is_string($data['name']) || mb_strlen($data['name']) > 255))) {
                return $this->failure('Meta no confirmó la identidad de la cuenta de Instagram vinculada. Revisa la cuenta y vuelve a verificar.');
            }

            return ['ok' => true, 'instagram_user_id' => $instagramId, 'username' => $data['username'],
                'name' => isset($data['name']) && trim($data['name']) !== '' ? trim($data['name']) : null,
                'error' => null, 'invalid_token' => false];
        } catch (Throwable) {
            // Exceptions and provider error bodies may contain credentials. Never expose or persist them.
            return $this->failure('No fue posible comunicarse con Meta para verificar Instagram. Intenta verificar de nuevo.');
        }
    }

    private function request(#[SensitiveParameter] string $token): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(20)
            ->withOptions(['allow_redirects' => false]);
    }

    private function baseUrl(): string
    {
        return 'https://graph.facebook.com/'.config('facebook.api_version');
    }

    private function validId(string $id): bool
    {
        return (bool) preg_match('/^[0-9]{1,40}$/D', $id);
    }

    private function proof(#[SensitiveParameter] string $token): array
    {
        $secret = config('whatsapp.app_secret');

        return is_string($secret) && $secret !== '' ? ['appsecret_proof' => hash_hmac('sha256', $token, $secret)] : [];
    }

    private function invalidToken(mixed $data): bool
    {
        return is_array($data) && is_array($data['error'] ?? null) && in_array($data['error']['code'] ?? null, [190, '190'], true);
    }

    private function failure(string $error, bool $invalidToken = false): array
    {
        return ['ok' => false, 'instagram_user_id' => null, 'username' => null, 'name' => null,
            'error' => $error, 'invalid_token' => $invalidToken];
    }
}
