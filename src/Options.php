<?php

declare(strict_types=1);

namespace GuardVid;

/**
 * Reads arrays of options, and refuses names it does not know: a typing
 * mistake such as viewer_id would otherwise be lost without a word.
 *
 * @internal
 */
final class Options
{
    /**
     * @param array<array-key,mixed> $options
     * @param string[] $known
     */
    public static function check(array $options, array $known): void
    {
        $unknown = array_diff(array_map('strval', array_keys($options)), $known);
        if ($unknown) {
            throw new \InvalidArgumentException(
                'Unknown option: ' . implode(', ', $unknown) . '. Use: ' . implode(', ', $known) . '.'
            );
        }
    }

    /** @param array<array-key,mixed> $options */
    public static function text(array $options, string $name, string $default = ''): string
    {
        $value = $options[$name] ?? null;
        return is_scalar($value) && (string) $value !== '' ? (string) $value : $default;
    }

    /** @param array<array-key,mixed> $options */
    public static function number(array $options, string $name, float $default, float $least): float
    {
        $value = $options[$name] ?? $default;
        if (!is_numeric($value) || $value < $least) {
            throw new \InvalidArgumentException($name . ' must be a number, at least ' . $least . '.');
        }
        return (float) $value;
    }

    /**
     * Only these of the options, without those that are null.
     *
     * @param array<array-key,mixed> $options
     * @param string[] $names
     * @return array<string,mixed>
     */
    public static function only(array $options, array $names): array
    {
        $found = [];
        foreach ($names as $name) {
            if (isset($options[$name])) {
                $found[$name] = $options[$name];
            }
        }
        return $found;
    }
}
