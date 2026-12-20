<?php

declare(strict_types=1);

namespace GuardVid\Laravel;

use Illuminate\Http\Request;

/** Who may watch. Without a rule, nobody. */
final class WatchRule
{
    /** @var callable|null */
    private $rule;

    public function set(callable $rule): void
    {
        $this->rule = $rule;
    }

    /**
     * Asks the rule.
     *
     * @param mixed $user The logged-in user.
     * @return array<string,mixed>|null Options for the pass, or null for no.
     */
    public function ask($user, string $videoId, Request $request): ?array
    {
        $answer = $this->rule ? ($this->rule)($user, $videoId, $request) : false;
        if (is_array($answer)) {
            /** @var array<string,mixed> $answer */
            return $answer;
        }
        // Only a real true: a rule that returns a model or a number by mistake stays closed.
        return $answer === true ? [] : null;
    }
}
