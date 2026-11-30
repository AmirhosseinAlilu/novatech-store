<?php

namespace App\Support\Content;

use App\Support\Text\UserTextSanitizer;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Validates, sanitizes, and enriches structured content blocks.
 *
 * Rules:
 * - Allowed types: heading (h2, h3), paragraph, list (bullet, ordered), image, quote.
 * - Max 150 blocks per post/page.
 * - All text is strictly plain text (HTML tags stripped via UserTextSanitizer).
 * - Headings automatically receive stable server-side anchor IDs for TOC generation.
 */
final class BlockValidator
{
    public const MAX_BLOCKS = 150;
    public const WORDS_PER_MINUTE = 200;

    /**
     * Validate and normalize content blocks.
     *
     * @param  mixed  $blocks
     * @return list<array<string, mixed>>
     * @throws ValidationException
     */
    public static function validate(mixed $blocks): array
    {
        if (! is_array($blocks)) {
            throw ValidationException::withMessages(['blocks' => ['Content blocks must be a valid array.']]);
        }

        if (count($blocks) > self::MAX_BLOCKS) {
            throw ValidationException::withMessages(['blocks' => ['A maximum of 150 content blocks is allowed.']]);
        }

        $normalized = [];
        $headingIndex = 0;

        foreach ($blocks as $index => $block) {
            if (! is_array($block) || ! isset($block['type']) || ! is_string($block['type'])) {
                throw ValidationException::withMessages(["blocks.{$index}" => ['Invalid block structure.']]);
            }

            $type = $block['type'];
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];

            $normalizedBlock = match ($type) {
                'heading' => self::validateHeading($data, $index, ++$headingIndex),
                'paragraph' => self::validateParagraph($data, $index),
                'list' => self::validateList($data, $index),
                'image' => self::validateImage($data, $index),
                'quote' => self::validateQuote($data, $index),
                default => throw ValidationException::withMessages([
                    "blocks.{$index}" => ["Block type '{$type}' is not supported."],
                ]),
            };

            $normalized[] = $normalizedBlock;
        }

        return $normalized;
    }

    /**
     * Compute estimated reading time in minutes (~200 words/min, min 1).
     *
     * @param  list<array<string, mixed>>  $blocks
     */
    public static function calculateReadingMinutes(array $blocks): int
    {
        $textParts = [];

        foreach ($blocks as $block) {
            $type = $block['type'] ?? '';
            $data = $block['data'] ?? [];

            match ($type) {
                'heading', 'paragraph', 'quote' => $textParts[] = $data['text'] ?? '',
                'list' => array_map(function ($item) use (&$textParts) {
                    $textParts[] = is_string($item) ? $item : '';
                }, $data['items'] ?? []),
                default => null,
            };
        }

        $fullText = implode(' ', $textParts);
        $words = preg_split('/\s+/u', trim($fullText), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $wordCount = count($words);

        return max(1, (int) ceil($wordCount / self::WORDS_PER_MINUTE));
    }

    /**
     * Extract Table of Contents items from heading blocks.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array{id: string, text: string, level: int}>
     */
    public static function extractTableOfContents(array $blocks): array
    {
        $toc = [];

        foreach ($blocks as $block) {
            if (($block['type'] ?? '') === 'heading') {
                $data = $block['data'] ?? [];
                $toc[] = [
                    'id' => (string) ($data['id'] ?? ''),
                    'text' => (string) ($data['text'] ?? ''),
                    'level' => (int) ($data['level'] ?? 2),
                ];
            }
        }

        return $toc;
    }

    /**
     * Extract plain text content summary across blocks.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  int  $maxChars
     */
    public static function toPlainText(array $blocks, int $maxChars = 500): string
    {
        $textParts = [];

        foreach ($blocks as $block) {
            $type = $block['type'] ?? '';
            $data = $block['data'] ?? [];

            if (in_array($type, ['heading', 'paragraph', 'quote'], true)) {
                $textParts[] = $data['text'] ?? '';
            } elseif ($type === 'list') {
                foreach ($data['items'] ?? [] as $item) {
                    if (is_string($item)) {
                        $textParts[] = $item;
                    }
                }
            }
        }

        $joined = trim(implode(' ', array_filter($textParts)));
        if (mb_strlen($joined) <= $maxChars) {
            return $joined;
        }

        return mb_substr($joined, 0, $maxChars);
    }

    private static function validateHeading(array $data, int $index, int $hIndex): array
    {
        $text = UserTextSanitizer::clean((string) ($data['text'] ?? ''));
        if ($text === '') {
            throw ValidationException::withMessages(["blocks.{$index}.text" => ['Heading text is required.']]);
        }
        if (mb_strlen($text) > 300) {
            throw ValidationException::withMessages(["blocks.{$index}.text" => ['Heading text may not exceed 300 characters.']]);
        }

        $level = (int) ($data['level'] ?? 2);
        if (! in_array($level, [2, 3], true)) {
            $level = 2;
        }

        // Generate stable anchor ID for TOC
        $slugPart = Str::slug($text);
        $anchorId = $slugPart !== '' ? "heading-{$slugPart}" : "heading-{$hIndex}";

        return [
            'type' => 'heading',
            'data' => [
                'id' => $anchorId,
                'level' => $level,
                'text' => $text,
            ],
        ];
    }

    private static function validateParagraph(array $data, int $index): array
    {
        $text = UserTextSanitizer::clean((string) ($data['text'] ?? ''));
        if ($text === '') {
            throw ValidationException::withMessages(["blocks.{$index}.text" => ['Paragraph text cannot be empty.']]);
        }
        if (mb_strlen($text) > 10000) {
            throw ValidationException::withMessages(["blocks.{$index}.text" => ['Paragraph text exceeds the maximum allowed length.']]);
        }

        return [
            'type' => 'paragraph',
            'data' => [
                'text' => $text,
            ],
        ];
    }

    private static function validateList(array $data, int $index): array
    {
        $style = ($data['style'] ?? 'bullet') === 'ordered' ? 'ordered' : 'bullet';
        $rawItems = is_array($data['items'] ?? null) ? $data['items'] : [];

        if (empty($rawItems)) {
            throw ValidationException::withMessages(["blocks.{$index}.items" => ['List must contain at least one item.']]);
        }
        if (count($rawItems) > 50) {
            throw ValidationException::withMessages(["blocks.{$index}.items" => ['List may contain at most 50 items.']]);
        }

        $cleanItems = [];
        foreach ($rawItems as $i => $item) {
            $cleaned = UserTextSanitizer::clean((string) $item);
            if ($cleaned !== '') {
                $cleanItems[] = $cleaned;
            }
        }

        if (empty($cleanItems)) {
            throw ValidationException::withMessages(["blocks.{$index}.items" => ['List items cannot be empty.']]);
        }

        return [
            'type' => 'list',
            'data' => [
                'style' => $style,
                'items' => $cleanItems,
            ],
        ];
    }

    private static function validateImage(array $data, int $index): array
    {
        $url = trim((string) ($data['url'] ?? ''));
        if ($url === '') {
            throw ValidationException::withMessages(["blocks.{$index}.url" => ['Image URL is required.']]);
        }

        if (! self::isSafeImageUrl($url)) {
            throw ValidationException::withMessages([
                "blocks.{$index}.url" => ['Image URL must be a valid relative path or an HTTPS URL.'],
            ]);
        }

        $alt = UserTextSanitizer::clean((string) ($data['alt'] ?? ''));
        $caption = UserTextSanitizer::clean((string) ($data['caption'] ?? ''));

        return [
            'type' => 'image',
            'data' => [
                'url' => $url,
                'alt' => $alt,
                'caption' => $caption ?: null,
            ],
        ];
    }

    private static function isSafeImageUrl(string $url): bool
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }

        // Allow app-relative paths (/storage/...) while blocking protocol-relative (//evil.com).
        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme === 'https') {
            return $host !== '';
        }

        // Allow plain HTTP only for local development loopback hosts.
        return $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1'], true);
    }

    private static function validateQuote(array $data, int $index): array
    {
        $text = UserTextSanitizer::clean((string) ($data['text'] ?? ''));
        if ($text === '') {
            throw ValidationException::withMessages(["blocks.{$index}.text" => ['Quote text cannot be empty.']]);
        }
        if (mb_strlen($text) > 2000) {
            throw ValidationException::withMessages(["blocks.{$index}.text" => ['Quote text may not exceed 2000 characters.']]);
        }

        $cite = UserTextSanitizer::clean((string) ($data['cite'] ?? ''));

        return [
            'type' => 'quote',
            'data' => [
                'text' => $text,
                'cite' => $cite ?: null,
            ],
        ];
    }
}
