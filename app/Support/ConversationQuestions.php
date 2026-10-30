<?php

namespace App\Support;

use App\Models\Conversation;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

class ConversationQuestions
{
    public static function decode(string $json): array
    {
        try {
            $questions = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['questions_json' => 'Revisa el formato de las preguntas guardadas.']);
        }
        if (! is_array($questions) || ! array_is_list($questions)) {
            throw ValidationException::withMessages(['questions_json' => 'Las preguntas deben ser una lista.']);
        }
        return self::normalize($questions);
    }

    public static function normalize(array $questions): array
    {
        if (! array_is_list($questions)) {
            throw ValidationException::withMessages(['questions_json' => 'Las preguntas deben ser una lista.']);
        }
        $data = Validator::make(['questions' => $questions], [
            'questions' => ['array', 'max:10'],
            'questions.*' => ['required', 'array:id,name,body,enabled,trigger,condition,buttons'],
            'questions.*.id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{1,50}$/', 'distinct:strict'],
            'questions.*.name' => ['required', 'string', 'max:100'],
            'questions.*.body' => ['required', 'string', 'max:1024'],
            'questions.*.enabled' => ['required', 'boolean'],
            'questions.*.trigger' => ['required', Rule::in(['manual', 'first_message', 'ai'])],
            'questions.*.condition' => ['nullable', 'string', 'max:1000'],
            'questions.*.buttons' => ['required', 'array', 'min:1', 'max:3'],
            'questions.*.buttons.*' => ['required', 'array:id,title,action,resource_id,caption'],
            'questions.*.buttons.*.id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{1,50}$/'],
            'questions.*.buttons.*.title' => ['required', 'string', 'max:20'],
            'questions.*.buttons.*.action' => ['required', Rule::in(['continue', 'handoff', 'stop', 'send_resource'])],
            'questions.*.buttons.*.resource_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'questions.*.buttons.*.caption' => ['sometimes', 'required', 'string', 'max:1024'],
        ], [
            'questions.*.buttons.max' => 'Cada pregunta admite hasta tres botones.',
            'questions.*.buttons.*.title.max' => 'El texto de cada botón admite hasta 20 caracteres.',
            'questions.*.body.max' => 'La pregunta admite hasta 1024 caracteres.',
        ])->validate()['questions'];
        foreach ($data as $index => &$question) {
            $question['name'] = trim($question['name']);
            $question['body'] = trim(str_replace(["\r\n", "\r"], "\n", $question['body']));
            $question['condition'] = trim($question['condition'] ?? '');
            $question['enabled'] = (bool) $question['enabled'];
            if ($question['trigger'] === 'ai' && $question['condition'] === '') {
                throw ValidationException::withMessages(["questions.$index.condition" => 'Describe cuándo debe usar esta pregunta el agente.']);
            }
            if (! array_is_list($question['buttons'])) {
                throw ValidationException::withMessages(["questions.$index.buttons" => 'Los botones deben ser una lista.']);
            }
            $ids = $titles = [];
            foreach ($question['buttons'] as $buttonIndex => &$button) {
                $button['title'] = trim($button['title']);
                $titleKey = mb_strtolower($button['title']);
                if ($button['title'] === '' || in_array($button['id'], $ids, true) || in_array($titleKey, $titles, true)) {
                    throw ValidationException::withMessages(["questions.$index.buttons" => 'Cada botón debe tener un identificador y un título únicos.']);
                }
                if ($button['action'] === 'send_resource') {
                    if (! isset($button['resource_id'], $button['caption'])) {
                        throw ValidationException::withMessages(["questions.$index.buttons.$buttonIndex.resource_id" => 'Selecciona el recurso e indica el texto que acompañará al archivo.']);
                    }
                    $button['resource_id'] = (int) $button['resource_id'];
                    $button['caption'] = trim(str_replace(["\r\n", "\r"], "\n", $button['caption']));
                    if ($button['caption'] === '') {
                        throw ValidationException::withMessages(["questions.$index.buttons.$buttonIndex.caption" => 'Escribe el texto que acompañará al archivo.']);
                    }
                } elseif (array_key_exists('resource_id', $button) || array_key_exists('caption', $button)) {
                    throw ValidationException::withMessages(["questions.$index.buttons.$buttonIndex.action" => 'Los campos de archivo sólo corresponden a la acción Enviar recurso.']);
                }
                $ids[] = $button['id'];
                $titles[] = $titleKey;
            }
            unset($button);
            if ($question['name'] === '' || $question['body'] === '') {
                throw ValidationException::withMessages(["questions.$index.body" => 'Completa el nombre y el texto de la pregunta.']);
            }
        }
        unset($question);
        return $data;
    }

    public static function defaults(): array
    {
        return [
            ['id' => 'orientacion', 'name' => 'Orientar al cliente', 'body' => '¿Cómo podemos ayudarte?', 'enabled' => true, 'trigger' => 'ai', 'condition' => 'Cuando el cliente salude o solicite información general sin indicar qué necesita. No usar si ya pidió un asesor o rechazó continuar.', 'buttons' => [
                ['id' => 'informacion', 'title' => 'Quiero información', 'action' => 'continue'],
                ['id' => 'asesor', 'title' => 'Hablar con asesor', 'action' => 'handoff'],
                ['id' => 'no_interesa', 'title' => 'No me interesa', 'action' => 'stop'],
            ]],
            ['id' => 'confirmar_interes', 'name' => 'Confirmar interés', 'body' => '¿Te gustaría que continuemos con la información de esta campaña?', 'enabled' => true, 'trigger' => 'ai', 'condition' => 'Después de explicar el servicio, cuando el cliente responda con dudas sobre continuar. No usar como recordatorio sin un nuevo mensaje del cliente.', 'buttons' => [
                ['id' => 'seguir', 'title' => 'Sí, sigo buscando', 'action' => 'continue'],
                ['id' => 'terminar', 'title' => 'Ya no busco', 'action' => 'stop'],
            ]],
        ];
    }

    public static function active(array $settings): array
    {
        try {
            $questions = self::normalize($settings['questions'] ?? []);
        } catch (ValidationException) {
            return [];
        }
        return collect($questions)->filter(fn ($question) => $question['enabled'])->keyBy('id')->all();
    }

    /** Automatic questions are shown at most once, including sends with uncertain outcomes. */
    public static function eligible(Conversation $conversation, bool $automatic = true): array
    {
        $questions = self::active($conversation->agentSettings());
        if (! $automatic) {
            return $questions;
        }
        $shown = $conversation->messages()->where('direction', 'out')->where('type', 'interactive')
            ->whereIn('delivery_status', ['sending', 'unknown', 'sent', 'delivered', 'read'])
            ->get(['metadata'])->map(fn ($message) => data_get($message->metadata, 'interactive.question_id'))->filter()->all();
        $first = $conversation->messages()->where('direction', 'in')->count() === 1
            && ! $conversation->messages()->where('direction', 'out')->whereIn('delivery_status', ['sending', 'unknown', 'sent', 'delivered', 'read'])->exists();
        return array_filter($questions, fn ($question) => $question['trigger'] !== 'manual'
            && ! in_array($question['id'], $shown, true)
            && ($question['trigger'] !== 'first_message' || $first));
    }

    public static function payload(array $question): array
    {
        return ['question_id' => $question['id'], 'body' => $question['body'], 'buttons' => $question['buttons']];
    }
}
