<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Fixture;

/**
 * Test double: keeps a value in a private property.
 */
final class PrivateHolder
{
    public function __construct(
        private mixed $content,
    ) {}

    public function content(): mixed
    {
        return $this->content;
    }

    public function hold(mixed $content): void
    {
        $this->content = $content;
    }
}
