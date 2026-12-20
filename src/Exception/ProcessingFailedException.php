<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** The file could not be taken, or could not become a video. */
final class ProcessingFailedException extends GuardVidException
{
    /** @var string */
    private $failure;

    public function __construct(string $message, string $failure = '')
    {
        parent::__construct($message);
        $this->failure = $failure;
    }

    /** A stable code, such as LINK_PRIVATE. Empty when there was none. */
    public function getFailure(): string
    {
        return $this->failure;
    }
}
