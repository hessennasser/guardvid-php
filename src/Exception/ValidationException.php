<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** 400, 413, 415 or 422: something in the request is wrong. See getErrors(). */
final class ValidationException extends ApiException
{
}
