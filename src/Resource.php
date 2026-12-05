<?php

declare(strict_types=1);

namespace DuWorks\Send;

/** A group of calls ($dusend->emails->send(...)). */
final class Resource
{
    /** @param array<string, \Closure> $calls */
    public function __construct(private array $calls)
    {
    }

    public function __call(string $name, array $args): mixed
    {
        if (!isset($this->calls[$name])) {
            throw new \BadMethodCallException('No such DuSend call: ' . $name);
        }
        return ($this->calls[$name])(...$args);
    }
}
