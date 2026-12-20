<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** 401: the API key is wrong, ended or was deleted. */
final class AuthenticationException extends ApiException
{
}
