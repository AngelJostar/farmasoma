<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

class FacebookPageClient
{
    public const UNCERTAIN = 'Facebook no confirmó el resultado. Revisa la página en Facebook antes de crear otra publicación; este envío no se reintentará.';

    public const INVALID_TOKEN = 'Facebook rechazó el acceso. Renueva el token de la página y vuelve a verificar la conexión.';

    /** The returned Page token is for encrypted persistence only, never an HTTP response. */
    public function importSystemToken(string $pageId, #[SensitiveParameter] string $systemToken): array
    {
        if (! $this->validConfiguration($pageId, $systemToken)) {
            return $this->verificationFailure('Revisa el ID, el token del usuario del sistema y la versión de la API de Meta.');
        }

        try {
            $response = $this->request($systemToken)->get($this->baseUrl().'/'.$pageId, [
                'fields' => 'id,name,access_token',
            ] + $this->proof($systemToken));
            $data = $response->json();
            if (! $response->successful() || ! is_array($data) || isset($data['error'])) {
                return $this->verificationFailure('Facebook no permitió obtener el token de esta página. Revisa el acceso del usuario del sistema y sus permisos.', $this->isInvalidToken($data));
            }
            if (! is_string($data['id'] ?? null) || $data['id'] !== $pageId
                || ! is_string($data['access_token'] ?? null) || strlen($data['access_token']) > 8192
                || ! preg_match('/\A[A-Za-z0-9._~+\/-]+={0,2}\z/', $data['access_token'])) {
                return $this->verificationFailure('Facebook no devolvió un token válido para la página indicada. Revisa su ID y el acceso del usuario del sistema.');
            }

            // Even if Meta returns the input token unchanged, /me must identify this Page.
            $verified = $this->verify($pageId, $data['access_token']);

            return $verified['ok'] ? $verified + ['page_access_token' => $data['access_token']] : $verified;
        } catch (Throwable) {
            return $this->verificationFailure('No fue posible obtener el token de página desde Facebook. Vuelve a verificar la conexión.');
        }
    }

    /** Verify the token identifies the requested Page, without claiming publishing permissions. */
    public function verify(string $pageId, #[SensitiveParameter] string $token): array
    {
        if (! $this->validConfiguration($pageId, $token)) {
            return $this->verificationFailure('Revisa el ID, el token de la página y la versión de la API de Meta.');
        }

        try {
            $response = $this->request($token)->get($this->baseUrl().'/me', [
                'fields' => 'id,name,category',
            ] + $this->proof($token));
            $data = $response->json();
            if (! $response->successful() || ! is_array($data) || isset($data['error'])) {
                return $this->verificationFailure($this->isInvalidToken($data)
                    ? self::INVALID_TOKEN
                    : 'No se pudo verificar la página con Facebook. Revisa el acceso y vuelve a verificar.', $this->isInvalidToken($data));
            }
            if (! is_string($data['id'] ?? null) || $data['id'] !== $pageId
                || ! is_string($data['name'] ?? null) || trim($data['name']) === '' || mb_strlen($data['name']) > 255
                || ! is_string($data['category'] ?? null) || trim($data['category']) === '') {
                return $this->verificationFailure('El token debe pertenecer exactamente a la página indicada. Usa un token de página, no de usuario.');
            }

            return ['ok' => true, 'page_name' => trim($data['name']), 'error' => null, 'invalid_token' => false];
        } catch (Throwable) {
            // Provider exceptions can contain credentials or response bodies. Never report or persist them.
            return $this->verificationFailure('No fue posible comunicarse con Facebook. Vuelve a verificar la conexión.');
        }
    }

    /** One attempt only: an ambiguous result must never trigger an automatic retry. */
    public function publish(string $pageId, #[SensitiveParameter] string $token, string $message, ?string $link): array
    {
        if (! $this->validConfiguration($pageId, $token)) {
            return $this->publicationFailure('failed', 'La conexión de Facebook no está lista. Verifica la configuración.');
        }

        $payload = ['message' => $message, 'published' => true] + $this->proof($token);
        if ($link !== null && $link !== '') {
            $payload['link'] = $link;
        }

        try {
            $response = $this->request($token)->asForm()->post($this->baseUrl().'/'.$pageId.'/feed', $payload);
            $data = $response->json();
            $invalidToken = $this->isInvalidToken($data);
            if ($response->successful() && is_array($data) && ! isset($data['error'])
                && is_string($data['id'] ?? null) && preg_match('/^'.preg_quote($pageId, '/').'_[0-9]{1,40}$/D', $data['id'])) {
                return ['status' => 'published', 'post_id' => $data['id'], 'error' => null, 'invalid_token' => false];
            }
            if ($response->clientError() && is_array($data) && is_array($data['error'] ?? null)
                && (is_int($data['error']['code'] ?? null)
                    || (is_string($data['error']['code'] ?? null) && ctype_digit($data['error']['code'])))) {
                return $this->publicationFailure('failed', $invalidToken ? self::INVALID_TOKEN
                    : 'Facebook rechazó la publicación. Revisa los permisos y el contenido antes de crear un nuevo borrador.', $invalidToken);
            }

            return $this->publicationFailure('uncertain', self::UNCERTAIN, $invalidToken);
        } catch (Throwable) {
            return $this->publicationFailure('uncertain', self::UNCERTAIN);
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

    private function validConfiguration(string $pageId, #[SensitiveParameter] string $token): bool
    {
        return (bool) preg_match('/^[0-9]{1,40}$/D', $pageId)
            && $token !== '' && strlen($token) <= 8192 && ! preg_match('/[\s\x00-\x1f\x7f]/', $token)
            && (bool) preg_match('/^v[0-9]{1,3}\.0$/D', (string) config('facebook.api_version'));
    }

    private function proof(#[SensitiveParameter] string $token): array
    {
        $secret = config('whatsapp.app_secret');

        return is_string($secret) && $secret !== '' ? ['appsecret_proof' => hash_hmac('sha256', $token, $secret)] : [];
    }

    private function isInvalidToken(mixed $data): bool
    {
        return is_array($data) && is_array($data['error'] ?? null) && in_array($data['error']['code'] ?? null, [190, '190'], true);
    }

    private function verificationFailure(string $error, bool $invalidToken = false): array
    {
        return ['ok' => false, 'page_name' => null, 'error' => $error, 'invalid_token' => $invalidToken];
    }

    private function publicationFailure(string $status, string $error, bool $invalidToken = false): array
    {
        return ['status' => $status, 'post_id' => null, 'error' => $error, 'invalid_token' => $invalidToken];
    }
}
