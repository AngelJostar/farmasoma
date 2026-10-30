<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

final class InstructionTextFormat
{
    public static function normalizeNewlines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    public static function decode(string $json, string $instructions): array
    {
        try {
            $segments = json_decode($json, false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            self::invalid();
        }

        return self::normalize($segments, $instructions);
    }

    /** Presentation data only: the agent continues to receive the plain instructions. */
    public static function normalize(mixed $segments, string $instructions): array
    {
        if (! is_array($segments) || ! array_is_list($segments) || count($segments) > 1000) {
            self::invalid();
        }
        $instructions = self::normalizeNewlines($instructions);
        $normalized = [];
        $plain = '';
        foreach ($segments as $segment) {
            $segment = $segment instanceof stdClass ? (array) $segment : $segment;
            if (! is_array($segment) || count($segment) !== 3
                || ! array_key_exists('text', $segment) || ! array_key_exists('bold', $segment) || ! array_key_exists('italic', $segment)
                || ! is_string($segment['text']) || ! is_bool($segment['bold']) || ! is_bool($segment['italic'])) {
                self::invalid();
            }
            $segment['text'] = self::normalizeNewlines($segment['text']);
            if (mb_strlen($segment['text']) > 4000) {
                self::invalid();
            }
            $plain .= $segment['text'];
            if (mb_strlen($plain) > 4000) {
                self::invalid();
            }
            if ($segment['text'] === '') {
                continue;
            }
            $last = array_key_last($normalized);
            if ($last !== null && $normalized[$last]['bold'] === $segment['bold'] && $normalized[$last]['italic'] === $segment['italic']) {
                $normalized[$last]['text'] .= $segment['text'];
            } else {
                $normalized[] = ['text' => $segment['text'], 'bold' => $segment['bold'], 'italic' => $segment['italic']];
            }
        }
        if ($plain !== $instructions) {
            self::invalid();
        }

        return $normalized;
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages(['instructions_format' => 'El formato no corresponde al texto de las instrucciones. Revisa el contenido e intenta guardar de nuevo.']);
    }
}
