<?php

declare(strict_types=1);

namespace GuardVid\Exception;

/** An upload in parts that stopped. Go on within 24 hours with the option `resume`. */
final class UploadInterruptedException extends GuardVidException
{
    /** @var string */
    private $uploadId;

    public function __construct(string $uploadId, GuardVidException $reason)
    {
        parent::__construct('The upload stopped before the end: ' . $reason->getMessage(), 0, $reason);
        $this->uploadId = $uploadId;
    }

    public function getUploadId(): string
    {
        return $this->uploadId;
    }
}
