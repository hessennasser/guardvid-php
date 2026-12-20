<?php

declare(strict_types=1);

namespace GuardVid\Tests\Unit;

use GuardVid\Event;
use GuardVid\Exception\InvalidSignatureException;
use GuardVid\Webhook;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_test';

    private static function sign(string $body, int $time, string $secret = self::SECRET): string
    {
        return "t=$time,v1=" . hash_hmac('sha256', "$time.$body", $secret);
    }

    /** The hex was made with openssl and with Python, not with this library. */
    public function testKnowsASignatureMadeElsewhere(): void
    {
        $header = 't=1766224800,v1=d1e7d53fc76be8934c351cd679e2ea15bf877b684acbf8cc23db157c623b8986';
        try {
            Webhook::parse('{"id":"evt_1"}', $header, self::SECRET, PHP_INT_MAX);
            self::fail();
        } catch (InvalidSignatureException $problem) {
            // The signature is right; only the body is too short to be an event.
            self::assertStringContainsString('not a GuardVid event', $problem->getMessage());
        }
    }

    public function testReadsAnEvent(): void
    {
        $body = '{"id":"evt_1","type":"lesson.completed","createdAt":"2026-12-20T10:00:00Z","test":true,'
            . '"data":{"student":{"viewerId":"17"},"video":{"id":"v"},"percent":93}}';
        $event = Webhook::parse($body, self::sign($body, time() - 200), self::SECRET);
        self::assertSame(['evt_1', Event::LESSON_COMPLETED, true], [$event->id, $event->type, $event->test]);
        self::assertSame('17', $event->student()['viewerId']);
        self::assertSame('v', $event->video()['id']);
        self::assertSame(93, $event->data['percent']);
    }

    /** @dataProvider refused */
    #[\PHPUnit\Framework\Attributes\DataProvider('refused')]
    public function testRefuses(string $body, string $header): void
    {
        $this->expectException(InvalidSignatureException::class);
        Webhook::parse($body, $header, self::SECRET);
    }

    /** @return array<string,array{string,string}> */
    public static function refused(): array
    {
        $body = '{"id":"evt_1","type":"video.ready"}';
        $now = time();
        return [
            'no header' => [$body, ''],
            'no time' => [$body, 'v1=' . hash_hmac('sha256', ".$body", self::SECRET)],
            'no signature' => [$body, "t=$now"],
            'another secret' => [$body, self::sign($body, $now, 'whsec_other')],
            'a changed body' => [$body . ' ', self::sign($body, $now)],
            'a changed time' => [$body, str_replace("t=$now", 't=' . ($now + 1), self::sign($body, $now))],
            'too old' => [$body, self::sign($body, $now - 400)],
            'from the future' => [$body, self::sign($body, $now + 400)],
            'not JSON' => ['hello', self::sign('hello', $now)],
        ];
    }

    public function testAnEmptySecretIsAMistakeNotAMatch(): void
    {
        $body = '{"id":"evt_1","type":"video.ready"}';
        $this->expectException(\InvalidArgumentException::class);
        Webhook::parse($body, self::sign($body, time(), ''), '');
    }
}
