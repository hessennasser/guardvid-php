<?php

declare(strict_types=1);

namespace GuardVid\Laravel;

use Illuminate\Http\Request;

/** Who may watch. Without a rule, nobody. */
final class WatchRule
{
    /** @var callable|null */
    private $rule;

    /** @var callable|null */
    private $liveRule;

    public function set(callable $rule): void
    {
        $this->rule = $rule;
    }

    /** The rule for live lessons. It is its own: an id of a live lesson is not an id of a video. */
    public function setLive(callable $rule): void
    {
        $this->liveRule = $rule;
    }

    /**
     * Asks the rule.
     *
     * @param mixed $user The logged-in user.
     * @return array<string,mixed>|null Options for the pass, or null for no.
     */
    public function ask($user, string $videoId, Request $request): ?array
    {
        return self::read($this->rule ? ($this->rule)($user, $videoId, $request) : false);
    }

    /**
     * Asks the rule for live lessons.
     *
     * @param mixed $user The logged-in user.
     * @return array<string,mixed>|null Options for the pass, or null for no.
     */
    public function askLive($user, string $lessonId, Request $request): ?array
    {
        return self::read($this->liveRule ? ($this->liveRule)($user, $lessonId, $request) : false);
    }

    /**
     * @param mixed $answer
     * @return array<string,mixed>|null
     */
    private static function read($answer): ?array
    {
        if (is_array($answer)) {
            /** @var array<string,mixed> $answer */
            return $answer;
        }
        // Only a real true: a rule that returns a model or a number by mistake stays closed.
        return $answer === true ? [] : null;
    }
}
