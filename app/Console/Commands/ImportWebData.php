<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Models\WorkspaceSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportWebData extends Command
{
    protected $signature = 'farmasoma:import {source : Absolute path to the original web project}';

    protected $description = 'Importa una vez los datos de la web a tablas Laravel, sin copiar el servidor ni los JSON al proyecto.';

    private array $maps = [];

    private array $credentials = [];

    private function map(string $collection, $key)
    {
        return $key === null || $key === '' ? null : ($this->maps[$collection][(string) $key] ?? null);
    }

    private function record(string $model, string $collection, array $row, array $values)
    {
        $key = (string) $row['id'];
        $existing = $model::where('source_key', $key)->first();
        if (! $existing) {
            $values['source_key'] = $key;
            foreach (['created_at', 'updated_at'] as $field) {
                if (filled($row[$field] ?? null)) {
                    $values[$field] = Carbon::parse($row[$field]);
                }
            }
            $existing = $model::create($values);
        }
        $this->maps[$collection][$key] = $existing->id;

        return $existing;
    }

    public function handle(): int
    {
        $path = rtrim($this->argument('source'), '/\\').DIRECTORY_SEPARATOR.'data'.DIRECTORY_SEPARATOR;
        if (! is_file($path.'users.json') || ! is_file($path.'marketing-state.json')) {
            $this->error('No se encontraron los archivos de datos del proyecto fuente.');

            return self::FAILURE;
        }
        $users = json_decode(file_get_contents($path.'users.json'), true, 512, JSON_THROW_ON_ERROR);
        $state = json_decode(file_get_contents($path.'marketing-state.json'), true, 512, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($users, $state) {
            foreach ($users as $row) {
                $username = Str::lower($row['username']);
                $user = User::where('source_key', (string) $row['id'])->orWhere('username', $username)->first();
                if (! $user) {
                    $password = Str::password(18);
                    $user = User::create(['source_key' => (string) $row['id'], 'username' => $username, 'name' => $row['name'] ?? $username, 'email' => $row['email'] ?? $username.'@farmasoma.local', 'role' => $row['role'] ?? 'viewer', 'active' => $row['active'] ?? true, 'password' => $password]);
                    $this->credentials[] = [$username, $password];
                }
                $this->maps['users'][(string) $row['id']] = $user->id;
            }
            foreach ($state['companies'] ?? [] as $row) {
                $values = Arr::only($row, ['name', 'slug', 'industry', 'legal_name', 'contact_name', 'contact_email', 'contact_phone', 'email', 'phone', 'website', 'address', 'notes', 'status', 'is_favorite', 'channels', 'color', 'logo_url']);
                $values['slug'] = $values['slug'] ?? Str::slug($row['name']);
                $this->record(Company::class, 'companies', $row, $values);
            }
            foreach ($state['campaigns'] ?? [] as $row) {
                $values = Arr::only($row, ['name', 'channel', 'channels', 'social_networks', 'meta_ad_ids', 'source', 'status', 'objective', 'start_date', 'end_date', 'budget', 'description', 'tags']);
                $values['company_id'] = $this->map('companies', $row['company_id']);
                $this->record(Campaign::class, 'campaigns', $row, $values);
            }
            foreach ($state['leads'] ?? [] as $row) {
                $values = Arr::only($row, ['name', 'email', 'phone', 'wa_id', 'provider', 'referral', 'attribution', 'status', 'source', 'notes', 'value', 'tags']);
                $values['status'] = ($values['status'] ?? null) === 'converted' ? 'convertido' : ($values['status'] ?? 'nuevo');
                $values['company_id'] = $this->map('companies', $row['company_id']);
                $values['campaign_id'] = $this->map('campaigns', $row['campaign_id'] ?? null);
                $values['assigned_to'] = $this->map('users', $row['assigned_to'] ?? null);
                $this->record(Lead::class, 'leads', $row, $values);
            }
            foreach ($state['conversations'] ?? [] as $row) {
                $values = Arr::only($row, ['contact_name', 'wa_id', 'phone_number_id', 'channel', 'source', 'referral', 'attribution', 'status', 'last_message', 'unread_count', 'notes']);
                if (filled($row['last_message_at'] ?? null)) {
                    $values['last_message_at'] = Carbon::parse($row['last_message_at']);
                }
                $values['company_id'] = $this->map('companies', $row['company_id']);
                $values['campaign_id'] = $this->map('campaigns', $row['campaign_id'] ?? null);
                $values['lead_id'] = $this->map('leads', $row['lead_id'] ?? null);
                $values['assigned_to'] = $this->map('users', $row['assigned_to'] ?? $row['assigned_user_id'] ?? null);
                $conversation = $this->record(Conversation::class, 'conversations', $row, $values);
                foreach ($row['messages'] ?? [] as $i => $message) {
                    $message['id'] = $message['id'] ?? $row['id'].'-message-'.$i;
                    $values = Arr::only($message, ['direction', 'body', 'metadata', 'referral', 'attribution']);
                    $values['body'] = $values['body'] ?? $message['text'] ?? '';
                    $values['type'] = $message['type'] ?? $message['message_type'] ?? 'text';
                    foreach (['sent_at', 'received_at'] as $field) {
                        if (filled($message[$field] ?? null)) {
                            $values[$field] = Carbon::parse($message[$field]);
                        }
                    }
                    $values['conversation_id'] = $conversation->id;
                    $values['campaign_id'] = $this->map('campaigns', $message['campaign_id'] ?? null);
                    $values['provider_id'] = $message['external_id'] ?? ((($message['provider'] ?? null) === 'whatsapp') ? (string) $message['id'] : null);
                    $this->record(Message::class, 'messages', $message, $values);
                }
            }
            foreach ($state['activity'] ?? [] as $row) {
                $values = ['type' => $row['type'] ?? 'import', 'description' => $row['description'] ?? $row['message'] ?? $row['title'] ?? 'Actividad importada', 'company_id' => $this->map('companies', $row['company_id'] ?? null), 'campaign_id' => $this->map('campaigns', $row['campaign_id'] ?? null), 'user_id' => $this->map('users', $row['user_id'] ?? null), 'metadata' => $row];
                $this->record(Activity::class, 'activities', $row, $values);
            }
            WorkspaceSetting::firstOrCreate(['key' => 'preferences'], ['value' => array_merge(['workspace_name' => 'Central de marketing', 'timezone' => 'America/Mexico_City'], $state['settings'] ?? [])]);
            foreach ($state['_whatsapp']['processedIds'] ?? [] as $id) {
                DB::table('whatsapp_receipts')->insertOrIgnore(['message_id' => hash('sha256', $id), 'received_at' => now()]);
            }
        });
        $this->info('Importación completada. Repetir el comando no duplica ni reemplaza registros ya importados.');
        if ($this->credentials) {
            $this->warn('Las contraseñas scrypt no se trasladan. Estas cuentas nuevas usan contraseñas Laravel; guarda estos accesos:');
            $this->table(['Usuario', 'Contraseña temporal'], $this->credentials);
        }
        foreach (['companies', 'campaigns', 'leads', 'conversations', 'messages', 'activities'] as $key) {
            $this->line($key.': '.count($this->maps[$key] ?? []));
        }

        return self::SUCCESS;
    }
}
