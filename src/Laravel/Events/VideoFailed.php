<?php

declare(strict_types=1);

namespace GuardVid\Laravel\Events;

/** The file could not become a video. $event->data has the reason. */
final class VideoFailed extends GuardVidEvent
{
}
