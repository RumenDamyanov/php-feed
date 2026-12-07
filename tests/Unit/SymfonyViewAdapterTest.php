<?php

// SymfonyViewAdapterTest.php
// Unit tests for the SymfonyViewAdapter.

/**
 * @covers \Rumenx\Feed\Symfony\SymfonyViewAdapter
 *
 * These tests verify that the SymfonyViewAdapter correctly delegates view rendering to Symfony's templating engine.
 */

use Rumenx\Feed\Symfony\SymfonyViewAdapter;

describe('SymfonyViewAdapter', function () {
    it('renders a view', function () {
        $engine = new class {
            public function render(string $name, array $parameters = []): string
            {
                return $name . json_encode($parameters);
            }
        };
        $adapter = new \Rumenx\Feed\Symfony\SymfonyViewAdapter($engine);
        $result = $adapter->make('foo', ['bar' => 'baz']);
        expect($result)->toBe('foo{"bar":"baz"}');
    });

    it('rejects an engine without render', function () {
        $adapter = new SymfonyViewAdapter(new stdClass());

        expect(fn () => $adapter->make('foo'))->toThrow(InvalidArgumentException::class);
    });
});
