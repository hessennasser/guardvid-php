<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;

/** A group of calls. */
abstract class Resource
{
    /** @var Client */
    protected $client;

    /** @internal */
    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Every item of a paged list, asking for the next page when it is needed.
     *
     * @param callable(int):array<array-key,mixed> $load Gives one page.
     * @param string $items The field with the items.
     * @return \Generator<int,array<array-key,mixed>>
     */
    protected static function pages(callable $load, string $items = 'data'): \Generator
    {
        $seen = 0;
        for ($page = 1; ; $page++) {
            $answer = $load($page);
            $rows = isset($answer[$items]) && is_array($answer[$items]) ? $answer[$items] : [];
            foreach ($rows as $row) {
                $seen++;
                if (is_array($row)) {
                    yield $row;
                }
            }
            $pagination = $answer['pagination'] ?? null;
            $more = is_array($pagination)
                ? !empty($pagination['hasNextPage'])
                : isset($answer['total']) && $seen < $answer['total'];
            if (!$more || !$rows) {
                return;
            }
        }
    }

    /** The content of a file, refused when it is larger than allowed. */
    protected static function read(string $path, int $largest, string $hint = ''): string
    {
        $size = is_file($path) && is_readable($path) ? filesize($path) : false;
        if ($size === false || $size === 0) {
            throw new \InvalidArgumentException('This file is missing, empty or not readable: ' . $path);
        }
        if ($size > $largest) {
            throw new \InvalidArgumentException(
                sprintf('%s is larger than %d MB. %s', $path, (int) ($largest / 1048576), $hint)
            );
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new \InvalidArgumentException('This file is not readable: ' . $path);
        }
        return $content;
    }
}
