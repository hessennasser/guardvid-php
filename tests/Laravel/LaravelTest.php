<?php

declare(strict_types=1);

namespace GuardVid\Tests\Laravel;

use GuardVid\Client;
use GuardVid\Laravel\Events\LessonCompleted;
use GuardVid\Laravel\Events\VideoReady;
use GuardVid\Laravel\Events\WebhookReceived;
use GuardVid\Laravel\Facades\GuardVid;
use GuardVid\Laravel\GuardVidServiceProvider;
use GuardVid\Tests\FakeTransport;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;

final class LaravelTest extends TestCase
{
    private const VIDEO = '11111111-2222-4333-8444-555555555555';

    /** @var FakeTransport */
    private $guardvid;

    protected function getPackageProviders($app): array
    {
        return [GuardVidServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.url', 'https://school.example');
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('guardvid.key', 'gv_live_secret_key');
        $app['config']->set('guardvid.webhook_secret', 'whsec_test');
    }

    protected function defineRoutes($router): void
    {
        // As in routes/web.php: with the session and the CSRF check.
        Route::middleware('web')->group(static function (): void {
            Route::guardvidPasses('api/pass');
            Route::guardvidWebhook('hooks/guardvid');
        });
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Laravel leaves the CSRF check out in tests. Here it must run.
        $this->app['env'] = 'production';
        $this->guardvid = new FakeTransport(FakeTransport::json(201, ['tokenId' => 't-1']));
        $this->app->instance(Client::class, new Client('gv_live_secret_key', ['transport' => $this->guardvid, 'retries' => 0]));
    }

    private function student(): User
    {
        return (new User())->forceFill(['id' => 17, 'name' => 'سارة علي', 'email' => 'sara@example.com']);
    }

    private function ask(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/pass/' . self::VIDEO, ['viewerName' => 'Someone Else', 'allowedDomain' => 'https://pirate.example']);
    }

    public function testNobodyGetsAPassWithoutARule(): void
    {
        $this->actingAs($this->student())->ask()->assertStatus(403)->assertJsonPath('error', 'Your account does not have access to this video.');
        self::assertSame([], $this->guardvid->requests);
    }

    public function testAVisitorNeverGetsAPass(): void
    {
        GuardVid::whoMayWatch(static function (): bool {
            return true;
        });
        $this->app->setLocale('ar');
        $this->ask()->assertStatus(401)->assertJsonPath('error', 'يُرجى تسجيل الدخول لمشاهدة هذا الفيديو.');
        self::assertSame([], $this->guardvid->requests);
    }

    public function testAStudentWhoMayWatchGetsAPassInTheirOwnName(): void
    {
        $asked = [];
        GuardVid::whoMayWatch(static function ($user, string $video) use (&$asked): bool {
            $asked = [$user->id, $video];
            return true;
        });
        $this->actingAs($this->student())->ask()->assertStatus(200)->assertExactJson(['tokenId' => 't-1']);
        self::assertSame([17, self::VIDEO], $asked);
        self::assertSame([
            'allowedDomain' => 'https://school.example',
            'viewerId' => '17',
            'viewerName' => 'سارة علي',
            'viewerEmail' => 'sara@example.com',
            'expiresInMinutes' => 120,
        ], json_decode((string) $this->guardvid->last()->getBody(), true));
    }

    public function testTheRuleCanChangeThePass(): void
    {
        config(['guardvid.allowed_domains' => ['https://a.example', 'https://b.example']]);
        GuardVid::whoMayWatch(static function (): array {
            return ['viewerName' => '01012345678', 'expiresInMinutes' => 60];
        });
        $this->actingAs($this->student())->ask()->assertStatus(200);
        $sent = json_decode((string) $this->guardvid->last()->getBody(), true);
        self::assertSame(['01012345678', 60, '17'], [$sent['viewerName'], $sent['expiresInMinutes'], $sent['viewerId']]);
        self::assertSame(['https://a.example', 'https://b.example'], $sent['allowedDomain']);
    }

    /** @dataProvider noes @param mixed $answer */
    #[\PHPUnit\Framework\Attributes\DataProvider('noes')]
    public function testAnythingButTrueIsANo($answer): void
    {
        GuardVid::whoMayWatch(static function () use ($answer) {
            return $answer;
        });
        $this->actingAs($this->student())->ask()->assertStatus(403);
        self::assertSame([], $this->guardvid->requests);
    }

    /** @return array<int,array{mixed}> */
    public static function noes(): array
    {
        return [[false], [null], [0], [1], ['yes'], [new \stdClass()]];
    }

    public function testTheStudentDoesNotSeeTheReasonOfAFailure(): void
    {
        $this->app->instance(Client::class, new Client('k', ['transport' => new FakeTransport(
            FakeTransport::json(403, ['message' => 'Not in your plan'])
        )]));
        GuardVid::whoMayWatch(static function (): bool {
            return true;
        });
        $answer = $this->actingAs($this->student())->ask()->assertStatus(502);
        self::assertStringNotContainsString('plan', (string) $answer->getContent());
    }

    public function testOnlyAnIdReachesTheRoute(): void
    {
        $this->actingAs($this->student())->postJson('/api/pass/not-an-id')->assertStatus(404);
    }

    public function testTheComponentPrintsThePlayerAndNoKey(): void
    {
        $html = Blade::render('<x-guardvid-player :video="$id" class="wide" nonce="abc" /><x-guardvid-player :video="$id" lang="ar" />', ['id' => self::VIDEO]);
        self::assertSame(1, substr_count($html, 'guardvideo-player.min.js'));
        self::assertSame(2, substr_count($html, 'GuardVideoPlayer.create'));
        self::assertStringContainsString('class="wide"', $html);
        self::assertStringContainsString('nonce="abc"', $html);
        self::assertStringNotContainsString('gv_live', $html);
        preg_match_all('/\}\)\((.+)\);/', $html, $found);
        $first = json_decode($found[1][0], true);
        $second = json_decode($found[1][1], true);
        self::assertSame(self::VIDEO, $first['video']);
        self::assertSame('/api/pass', $first['options']['embedTokenEndpoint']);
        self::assertSame('https://api.guardvid.com', $first['options']['apiBaseUrl']);
        self::assertSame(['en', 'ar'], [$first['options']['lang'], $second['options']['lang']]);
        self::assertNotSame($first['id'], $second['id']);
        self::assertStringContainsString('id="' . $first['id'] . '"', $html);
    }

    public function testAnIdCannotBreakOutOfTheScript(): void
    {
        $html = Blade::render('<x-guardvid-player :video="$id" />', ['id' => '</script><script>alert(1)']);
        self::assertStringNotContainsString('<script>alert', $html);
    }

    /** @param array<string,mixed> $event */
    private function webhook(array $event, string $secret = 'whsec_test'): \Illuminate\Testing\TestResponse
    {
        $body = (string) json_encode($event);
        $time = time();
        return $this->call('POST', '/hooks/guardvid', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_GUARDVID_SIGNATURE' => "t=$time,v1=" . hash_hmac('sha256', "$time.$body", $secret),
        ], $body);
    }

    public function testAWebhookFiresItsEventOnce(): void
    {
        Event::fake([WebhookReceived::class, LessonCompleted::class, VideoReady::class]);
        $event = ['id' => 'evt_1', 'type' => 'lesson.completed', 'data' => ['student' => ['viewerId' => '17']]];
        $this->webhook($event)->assertStatus(200);
        $this->webhook($event)->assertStatus(200)->assertJsonPath('repeated', true);
        Event::assertDispatchedTimes(WebhookReceived::class, 1);
        Event::assertDispatchedTimes(LessonCompleted::class, 1);
        Event::assertDispatched(LessonCompleted::class, static function (LessonCompleted $fired): bool {
            return $fired->event->student()['viewerId'] === '17';
        });
        Event::assertNotDispatched(VideoReady::class);
        $this->webhook(['id' => 'evt_2', 'type' => 'something.new'])->assertStatus(200);
        Event::assertDispatchedTimes(WebhookReceived::class, 2);
    }

    public function testAWebhookWithAnotherSignatureDoesNothing(): void
    {
        Event::fake([WebhookReceived::class]);
        $this->webhook(['id' => 'evt_1', 'type' => 'video.ready'], 'whsec_other')->assertStatus(400);
        $this->postJson('/hooks/guardvid', ['id' => 'evt_1', 'type' => 'video.ready'])->assertStatus(400);
        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function testAnEventThatFailedCanComeAgain(): void
    {
        $tries = 0;
        Event::listen(VideoReady::class, static function () use (&$tries): void {
            if (++$tries === 1) {
                throw new \RuntimeException('The database is away');
            }
        });
        $this->webhook(['id' => 'evt_1', 'type' => 'video.ready'])->assertStatus(500);
        $this->webhook(['id' => 'evt_1', 'type' => 'video.ready'])->assertStatus(200);
        self::assertSame(2, $tries);
    }

    public function testTheFacadeReachesTheClient(): void
    {
        self::assertSame(['tokenId' => 't-1'], GuardVid::videos()->get('v1'));
    }

    public function testAMissingKeyIsSaidClearly(): void
    {
        $this->app->forgetInstance(Client::class);
        config(['guardvid.key' => null]);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('GUARDVID_API_KEY');
        $this->app->make(Client::class);
    }
}
