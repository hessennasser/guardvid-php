<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** 409: something else is in the way, such as the same request still running. */
final class ConflictException extends ApiException
{
}
