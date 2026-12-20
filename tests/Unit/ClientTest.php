<?php

declare(strict_types=1);

namespace GuardVid\Tests\Unit;

use GuardVid\Client;
use GuardVid\Exception\ApiException;
use GuardVid\Exception\AuthenticationException;
use GuardVid\Exception\ConflictException;
use GuardVid\Exception\ConnectionException;
use GuardVid\Exception\GuardVidException;
use GuardVid\Exception\NotFoundException;
use GuardVid\Exception\PermissionException;
use GuardVid\Exception\PlanLimitException;
use GuardVid\Exception\RateLimitException;
use GuardVid\Exception\ServerException;
use GuardVid\Exception\ValidationException;
use GuardVid\Http\Response;
use GuardVid\Tests\FakeTransport;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private const KEY = 'gv_live_very_secret_key';

    /** @var float[] */
    private $slept = [];

    /** @param array<string,mixed> $options */
    private function client(FakeTransport $transport, array $options = []): Client
    {
        $this->slept = [];
        return new Client(self::KEY, $options + [
            'transport' => $transport,
            'sleep' => function (float $seconds): void {
                $this->slept[] = $seconds;
            },
        ]);
    }

    public function testSendsTheKeyToTheStableAddress(): void
    {
        $transport = new FakeTransport(FakeTransport::json(200, ['id' => 'v1']));
        self::assertSame(['id' => 'v1'], $this->client($transport)->videos()->get('a/../b'));
        $request = $transport->last();
        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api.guardvid.com/v1/videos/a%2F..%2Fb', $request->getUrl());
        self::assertSame(self::KEY, $request->getHeaders()['X-API-Key']);
        self::assertArrayNotHasKey('Idempotency-Key', $request->getHeaders());
        self::assertSame(30.0, $request->getTimeout());
    }

    public function testAPassLastsTwoHoursWhenNothingElseIsSaid(): void
    {
        $transport = new FakeTransport(FakeTransport::json(201, ['tokenId' => 't']), FakeTransport::json(201, ['tokenId' => 't']));
        $passes = $this->client($transport)->passes();
        $passes->create('v1', 'https://school.example', ['viewerId' => 17, 'viewerName' => 'سارة']);
        self::assertSame(
            '{"allowedDomain":"https://school.example","viewerId":"17","viewerName":"سارة","expiresInMinutes":120}',
            $transport->last()->getBody()
        );
        $passes->create('v1', ['https://a.example', 'https://b.example'], ['expiresInMinutes' => 30]);
        self::assertSame(
            '{"allowedDomain":["https://a.example","https://b.example"],"expiresInMinutes":30}',
            $transport->last()->getBody()
        );
    }

    public function testAWrongOptionNameIsNotLost(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('viewer_id');
        $this->client(new FakeTransport())->passes()->create('v1', 'https://school.example', ['viewer_id' => 'x']);
    }

    /** @dataProvider badIds */
    #[\PHPUnit\Framework\Attributes\DataProvider('badIds')]
    public function testAnEmptyIdNeverReachesTheServer(string $id): void
    {
        $transport = new FakeTransport();
        try {
            $this->client($transport)->videos()->delete($id);
            self::fail('It was sent.');
        } catch (\InvalidArgumentException $expected) {
            self::assertSame([], $transport->requests);
        }
    }

    /** @return array<string,array{string}> */
    public static function badIds(): array
    {
        return ['empty' => [''], 'space' => [' '], 'dots' => ['..']];
    }

    public function testARepeatedPostKeepsItsIdempotencyKey(): void
    {
        $transport = new FakeTransport(
            new ConnectionException('timeout'),
            FakeTransport::json(409, ['code' => 'IDEMPOTENCY_IN_PROGRESS', 'message' => 'running']),
            FakeTransport::json(201, ['tokenId' => 't'])
        );
        $this->client($transport)->passes()->create('v1', 'https://school.example');
        $keys = array_map(static function ($request): string {
            return $request->getHeaders()['Idempotency-Key'];
        }, $transport->requests);
        self::assertCount(3, $keys);
        self::assertCount(1, array_unique($keys));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $keys[0]);
        self::assertCount(2, $this->slept);
        self::assertGreaterThan($this->slept[0], $this->slept[1]);

        $transport = new FakeTransport(FakeTransport::json(201), FakeTransport::json(201));
        $passes = $this->client($transport)->passes();
        $passes->create('v1', 'https://school.example', ['idempotencyKey' => 'order-5']);
        self::assertSame('order-5', $transport->last()->getHeaders()['Idempotency-Key']);
        $passes->create('v1', 'https://school.example');
        self::assertNotSame($keys[0], $transport->last()->getHeaders()['Idempotency-Key']);
    }

    /** @dataProvider usedKeys */
    #[\PHPUnit\Framework\Attributes\DataProvider('usedKeys')]
    public function testAnIdempotencyKeyThatCannotHelpIsNotSentAgain(int $status, string $code): void
    {
        $transport = new FakeTransport(FakeTransport::json($status, ['code' => $code, 'message' => 'No']));
        try {
            $this->client($transport)->passes()->create('v1', 'https://school.example');
            self::fail();
        } catch (ApiException $problem) {
            self::assertSame($code, $problem->getErrorCode());
            self::assertCount(1, $transport->requests);
        }
    }

    /** @return array<int,array{int,string}> */
    public static function usedKeys(): array
    {
        return [[409, 'IDEMPOTENCY_DONE'], [429, 'IDEMPOTENCY_LIMIT'], [422, 'IDEMPOTENCY_KEY_REUSED']];
    }

    public function testAPostWithoutTheKeyIsSentOnlyOnce(): void
    {
        $transport = new FakeTransport(new ConnectionException('cut'));
        try {
            $this->client($transport)->passes()->create('v1', 'https://school.example', ['idempotencyKey' => false]);
            self::fail();
        } catch (ConnectionException $expected) {
            self::assertCount(1, $transport->requests);
            self::assertArrayNotHasKey('Idempotency-Key', $transport->last()->getHeaders());
        }
    }

    public function testWaitsAsLongAsTheServerAsked(): void
    {
        $transport = new FakeTransport(FakeTransport::json(429, [], ['Retry-After' => '7']), FakeTransport::json(200));
        $this->client($transport)->videos()->get('v1');
        self::assertSame([7.0], $this->slept);
    }

    public function testDoesNotHoldAPageForALongWait(): void
    {
        $transport = new FakeTransport(FakeTransport::json(429, ['message' => 'Slow down'], ['Retry-After' => '120']));
        try {
            $this->client($transport)->videos()->get('v1');
            self::fail();
        } catch (RateLimitException $problem) {
            self::assertSame(120, $problem->getRetryAfter());
            self::assertSame([], $this->slept);
        }
    }

    public function testGivesUpAfterTheTriesItHas(): void
    {
        $answers = [FakeTransport::json(503), FakeTransport::json(500), FakeTransport::json(500), FakeTransport::json(502, ['message' => 'Down'])];
        $transport = new FakeTransport(...$answers);
        try {
            $this->client($transport)->videos()->get('v1');
            self::fail();
        } catch (ServerException $problem) {
            self::assertSame(502, $problem->getStatus());
            self::assertCount(4, $transport->requests);
        }
        $transport = new FakeTransport(FakeTransport::json(503));
        $this->expectException(ServerException::class);
        $this->client($transport, ['retries' => 0])->videos()->get('v1');
    }

    public function testABusyServerThatAnswersWithAPageIsTriedAgain(): void
    {
        // What nginx sends for too many requests a second: no JSON, no Retry-After.
        $busy = new Response(503, ['Content-Type' => 'text/html'], '<html><h1>503 Service Temporarily Unavailable</h1></html>');

        $transport = new FakeTransport($busy, $busy, $busy, FakeTransport::json(200, ['id' => 'v1']));
        self::assertSame(['id' => 'v1'], $this->client($transport)->videos()->get('v1'));
        self::assertCount(3, $this->slept);
        foreach ([1, 2, 4] as $try => $least) {
            self::assertGreaterThanOrEqual($least, $this->slept[$try]);
            self::assertLessThanOrEqual($least * 1.25, $this->slept[$try]);
        }

        // A POST too, with the same Idempotency-Key.
        $transport = new FakeTransport($busy, FakeTransport::json(201, ['tokenId' => 't']));
        $this->client($transport)->passes()->create('v1', 'https://school.example');
        self::assertCount(2, $transport->requests);
        self::assertSame(
            $transport->requests[0]->getHeaders()['Idempotency-Key'],
            $transport->requests[1]->getHeaders()['Idempotency-Key']
        );

        // Without that header only once, and the error is in words, not the page.
        $transport = new FakeTransport($busy);
        try {
            $this->client($transport)->passes()->create('v1', 'https://school.example', ['idempotencyKey' => false]);
            self::fail();
        } catch (ServerException $problem) {
            self::assertCount(1, $transport->requests);
            self::assertSame(503, $problem->getStatus());
            self::assertStringContainsString('too many requests', $problem->getMessage());
            self::assertStringNotContainsString('<', $problem->getMessage());
        }
    }

    /** @dataProvider kinds @param class-string<ApiException> $class */
    #[\PHPUnit\Framework\Attributes\DataProvider('kinds')]
    public function testEachKindOfErrorHasItsException(int $status, string $class): void
    {
        $transport = new FakeTransport(FakeTransport::json($status, [
            'statusCode' => $status,
            'code' => 'SOME_CODE',
            'message' => 'Two things are wrong',
            'errors' => ['one', 'two'],
            'correlationId' => 'c-1',
        ]));
        try {
            $this->client($transport, ['retries' => 0])->videos()->get('v1');
            self::fail();
        } catch (ApiException $problem) {
            self::assertSame($class, get_class($problem));
            self::assertInstanceOf(GuardVidException::class, $problem);
            self::assertSame('Two things are wrong', $problem->getMessage());
            self::assertSame([$status, 'SOME_CODE', 'c-1', null], [
                $problem->getStatus(), $problem->getErrorCode(), $problem->getCorrelationId(), $problem->getRetryAfter(),
            ]);
            self::assertSame(['one', 'two'], $problem->getErrors());
            self::assertCount(1, $transport->requests);
        }
    }

    /** @return array<int,array{int,class-string<ApiException>}> */
    public static function kinds(): array
    {
        return [
            [400, ValidationException::class], [401, AuthenticationException::class], [402, PlanLimitException::class],
            [403, PermissionException::class], [404, NotFoundException::class], [409, ConflictException::class],
            [413, ValidationException::class], [418, ApiException::class], [422, ValidationException::class],
            [429, RateLimitException::class], [500, ServerException::class],
        ];
    }

    public function testARedirectIsAnErrorAndIsNotFollowed(): void
    {
        $transport = new FakeTransport(new Response(302, ['Location' => 'https://evil.example/']));
        try {
            $this->client($transport)->videos()->get('v1');
            self::fail();
        } catch (ApiException $problem) {
            self::assertSame(302, $problem->getStatus());
            self::assertStringNotContainsString('evil', $problem->getMessage());
            self::assertCount(1, $transport->requests);
        }
    }

    public function testAPageInsteadOfJsonIsAnError(): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('not JSON');
        $this->client(new FakeTransport(new Response(200, [], '<html>')))->videos()->get('v1');
    }

    public function testTheKeyIsNeverShown(): void
    {
        $transport = new FakeTransport(
            FakeTransport::json(400, ['message' => 'Bad key ' . self::KEY, 'errors' => [self::KEY]]),
            new ConnectionException('proxy said ' . self::KEY)
        );
        $client = $this->client($transport, ['retries' => 0]);
        $shown = '';
        foreach ([1, 2] as $_) {
            try {
                $client->videos()->get('v1');
            } catch (GuardVidException $problem) {
                $shown .= $problem->getMessage() . print_r($problem instanceof ApiException ? $problem->getErrors() : [], true);
            }
        }
        ob_start();
        var_dump($client, $client->videos(), $transport->last());
        $shown .= (string) ob_get_clean();
        $shown .= print_r($client, true) . print_r((array) $client, true) . json_encode($client);
        $shown .= var_export(new \GuardVid\Secret(self::KEY), true) . print_r((array) $transport->last(), true);
        self::assertStringContainsString('[hidden]', $shown);
        self::assertStringNotContainsString(self::KEY, $shown);

        $this->expectException(\LogicException::class);
        serialize(new \GuardVid\Secret(self::KEY));
    }

    /** @dataProvider badKeys */
    #[\PHPUnit\Framework\Attributes\DataProvider('badKeys')]
    public function testAKeyThatWouldBreakTheHeaderIsRefusedWithoutShowingIt(string $key): void
    {
        try {
            new Client($key);
            self::fail();
        } catch (\InvalidArgumentException $problem) {
            self::assertStringNotContainsString('abc', $problem->getMessage());
        }
    }

    /** @return array<string,array{string}> */
    public static function badKeys(): array
    {
        return ['empty' => [''], 'line break' => ["abc\r\nX-Other: 1"], 'arabic' => ['abcمفتاح']];
    }

    public function testListsAskForTheNextPageOnlyWhenNeeded(): void
    {
        $page = static function (int $number, bool $more): Response {
            return FakeTransport::json(200, ['data' => [['id' => "a$number"], ['id' => "b$number"]], 'pagination' => ['hasNextPage' => $more]]);
        };
        $transport = new FakeTransport($page(1, true), $page(2, false));
        $ids = [];
        foreach ($this->client($transport)->videos()->all(['search' => 'درس & 1']) as $video) {
            $ids[] = $video['id'];
            if ($video['id'] === 'b1') {
                self::assertCount(1, $transport->requests);
            }
        }
        self::assertSame(['a1', 'b1', 'a2', 'b2'], $ids);
        self::assertStringContainsString('page=2&search=%D8%AF%D8%B1%D8%B3%20%26%201&limit=50', $transport->last()->getUrl());

        $transport = new FakeTransport(
            FakeTransport::json(200, ['data' => [['viewerId' => '1']], 'total' => 2]),
            FakeTransport::json(200, ['data' => [['viewerId' => '2']], 'total' => 2])
        );
        self::assertCount(2, iterator_to_array($this->client($transport)->students()->all()));
    }

    public function testEveryOtherCallGoesToItsRoute(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'gv');
        file_put_contents((string) $file, "1\n00:00:01,000 --> 00:00:02,000\nمرحبا\n");
        $client = $this->client($transport = new FakeTransport(...array_fill(0, 40, FakeTransport::json(200, ['released' => 3]))));
        $calls = [
            'DELETE /videos/v/embed-token/t' => [$client->passes(), 'stop', ['v', 't']],
            'GET /videos/embed-tokens/by-api-key' => [$client->passes(), 'list', []],
            'PATCH /videos/v {"title":"x"}' => [$client->videos(), 'update', ['v', ['title' => 'x']]],
            'DELETE /videos/v' => [$client->videos(), 'delete', ['v']],
            'POST /imports {"url":"https://x.example/a.mp4","title":"x"}' => [$client->videos(), 'import', ['https://x.example/a.mp4', ['title' => 'x']]],
            'GET /uploads?page=1&limit=20' => [$client->uploads(), 'list', []],
            'DELETE /imports/i' => [$client->imports(), 'cancel', ['i']],
            'GET /videos/v/subtitles' => [$client->subtitles(), 'list', ['v']],
            'GET /videos/v/subtitles/ar' => [$client->subtitles(), 'get', ['v', 'ar']],
            'PUT /videos/v/subtitles/ar' => [$client->subtitles(), 'upload', ['v', 'ar', $file, ['label' => 'العربية', 'isDefault' => true]]],
            'DELETE /videos/v/subtitles/ar' => [$client->subtitles(), 'delete', ['v', 'ar']],
            'GET /videos/v/chapters' => [$client->chapters(), 'get', ['v']],
            'PUT /videos/v/chapters {"chapters":[{"start":0,"title":"x"}]}' => [$client->chapters(), 'set', ['v', [['start' => 0, 'title' => 'x']]]],
            'PUT /videos/v/poster {"atSeconds":2.0}' => [$client->poster(), 'fromVideo', ['v', 2]],
            'PUT /videos/v/poster' => [$client->poster(), 'upload', ['v', $file]],
            'DELETE /videos/v/poster' => [$client->poster(), 'reset', ['v']],
            'GET /folders/hierarchy' => [$client->folders(), 'tree', []],
            'GET /folders/f' => [$client->folders(), 'get', ['f']],
            'GET /folders/search/a%20b' => [$client->folders(), 'search', ['a b']],
            'POST /folders {"name":"n","parent_folder_id":"p"}' => [$client->folders(), 'create', ['n', 'p']],
            'PATCH /folders/f {"name":"n"}' => [$client->folders(), 'update', ['f', 'n']],
            'POST /folders/move {"folderIds":["a"],"targetFolderId":"b"}' => [$client->folders(), 'move', [['a'], 'b']],
            'DELETE /folders/f' => [$client->folders(), 'delete', ['f']],
            'GET /students?search=sara' => [$client->students(), 'list', [['search' => 'sara']]],
            'GET /students/progress?viewerId=7&videoIds=a%2Cb' => [$client->students(), 'progress', [['viewerId' => '7', 'videoIds' => ['a', 'b']]]],
            'GET /videos/v/students?page=2&limit=5' => [$client->students(), 'ofVideo', ['v', 2, 5]],
            'GET /student-devices?search=sara' => [$client->devices(), 'list', [['search' => 'sara']]],
            'DELETE /student-devices/d' => [$client->devices(), 'release', ['d']],
            'POST /student-devices/release-all {"viewerId":"7"}' => [$client->devices(), 'releaseAll', [['viewerId' => '7']]],
            'GET /webhooks' => [$client->webhooks(), 'list', []],
            'GET /webhooks/w' => [$client->webhooks(), 'get', ['w']],
            'POST /webhooks {"url":"https://x.example","events":["video.ready"],"name":"n"}' => [$client->webhooks(), 'create', ['https://x.example', ['video.ready'], 'n']],
            'PATCH /webhooks/w {"active":false}' => [$client->webhooks(), 'update', ['w', ['active' => false]]],
            'DELETE /webhooks/w' => [$client->webhooks(), 'delete', ['w']],
            'POST /webhooks/w/secret' => [$client->webhooks(), 'newSecret', ['w']],
            'POST /webhooks/w/test' => [$client->webhooks(), 'test', ['w']],
            'GET /webhooks/w/deliveries?page=1&limit=20' => [$client->webhooks(), 'deliveries', ['w']],
            'POST /webhooks/w/deliveries/d/resend' => [$client->webhooks(), 'resend', ['w', 'd']],
        ];
        foreach ($calls as $expected => [$group, $method, $arguments]) {
            $answer = $group->$method(...$arguments);
            $request = $transport->last();
            $sent = $request->getMethod() . ' ' . substr($request->getUrl(), strlen(Client::BASE_URL));
            if (($request->getHeaders()['Content-Type'] ?? '') === 'application/json') {
                $sent .= ' ' . $request->getBody();
            }
            self::assertSame($expected, $sent);
            if ($method === 'releaseAll') {
                self::assertSame(3, $answer);
            }
            if ($method === 'upload' && $arguments[1] === 'ar') {
                self::assertStringContainsString('filename="subtitles.srt"', (string) $request->getBody());
                self::assertStringContainsString("name=\"isDefault\"\r\n\r\ntrue\r\n", (string) $request->getBody());
            }
        }
        unlink((string) $file);
    }
}
