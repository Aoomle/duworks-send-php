<?php

declare(strict_types=1);

namespace DuWorks\Send;

/** What the API said when something went wrong: HTTP status, a stable code and a plain message. */
final class DuSendException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status, public readonly string $errorCode)
    {
        parent::__construct($message, $status);
    }
}
