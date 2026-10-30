<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignResource;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use App\Support\ConversationResources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ResourceConversationViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    private function fixture(string $role = 'admin'): array
    {
        $user = User::factory()->create(['role' => $role, 'active' => true]);
        $company = Company::create(['name' => 'Farmasoma', 'status' => 'active']);
        $campaign = Campaign::create(['company_id' => $company->id, 'name' => 'Campaña Prueba', 'status' => 'active']);
        $conversation = Conversation::create(['company_id' => $company->id, 'campaign_id' => $campaign->id, 'channel' => 'whatsapp', 'contact_name' => 'Contacto']);
        $content = "%PDF-1.4\n%%EOF\n";
        $path = 'campaign-resources/'.$campaign->id.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $content);
        $resource = CampaignResource::create(['campaign_id' => $campaign->id, 'request_id' => (string) Str::uuid(), 'name' => 'Flyer <especial>', 'description' => '', 'enabled' => true,
            'original_name' => 'flyer.pdf', 'mime_type' => 'application/pdf', 'size' => strlen($content), 'path' => $path, 'checksum' => hash('sha256', $content)]);
        $message = $conversation->messages()->create(['campaign_id' => $campaign->id, 'direction' => 'out', 'type' => 'document', 'body' => 'Aquí está el flyer.', 'delivery_status' => 'delivered',
            'metadata' => ['attachment' => ConversationResources::payload($resource)]]);
        $this->actingAs($user);
        return [$campaign, $conversation, $resource, $message];
    }

    private function page(Conversation $conversation)
    {
        return $this->get(route('marketing.conversations', ['company_id' => $conversation->company_id, 'campaign_id' => 'all', 'conversation' => $conversation->id]));
    }

    public function test_manager_can_download_a_message_resource_without_exposing_internal_metadata(): void
    {
        [$campaign, $conversation, $resource] = $this->fixture();
        $this->page($conversation)->assertOk()->assertSee('Flyer &lt;especial&gt;', false)->assertSee('flyer.pdf')
            ->assertSee(route('marketing.campaigns.resources.download', [$campaign, $resource]), false)
            ->assertDontSee($resource->path)->assertDontSee($resource->checksum)->assertDontSee('Flyer <especial>', false);
        Http::assertNothingSent();
    }

    public function test_advisor_sees_the_attachment_label_without_a_manager_download_link(): void
    {
        [$campaign, $conversation, $resource] = $this->fixture('asesor');
        $this->page($conversation)->assertOk()->assertSee('flyer.pdf')
            ->assertDontSee(route('marketing.campaigns.resources.download', [$campaign, $resource]), false);
        Http::assertNothingSent();
    }

    public function test_archived_and_cross_campaign_references_do_not_become_download_links(): void
    {
        [$campaign, $conversation, $resource, $message] = $this->fixture();
        $other = Campaign::create(['company_id' => $campaign->company_id, 'name' => 'Otra campaña', 'status' => 'active']);
        $message->update(['campaign_id' => $other->id]);
        $url = route('marketing.campaigns.resources.download', [$campaign, $resource]);
        $this->page($conversation)->assertOk()->assertSee('flyer.pdf')->assertDontSee($url, false);
        $message->update(['campaign_id' => $campaign->id]);
        $resource->delete();
        $this->page($conversation)->assertOk()->assertSee('flyer.pdf')->assertDontSee($url, false);
        Http::assertNothingSent();
    }
}
