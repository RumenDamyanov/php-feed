<?php

namespace Rumenx\Feed;

/**
 * Renders a feed as JSON Feed 1.1.
 *
 * @see https://www.jsonfeed.org/version/1.1/
 */
final class JsonFeed
{
    public const VERSION = 'https://jsonfeed.org/version/1.1';

    /**
     * @param array<string, mixed> $channel
     * @param array<int, array<string, mixed>> $items
     */
    public static function encode(array $channel, array $items): string
    {
        $feedUrl = self::stringOrNull($channel['feed_url'] ?? null);
        $nextUrl = self::stringOrNull($channel['next_url'] ?? null);
        if ($feedUrl !== null && $nextUrl === $feedUrl) {
            throw new \InvalidArgumentException('next_url must not be the same as feed_url');
        }

        $document = [
            'version' => self::VERSION,
            'title' => self::plainText((string) ($channel['title'] ?? '')),
        ];
        self::put($document, 'home_page_url', self::stringOrNull($channel['link'] ?? null));
        self::put($document, 'feed_url', $feedUrl);
        self::put($document, 'description', self::stringOrNull($channel['description'] ?? null));
        self::put($document, 'user_comment', self::stringOrNull($channel['user_comment'] ?? null));
        self::put($document, 'next_url', $nextUrl);
        self::put($document, 'icon', self::stringOrNull($channel['icon'] ?? null));
        self::put($document, 'favicon', self::stringOrNull($channel['favicon'] ?? null));
        self::put($document, 'language', self::stringOrNull($channel['lang'] ?? null));
        if (array_key_exists('expired', $channel) && is_bool($channel['expired'])) {
            $document['expired'] = $channel['expired'];
        }

        $author = self::author(self::stringOrNull($channel['author'] ?? null) ?? '');
        if ($author !== null) {
            $document['authors'] = [$author];
        }

        $hubs = self::hubs($channel['hubs'] ?? []);
        if ($hubs !== []) {
            $document['hubs'] = $hubs;
        }

        $document['items'] = self::items($items);
        self::applyExtensions($document, $channel['extensions'] ?? []);

        return json_encode(
            $document,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private static function items(array $items): array
    {
        $rendered = [];
        $seen = [];
        foreach ($items as $item) {
            $entry = self::item($item);
            $id = (string) $entry['id'];
            if (isset($seen[$id])) {
                throw new \InvalidArgumentException('item id must be unique: ' . $id);
            }
            $seen[$id] = true;
            $rendered[] = $entry;
        }

        return $rendered;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private static function item(array $item): array
    {
        $id = self::stringOrNull($item['id'] ?? null)
            ?? self::stringOrNull($item['guid'] ?? null)
            ?? self::stringOrNull($item['link'] ?? null);
        if ($id === null) {
            throw new \InvalidArgumentException('item id is required');
        }

        [$html, $text] = self::content($item);
        if ($html === null && $text === null) {
            throw new \InvalidArgumentException('item content_html or content_text is required');
        }

        $entry = ['id' => $id];
        self::put($entry, 'url', self::stringOrNull($item['link'] ?? null));
        self::put($entry, 'external_url', self::stringOrNull($item['external_url'] ?? null));
        self::put($entry, 'title', self::plainText((string) ($item['title'] ?? '')));
        self::put($entry, 'content_html', $html);
        self::put($entry, 'content_text', $text);
        self::put(
            $entry,
            'summary',
            self::stringOrNull($item['summary'] ?? null) ?? self::plainText((string) ($item['subtitle'] ?? ''))
        );
        self::put($entry, 'image', self::imageUrl($item));
        self::put($entry, 'banner_image', self::stringOrNull($item['banner_image'] ?? null));
        self::put($entry, 'date_published', self::rfc3339($item['pubdate'] ?? null));
        self::put($entry, 'date_modified', self::rfc3339($item['date_modified'] ?? $item['updated'] ?? null));
        self::put($entry, 'language', self::stringOrNull($item['language'] ?? $item['lang'] ?? null));

        $author = self::author((string) ($item['author'] ?? ''));
        if ($author !== null) {
            $entry['authors'] = [$author];
        }

        $tags = self::tags($item['category'] ?? $item['categories'] ?? null);
        if ($tags !== []) {
            $entry['tags'] = $tags;
        }

        $attachments = self::attachments($item);
        if ($attachments !== []) {
            $entry['attachments'] = $attachments;
        }

        self::applyExtensions($entry, $item);

        return $entry;
    }

    /**
     * @param array<string, mixed> $item
     * @return array{0: ?string, 1: ?string}
     */
    private static function content(array $item): array
    {
        $html = self::stringOrNull($item['content'] ?? null);
        $text = self::stringOrNull($item['content_text'] ?? null);
        $description = self::stringOrNull($item['description'] ?? null);

        if ($html === null && $description !== null && self::looksLikeHtml($description)) {
            $html = $description;
        } elseif ($text === null && $description !== null && !self::looksLikeHtml($description)) {
            $text = $description;
        }

        return [$html, $text];
    }

    private static function looksLikeHtml(string $value): bool
    {
        return str_contains($value, '<') && str_contains($value, '>');
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function imageUrl(array $item): ?string
    {
        $image = $item['image'] ?? null;
        if (is_string($image) && $image !== '') {
            return $image;
        }
        if (is_array($image) && isset($image['url']) && is_string($image['url']) && $image['url'] !== '') {
            return $image['url'];
        }
        $images = $item['images'] ?? null;
        if (is_array($images) && isset($images[0]) && is_array($images[0])) {
            $url = $images[0]['url'] ?? null;
            return is_string($url) && $url !== '' ? $url : null;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<int, array<string, mixed>>
     */
    private static function attachments(array $item): array
    {
        $sources = [];
        if (isset($item['enclosure']) && is_array($item['enclosure'])) {
            $sources[] = $item['enclosure'];
        }
        if (isset($item['enclosures']) && is_array($item['enclosures'])) {
            foreach ($item['enclosures'] as $enclosure) {
                if (is_array($enclosure)) {
                    $sources[] = $enclosure;
                }
            }
        }

        $attachments = [];
        $seen = [];
        foreach ($sources as $source) {
            $url = self::stringOrNull($source['url'] ?? null);
            $type = self::stringOrNull($source['type'] ?? null);
            if ($url === null || $type === null || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $attachment = ['url' => $url, 'mime_type' => $type];
            self::put($attachment, 'title', self::stringOrNull($source['title'] ?? null));
            $length = $source['length'] ?? null;
            if (is_numeric($length) && (int) $length > 0) {
                $attachment['size_in_bytes'] = (int) $length;
            }
            $duration = $source['duration'] ?? null;
            if (is_numeric($duration) && (int) $duration > 0) {
                $attachment['duration_in_seconds'] = (int) $duration;
            }
            $attachments[] = $attachment;
        }

        return $attachments;
    }

    /**
     * @return array<int, string>
     */
    private static function tags(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            return [$value];
        }
        if (!is_array($value)) {
            return [];
        }
        $tags = [];
        foreach ($value as $tag) {
            if (is_string($tag) && $tag !== '') {
                $tags[] = $tag;
            }
        }

        return $tags;
    }

    /**
     * @return array<string, string>|null
     */
    private static function author(string $value): ?array
    {
        $value = trim(self::plainText($value));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(?<email>\S+@\S+)\s+\((?<name>.*)\)$/', $value, $matches) === 1) {
            $author = [];
            $name = trim($matches['name']);
            if ($name !== '') {
                $author['name'] = $name;
            }
            $author['url'] = 'mailto:' . $matches['email'];

            return $author;
        }
        if (str_contains($value, '@') && !str_contains($value, ' ')) {
            return ['name' => $value, 'url' => 'mailto:' . $value];
        }

        return ['name' => $value];
    }

    /**
     * @return array<int, array{type: string, url: string}>
     */
    private static function hubs(mixed $hubs): array
    {
        if ($hubs === null || $hubs === []) {
            return [];
        }
        if (!is_array($hubs)) {
            throw new \InvalidArgumentException('hub type and url are required');
        }
        $rendered = [];
        foreach ($hubs as $hub) {
            if (!is_array($hub)) {
                throw new \InvalidArgumentException('hub type and url are required');
            }
            $type = self::stringOrNull($hub['type'] ?? null);
            $url = self::stringOrNull($hub['url'] ?? null);
            if ($type === null || $url === null) {
                throw new \InvalidArgumentException('hub type and url are required');
            }
            $rendered[] = ['type' => $type, 'url' => $url];
        }

        return $rendered;
    }

    /**
     * @param array<string, mixed> $target
     */
    private static function applyExtensions(array &$target, mixed $source): void
    {
        if (!is_array($source)) {
            return;
        }
        foreach ($source as $key => $value) {
            if (!is_string($key) || !self::extensionKey($key)) {
                continue;
            }
            $target[$key] = $value;
        }
    }

    private static function extensionKey(string $key): bool
    {
        return (bool) preg_match('/^_[A-Za-z][A-Za-z0-9_]*$/', $key);
    }

    private static function rfc3339(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $timestamp = is_int($value) ? $value : strtotime($value);
        if ($timestamp === false) {
            return null;
        }

        return date(\DateTimeInterface::ATOM, $timestamp);
    }

    private static function plainText(string $value): string
    {
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim($decoded);
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param array<string, mixed> $target
     */
    private static function put(array &$target, string $key, ?string $value): void
    {
        if ($value !== null && $value !== '') {
            $target[$key] = $value;
        }
    }
}
