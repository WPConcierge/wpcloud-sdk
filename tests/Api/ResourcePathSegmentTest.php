<?php

declare(strict_types=1);

namespace WPConcierge\WPCloud\Tests\Api;

use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Throwable;
use WPConcierge\WPCloud\Api\Backups;
use WPConcierge\WPCloud\Api\Domains;
use WPConcierge\WPCloud\Api\Sites;
use WPConcierge\WPCloud\Api\Ssh;
use WPConcierge\WPCloud\Exceptions\ApiException;
use WPConcierge\WPCloud\Exceptions\InvalidPathSegmentException;
use WPConcierge\WPCloud\Http\ApiClient;
use WPConcierge\WPCloud\Tests\ApiTestCase;

/**
 * Dot segments in caller-supplied path values (wpcloud-sdk#9).
 *
 * Resource::path() rawurlencode()s each segment, but rawurlencode() leaves `.`
 * and `..` untouched, and Symfony HttpClient resolves dot segments when it
 * builds the URL. A caller value of `..` therefore walks the request up the
 * path — `site-meta/123/../update` reaches `site-meta/123/update` — and hits a
 * different WP Cloud endpoint from the one the method names. A segment that is
 * exactly `.` or `..` must be refused before any request is sent.
 *
 * The refusal cases run through several resources (GET, POST, the streaming
 * download path, a delegating accessor, and a dot segment in the middle of the
 * path as well as at its end), so a fix confined to one resource cannot pass.
 */
final class ResourcePathSegmentTest extends ApiTestCase
{
    /** @var list<array{method: string, url: string}> */
    private array $requests = [];

    /**
     * Every resource call that places a caller value in a path segment, crossed
     * with both dot segments. Each closure takes the client and the segment
     * value; `$valid` is a value the same call accepts, used as the control
     * that proves the request counter can see this call at all.
     *
     * @return array<string, array{Closure(ApiClient, string): mixed, string, string}>
     */
    public static function dotSegmentProvider(): array
    {
        $calls = [
            'Ssh::getUser (final segment, GET)'      => static fn (ApiClient $a, string $s): mixed => (new Ssh($a))->getUser($s),
            'Ssh::removeUser (middle segment, POST)' => static fn (ApiClient $a, string $s): mixed => (new Ssh($a))->removeUser('wpcloud', $s, 'bob'),
            'Domains::checkCanHost (delegating)'     => static fn (ApiClient $a, string $s): mixed => (new Domains($a))->checkCanHost('acme', $s),
            'Sites::setMeta (middle segment, POST)'  => static fn (ApiClient $a, string $s): mixed => (new Sites($a))->setMeta('123', $s, 'v'),
            'Backups::info (final segment, GET)'     => static fn (ApiClient $a, string $s): mixed => (new Backups($a))->info('wpcloud', '123', $s),
            'Backups::download (streaming download)' => static fn (ApiClient $a, string $s): mixed => (new Backups($a))->download('wpcloud', '123', $s),
        ];

        $cases = [];

        foreach ($calls as $label => $call) {
            foreach (['.', '..'] as $segment) {
                $cases[$label . ' with "' . $segment . '"'] = [$call, $segment, 'valid-value'];
            }
        }

        return $cases;
    }

    /**
     * @param Closure(ApiClient, string): mixed $call
     */
    #[DataProvider('dotSegmentProvider')]
    public function testDotSegmentIsRefusedWithInvalidPathSegmentException(Closure $call, string $segment, string $valid): void
    {
        $thrown = $this->invoke($call, $this->recordingClient(), $segment);

        self::assertNotNull($thrown, 'A dot segment was accepted; path() must refuse it.');
        self::assertInstanceOf(InvalidPathSegmentException::class, $thrown);
    }

    /**
     * The refusal is a caller error, not an upstream response: it must be an
     * InvalidArgumentException and must NOT be an ApiException, which callers
     * catch to handle WP Cloud's own error envelopes.
     *
     * @param Closure(ApiClient, string): mixed $call
     */
    #[DataProvider('dotSegmentProvider')]
    public function testDotSegmentRefusalIsAnInvalidArgumentAndNotAnApiException(Closure $call, string $segment, string $valid): void
    {
        $thrown = $this->invoke($call, $this->recordingClient(), $segment);

        // Without this guard a missing throw (null) would pass the negative
        // assertion below vacuously.
        self::assertNotNull($thrown, 'A dot segment was accepted; path() must refuse it.');
        self::assertInstanceOf(InvalidArgumentException::class, $thrown);
        self::assertNotInstanceOf(ApiException::class, $thrown); // @phpstan-ignore staticMethod.alreadyNarrowedType (the named contract; static only while ApiException stays a RuntimeException)
    }

    /**
     * The refusal happens before anything reaches the wire. The same client
     * first carries a valid call — the decoy that proves the counter records
     * this exact resource method — so "no new request" cannot pass merely
     * because the counter is blind to it.
     *
     * @param Closure(ApiClient, string): mixed $call
     */
    #[DataProvider('dotSegmentProvider')]
    public function testDotSegmentSendsNoRequest(Closure $call, string $segment, string $valid): void
    {
        $client = $this->recordingClient();

        self::assertNull($this->invoke($call, $client, $valid), 'The control call with a valid segment threw.');
        self::assertCount(1, $this->requests, 'The control call was not recorded; the counter cannot see this method.');

        $this->invoke($call, $client, $segment);

        self::assertCount(1, $this->requests, 'A request was sent for a dot segment: ' . ($this->requests[1]['url'] ?? ''));
    }

    /**
     * The message states the problem. It need not (and this test does not
     * require it to) echo the offending value.
     */
    public function testRefusalMessageNamesThePathSegmentProblem(): void
    {
        $thrown = $this->invoke(
            static fn (ApiClient $a, string $s): mixed => (new Ssh($a))->getUser($s),
            $this->recordingClient(),
            '..',
        );

        self::assertNotNull($thrown, 'A dot segment was accepted; path() must refuse it.');
        self::assertNotSame('', $thrown->getMessage());
        self::assertStringContainsStringIgnoringCase('segment', $thrown->getMessage());
    }

    /**
     * Values that contain dots but are not themselves dot segments, and the
     * encoded path segment each must produce. None of these may be refused.
     *
     * @return array<string, array{string, string}>
     */
    public static function nonDotSegmentProvider(): array
    {
        return [
            'dots inside a value'         => ['a..b', 'a..b'],
            'three dots'                  => ['...', '...'],
            'leading dot'                 => ['.well-known', '.well-known'],
            'ordinary domain'             => ['example.com', 'example.com'],
            'percent-encoded dot-dot'     => ['%2e%2e', '%252e%252e'],
            'dot-dot followed by a slash' => ['../etc', '..%2Fetc'],
            'dot followed by a slash'     => ['./', '.%2F'],
        ];
    }

    #[DataProvider('nonDotSegmentProvider')]
    public function testNonDotSegmentValueIsSentOnAGet(string $value, string $encoded): void
    {
        (new Ssh($this->client()))->getUser($value);

        $this->assertGet('get-ssh-user/' . $encoded);
    }

    #[DataProvider('nonDotSegmentProvider')]
    public function testNonDotSegmentValueIsSentOnAPostInTheMiddleOfThePath(string $value, string $encoded): void
    {
        (new Sites($this->client()))->setMeta('123', $value, 'v');

        $this->assertPost('site-meta/123/' . $encoded . '/update');
    }

    #[DataProvider('nonDotSegmentProvider')]
    public function testNonDotSegmentValueIsSentOnADownload(string $value, string $encoded): void
    {
        $client = $this->recordingClient();

        (new Backups($client))->download('wpcloud', '123', $value);

        self::assertSame(
            [['method' => 'GET', 'url' => self::BASE_URL . 'site-backup-get/wpcloud/123/' . $encoded]],
            $this->requests,
        );
    }

    /**
     * An empty segment is out of scope for wpcloud-sdk#9. This pins only that
     * the dot-segment check does not start refusing it: the request still goes
     * out, to the same URL it reaches today.
     */
    public function testEmptySegmentBehaviourIsUnchanged(): void
    {
        (new Ssh($this->client()))->getUser('');

        $this->assertGet('get-ssh-user/');
    }

    /**
     * Build an ApiClient whose transport appends every request it sees to
     * {@see $requests}, so a test can count what reached the wire.
     */
    private function recordingClient(): ApiClient
    {
        $this->requests = [];

        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url];

            return new MockResponse('{"message":"OK","data":[]}', ['http_code' => 200]);
        });

        return new ApiClient($http, 'test-key');
    }

    /**
     * Run a resource call and return what it threw, or null if it returned.
     *
     * @param Closure(ApiClient, string): mixed $call
     */
    private function invoke(Closure $call, ApiClient $client, string $segment): ?Throwable
    {
        try {
            $call($client, $segment);
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }
}
