<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** A webhook that GuardVid did not sign, or an old one sent again. Do not trust its body. */
final class InvalidSignatureException extends GuardVidException
{
}
