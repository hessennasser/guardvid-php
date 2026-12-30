<?php

declare(strict_types=1);

namespace GuardVid\Tests\Unit;

use GuardVid\Client;
use GuardVid\Exception\ApiException;
use GuardVid\Exception\ConnectionException;
use GuardVid\Exception\PlanLimitException;
use GuardVid\Exception\ProcessingFailedException;
use GuardVid\Exception\UploadInterruptedException;
use GuardVid\Exception\WaitTimeoutException;
use GuardVid\Http\Request;
use GuardVid\Http\Response;
use GuardVid\Http\Transport;
use GuardVid\Tests\FakeTransport;
use PHPUnit\Framework\TestCase;

final class UploadTest extends TestCase
{
    /** @var string */
    private $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/درس ' . bin2hex(random_bytes(4)) . '.mp4';
        file_put_contents($this->file, random_bytes(1000));
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    private function client(Transport $transport): Client
    {
        return new Client('gv_test_key', ['transport' => $transport, 'sleep' => static function (): void {
        }]);
    }

    /** A small tus server that breaks when told to: a number of bytes to take before the line is cut. */
    private function tus(int ...$cuts): Transport
    {
        return new class ($cuts) implements Transport {
            /** @var string */
            public $received = '';
            /** @var string[] */
            public $log = [];
            /** @var int[] */
            private $cuts;
            /** @var int */
            private $size = 0;

            /** @param int[] $cuts */
            public function __construct(array $cuts)
            {
                $this->cuts = $cuts;
            }

            public function send(Request $request): Response
            {
                $headers = $request->getHeaders();
                $this->log[] = $request->getMethod();
                if ($request->getMethod() === 'POST') {
                    $this->size = (int) $headers['Upload-Length'];
                    return new Response(201, ['Location' => 'https://another.example/v1/uploads/u-1']);
                }
                if (strpos($request->getUrl(), Client::BASE_URL . '/uploads/u-1') !== 0) {
                    throw new \LogicException('Wrong address');
                }
                $state = ['Upload-Offset' => (string) strlen($this->received), 'Upload-Length' => (string) $this->size];
                if ($request->getMethod() === 'HEAD') {
                    return new Response(200, $state);
                }
                if ($request->getMethod() === 'GET') {
                    return FakeTransport::json(200, ['id' => 'u-1', 'kind' => 'parts', 'status' => 'waiting', 'videoId' => 'u-1']);
                }
                if ((int) $headers['Upload-Offset'] !== strlen($this->received)) {
                    return FakeTransport::json(409, ['code' => 'UPLOAD_OFFSET']);
                }
                $cut = array_shift($this->cuts);
                $this->received .= substr((string) $request->getBody(), 0, $cut ?? PHP_INT_MAX);
                if ($cut !== null) {
                    throw new ConnectionException('cut');
                }
                return new Response(204, ['Upload-Offset' => (string) strlen($this->received)]);
            }
        };
    }

    public function testASmallFileGoesInOneFormThatARepeatSendsAgainByteForByte(): void
    {
        $transport = new FakeTransport(new ConnectionException('cut'), FakeTransport::json(201, ['id' => 'v']));
        $this->client($transport)->videos()->upload($this->file, ['title' => 'Lesson 1', 'tags' => ['a', 'b'], 'contentType' => 'screen', 'qualities' => [720, 480]]);
        [$first, $second] = $transport->requests;
        self::assertSame($first->getBody(), $second->getBody());
        self::assertSame($first->getHeaders(), $second->getHeaders());
        self::assertStringStartsWith('multipart/form-data; boundary=', $first->getHeaders()['Content-Type']);
        self::assertStringContainsString("name=\"title\"\r\n\r\nLesson 1\r\n", (string) $first->getBody());
        self::assertStringContainsString("Content-Type: video/mp4\r\n\r\n" . file_get_contents($this->file) . "\r\n--", (string) $first->getBody());
        self::assertSame(2, substr_count((string) $first->getBody(), 'name="tags[]"'));
        self::assertStringContainsString("name=\"contentType\"\r\n\r\nscreen\r\n", (string) $first->getBody());
        self::assertStringContainsString("name=\"qualities\"\r\n\r\n720,480\r\n", (string) $first->getBody());
        self::assertSame(600.0, $first->getTimeout());
    }

    public function testQualitiesAreForNewVideosOnlyAndNotSentWhenLeftOut(): void
    {
        $transport = new FakeTransport(FakeTransport::json(201, ['id' => 'v']));
        $videos = $this->client($transport)->videos();
        $videos->upload($this->file);
        self::assertStringNotContainsString('qualities', (string) $transport->last()->getBody());
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('qualities');
        $videos->update('v', ['qualities' => [720]]);
    }

    public function testAFileWithAnUnknownTypeIsRefusedBeforeSending(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client(new FakeTransport())->videos()->upload(__FILE__);
    }

    public function testALargeFileArrivesWholeAfterTheLineWasCut(): void
    {
        $server = $this->tus(100, 0, 37);
        $progress = [];
        $started = '';
        $upload = $this->client($server)->videos()->uploadLarge($this->file, [
            'title' => 'Lesson',
            'chunkSize' => 300,
            'onStart' => static function (string $id) use (&$started): void {
                $started = $id;
            },
            'onProgress' => static function (int $sent, int $total) use (&$progress): void {
                $progress[] = $sent;
                self::assertSame(1000, $total);
            },
        ]);
        self::assertSame('u-1', $started);
        self::assertSame('u-1', $upload['videoId']);
        self::assertSame(file_get_contents($this->file), $server->received);
        self::assertSame(0, $progress[0]);
        self::assertSame(1000, end($progress));
        $sorted = $progress;
        sort($sorted);
        self::assertSame($sorted, $progress);
    }

    public function testTheMetadataHasTheNameAndDetails(): void
    {
        $transport = new FakeTransport(static function (Request $request): Response {
            $metadata = $request->getHeaders()['Upload-Metadata'];
            self::assertStringContainsString('title ' . base64_encode('درس'), $metadata);
            self::assertStringContainsString('tags ' . base64_encode('a,b'), $metadata);
            self::assertStringContainsString('contentType ' . base64_encode('camera'), $metadata);
            self::assertStringContainsString('qualities ' . base64_encode('720,480'), $metadata);
            self::assertMatchesRegularExpression('/^filename [A-Za-z0-9+\/=]+,/', $metadata);
            self::assertArrayNotHasKey('Idempotency-Key', $request->getHeaders());
            return FakeTransport::json(402, ['code' => 'PLAN_LIMIT']);
        });
        $this->expectException(PlanLimitException::class);
        $this->client($transport)->videos()->uploadLarge($this->file, ['title' => 'درس', 'tags' => ['a', 'b'], 'contentType' => 'camera', 'qualities' => [720, 480]]);
    }

    public function testAnUploadThatKeepsBreakingCanGoOnLater(): void
    {
        $server = $this->tus(500, ...array_fill(0, 20, 0));
        $client = $this->client($server);
        try {
            $client->videos()->uploadLarge($this->file, ['chunkSize' => 600]);
            self::fail();
        } catch (UploadInterruptedException $problem) {
            self::assertSame('u-1', $problem->getUploadId());
            self::assertInstanceOf(ConnectionException::class, $problem->getPrevious());
            self::assertLessThan(20, count($server->log));
        }

        // Another run of the script, with a line that works now.
        $again = $this->tus();
        $again->received = $server->received;
        (function (): void {
            $this->size = 1000;
        })->call($again);
        $this->client($again)->videos()->uploadLarge($this->file, ['resume' => 'u-1']);
        self::assertSame(file_get_contents($this->file), $again->received);
        self::assertSame(['HEAD', 'PATCH', 'GET'], $again->log);
    }

    public function testAnotherFileCannotContinueAnUpload(): void
    {
        $transport = new FakeTransport(new Response(200, ['Upload-Offset' => '5', 'Upload-Length' => '999']));
        $this->expectException(\InvalidArgumentException::class);
        $this->client($transport)->videos()->uploadLarge($this->file, ['resume' => 'u-1']);
    }

    public function testAnUploadThatEndedSaysWhy(): void
    {
        $transport = new FakeTransport(
            new Response(410),
            FakeTransport::json(200, ['status' => 'failed', 'failure' => 'NOT_A_VIDEO', 'message' => 'This is not a video.'])
        );
        try {
            $this->client($transport)->videos()->uploadLarge($this->file, ['resume' => 'u-1']);
            self::fail();
        } catch (ApiException $problem) {
            self::assertSame(['NOT_A_VIDEO', 'This is not a video.'], [$problem->getErrorCode(), $problem->getMessage()]);
        }
    }

    public function testWaitFollowsAnImportUntilTheVideoIsReady(): void
    {
        $transport = new FakeTransport(
            FakeTransport::json(200, ['status' => 'receiving']),
            FakeTransport::json(200, ['status' => 'done']),
            FakeTransport::json(200, ['id' => 'v', 'status' => 'processing']),
            FakeTransport::json(200, ['id' => 'v', 'status' => 'ready'])
        );
        $seen = [];
        $video = $this->client($transport)->videos()->wait(['kind' => 'link', 'id' => 'v', 'videoId' => 'v'], [
            'onStatus' => static function (string $status) use (&$seen): void {
                $seen[] = $status;
            },
        ]);
        self::assertSame('ready', $video['status']);
        self::assertSame(['receiving', 'done', 'processing', 'ready'], $seen);
        self::assertStringEndsWith('/imports/v', $transport->requests[0]->getUrl());
        self::assertStringEndsWith('/videos/v', $transport->requests[2]->getUrl());
    }

    public function testWaitStopsForAFailureAndForTime(): void
    {
        $failed = ['status' => 'failed', 'failure' => 'LINK_PRIVATE', 'message' => 'Share the file first.'];
        try {
            $this->client(new FakeTransport(FakeTransport::json(200, $failed)))->videos()->wait(['kind' => 'link', 'id' => 'v']);
            self::fail();
        } catch (ProcessingFailedException $problem) {
            self::assertSame('LINK_PRIVATE', $problem->getFailure());
        }
        $this->expectException(WaitTimeoutException::class);
        $this->client(new FakeTransport(...array_fill(0, 3, FakeTransport::json(200, ['status' => 'processing']))))
            ->videos()->wait('v', ['timeout' => 12, 'interval' => 5]);
    }
}
