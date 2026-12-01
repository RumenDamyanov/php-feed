<?php

use Rumenx\Feed\Feed;
use Rumenx\Feed\FeedCacheInterface;
use Rumenx\Feed\FeedConfigInterface;
use Rumenx\Feed\FeedResponseInterface;
use Rumenx\Feed\FeedViewInterface;
use Rumenx\Feed\JsonFeed;
use Rumenx\Feed\SimpleViewAdapter;

function jsonFeedInstance(): Feed
{
    return new Feed([
        'cache' => new class implements FeedCacheInterface {
            /** @var array<string, mixed> */
            private array $store = [];
            public function has(string $key): bool
            {
                return array_key_exists($key, $this->store);
            }
            public function get(string $key, $default = null): mixed
            {
                return $this->store[$key] ?? $default;
            }
            public function put(string $key, mixed $value, int $ttl): void
            {
                $this->store[$key] = $value;
            }
            public function forget(string $key): void
            {
                unset($this->store[$key]);
            }
        },
        'config' => new class implements FeedConfigInterface {
            public function get(string $key, $default = null): mixed
            {
                return $key === 'application.url' ? 'https://config.example' : $default;
            }
        },
        'response' => new class implements FeedResponseInterface {
            public function make(mixed $content, int $status = 200, array $headers = []): mixed
            {
                return ['content' => $content, 'status' => $status, 'headers' => $headers];
            }
        },
        'view' => new class implements FeedViewInterface {
            public function make(string $view, array $data = []): mixed
            {
                return $view;
            }
        },
    ]);
}

test('json feed encodes version 1.1 fields', function () {
    $feed = jsonFeedInstance();
    $feed->setTitle('My Example Feed');
    $feed->setDescription('Posts from the example site');
    $feed->setLink('https://example.org/');
    $feed->setFeedUrl('https://example.org/feed.json');
    $feed->setLang('en-US');
    $feed->setIcon('https://example.org/icon.png');
    $feed->setFavicon('https://example.org/favicon.png');
    $feed->setUserComment('For humans reading the raw JSON.');
    $feed->setNextUrl('https://example.org/feed.json?page=2');
    $feed->setExpired(false);
    $feed->setAuthor('editor@example.org (Example Editor)');
    $feed->setHubs([['type' => 'WebSub', 'url' => 'https://example.org/hub']]);
    $feed->addExtension('_example', ['about' => 'https://example.org/ext']);
    $feed->addItem([
        'title' => 'Hello & welcome',
        'description' => '<p>Hello, world!</p>',
        'content_text' => 'Hello, world!',
        'summary' => 'A greeting',
        'link' => 'https://example.org/hello',
        'guid' => 'https://example.org/hello',
        'author' => 'ada@example.org (Ada)',
        'pubdate' => '2026-03-01T15:04:05+00:00',
        'date_modified' => '2026-03-01T17:04:05+00:00',
        'category' => ['greetings'],
        'language' => 'en',
        'external_url' => 'https://example.org/elsewhere',
        'banner_image' => 'https://example.org/banner.jpg',
        'image' => 'https://example.org/hello.jpg',
        'enclosure' => [
            'url' => 'https://example.org/hello.mp3',
            'type' => 'audio/mpeg',
            'length' => '2048',
            'title' => 'Audio',
            'duration' => 95,
        ],
        '_item' => ['featured' => true],
        'plain' => 'ignored',
    ]);

    $document = json_decode($feed->toJsonFeed(), true, 512, JSON_THROW_ON_ERROR);

    expect($document['version'])->toBe(JsonFeed::VERSION);
    expect($document['title'])->toBe('My Example Feed');
    expect($document['home_page_url'])->toBe('https://example.org/');
    expect($document['feed_url'])->toBe('https://example.org/feed.json');
    expect($document['language'])->toBe('en-US');
    expect($document['icon'])->toBe('https://example.org/icon.png');
    expect($document['favicon'])->toBe('https://example.org/favicon.png');
    expect($document['expired'])->toBeFalse();
    expect($document)->not->toHaveKey('author');
    expect($document['authors'][0])->toMatchArray([
        'name' => 'Example Editor',
        'url' => 'mailto:editor@example.org',
    ]);
    expect($document['hubs'][0]['type'])->toBe('WebSub');
    expect($document['_example']['about'])->toBe('https://example.org/ext');

    $item = $document['items'][0];
    expect($item['id'])->toBe('https://example.org/hello');
    expect($item['content_html'])->toBe('<p>Hello, world!</p>');
    expect($item['content_text'])->toBe('Hello, world!');
    expect($item['title'])->toBe('Hello & welcome');
    expect($item['summary'])->toBe('A greeting');
    expect($item['tags'])->toBe(['greetings']);
    expect($item['image'])->toBe('https://example.org/hello.jpg');
    expect($item['attachments'][0])->toMatchArray([
        'mime_type' => 'audio/mpeg',
        'size_in_bytes' => 2048,
        'duration_in_seconds' => 95,
    ]);
    expect($item['_item']['featured'])->toBeTrue();
    expect($item)->not->toHaveKey('plain');
    expect($feed->getFeedUrl())->toBe('https://example.org/feed.json');
});

test('json feed uses plain text and the link as the item id', function () {
    $feed = jsonFeedInstance();
    $feed->setTitle('Notes');
    $feed->setLink('https://example.org/');
    $feed->addItem([
        'title' => 'Note',
        'description' => 'Just plain text',
        'link' => 'https://example.org/note',
        'author' => 'Ada Lovelace',
        'subtitle' => 'Short',
        'enclosures' => [
            ['url' => 'https://example.org/note.mp3', 'type' => 'audio/mpeg'],
            ['url' => 'https://example.org/note.mp3', 'type' => 'audio/mpeg'],
            ['url' => 'https://example.org/skip.mp3'],
        ],
    ]);

    $item = json_decode($feed->toJsonFeed(), true, 512, JSON_THROW_ON_ERROR)['items'][0];

    expect($item)->not->toHaveKey('content_html');
    expect($item['content_text'])->toBe('Just plain text');
    expect($item['id'])->toBe('https://example.org/note');
    expect($item['summary'])->toBe('Short');
    expect($item['authors'][0])->toBe(['name' => 'Ada Lovelace']);
    expect($item['attachments'])->toHaveCount(1);
});

test('json feed rejects invalid documents', function () {
    $feed = jsonFeedInstance();
    $feed->setTitle('Feed');
    $feed->setLink('https://example.org/');
    $feed->setFeedUrl('https://example.org/feed.json');
    $feed->setNextUrl('https://example.org/feed.json');
    expect(fn () => $feed->toJsonFeed())->toThrow(\InvalidArgumentException::class, 'next_url');

    $feed->setNextUrl('https://example.org/feed.json?page=2');
    $feed->addItem(['title' => 'Missing id', 'description' => 'Body']);
    expect(fn () => $feed->toJsonFeed())->toThrow(\InvalidArgumentException::class, 'item id is required');
});

test('json feed rejects missing content, duplicate ids, and incomplete hubs', function () {
    $missing = jsonFeedInstance();
    $missing->setTitle('Feed');
    $missing->setLink('https://example.org/');
    $missing->addItem(['guid' => '1', 'title' => 'Empty']);
    expect(fn () => $missing->toJsonFeed())->toThrow(\InvalidArgumentException::class, 'content_html or content_text');

    $duplicate = jsonFeedInstance();
    $duplicate->setTitle('Feed');
    $duplicate->setLink('https://example.org/');
    $duplicate->addItem(['guid' => 'same', 'description' => 'One']);
    $duplicate->addItem(['guid' => 'same', 'description' => 'Two']);
    expect(fn () => $duplicate->toJsonFeed())->toThrow(\InvalidArgumentException::class, 'item id must be unique');

    $hub = jsonFeedInstance();
    $hub->setTitle('Feed');
    $hub->setLink('https://example.org/');
    $hub->setHubs([['type' => 'WebSub']]);
    $hub->addItem(['guid' => '1', 'description' => 'One']);
    expect(fn () => $hub->toJsonFeed())->toThrow(\InvalidArgumentException::class, 'hub type and url');
});

test('render json sets the json feed content type', function () {
    $feed = jsonFeedInstance();
    $feed->setTitle('Feed');
    $feed->setLink('https://example.org/');
    $feed->addItem(['guid' => '1', 'title' => 'Hello', 'description' => 'Body']);

    $result = $feed->render('json');

    expect($result['status'])->toBe(200);
    expect($result['headers']['Content-Type'])->toBe('application/feed+json; charset=utf-8');
    expect(json_decode($result['content'], true)['items'][0]['id'])->toBe('1');
});

test('json feed discovery link uses the registered media type', function () {
    expect(Feed::link('https://example.org/feed.json', 'json', 'JSON Feed'))
        ->toBe('<link rel="alternate" type="application/feed+json" href="https://example.org/feed.json" title="JSON Feed">');
});

test('json feed covers remaining field shapes', function () {
    $document = json_decode(JsonFeed::encode([
        'title' => 'Shapes',
        'description' => 'More fields',
        'link' => 'https://example.org/',
        'author' => 'solo@example.org',
        'hubs' => [['type' => 'WebSub', 'url' => 'https://example.org/hub']],
        'extensions' => 'ignore-me',
    ], [[
        'title' => 'Post',
        'link' => 'https://example.org/post',
        'content' => '<p>Explicit</p>',
        'content_text' => 'Explicit',
        'category' => 'news',
        'image' => ['url' => 'https://example.org/from-array.jpg'],
        'pubdate' => new \DateTimeImmutable('2026-01-02T03:04:05+00:00'),
        'date_modified' => 1767229445,
        'enclosure' => ['url' => 'https://example.org/a.mp3', 'type' => 'audio/mpeg', 'length' => 0],
    ]]), true, 512, JSON_THROW_ON_ERROR);

    expect($document['authors'][0]['url'])->toBe('mailto:solo@example.org');
    expect($document['items'][0]['image'])->toBe('https://example.org/from-array.jpg');
    expect($document['items'][0]['content_html'])->toBe('<p>Explicit</p>');
    expect($document['items'][0]['tags'])->toBe(['news']);
    expect($document['items'][0]['date_published'])->toBe('2026-01-02T03:04:05+00:00');

    expect(fn () => JsonFeed::encode(['title' => 'Bad', 'hubs' => 'nope'], []))->toThrow(\InvalidArgumentException::class);
    expect(fn () => JsonFeed::encode(['title' => 'Bad', 'hubs' => ['nope']], []))->toThrow(\InvalidArgumentException::class);

    $emptyImage = json_decode(JsonFeed::encode([
        'title' => 'Images',
        'link' => 'https://example.org/',
    ], [[
        'link' => 'https://example.org/item',
        'description' => 'Text',
        'category' => 12,
        'images' => [['title' => 'missing url']],
        'pubdate' => 'not-a-date',
    ]]), true, 512, JSON_THROW_ON_ERROR);
    expect($emptyImage['items'][0])->not->toHaveKey('image');
    expect($emptyImage['items'][0])->not->toHaveKey('tags');
    expect($emptyImage['items'][0])->not->toHaveKey('date_published');
});

test('render json uses the cache on the second request', function () {
    $feed = jsonFeedInstance();
    $feed->setTitle('Cached');
    $feed->setLink('https://example.org/');
    $feed->addItem(['guid' => '1', 'description' => 'Body']);

    $feed->render('json', 0);
    $first = $feed->render('json', 60, 'json-cache');
    $second = $feed->render('json', 60, 'json-cache');

    expect($second['content'])->toBe($first['content']);
    expect($second['headers']['Content-Type'])->toContain('application/feed+json');
});

test('simple view adapter renders json feed', function () {
    $adapter = new SimpleViewAdapter();
    $view = $adapter->make('feed::json', [
        'channel' => [
            'title' => 'Adapter',
            'description' => 'From the adapter',
            'link' => 'https://example.org/',
        ],
        'items' => [[
            'title' => 'Item',
            'link' => 'https://example.org/item',
            'description' => 'Text',
        ]],
    ]);

    $document = json_decode((string) $view, true, 512, JSON_THROW_ON_ERROR);
    expect($document['version'])->toBe(JsonFeed::VERSION);
    expect($document['items'][0]['content_text'])->toBe('Text');
});
