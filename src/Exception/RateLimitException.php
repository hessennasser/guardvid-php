<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** 429: too many requests. See getRetryAfter(). */
final class RateLimitException extends ApiException
{
}
