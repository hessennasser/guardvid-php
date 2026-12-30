<?php

declare(strict_types=1);

namespace GuardVid;

/** Something that happened, from a webhook that was checked. */
final class Event
{
    public const VIDEO_READY = 'video.ready';
    public const VIDEO_FAILED = 'video.failed';
    public const LESSON_COMPLETED = 'lesson.completed';
    public const USAGE_WARNING = 'usage.warning';
    public const SHARING_SUSPECTED = 'sharing.suspected';
    public const PLAYER_UPDATE_REQUIRED = 'player.update_required';
    /** Sent by the test button. */
    public const TEST = 'webhook.test';

    /** @var string The same when the event is sent again: handle each id once. */
    public $id;

    /** @var string One of the constants, or a newer type this version does not know. */
    public $type;

    /** @var string When it happened, as an ISO 8601 date. */
    public $createdAt;

    /** @var bool Whether it is about a test video. */
    public $test;

    /** @var array<array-key,mixed> */
    public $data;

    /** @param array<array-key,mixed> $data */
    public function __construct(string $id, string $type, string $createdAt = '', bool $test = false, array $data = [])
    {
        $this->id = $id;
        $this->type = $type;
        $this->createdAt = $createdAt;
        $this->test = $test;
        $this->data = $data;
    }

    /**
     * The video of the event: id, title, folderId and durationSeconds.
     *
     * @return array<array-key,mixed>
     */
    public function video(): array
    {
        return isset($this->data['video']) && is_array($this->data['video']) ? $this->data['video'] : [];
    }

    /**
     * The student of the event: viewerId, viewerEmail and name.
     *
     * @return array<array-key,mixed>
     */
    public function student(): array
    {
        return isset($this->data['student']) && is_array($this->data['student']) ? $this->data['student'] : [];
    }
}
