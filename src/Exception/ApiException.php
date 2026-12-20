<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** GuardVid answered with an error. Decide by getErrorCode(); the message is for people. */
class ApiException extends GuardVidException
{
    /** @var int */
    private $status;

    /** @var string */
    private $errorCode;

    /** @var string|null */
    private $correlationId;

    /** @var int|null */
    private $retryAfter;

    /** @var string[] */
    private $errors;

    /** @param string[] $errors */
    final public function __construct(
        string $message,
        int $status,
        string $errorCode = '',
        ?string $correlationId = null,
        ?int $retryAfter = null,
        array $errors = []
    ) {
        parent::__construct($message, $status);
        $this->status = $status;
        $this->errorCode = $errorCode;
        $this->correlationId = $correlationId;
        $this->retryAfter = $retryAfter;
        $this->errors = $errors;
    }

    /**
     * The exception of this kind of answer.
     *
     * @param string[] $errors
     */
    public static function of(
        string $message,
        int $status,
        string $errorCode = '',
        ?string $correlationId = null,
        ?int $retryAfter = null,
        array $errors = []
    ): self {
        $kinds = [
            400 => ValidationException::class,
            401 => AuthenticationException::class,
            402 => PlanLimitException::class,
            403 => PermissionException::class,
            404 => NotFoundException::class,
            409 => ConflictException::class,
            413 => ValidationException::class,
            415 => ValidationException::class,
            422 => ValidationException::class,
            429 => RateLimitException::class,
        ];
        $kind = $kinds[$status] ?? ($status >= 500 ? ServerException::class : self::class);
        return new $kind($message, $status, $errorCode, $correlationId, $retryAfter, $errors);
    }

    /** HTTP status. */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** GuardVid's stable code, such as AB_VIEWER_REQUIRED. Empty when there was none. */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** Give this to GuardVid's support: it finds the request in the logs. */
    public function getCorrelationId(): ?string
    {
        return $this->correlationId;
    }

    /** Seconds to wait before trying again, when GuardVid said so. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    /**
     * Each wrong field, when there are several.
     *
     * @return string[]
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
