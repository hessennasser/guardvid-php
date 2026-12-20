<?php

declare(strict_types=1);

namespace GuardVid\Laravel\Events;

use GuardVid\Event;

/** A Laravel event made from a webhook that was checked. */
abstract class GuardVidEvent
{
    /** @var Event */
    public $event;

    final public function __construct(Event $event)
    {
        $this->event = $event;
    }
}
