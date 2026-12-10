<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\User;
use App\Models\WorkspaceSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SasIncrementalMigrationTest extends TestCase
{
    private const CONNECTION = 'sas_incremental_test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.'.self::CONNECTION => [
            'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
            'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        DB::setDefaultConnection(self::CONNECTION);
    }

    protected function tearDown(): void
    {
        DB::purge(self::CONNECTION);
        parent::tearDown();
    }

    public function test_sas_upgrade_preserves_existing_marketing_records_credentials_and_configuration(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $files = collect(glob(database_path('migrations/*.php')))->sort()->values();
        $legacy = $files->filter(fn (string $file) => basename($file) < '2026_12_10')->values()->all();
        $sas = $files->filter(fn (string $file) => str_starts_with(basename($file), '2026_12_10_'))->values()->all();
        $this->assertCount(12, $legacy);
        $this->assertCount(59, $sas);

        $this->migrateFiles($legacy);
        $this->assertDatabaseCount('migrations', count($legacy), self::CONNECTION);
        $this->assertFalse(Schema::hasTable('purchase_orders'));
        $this->assertFalse(Schema::hasColumn('users', 'menu_permissions'));

        $password = 'MigrationTestPassword!2026';
        $users = [];
        foreach (['superadmin', 'admin', 'asesor', 'viewer'] as $role) {
            $users[$role] = User::create([
                'name' => 'Cuenta '.$role, 'username' => 'migration-'.$role,
                'email' => $role.'@migration.example.test', 'password' => $password,
                'role' => $role, 'active' => $role !== 'viewer', 'source_key' => 'legacy-'.$role,
            ]);
        }

        $settings = ['enabled' => true, 'attention_mode' => 'automatic', 'name' => 'Asistente de campaña',
            'instructions' => "Conserva acentos: acción, información.\nAtiende la consulta.",
            'knowledge' => 'Horario de atención: 09:00–18:00.',
            'questions' => [['id' => 'orientacion', 'body' => '¿Qué necesitas?', 'enabled' => true,
                'buttons' => [['id' => 'asesor', 'title' => 'Hablar con asesor', 'action' => 'handoff']]]]];
        $company = Company::create([
            'source_key' => 'legacy-company', 'slug' => 'farmasoma-preserved', 'name' => 'Farmasoma conservación',
            'status' => 'active', 'address' => 'Calle Prueba 123, México', 'notes' => "Notas originales\nSegunda línea",
            'is_favorite' => true, 'channels' => ['whatsapp' => ['enabled' => true, 'account' => 'receiver-test']],
            'ai_settings' => $settings,
        ]);
        $campaign = Campaign::create([
            'company_id' => $company->id, 'source_key' => 'legacy-campaign', 'name' => 'Campaña previa',
            'status' => 'active', 'budget' => '12345.67', 'channels' => ['whatsapp', 'facebook'],
            'social_networks' => ['facebook'], 'meta_ad_ids' => ['test-ad-id'],
            'description' => 'Descripción que debe conservarse.', 'tags' => ['prioritaria'], 'ai_settings' => $settings,
        ]);
        $lead = Lead::create([
            'company_id' => $company->id, 'campaign_id' => $campaign->id, 'assigned_to' => $users['asesor']->id,
            'source_key' => 'legacy-lead', 'name' => 'Contacto de prueba', 'phone' => '5215500000000',
            'email' => 'contact@migration.example.test', 'status' => 'seguimiento', 'value' => '456.78',
            'notes' => 'Seguimiento pendiente: cotización.', 'tags' => ['interesado'],
            'referral' => ['source_id' => 'test-ad-id', 'source_type' => 'ad'], 'attribution' => 'meta_ad_id',
        ]);
        $conversation = Conversation::create([
            'company_id' => $company->id, 'campaign_id' => $campaign->id, 'lead_id' => $lead->id,
            'assigned_to' => $users['asesor']->id, 'source_key' => 'legacy-conversation', 'contact_name' => $lead->name,
            'wa_id' => '5215500000000', 'phone_number_id' => 'test-receiver', 'channel' => 'whatsapp',
            'status' => 'open', 'last_message' => '¿Tienen información?', 'unread_count' => 3,
            'notes' => 'Mantener contexto previo.', 'ai_mode' => 'automatic', 'ai_paused' => false,
            'ai_revision' => 7, 'ai_activated_by' => $users['admin']->id,
            'ai_mode_changed_at' => '2026-11-01 12:00:00',
            'referral' => ['source_id' => 'test-ad-id'], 'attribution' => 'meta_ad_id',
        ]);
        $message = $conversation->messages()->create([
            'campaign_id' => $campaign->id, 'source_key' => 'legacy-message', 'provider_id' => 'wamid.migration-test',
            'direction' => 'in', 'type' => 'text', 'body' => "¿Tienen información?\nGracias 😊",
            'metadata' => ['handoff' => ['status' => 'pending'], 'original_marker' => 'preserve-me'],
            'referral' => ['source_id' => 'test-ad-id'], 'sent_at' => '2026-11-01 12:01:00',
            'received_at' => '2026-11-01 12:01:01',
        ]);
        WorkspaceSetting::create(['key' => 'preferences', 'value' => [
            'workspace_name' => 'Marketing existente', 'timezone' => 'America/Mexico_City',
            'notifications' => ['enabled' => true, 'sound' => false], 'retained_setting' => 'Sin cambios',
        ]]);
        DB::table('whatsapp_receipts')->insert(['message_id' => $message->provider_id, 'received_at' => '2026-11-01 12:01:01']);
        DB::table('activities')->insert([
            'company_id' => $company->id, 'campaign_id' => $campaign->id, 'user_id' => $users['admin']->id,
            'type' => 'migration-fixture', 'description' => 'Actividad histórica preservada.',
            'metadata' => json_encode(['legacy' => true]), 'created_at' => '2026-11-01 12:02:00',
            'updated_at' => '2026-11-01 12:02:00',
        ]);
        $facebookId = DB::table('facebook_connections')->insertGetId([
            'company_id' => $company->id, 'page_id' => 'test-page', 'page_name' => 'Página de prueba',
            'page_access_token' => 'synthetic-encrypted-payload-no-real-token', 'status' => 'connected',
        ]);
        DB::table('instagram_connections')->insert([
            'company_id' => $company->id, 'facebook_connection_id' => $facebookId, 'page_id' => 'test-page',
            'instagram_user_id' => 'test-instagram-id', 'username' => 'migration_test', 'name' => 'Perfil de prueba',
            'page_access_token' => 'synthetic-encrypted-payload-no-real-token', 'status' => 'connected',
        ]);

        $tables = ['users' => 'id', 'companies' => 'id', 'campaigns' => 'id', 'leads' => 'id',
            'conversations' => 'id', 'messages' => 'id', 'activities' => 'id',
            'workspace_settings' => 'key', 'whatsapp_receipts' => 'message_id',
            'facebook_connections' => 'id', 'instagram_connections' => 'id'];
        $snapshot = [];
        foreach ($tables as $table => $key) {
            $columns = Schema::getColumnListing($table);
            $snapshot[$table] = ['columns' => $columns, 'rows' => DB::table($table)->orderBy($key)->get($columns)->all()];
        }

        $this->migrateFiles($sas);

        foreach ($tables as $table => $key) {
            $this->assertEquals($snapshot[$table]['rows'], DB::table($table)->orderBy($key)->get($snapshot[$table]['columns'])->all(), 'Legacy table changed: '.$table);
        }
        foreach ($users as $role => $original) {
            $user = $original->fresh();
            $this->assertSame($original->id, $user->id);
            $this->assertSame($original->getRawOriginal('password'), $user->getRawOriginal('password'));
            $this->assertTrue(Hash::check($password, $user->password));
            $this->assertSame($role, $user->role);
            $this->assertSame($original->active, $user->active);
            $this->assertSame($original->active, $user->canAccessMarketing());
            $this->assertNull($user->menu_permissions);
            $this->assertNull($user->companies);
        }
        $this->assertSame($settings, $campaign->fresh()->ai_settings);
        $this->assertSame($settings, $company->fresh()->ai_settings);
        $this->assertSame('automatic', $conversation->fresh()->aiMode());
        $this->assertSame('Marketing existente', WorkspaceSetting::preferences()['workspace_name']);
        $this->assertTrue(Schema::hasTable('purchase_orders'));
        $this->assertTrue(Schema::hasTable('occasional_service_payment_allocations'));
        $this->assertGreaterThan(0, DB::table('construction_unit_prices')->count());
        $this->assertSame(0, DB::table('construction_projects')->count());
        $this->assertSame(0, DB::table('construction_schedule_items')->count());
        $this->assertSame([['name' => 'Almacen principal', 'short_name' => 'Principal', 'address' => $company->address]], $company->fresh()->warehouses);
        $this->assertDatabaseCount('migrations', count($legacy) + count($sas), self::CONNECTION);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

        // A second deployment must leave the migrated records and migration log unchanged.
        $this->migrateFiles($sas);
        foreach ($tables as $table => $key) {
            $this->assertEquals($snapshot[$table]['rows'], DB::table($table)->orderBy($key)->get($snapshot[$table]['columns'])->all(), 'Repeated migration changed: '.$table);
        }
        $this->assertDatabaseCount('migrations', count($legacy) + count($sas), self::CONNECTION);
    }

    private function migrateFiles(array $files): void
    {
        $this->artisan('migrate', ['--database' => self::CONNECTION, '--path' => $files, '--realpath' => true, '--force' => true])
            ->assertExitCode(0);
    }
}
