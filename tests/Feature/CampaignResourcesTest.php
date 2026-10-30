<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignResource;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CampaignResourcesTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Http::preventStrayRequests();
        Queue::fake();
    }

    private function manager(string $role = 'admin', bool $active = true): User
    {
        return User::factory()->create(['role' => $role, 'active' => $active]);
    }

    private function campaign(?Company $company = null): Campaign
    {
        $company ??= Company::create(['name' => fake()->unique()->company(), 'status' => 'active']);
        return Campaign::create(['company_id' => $company->id, 'name' => 'Campaña '.Str::uuid(), 'status' => 'active',
            'ai_settings' => ['enabled' => true, 'instructions' => 'Instrucciones conservadas.']]);
    }

    private function url(string $action, Campaign $campaign, ?CampaignResource $resource = null): string
    {
        return route('marketing.campaigns.resources.'.$action, array_filter(['campaign' => $campaign, 'resource' => $resource]));
    }

    private function upload(Campaign $campaign, array $changes = [])
    {
        return $this->postJson($this->url('store', $campaign), array_replace([
            'name' => 'Flyer', 'description' => 'Explica la plataforma.', 'enabled' => true,
            'file' => UploadedFile::fake()->createWithContent('flyer.pdf', self::PDF),
        ], $changes));
    }

    private function resource(Campaign $campaign, array $changes = []): CampaignResource
    {
        $path = 'campaign-resources/'.$campaign->id.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, self::PDF);
        return CampaignResource::create(array_replace([
            'campaign_id' => $campaign->id, 'request_id' => (string) Str::uuid(), 'name' => 'Flyer',
            'description' => 'Documento aprobado', 'enabled' => true, 'original_name' => 'flyer.pdf',
            'mime_type' => 'application/pdf', 'size' => strlen(self::PDF), 'path' => $path,
            'checksum' => hash('sha256', self::PDF),
        ], $changes));
    }

    public function test_upload_is_private_and_does_not_change_agent_modes_or_send_anything(): void
    {
        $campaign = $this->campaign();
        $settings = $campaign->ai_settings;
        $conversation = Conversation::create(['company_id' => $campaign->company_id, 'campaign_id' => $campaign->id,
            'ai_mode' => 'automatic', 'ai_paused' => false, 'ai_revision' => 7]);
        $user = $this->manager();
        $result = $this->actingAs($user)->upload($campaign)->assertCreated()
            ->assertJsonPath('resources.0.name', 'Flyer')->assertJsonPath('resources.0.archived', false)
            ->assertJsonPath('limits.max_file_kb', 10240);
        $resource = CampaignResource::sole();
        $this->assertSame($user->id, $resource->created_by);
        $this->assertSame(hash('sha256', self::PDF), $resource->checksum);
        $this->assertStringStartsWith('campaign-resources/'.$campaign->id.'/', $resource->path);
        Storage::disk('local')->assertExists($resource->path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertArrayNotHasKey('path', $result->json('resources.0'));
        $this->assertArrayNotHasKey('checksum', $result->json('resources.0'));
        $this->assertSame($settings, $campaign->fresh()->ai_settings);
        $this->assertSame(7, $conversation->fresh()->ai_revision);
        $this->assertSame('automatic', $conversation->fresh()->ai_mode);
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_valid_png_is_accepted_and_untrusted_filename_is_not_used_as_storage_path(): void
    {
        $campaign = $this->campaign();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jBasAAAAASUVORK5CYII=');
        $file = UploadedFile::fake()->createWithContent('..\\secret\\flyer.png', $png);
        $this->actingAs($this->manager())->upload($campaign, ['file' => $file])->assertCreated();
        $resource = CampaignResource::sole();
        $this->assertSame('image/png', $resource->mime_type);
        $this->assertSame('flyer.png', $resource->original_name);
        $this->assertStringNotContainsString('secret', $resource->path);
    }

    public static function disallowedUploads(): array
    {
        return [
            'executable' => ['evil.php', '<?php echo "x";'],
            'html named pdf' => ['flyer.pdf', '<html><script>alert(1)</script></html>'],
            'pdf named image' => ['flyer.jpg', self::PDF],
            'svg' => ['flyer.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'pdf with dangerous extension' => ['flyer.pdf.php', self::PDF],
        ];
    }

    #[DataProvider('disallowedUploads')]
    public function test_unsupported_or_mismatched_files_are_rejected_before_storage(string $name, string $content): void
    {
        $this->actingAs($this->manager())->upload($this->campaign(), ['file' => UploadedFile::fake()->createWithContent($name, $content)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('campaign_resources', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_oversize_and_empty_metadata_are_rejected(): void
    {
        $this->actingAs($this->manager());
        $campaign = $this->campaign();
        $file = UploadedFile::fake()->createWithContent('flyer.pdf', self::PDF)->size(10241);
        $this->upload($campaign, ['file' => $file])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload($campaign, ['name' => '   ', 'description' => str_repeat('a', 1001)])->assertUnprocessable()->assertJsonValidationErrors(['name', 'description']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_idempotent_retries_do_not_create_another_file_and_conflicting_reuse_is_rejected(): void
    {
        $this->actingAs($this->manager());
        $campaign = $this->campaign();
        $id = (string) Str::uuid();
        $this->upload($campaign, ['request_id' => $id])->assertCreated();
        $this->upload($campaign, ['request_id' => $id])->assertOk();
        $this->upload($campaign, ['request_id' => $id, 'name' => 'Otro archivo'])->assertConflict();
        $this->assertDatabaseCount('campaign_resources', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_metadata_toggle_archive_and_restore_preserve_file_and_agent_settings(): void
    {
        $this->actingAs($this->manager());
        $campaign = $this->campaign();
        $settings = $campaign->ai_settings;
        $resource = $this->resource($campaign);
        $this->patchJson($this->url('update', $campaign, $resource), ['name' => 'Flyer actualizado', 'description' => 'Otra descripción', 'enabled' => false,
            'path' => '../secret', 'campaign_id' => 999])->assertOk()->assertJsonPath('resources.0.enabled', false);
        $this->assertSame($resource->path, $resource->fresh()->path);
        $this->assertSame($campaign->id, $resource->fresh()->campaign_id);
        $this->deleteJson($this->url('destroy', $campaign, $resource))->assertOk()->assertJsonPath('resources.0.archived', true)->assertJsonPath('resources.0.download_url', null);
        Storage::disk('local')->assertExists($resource->path);
        $this->assertSoftDeleted($resource);
        $this->get($this->url('download', $campaign, $resource))->assertNotFound();
        $this->patchJson($this->url('restore', $campaign, $resource))->assertOk()->assertJsonPath('resources.0.archived', false)->assertJsonPath('resources.0.enabled', false);
        $this->assertFalse($resource->fresh()->trashed());
        $this->assertSame($settings, $campaign->fresh()->ai_settings);
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_download_requires_session_and_returns_attachment_without_public_storage_url(): void
    {
        $campaign = $this->campaign();
        $resource = $this->resource($campaign);
        $this->getJson($this->url('download', $campaign, $resource))->assertUnauthorized();
        $response = $this->actingAs($this->manager())->get($this->url('download', $campaign, $resource))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(self::PDF, $response->streamedContent());
    }

    public function test_catalog_and_every_resource_action_are_scoped_to_the_campaign(): void
    {
        $this->actingAs($this->manager());
        $campaign = $this->campaign();
        $other = $this->campaign();
        $resource = $this->resource($other);
        $this->getJson($this->url('index', $campaign))->assertOk()->assertJsonCount(0, 'resources');
        $this->get($this->url('download', $campaign, $resource))->assertNotFound();
        $this->patchJson($this->url('update', $campaign, $resource), ['enabled' => false])->assertNotFound();
        $this->deleteJson($this->url('destroy', $campaign, $resource))->assertNotFound();
        $resource->delete();
        $this->patchJson($this->url('restore', $campaign, $resource))->assertNotFound();
        $this->assertTrue($resource->fresh()->enabled);
    }

    public static function restrictedRoles(): array
    {
        return [['asesor'], ['viewer']];
    }

    #[DataProvider('restrictedRoles')]
    public function test_non_managers_cannot_read_or_change_the_library(string $role): void
    {
        $this->actingAs($this->manager($role));
        $campaign = $this->campaign();
        $resource = $this->resource($campaign);
        $this->getJson($this->url('index', $campaign))->assertForbidden();
        $this->upload($campaign)->assertForbidden();
        $this->get($this->url('download', $campaign, $resource))->assertForbidden();
        $this->patchJson($this->url('update', $campaign, $resource), ['enabled' => false])->assertForbidden();
        $this->deleteJson($this->url('destroy', $campaign, $resource))->assertForbidden();
        $this->patchJson($this->url('restore', $campaign, $resource))->assertForbidden();
    }

    public function test_inactive_admin_cannot_access_resources(): void
    {
        $this->actingAs($this->manager('admin', false))->getJson($this->url('index', $this->campaign()))->assertRedirect(route('home', ['login' => 1]));
    }

    public function test_capacity_counts_archived_bytes_and_limits_active_count(): void
    {
        $this->actingAs($this->manager());
        $campaign = $this->campaign();
        for ($i = 0; $i < 20; $i++) { $this->resource($campaign); }
        $this->upload($campaign)->assertUnprocessable()->assertJsonValidationErrors('file');
        $resource = $campaign->resources()->first();
        $resource->delete();
        $this->upload($campaign)->assertCreated();
        $this->patchJson($this->url('restore', $campaign, $resource))->assertUnprocessable();
        $other = $this->campaign();
        $archived = $this->resource($other, ['size' => 100 * 1024 * 1024]);
        $archived->delete();
        $this->upload($other)->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_tampered_storage_path_cannot_expose_another_private_file(): void
    {
        $this->actingAs($this->manager());
        $campaign = $this->campaign();
        $resource = $this->resource($campaign);
        Storage::disk('local')->put('private-note.txt', 'Private information');
        $resource->update(['path' => 'private-note.txt']);
        $this->get($this->url('download', $campaign, $resource))->assertNotFound();
    }

    public function test_database_failure_removes_the_uncommitted_file(): void
    {
        $this->actingAs($this->manager());
        $campaign = $this->campaign();
        CampaignResource::creating(fn () => throw new \RuntimeException('Simulated failure'));
        try {
            $this->upload($campaign)->assertStatus(500);
            $this->assertDatabaseCount('campaign_resources', 0);
            $this->assertSame([], Storage::disk('local')->allFiles());
        } finally {
            CampaignResource::flushEventListeners();
        }
    }
    public function test_sending_requires_explicit_activation_and_a_condition(): void
    {
        $campaign = $this->campaign();
        $this->actingAs($this->manager())->upload($campaign)->assertCreated()
            ->assertJsonPath('resources.0.auto_send', false);
        $this->upload($campaign, ['auto_send' => true, 'send_condition' => '   '])->assertUnprocessable()->assertJsonValidationErrors('send_condition');
        $this->upload($campaign, ['auto_send' => true, 'send_condition' => 'Cuando pidan información.'])->assertCreated()
            ->assertJsonPath('resources.0.auto_send', true)
            ->assertJsonPath('resources.0.send_condition', 'Cuando pidan información.');
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_condition_edits_preserve_agent_settings_and_disabled_resources_stay_disabled(): void
    {
        $campaign = $this->campaign();
        $settings = $campaign->ai_settings;
        $resource = $this->resource($campaign, ['enabled' => false]);
        $this->actingAs($this->manager())->patchJson($this->url('update', $campaign, $resource), [
            'auto_send' => true, 'send_condition' => ' Si pide el flyer. ',
        ])->assertOk()->assertJsonPath('resources.0.auto_send', true)->assertJsonPath('resources.0.enabled', false)
            ->assertJsonPath('resources.0.send_condition', 'Si pide el flyer.');
        $this->patchJson($this->url('update', $campaign, $resource), ['send_condition' => ''])->assertUnprocessable();
        $this->patchJson($this->url('update', $campaign, $resource), ['auto_send' => false, 'send_condition' => ''])->assertOk();
        $this->assertSame($settings, $campaign->fresh()->ai_settings);
        Http::assertNothingSent();
    }

    public function test_oversized_image_can_be_stored_but_cannot_be_enabled_for_whatsapp(): void
    {
        $campaign = $this->campaign();
        $resource = $this->resource($campaign, ['mime_type' => 'image/png', 'size' => 5 * 1024 * 1024 + 1]);
        $this->actingAs($this->manager())->patchJson($this->url('update', $campaign, $resource), [
            'auto_send' => true, 'send_condition' => 'Cuando pidan información.',
        ])->assertUnprocessable()->assertJsonValidationErrors('auto_send');
        $this->assertFalse($resource->fresh()->auto_send);
        $this->patchJson($this->url('update', $campaign, $resource), ['name' => 'Imagen grande archivada'])->assertOk();
    }

    public function test_upload_idempotency_includes_resource_sending_configuration(): void
    {
        $campaign = $this->campaign();
        $data = ['request_id' => (string) Str::uuid(), 'auto_send' => true, 'send_condition' => 'Cuando pidan el flyer.'];
        $this->actingAs($this->manager())->upload($campaign, $data)->assertCreated();
        $this->upload($campaign, $data)->assertOk();
        $this->upload($campaign, array_replace($data, ['send_condition' => 'En otro momento.']))->assertConflict();
        $this->assertSame(1, CampaignResource::count());
        Http::assertNothingSent();
    }
}
