<?php

namespace Rumenx\Feed\Symfony;

use Rumenx\Feed\FeedViewInterface;

class SymfonyViewAdapter implements FeedViewInterface
{
    /**
     * @param object $engine Object with render(string $view, array $data = []): string. Symfony's templating engine still fits. The symfony/templating component is deprecated.
     */
    public function __construct(private object $engine)
    {
    }
    public function make(string $view, array $data = []): mixed
    {
        if (!method_exists($this->engine, 'render')) {
            throw new \InvalidArgumentException('The templating engine must implement render().');
        }

        return $this->engine->render($view, $data);
    }
}
