<?php

declare(strict_types=1);

namespace GuardVid;

/**
 * Holds a secret text out of reach of var_dump, print_r, var_export, dd and
 * error pages. They read the fields of an object, and this one has none.
 *
 * @internal
 */
final class Secret
{
    /** @var array<int,string> */
    private static $values = [];

    public function __construct(
        #[\SensitiveParameter]
        string $value
    ) {
        self::$values[spl_object_id($this)] = $value;
    }

    public function reveal(): string
    {
        return self::$values[spl_object_id($this)];
    }

    public function __destruct()
    {
        $id = spl_object_id($this);
        unset(self::$values[$id]);
    }

    private function __clone()
    {
    }

    /** @return array<string,string> */
    public function __debugInfo(): array
    {
        return ['value' => '[hidden]'];
    }

    /** @return array<string,mixed> */
    public function __serialize(): array
    {
        throw new \LogicException('A GuardVid secret cannot be serialized.');
    }
}
