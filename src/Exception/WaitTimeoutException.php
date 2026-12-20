<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** The video was not ready in the time given. It may still become ready later. */
final class WaitTimeoutException extends GuardVidException
{
}
