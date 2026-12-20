<?php

declare(strict_types=1);

namespace GuardVid\Http;

/**
 * A form with a file. It is made once, so a second try sends the same bytes and
 * GuardVid knows it as the same request.
 */
final class Multipart
{
    /** @var string */
    private $boundary;

    /** @var string */
    private $body = '';

    public function __construct()
    {
        $this->boundary = 'guardvid-' . bin2hex(random_bytes(12));
    }

    /** @param mixed $value Text, number, true or false, or a list of texts. Null is left out. */
    public function field(string $name, $value): self
    {
        if (is_array($value)) {
            foreach ($value as $one) {
                $this->field($name . '[]', $one);
            }
            return $this;
        }
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        if (is_scalar($value)) {
            $this->part('name="' . self::quoted($name) . '"', (string) $value);
        }
        return $this;
    }

    public function file(string $name, string $fileName, string $type, string $content): self
    {
        $this->part(
            'name="' . self::quoted($name) . '"; filename="' . self::quoted($fileName) . "\"\r\nContent-Type: " . $type,
            $content
        );
        return $this;
    }

    public function getContentType(): string
    {
        return 'multipart/form-data; boundary=' . $this->boundary;
    }

    public function getBody(): string
    {
        return $this->body . '--' . $this->boundary . "--\r\n";
    }

    private function part(string $about, string $content): void
    {
        $this->body .= '--' . $this->boundary . "\r\nContent-Disposition: form-data; " . $about . "\r\n\r\n" . $content . "\r\n";
    }

    private static function quoted(string $text): string
    {
        return str_replace(['"', "\r", "\n"], ['%22', '%0D', '%0A'], $text);
    }
}
