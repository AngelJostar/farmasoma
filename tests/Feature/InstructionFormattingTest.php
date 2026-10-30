<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InstructionFormattingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function user(string $role = 'admin'): User
    {
        return User::factory()->create(['username' => fake()->unique()->userName(), 'role' => $role, 'active' => true]);
    }

    private function settings(array $changes = []): array
    {
        return array_replace(['enabled' => true, 'mode' => 'supervised', 'name' => 'Asistente', 'instructions' => 'Atiende primero la consulta.', 'knowledge' => 'Atención de lunes a viernes.', 'questions' => []], $changes);
    }

    private function company(array $settings = []): Campaign
    {
        $company = Company::create(['name' => 'Empresa de prueba', 'status' => 'active']);
        return Campaign::create(['company_id' => $company->id, 'name' => 'Campaña Prueba', 'status' => 'active', 'ai_settings' => $this->settings($settings)]);
    }

    private function endpoint(Campaign $company): string
    {
        return route('marketing.campaigns.agent.update', $company);
    }

    private function formatJson(array $segments): string
    {
        return json_encode($segments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function test_manager_saves_styles_and_exact_whitespace_without_changing_plain_instructions_or_sending(): void
    {
        $text = "  ¡Atención!\n\nConsulta primero 👩🏽‍💻.\n ";
        $segments = [
            ['text' => '  ¡Aten', 'bold' => true, 'italic' => false],
            ['text' => "ción!\n", 'bold' => true, 'italic' => false],
            ['text' => "\nConsulta primero 👩🏽‍💻.", 'bold' => true, 'italic' => true],
            ['text' => "\n ", 'bold' => false, 'italic' => false],
        ];
        $company = $this->company();
        $this->actingAs($this->user())->patchJson($this->endpoint($company), $this->settings([
            'name' => '  Asistente  ', 'instructions' => $text, 'instructions_format' => $this->formatJson($segments),
        ]))->assertOk();
        $saved = $company->fresh()->ai_settings;
        $this->assertSame($text, $saved['instructions']);
        $this->assertSame('Asistente', $saved['name']);
        $this->assertSame([
            ['text' => "  ¡Atención!\n", 'bold' => true, 'italic' => false],
            $segments[2], $segments[3],
        ], $saved['instructions_format']);
        $this->assertSame($text, implode('', array_column($saved['instructions_format'], 'text')));
        Http::assertNothingSent();
    }

    public static function newlineEncodings(): array
    {
        return [
            'multipart CRLF text and LF JSON' => ["\r\n", "\n"],
            'LF text and CRLF JSON' => ["\n", "\r\n"],
            'CR text and CR JSON' => ["\r", "\r"],
        ];
    }

    #[DataProvider('newlineEncodings')]
    public function test_form_newline_encodings_preserve_whitespace_and_styles(string $textNewline, string $formatNewline): void
    {
        $canonical = "  ¡Atención!\n\nConsulta primero 👩🏽‍💻.\n ";
        $segments = [
            ['text' => "  ¡Atención!\n", 'bold' => true, 'italic' => false],
            ['text' => "\nConsulta primero 👩🏽‍💻.\n ", 'bold' => false, 'italic' => true],
        ];
        $encoded = array_map(fn ($segment) => array_replace($segment, [
            'text' => str_replace("\n", $formatNewline, $segment['text']),
        ]), $segments);
        $company = $this->company();
        $this->actingAs($this->user())->post($this->endpoint($company), $this->settings([
            '_method' => 'PATCH', 'instructions' => str_replace("\n", $textNewline, $canonical),
            'instructions_format' => $this->formatJson($encoded),
        ]), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($canonical, $company->fresh()->ai_settings['instructions']);
        $this->assertSame($segments, $company->fresh()->ai_settings['instructions_format']);
        Http::assertNothingSent();
    }

    public function test_multipart_newlines_do_not_reduce_the_instruction_character_limit(): void
    {
        $canonical = str_repeat('a', 3998)."\nb";
        $segments = [['text' => $canonical, 'bold' => true, 'italic' => false]];
        $company = $this->company();
        $this->actingAs($this->user())->post($this->endpoint($company), $this->settings([
            '_method' => 'PATCH', 'instructions' => str_replace("\n", "\r\n", $canonical),
            'instructions_format' => $this->formatJson($segments),
        ]), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($canonical, $company->fresh()->ai_settings['instructions']);
        $this->assertSame($segments, $company->fresh()->ai_settings['instructions_format']);
        Http::assertNothingSent();
    }

    public function test_old_forms_preserve_format_when_only_newline_encoding_changes(): void
    {
        $original = "Primero\r\n\r\nDespués";
        $styled = [['text' => $original, 'bold' => true, 'italic' => false]];
        $company = $this->company(['instructions' => $original, 'instructions_format' => $styled]);
        $this->actingAs($this->user())->patchJson($this->endpoint($company), $this->settings(['instructions' => "Primero\n\nDespués"]))->assertOk();
        $this->assertSame("Primero\n\nDespués", $company->fresh()->ai_settings['instructions']);
        $this->assertSame([['text' => "Primero\n\nDespués", 'bold' => true, 'italic' => false]], $company->fresh()->ai_settings['instructions_format']);
        Http::assertNothingSent();
    }

    public function test_old_form_preserves_styles_for_unchanged_text_and_discards_them_when_text_changes(): void
    {
        $styled = [['text' => 'Atiende primero la consulta.', 'bold' => true, 'italic' => false]];
        $company = $this->company(['instructions_format' => $styled]);
        $this->actingAs($this->user())->patchJson($this->endpoint($company), $this->settings(['knowledge' => 'Datos actualizados.']))->assertOk();
        $this->assertSame($styled, $company->fresh()->ai_settings['instructions_format']);
        $this->patchJson($this->endpoint($company), $this->settings(['instructions' => 'Nueva instrucción.']))->assertOk();
        $this->assertArrayNotHasKey('instructions_format', $company->fresh()->ai_settings);
        $this->assertSame('Nueva instrucción.', $company->fresh()->ai_settings['instructions']);
        Http::assertNothingSent();
    }

    public function test_plain_and_empty_saves_remove_previous_styling(): void
    {
        $company = $this->company(['instructions_format' => [['text' => 'Atiende primero la consulta.', 'bold' => true, 'italic' => true]]]);
        $plain = [['text' => 'Atiende primero la consulta.', 'bold' => false, 'italic' => false]];
        $this->actingAs($this->user())->patchJson($this->endpoint($company), $this->settings(['instructions_format' => $this->formatJson($plain)]))->assertOk();
        $this->assertSame($plain, $company->fresh()->ai_settings['instructions_format']);
        $this->patchJson($this->endpoint($company), $this->settings(['instructions' => '', 'instructions_format' => '[]']))->assertOk();
        $this->assertSame('', $company->fresh()->ai_settings['instructions']);
        $this->assertSame([], $company->fresh()->ai_settings['instructions_format']);
        Http::assertNothingSent();
    }

    public static function invalidFormats(): array
    {
        return [
            'malformed JSON' => ['{broken'],
            'object instead of list' => ['{}'],
            'null JSON' => ['null'],
            'empty mismatched list' => ['[]'],
            'mismatched text' => ['[{"text":"Different","bold":true,"italic":false}]'],
            'missing style' => ['[{"text":"Atiende primero la consulta.","bold":true}]'],
            'string boolean' => ['[{"text":"Atiende primero la consulta.","bold":"true","italic":false}]'],
            'integer boolean' => ['[{"text":"Atiende primero la consulta.","bold":1,"italic":false}]'],
            'text object' => ['[{"text":{"html":"unsafe"},"bold":true,"italic":false}]'],
            'unknown attribute' => ['[{"text":"Atiende primero la consulta.","bold":true,"italic":false,"onclick":"unsafe"}]'],
            'too many segments' => [json_encode(array_fill(0, 1001, ['text' => '', 'bold' => false, 'italic' => false]))],
            'too long segment' => [json_encode([['text' => str_repeat('a', 4001), 'bold' => false, 'italic' => false]])],
            'too much total text' => [json_encode([['text' => str_repeat('a', 3000), 'bold' => false, 'italic' => false], ['text' => str_repeat('b', 3000), 'bold' => true, 'italic' => false]])],
            'oversized payload' => [str_repeat(' ', 100001).'[]'],
            'non-string format' => [[['text' => 'Atiende primero la consulta.', 'bold' => false, 'italic' => false]]],
        ];
    }

    #[DataProvider('invalidFormats')]
    public function test_invalid_format_is_rejected_without_changing_settings(mixed $format): void
    {
        $company = $this->company();
        $before = $company->ai_settings;
        $this->actingAs($this->user())->patchJson($this->endpoint($company), $this->settings(['instructions_format' => $format]))
            ->assertUnprocessable()->assertJsonValidationErrors('instructions_format');
        $this->assertSame($before, $company->fresh()->ai_settings);
        Http::assertNothingSent();
    }

    public function test_advisor_cannot_change_format_or_plain_instructions(): void
    {
        $company = $this->company();
        $before = $company->ai_settings;
        $this->actingAs($this->user('asesor'))->patchJson($this->endpoint($company), $this->settings([
            'instructions_format' => $this->formatJson([['text' => 'Atiende primero la consulta.', 'bold' => true, 'italic' => false]]),
        ]))->assertForbidden();
        $this->assertSame($before, $company->fresh()->ai_settings);
        Http::assertNothingSent();
    }

    public function test_visual_format_never_reaches_the_model_or_changes_its_plain_instructions(): void
    {
        config(['ai.api_key' => 'sk-test-no-real-key']);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed',
            'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => 'Con gusto te ayudamos.']]]],
        ])]);
        $company = $this->company(['instructions_format' => [['text' => 'Atiende primero la consulta.', 'bold' => true, 'italic' => true]]]);
        $conversation = Conversation::create(['company_id' => $company->company_id, 'campaign_id' => $company->id, 'ai_mode' => 'supervised', 'ai_paused' => false]);
        $conversation->messages()->create(['direction' => 'in', 'body' => '¿Cuál es su horario?', 'sent_at' => now()]);
        $this->actingAs($this->user())->postJson(route('marketing.conversations.ai-draft', $conversation))->assertCreated();
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $this->assertStringContainsString('Preferencias comerciales: Atiende primero la consulta.', $request['instructions']);
            $payload = json_encode($request->data());
            foreach (['instructions_format', '"bold"', '"italic"', '<strong>', '<em>'] as $formatMarker) {
                $this->assertStringNotContainsString($formatMarker, $payload);
            }
            return true;
        });
        $this->assertDatabaseMissing('messages', ['direction' => 'out']);
    }
    public function test_bulleted_instructions_with_emphasis_survive_multipart_save_and_resave(): void
    {
        $text = "Presentación:\n• Explica la plataforma.\n• Envía el flyer.\n\nCierre.";
        $segments = [
            ['text' => "Presentación:\n• ", 'bold' => false, 'italic' => false],
            ['text' => 'Explica', 'bold' => true, 'italic' => false],
            ['text' => " la plataforma.\n• ", 'bold' => false, 'italic' => false],
            ['text' => 'Envía el flyer.', 'bold' => false, 'italic' => true],
            ['text' => "\n\nCierre.", 'bold' => false, 'italic' => false],
        ];
        $campaign = $this->company();
        $this->actingAs($this->user());
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post($this->endpoint($campaign), $this->settings([
                '_method' => 'PATCH', 'instructions' => str_replace("\n", "\r\n", $text),
                'instructions_format' => $this->formatJson($segments),
            ]), ['Accept' => 'application/json'])->assertOk();
            $saved = $campaign->fresh()->ai_settings;
            $this->assertSame($text, $saved['instructions']);
            $this->assertSame($segments, $saved['instructions_format']);
            $segments = $saved['instructions_format'];
        }
        Http::assertNothingSent();
    }
}
