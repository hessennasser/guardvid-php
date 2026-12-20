<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** 403: the key lacks a permission, or your plan does not include this. */
final class PermissionException extends ApiException
{
}
