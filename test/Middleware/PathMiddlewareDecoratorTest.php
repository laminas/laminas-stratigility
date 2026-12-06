<?php

declare(strict_types=1);

namespace LaminasTest\Stratigility\Middleware;

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Laminas\Stratigility\Middleware\PathMiddlewareDecorator;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function Laminas\Stratigility\middleware;
use function Laminas\Stratigility\path;
use function rawurldecode;
use function sprintf;
use function var_export;

class PathMiddlewareDecoratorTest extends TestCase
{
    /** @var MockObject&UriInterface */
    private $uri;

    /** @var MockObject&ServerRequestInterface */
    private $request;

    /** @var MockObject&ResponseInterface */
    private $response;

    /** @var MockObject&RequestHandlerInterface */
    private $handler;

    /** @var MockObject&MiddlewareInterface */
    private $toDecorate;

    protected function setUp(): void
    {
        $this->uri        = $this->createMock(UriInterface::class);
        $this->request    = $this->createMock(ServerRequestInterface::class);
        $this->response   = $this->createMock(ResponseInterface::class);
        $this->handler    = $this->createMock(RequestHandlerInterface::class);
        $this->toDecorate = $this->createMock(MiddlewareInterface::class);
    }

    public function testImplementsMiddlewareInterface(): void
    {
        $middleware = new PathMiddlewareDecorator('/foo', $this->toDecorate);
        $this->assertInstanceOf(MiddlewareInterface::class, $middleware);
    }

    public function testDelegatesOriginalRequestToHandlerIfRequestPathIsShorterThanDecoratorPrefix(): void
    {
        $this->uri
            ->method('getPath')
            ->willReturn('/f');
        $this->request
            ->method('getUri')
            ->willReturn($this->uri);
        $this->handler
            ->method('handle')
            ->with($this->request)
            ->willReturn($this->response);

        $this->toDecorate
            ->expects(self::never())
            ->method('process');

        $middleware = new PathMiddlewareDecorator('/foo', $this->toDecorate);

        $this->assertSame(
            $this->response,
            $middleware->process($this->request, $this->handler)
        );
    }

    public function testDelegatesOriginalRequestToHandlerIfRequestPathIsDoesNotMatchDecoratorPath(): void
    {
        $this->uri
            ->method('getPath')
            ->willReturn('/bar');
        $this->request
            ->method('getUri')
            ->willReturn($this->uri);
        $this->handler
            ->method('handle')
            ->with($this->request)
            ->willReturn($this->response);

        $this->toDecorate
            ->expects(self::never())
            ->method('process');

        $middleware = new PathMiddlewareDecorator('/foo', $this->toDecorate);
        $middleware->process($this->request, $this->handler);
    }

    public function testDelegatesOrignalRequestToHandlerIfRequestDoesNotMatchPrefixAtABoundary(): void
    {
        // e.g., if route is "/foo", but path is "/foobar", no match
        $uri     = (new Uri())->withPath('/foobar');
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);
        $response = new Response();

        $middleware = $this->createMock(MiddlewareInterface::class);
        $middleware
            ->expects(self::never())
            ->method('process');

        $decorator = new PathMiddlewareDecorator('/foo', $middleware);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->method('handle')
            ->with($request)
            ->willReturn($response);

        $this->assertSame(
            $response,
            $decorator->process($request, $handler)
        );
    }

    /**
     * @psalm-return array<string, array{
     *     0: string,
     *     1: string,
     *     2: string,
     *     3: bool
     * }>
     */
    public static function nestedPathCombinations(): array
    {
        return [
            // name                      => [$prefix, $nestPrefix, $uriPath,      $expectsHeader ]
            'empty-bare-bare'            => ['',       'foo',    '/foo',          true],
            'empty-bare-bareplus'        => ['',       'foo',    '/foobar',       false],
            'empty-bare-tail'            => ['',       'foo',    '/foo/',         true],
            'empty-bare-tailplus'        => ['',       'foo',    '/foo/bar',      true],
            'empty-tail-bare'            => ['',       'foo/',   '/foo',          true],
            'empty-tail-bareplus'        => ['',       'foo/',   '/foobar',       false],
            'empty-tail-tail'            => ['',       'foo/',   '/foo/',         true],
            'empty-tail-tailplus'        => ['',       'foo/',   '/foo/bar',      true],
            'empty-prefix-bare'          => ['',       '/foo',   '/foo',          true],
            'empty-prefix-bareplus'      => ['',       '/foo',   '/foobar',       false],
            'empty-prefix-tail'          => ['',       '/foo',   '/foo/',         true],
            'empty-prefix-tailplus'      => ['',       '/foo',   '/foo/bar',      true],
            'empty-surround-bare'        => ['',       '/foo/',  '/foo',          true],
            'empty-surround-bareplus'    => ['',       '/foo/',  '/foobar',       false],
            'empty-surround-tail'        => ['',       '/foo/',  '/foo/',         true],
            'empty-surround-tailplus'    => ['',       '/foo/',  '/foo/bar',      true],
            'root-bare-bare'             => ['/',      'foo',    '/foo',          true],
            'root-bare-bareplus'         => ['/',      'foo',    '/foobar',       false],
            'root-bare-tail'             => ['/',      'foo',    '/foo/',         true],
            'root-bare-tailplus'         => ['/',      'foo',    '/foo/bar',      true],
            'root-tail-bare'             => ['/',      'foo/',   '/foo',          true],
            'root-tail-bareplus'         => ['/',      'foo/',   '/foobar',       false],
            'root-tail-tail'             => ['/',      'foo/',   '/foo/',         true],
            'root-tail-tailplus'         => ['/',      'foo/',   '/foo/bar',      true],
            'root-prefix-bare'           => ['/',      '/foo',   '/foo',          true],
            'root-prefix-bareplus'       => ['/',      '/foo',   '/foobar',       false],
            'root-prefix-tail'           => ['/',      '/foo',   '/foo/',         true],
            'root-prefix-tailplus'       => ['/',      '/foo',   '/foo/bar',      true],
            'root-surround-bare'         => ['/',      '/foo/',  '/foo',          true],
            'root-surround-bareplus'     => ['/',      '/foo/',  '/foobar',       false],
            'root-surround-tail'         => ['/',      '/foo/',  '/foo/',         true],
            'root-surround-tailplus'     => ['/',      '/foo/',  '/foo/bar',      true],
            'bare-bare-bare'             => ['foo',    'bar',    '/foo/bar',      true],
            'bare-bare-bareplus'         => ['foo',    'bar',    '/foo/barbaz',   false],
            'bare-bare-tail'             => ['foo',    'bar',    '/foo/bar/',     true],
            'bare-bare-tailplus'         => ['foo',    'bar',    '/foo/bar/baz',  true],
            'bare-tail-bare'             => ['foo',    'bar/',   '/foo/bar',      true],
            'bare-tail-bareplus'         => ['foo',    'bar/',   '/foo/barbaz',   false],
            'bare-tail-tail'             => ['foo',    'bar/',   '/foo/bar/',     true],
            'bare-tail-tailplus'         => ['foo',    'bar/',   '/foo/bar/baz',  true],
            'bare-prefix-bare'           => ['foo',    '/bar',   '/foo/bar',      true],
            'bare-prefix-bareplus'       => ['foo',    '/bar',   '/foo/barbaz',   false],
            'bare-prefix-tail'           => ['foo',    '/bar',   '/foo/bar/',     true],
            'bare-prefix-tailplus'       => ['foo',    '/bar',   '/foo/bar/baz',  true],
            'bare-surround-bare'         => ['foo',    '/bar/',  '/foo/bar',      true],
            'bare-surround-bareplus'     => ['foo',    '/bar/',  '/foo/barbaz',   false],
            'bare-surround-tail'         => ['foo',    '/bar/',  '/foo/bar/',     true],
            'bare-surround-tailplus'     => ['foo',    '/bar/',  '/foo/bar/baz',  true],
            'tail-bare-bare'             => ['foo/',   'bar',    '/foo/bar',      true],
            'tail-bare-bareplus'         => ['foo/',   'bar',    '/foo/barbaz',   false],
            'tail-bare-tail'             => ['foo/',   'bar',    '/foo/bar/',     true],
            'tail-bare-tailplus'         => ['foo/',   'bar',    '/foo/bar/baz',  true],
            'tail-tail-bare'             => ['foo/',   'bar/',   '/foo/bar',      true],
            'tail-tail-bareplus'         => ['foo/',   'bar/',   '/foo/barbaz',   false],
            'tail-tail-tail'             => ['foo/',   'bar/',   '/foo/bar/',     true],
            'tail-tail-tailplus'         => ['foo/',   'bar/',   '/foo/bar/baz',  true],
            'tail-prefix-bare'           => ['foo/',   '/bar',   '/foo/bar',      true],
            'tail-prefix-bareplus'       => ['foo/',   '/bar',   '/foo/barbaz',   false],
            'tail-prefix-tail'           => ['foo/',   '/bar',   '/foo/bar/',     true],
            'tail-prefix-tailplus'       => ['foo/',   '/bar',   '/foo/bar/baz',  true],
            'tail-surround-bare'         => ['foo/',   '/bar/',  '/foo/bar',      true],
            'tail-surround-bareplus'     => ['foo/',   '/bar/',  '/foo/barbaz',   false],
            'tail-surround-tail'         => ['foo/',   '/bar/',  '/foo/bar/',     true],
            'tail-surround-tailplus'     => ['foo/',   '/bar/',  '/foo/bar/baz',  true],
            'prefix-bare-bare'           => ['/foo',   'bar',    '/foo/bar',      true],
            'prefix-bare-bareplus'       => ['/foo',   'bar',    '/foo/barbaz',   false],
            'prefix-bare-tail'           => ['/foo',   'bar',    '/foo/bar/',     true],
            'prefix-bare-tailplus'       => ['/foo',   'bar',    '/foo/bar/baz',  true],
            'prefix-tail-bare'           => ['/foo',   'bar/',   '/foo/bar',      true],
            'prefix-tail-bareplus'       => ['/foo',   'bar/',   '/foo/barbaz',   false],
            'prefix-tail-tail'           => ['/foo',   'bar/',   '/foo/bar/',     true],
            'prefix-tail-tailplus'       => ['/foo',   'bar/',   '/foo/bar/baz',  true],
            'prefix-prefix-bare'         => ['/foo',   '/bar',   '/foo/bar',      true],
            'prefix-prefix-bareplus'     => ['/foo',   '/bar',   '/foo/barbaz',   false],
            'prefix-prefix-tail'         => ['/foo',   '/bar',   '/foo/bar/',     true],
            'prefix-prefix-tailplus'     => ['/foo',   '/bar',   '/foo/bar/baz',  true],
            'prefix-surround-bare'       => ['/foo',   '/bar/',  '/foo/bar',      true],
            'prefix-surround-bareplus'   => ['/foo',   '/bar/',  '/foo/barbaz',   false],
            'prefix-surround-tail'       => ['/foo',   '/bar/',  '/foo/bar/',     true],
            'prefix-surround-tailplus'   => ['/foo',   '/bar/',  '/foo/bar/baz',  true],
            'surround-bare-bare'         => ['/foo/',  'bar',    '/foo/bar',      true],
            'surround-bare-bareplus'     => ['/foo/',  'bar',    '/foo/barbaz',   false],
            'surround-bare-tail'         => ['/foo/',  'bar',    '/foo/bar/',     true],
            'surround-bare-tailplus'     => ['/foo/',  'bar',    '/foo/bar/baz',  true],
            'surround-tail-bare'         => ['/foo/',  'bar/',   '/foo/bar',      true],
            'surround-tail-bareplus'     => ['/foo/',  'bar/',   '/foo/barbaz',   false],
            'surround-tail-tail'         => ['/foo/',  'bar/',   '/foo/bar/',     true],
            'surround-tail-tailplus'     => ['/foo/',  'bar/',   '/foo/bar/baz',  true],
            'surround-prefix-bare'       => ['/foo/',  '/bar',   '/foo/bar',      true],
            'surround-prefix-bareplus'   => ['/foo/',  '/bar',   '/foo/barbaz',   false],
            'surround-prefix-tail'       => ['/foo/',  '/bar',   '/foo/bar/',     true],
            'surround-prefix-tailplus'   => ['/foo/',  '/bar',   '/foo/bar/baz',  true],
            'surround-surround-bare'     => ['/foo/',  '/bar/',  '/foo/bar',      true],
            'surround-surround-bareplus' => ['/foo/',  '/bar/',  '/foo/barbaz',   false],
            'surround-surround-tail'     => ['/foo/',  '/bar/',  '/foo/bar/',     true],
            'surround-surround-tailplus' => ['/foo/',  '/bar/',  '/foo/bar/baz',  true],
        ];
    }

    /**
     * @dataProvider nestedPathCombinations
     */
    public function testNestedMiddlewareOnlyMatchesAtPathBoundaries(
        string $prefix,
        string $nestPrefix,
        string $uriPath,
        bool $expectsHeader
    ): void {
        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->method('handle')
            ->willReturn(new Response());

        $nested = new PathMiddlewareDecorator($nestPrefix, new class () implements MiddlewareInterface {
            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ): ResponseInterface {
                return (new Response())->withHeader('X-Found', 'true');
            }
        });

        $topLevel = new PathMiddlewareDecorator($prefix, new class ($nested) implements MiddlewareInterface {
            private MiddlewareInterface $middleware;

            public function __construct(MiddlewareInterface $middleware)
            {
                $this->middleware = $middleware;
            }

            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ): ResponseInterface {
                return $this->middleware->process($request, $handler);
            }
        });

        $uri     = (new Uri())->withPath($uriPath);
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $response = $topLevel->process($request, $finalHandler);

        $this->assertSame(
            $expectsHeader,
            $response->hasHeader('X-Found'),
            sprintf(
                'Failed with full path %s against top-level prefix "%s" and nested prefix "%s"; expected %s',
                $uriPath,
                $prefix,
                $nestPrefix,
                var_export($expectsHeader, true)
            )
        );
    }

    /** @psalm-return array<array-key, array{0: string}> */
    public static function rootPathsProvider(): array
    {
        return [
            'empty' => [''],
            'root'  => ['/'],
        ];
    }

    /**
     * @group matching
     * @dataProvider rootPathsProvider
     */
    public function testTreatsBothSlashAndEmptyPathAsTheRootPath(string $path): void
    {
        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->method('handle')
            ->willReturn(new Response());

        $middleware = new PathMiddlewareDecorator($path, new class () implements MiddlewareInterface {
            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler,
            ): ResponseInterface {
                $res = new Response();
                return $res->withHeader('X-Found', 'true');
            }
        });
        $uri        = (new Uri())->withPath($path);
        $request    = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $response = $middleware->process($request, $finalHandler);
        $this->assertTrue($response->hasHeader('x-found'));
    }

    public function testRequestPathPassedToDecoratedMiddlewareTrimsPathPrefix(): void
    {
        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->method('handle')
            ->willReturn(new Response());

        $request = new ServerRequest([], [], 'http://local.example.com/foo/bar', 'GET', 'php://memory');

        $middleware = $this->createMock(MiddlewareInterface::class);
        $middleware
            ->expects(self::once())
            ->method('process')
            ->with(
                self::callback(static function (ServerRequestInterface $req): bool {
                    self::assertSame('/bar', $req->getUri()->getPath());
                    return true;
                })
            )
            ->willReturn(new Response());

        $decorator = new PathMiddlewareDecorator('/foo', $middleware);
        $decorator->process($request, $finalHandler);
    }

    public function testInvocationOfHandlerByDecoratedMiddlewareWillInvokeWithOriginalRequestPath(): void
    {
        $request          = new ServerRequest([], [], 'http://local.example.com/test', 'GET', 'php://memory');
        $expectedResponse = new Response();

        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->method('handle')
            ->with(
                self::callback(static function (ServerRequestInterface $received) use ($request) {
                    self::assertNotSame(
                        $request,
                        $received,
                        'Final handler received same request, and should not have'
                    );
                    self::assertSame(
                        $request->getUri()->getPath(),
                        $received->getUri()->getPath(),
                        'Final handler received request with different path'
                    );
                    return true;
                })
            )
            ->willReturn($expectedResponse);

        $segregatedMiddleware = $this->createMock(MiddlewareInterface::class);
        $segregatedMiddleware
            ->method('process')
            ->with(
                self::callback(static function ($received) use ($request) {
                    Assert::assertNotSame(
                        $request,
                        $received,
                        'Segregated middleware received same request as decorator, but should not have'
                    );
                    return true;
                })
            )
            ->willReturnCallback(
                static fn(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface =>
                    $next->handle($request)
            );

        $decoratedMiddleware = new PathMiddlewareDecorator('/test', $segregatedMiddleware);

        $this->assertSame(
            $expectedResponse,
            $decoratedMiddleware->process($request, $finalHandler)
        );
    }

    public function testPathFunction(): void
    {
        $toDecorate = $this->toDecorate;
        $middleware = path('/foo', $toDecorate);
        self::assertEquals(new PathMiddlewareDecorator('/foo', $toDecorate), $middleware);
    }

    public function testUpdatesInPathInsideNestedMiddlewareAreRespected(): void
    {
        $request             = new ServerRequest([], [], 'http://local.example.com/foo/bar', 'GET', 'php://memory');
        $decoratedMiddleware = middleware(static fn(ServerRequestInterface $request, RequestHandlerInterface $handler)
            => $handler->handle($request->withUri(new Uri('/changed/path'))));
        $middleware          = new PathMiddlewareDecorator('/foo', $decoratedMiddleware);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->method('handle')
        ->with(
            self::callback(static function (ServerRequestInterface $received): bool {
                self::assertEquals('/foo/changed/path', $received->getUri()->getPath());
                return true;
            })
        );

        $middleware->process($request, $handler);
    }

    public function testProcessesMatchedPathsWithoutCaseSensitivity(): void
    {
        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->method('handle')
        ->willReturn(new Response());

        // Note that the path requested is ALL CAPS:
        $request = new ServerRequest([], [], 'http://local.example.com/MYADMIN', 'GET', 'php://memory');

        $middleware = $this->createMock(MiddlewareInterface::class);
        $middleware
            ->expects(self::once())
            ->method('process')
            ->with(
                self::callback(static function (ServerRequestInterface $req) {
                    Assert::assertSame('', $req->getUri()->getPath());
                    return true;
                })
            )
            ->willReturn(new Response());

        // Note that the path to match is lowercase:
        $decorator = new PathMiddlewareDecorator('/myadmin', $middleware);
        $decorator->process($request, $finalHandler);
    }

    /**
     * Request paths that, once percent-decoded, resolve beneath a prefix
     * segment to which the guard is segregated.
     *
     * Diactoros Uri::getPath() preserves percent-encoding, while the Mezzio
     * FastRoute router calls rawurldecode() on that same path before matching.
     * An attacker can therefore percent-encode either a character of the prefix
     * or the bordering slash so that the decorator fails to recognize the
     * prefix segment, yet the router still dispatches the protected handler.
     *
     * @psalm-return array<string, array{0: string, 1: string}>
     */
    public static function percentEncodedPathsBeneathPrefix(): array
    {
        // name                        => [$requestPath,               $decodedPath]
        return [
            'canonical-control'        => ['/admin/secret',           '/admin/secret'],
            'encoded-prefix-character' => ['/%61dmin/secret',         '/admin/secret'],
            'encoded-slash-at-border'  => ['/admin%2Fsecret',         '/admin/secret'],
            'encoded-slash-lowercase'  => ['/admin%2fsecret',         '/admin/secret'],
            'encoded-slash-deep'       => ['/admin%2Fusers%2Fdelete', '/admin/users/delete'],
        ];
    }

    /**
     * A path-segregated guard piped at a path prefix MUST be applied for any request
     * whose path decodes to a path beneath the specified prefix, even when percent-encoded.
     *
     * The guard represents an auth/authz/rate-limit layer. When the decorator
     * recognizes the path, the guard runs and blocks the request; when the
     * decorator fails to recognize the path, the request falls through to the
     * protected final handler, which is the access-control bypass.
     *
     * @dataProvider percentEncodedPathsBeneathPrefix
     */
    public function testPathSegregatedGuardIsAppliedForPercentEncodedPathsThatDecodeBeneathPrefix(
        string $requestPath,
        string $decodedPath
    ): void {
        // Guard: the protected middleware. Being applied means it ran and
        // returned its "blocked" response without invoking the final handler.
        $guard = new class () implements MiddlewareInterface {
            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ): ResponseInterface {
                return (new Response())->withHeader('X-Guard', 'blocked');
            }
        };

        // Final handler: the protected route that must never be reached unless
        // the guard has been applied first.
        $finalHandler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new Response())->withHeader('X-Handler', 'reached');
            }
        };

        $decorator = new PathMiddlewareDecorator('/admin', $guard);

        $uri     = (new Uri())->withPath($requestPath);
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $response = $decorator->process($request, $finalHandler);

        $guardApplied   = $response->hasHeader('X-Guard');
        $handlerReached = $response->hasHeader('X-Handler');

        self::assertTrue(
            $guardApplied,
            sprintf(
                'Path-encoding access-control bypass for request path "%s" (rawurldecode => "%s"): '
                . 'the "/admin"-segregated guard was NOT applied (guard ran: %s, protected handler reached: %s). '
                . 'The percent-encoded path evades the decorator prefix/border check while the router, '
                . 'which decodes the path, still dispatches the protected handler.',
                $requestPath,
                $decodedPath,
                var_export($guardApplied, true),
                var_export($handlerReached, true)
            )
        );

        self::assertFalse(
            $handlerReached,
            sprintf(
                'Path-encoding access-control bypass for request path "%s" (rawurldecode => "%s"): '
                . 'the protected "/admin" handler was reached without the guard being applied.',
                $requestPath,
                $decodedPath
            )
        );
    }

    /**
     * Encoded request paths and the exact truncated path the decorated
     * middleware must receive. Truncation has to operate on the decoded path.
     *
     * @psalm-return array<string, array{0: string, 1: string}>
     */
    public static function encodedPathsForTruncation(): array
    {
        // name                        => [$requestPath,               $expectedTruncated]
        return [
            'encoded-prefix-character' => ['/%61dmin/secret',         '/secret'],
            'encoded-slash-at-border'  => ['/admin%2Fsecret',         '/secret'],
            'encoded-slash-lowercase'  => ['/admin%2fsecret',         '/secret'],
            'encoded-slash-deep'       => ['/admin%2Fusers%2Fdelete', '/users/delete'],
        ];
    }

    /**
     * A guard that decodes the path for MATCHING but truncates the RAW URI path
     * would corrupt the request handed to the decorated middleware (e.g. it
     * would produce "in/secret" for "/%61dmin/secret"). This catches that bug.
     *
     * @dataProvider encodedPathsForTruncation
     */
    public function testTruncatedPathUsesDecodedPathForPercentEncodedRequests(
        string $requestPath,
        string $expectedTruncated
    ): void {
        $uri     = (new Uri())->withPath($requestPath);
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->method('handle')
            ->willReturn(new Response());

        $decorated = $this->createMock(MiddlewareInterface::class);
        $decorated
            ->expects(self::once())
            ->method('process')
            ->with(
                self::callback(static function (ServerRequestInterface $received) use (
                    $requestPath,
                    $expectedTruncated
                ): bool {
                    self::assertSame(
                        $expectedTruncated,
                        $received->getUri()->getPath(),
                        sprintf(
                            'For encoded request "%s", the decorated "/admin" middleware must receive '
                            . 'the truncated DECODED path "%s"; truncating the raw URI path instead corrupts it.',
                            $requestPath,
                            $expectedTruncated
                        )
                    );
                    return true;
                })
            )
            ->willReturn(new Response());

        $decorator = new PathMiddlewareDecorator('/admin', $decorated);
        $decorator->process($request, $finalHandler);
    }

    /** @psalm-return array<string, array{0: string, 1: string}> */
    public static function encodedPathsForDelegation(): array
    {
        // name                        => [$requestPath,       $expectedRestored]
        return [
            'encoded-prefix-character' => ['/%61dmin/secret', '/admin/secret'],
            'encoded-slash-at-border'  => ['/admin%2Fsecret', '/admin/secret'],
        ];
    }

    /**
     * When the decorated middleware delegates, the restore handler must rebuild
     * the canonical DECODED original path (e.g. "/admin/secret"), not a garbled
     * mix of the raw encoded prefix and the truncated path. It must also receive
     * a request instance distinct from the original (existing contract).
     *
     * @dataProvider encodedPathsForDelegation
     */
    public function testDelegatedRequestRestoresCanonicalDecodedPathForEncodedRequests(
        string $requestPath,
        string $expectedRestored
    ): void {
        $uri     = (new Uri())->withPath($requestPath);
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->expects(self::once())
            ->method('handle')
            ->with(
                self::callback(static function (ServerRequestInterface $received) use (
                    $request,
                    $requestPath,
                    $expectedRestored
                ): bool {
                    self::assertNotSame(
                        $request,
                        $received,
                        'Final handler received the original request object, but should not have'
                    );
                    self::assertSame(
                        $expectedRestored,
                        $received->getUri()->getPath(),
                        sprintf(
                            'For encoded request "%s", delegation must restore the canonical decoded '
                            . 'path "%s" (a corrupt restore would e.g. yield "/adminin/secret").',
                            $requestPath,
                            $expectedRestored
                        )
                    );
                    return true;
                })
            )
            ->willReturn(new Response());

        $decorated = $this->createMock(MiddlewareInterface::class);
        $decorated
            ->expects(self::once())
            ->method('process')
            ->willReturnCallback(
                static fn(ServerRequestInterface $req, RequestHandlerInterface $next): ResponseInterface =>
                    $next->handle($req)
            );

        $decorator = new PathMiddlewareDecorator('/admin', $decorated);
        $decorator->process($request, $finalHandler);
    }

    /**
     * Restore must also work in decoded space when the decorated middleware
     * deliberately changes the truncated path: "/admin" + "/changed".
     */
    public function testDelegatedRequestHonorsPathChangesInDecodedSpace(): void
    {
        $uri     = (new Uri())->withPath('/%61dmin/secret');
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->expects(self::once())
            ->method('handle')
            ->with(
                self::callback(static function (ServerRequestInterface $received): bool {
                    self::assertSame(
                        '/admin/changed',
                        $received->getUri()->getPath(),
                        'Restore must prepend the prefix in decoded space, yielding "/admin/changed", '
                        . 'not the raw encoded prefix or a corrupted path.'
                    );
                    return true;
                })
            )
            ->willReturn(new Response());

        $decorated = $this->createMock(MiddlewareInterface::class);
        $decorated
            ->expects(self::once())
            ->method('process')
            ->willReturnCallback(
                static fn(ServerRequestInterface $req, RequestHandlerInterface $next): ResponseInterface =>
                    $next->handle($req->withUri($req->getUri()->withPath('/changed')))
            );

        $decorator = new PathMiddlewareDecorator('/admin', $decorated);
        $decorator->process($request, $finalHandler);
    }

    /** @psalm-return array<string, array{0: string}> */
    public static function doubleEncodedPaths(): array
    {
        return [
            'double-encoded-slash'  => ['/admin%252Fsecret'],
            'double-encoded-prefix' => ['/%2561dmin/secret'],
        ];
    }

    /**
     * The guard decodes the path EXACTLY ONCE. A double-encoded path must not
     * match, and on non-match the ORIGINAL raw request must pass through
     * untouched. Canonicalizing the request at the decorator edge would make the
     * router decode a second time ("/admin%252Fsecret" -> "/admin%2Fsecret" ->
     * "/admin/secret"), reintroducing the bypass. These assertions prove the
     * single-decode / raw-on-non-match contract.
     *
     * @dataProvider doubleEncodedPaths
     */
    public function testSingleDecodeDoesNotCanonicalizeNonMatchingRequests(string $requestPath): void
    {
        $uri     = (new Uri())->withPath($requestPath);
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->expects(self::once())
            ->method('handle')
            ->with(
                self::callback(static function (ServerRequestInterface $received) use ($requestPath): bool {
                    self::assertSame(
                        $requestPath,
                        $received->getUri()->getPath(),
                        sprintf(
                            'For double-encoded request "%s", the non-matching request must reach the '
                            . 'handler with its EXACT raw path; canonicalizing here enables the router '
                            . 'double-decode bypass.',
                            $requestPath
                        )
                    );
                    return true;
                })
            )
            ->willReturn(new Response());

        $guard = $this->createMock(MiddlewareInterface::class);
        $guard
            ->expects(self::never())
            ->method('process');

        $decorator = new PathMiddlewareDecorator('/admin', $guard);
        $decorator->process($request, $finalHandler);
    }

    /**
     * An encoded slash that decodes INSIDE the path ("/admin/%2Fsecret" ->
     * "/admin//secret") still matches at a slash border, so the guard runs.
     * Truncating the decoded path yields "//secret"; Diactoros Uri::withPath()
     * stores "//secret" verbatim, but Uri::getPath() collapses a leading "//"
     * to "/" on read, so the request handed to the decorated middleware carries
     * the observable path "/secret".
     */
    public function testGuardIsAppliedAndPathTruncatedWhenEncodedSlashDecodesToDoubleSlashBorder(): void
    {
        $uri     = (new Uri())->withPath('/admin/%2Fsecret');
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->method('handle')
            ->willReturn(new Response());

        $guard = $this->createMock(MiddlewareInterface::class);
        $guard
            ->expects(self::once())
            ->method('process')
            ->with(
                self::callback(static function (ServerRequestInterface $received): bool {
                    self::assertSame(
                        '/secret',
                        $received->getUri()->getPath(),
                        'A decoded "%2F" yields "/admin//secret" (guard applied at a slash border); '
                        . 'truncating the decoded path yields "//secret", which Diactoros '
                        . 'Uri::getPath() collapses to the leading "/secret" on read.'
                    );
                    return true;
                })
            )
            ->willReturn(new Response());

        $decorator = new PathMiddlewareDecorator('/admin', $guard);
        $decorator->process($request, $finalHandler);
    }

    /**
     * "%41" decodes to uppercase "A", so the path resolves to "/Admin/secret".
     * The existing case-insensitive stripos() match MUST be retained (replacing
     * it with strpos() or lowercasing the decoded path would break this), and
     * truncation must still yield "/secret".
     */
    public function testCaseInsensitiveMatchingIsPreservedForEncodedPaths(): void
    {
        $uri     = (new Uri())->withPath('/%41dmin/secret');
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->method('handle')
            ->willReturn(new Response());

        $decorated = $this->createMock(MiddlewareInterface::class);
        $decorated
            ->expects(self::once())
            ->method('process')
            ->with(
                self::callback(static function (ServerRequestInterface $received): bool {
                    self::assertSame(
                        '/secret',
                        $received->getUri()->getPath(),
                        'Case-insensitive stripos must still match "/Admin/secret" against prefix '
                        . '"/admin"; the truncated decoded path must remain "/secret".'
                    );
                    return true;
                })
            )
            ->willReturn(new Response());

        $decorator = new PathMiddlewareDecorator('/admin', $decorated);
        $decorator->process($request, $finalHandler);
    }

    /** @psalm-return array<string, array{0: string, 1: string, 2: string, 3: string}> */
    public static function canonicalPaths(): array
    {
        // name    => [$prefix,   $requestPath,     $expectedTruncated, $expectedRestored]
        return [
            'admin' => ['/admin', '/admin/secret', '/secret',          '/admin/secret'],
            'foo'   => ['/foo',   '/foo/bar',      '/bar',            '/foo/bar'],
        ];
    }

    /**
     * BC / no-op guard for canonical (non-encoded) paths: decorated and
     * restored paths are byte-identical to pre-fix behavior, and process() must
     * not mutate the original request object (PSR-7 immutability).
     *
     * @dataProvider canonicalPaths
     */
    public function testCanonicalPathsRemainByteIdenticalAndOriginalRequestIsNotMutated(
        string $prefix,
        string $requestPath,
        string $expectedTruncated,
        string $expectedRestored
    ): void {
        $uri     = (new Uri())->withPath($requestPath);
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);
        $originalPath = $request->getUri()->getPath();

        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->expects(self::once())
            ->method('handle')
            ->with(
                self::callback(static function (ServerRequestInterface $received) use ($expectedRestored): bool {
                    self::assertSame(
                        $expectedRestored,
                        $received->getUri()->getPath(),
                        'Restored path for a canonical request must be byte-identical to pre-fix behavior.'
                    );
                    return true;
                })
            )
            ->willReturn(new Response());

        $decorated = $this->createMock(MiddlewareInterface::class);
        $decorated
            ->expects(self::once())
            ->method('process')
            ->with(
                self::callback(static function (ServerRequestInterface $received) use ($expectedTruncated): bool {
                    self::assertSame(
                        $expectedTruncated,
                        $received->getUri()->getPath(),
                        'Truncated path for a canonical request must be byte-identical to pre-fix behavior.'
                    );
                    return true;
                })
            )
            ->willReturnCallback(
                static fn(ServerRequestInterface $req, RequestHandlerInterface $next): ResponseInterface =>
                    $next->handle($req)
            );

        $decorator = new PathMiddlewareDecorator($prefix, $decorated);
        $decorator->process($request, $finalHandler);

        self::assertSame(
            $originalPath,
            $request->getUri()->getPath(),
            'process() must not mutate the original request object (PSR-7 immutability / BC).'
        );
    }

    /**
     * Request paths containing percent-encoded characters that rawurldecode()
     * turns into literal '%', '?' and '#' characters (from %25, %3F, %23) or
     * into non-ASCII bytes. These MUST be percent-encoded again in the truncated
     * path handed to the decorated (guard) middleware: PSR-7 Uri::withPath()
     * throws on a literal '?' or '#', and a bare '%' would be misparsed as an
     * escape by the downstream router. Re-encoding also restores the pre-fix
     * observable truncated path for such requests.
     *
     * @psalm-return array<string, array{0: string, 1: string}>
     */
    public static function encodedPathCharactersThatMustRemainEncoded(): array
    {
        // name                      => [$requestPath,         $expectedTruncatedPath]
        return [
            'encoded-question-mark'  => ['/admin/foo%3Fbar',   '/foo%3Fbar'],
            'encoded-fragment-hash'  => ['/admin/foo%23bar',   '/foo%23bar'],
            'encoded-percent'        => ['/admin/foo%25bar',   '/foo%25bar'],
            'double-encoded-slash'   => ['/admin/%252Fsecret', '/%252Fsecret'],
            'malformed-percent'      => ['/admin/%zz',         '/%25zz'],
            'utf-8-preserved'        => ['/admin/%C3%A9',      '/é'],
            'trailing-encoded-slash' => ['/admin%2F',          '/'],
        ];
    }

    /**
     * A guard segregated at "/admin" must RUN and observe the re-encoded
     * truncated path for requests whose decoded path contains characters that
     * must stay percent-encoded. No exception may escape process(): on unpatched
     * code the %3F/%23 cases make Uri::withPath() throw an InvalidArgumentException
     * (surfacing as a test ERROR here), while the %25 cases expose a corrupted
     * path. This locks in the regression fix and the requested coverage gaps.
     *
     * @dataProvider encodedPathCharactersThatMustRemainEncoded
     */
    public function testPercentEncodedPathCharactersDoNotThrowAndGuardIsApplied(
        string $requestPath,
        string $expectedTruncatedPath
    ): void {
        $uri     = (new Uri())->withPath($requestPath);
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        // Spy guard: observedPath stays null unless the guard actually runs.
        $guard = new class () implements MiddlewareInterface {
            public ?string $observedPath = null;

            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ): ResponseInterface {
                $this->observedPath = $request->getUri()->getPath();
                return new Response();
            }
        };

        $finalHandler = $this->createMock(RequestHandlerInterface::class);
        $finalHandler
            ->method('handle')
            ->willReturn(new Response());

        $decorator = new PathMiddlewareDecorator('/admin', $guard);

        // An uncaught InvalidArgumentException from Uri::withPath() is the
        // intended RED signal, so it is deliberately not caught here.
        $decorator->process($request, $finalHandler);

        self::assertNotNull(
            $guard->observedPath,
            sprintf('The "/admin"-segregated guard must RUN for request "%s".', $requestPath)
        );
        self::assertSame(
            $expectedTruncatedPath,
            $guard->observedPath,
            sprintf(
                'For request "%s", the guard must observe the re-encoded truncated path "%s"; '
                . 'decoded percent, question-mark and hash characters must be percent-encoded '
                . 'for a valid PSR-7 URI path.',
                $requestPath,
                $expectedTruncatedPath
            )
        );
    }

    /**
     * A double-encoded path that still decodes (once) to a path beneath the
     * prefix at a slash border ("/admin/%2573ecret" -> "/admin/%73ecret") MUST
     * have the guard applied: the protected handler must NOT be reached without
     * the guard. This is the security property that double-encoding on the MATCH
     * path must not skip the guard. (Downstream router behaviour for the restored
     * path is a documented residual and is intentionally not asserted here.)
     */
    public function testGuardIsAppliedForDoubleEncodedPathThatDecodesBeneathPrefix(): void
    {
        $uri     = (new Uri())->withPath('/admin/%2573ecret');
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        $guard = new class () implements MiddlewareInterface {
            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ): ResponseInterface {
                return (new Response())->withHeader('X-Guard', 'blocked');
            }
        };

        $finalHandler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new Response())->withHeader('X-Handler', 'reached');
            }
        };

        $decorator = new PathMiddlewareDecorator('/admin', $guard);
        $response  = $decorator->process($request, $finalHandler);

        self::assertTrue(
            $response->hasHeader('X-Guard'),
            'The "/admin"-segregated guard must RUN for a double-encoded path that decodes beneath the prefix.'
        );
        self::assertFalse(
            $response->hasHeader('X-Handler'),
            'The protected handler must NOT be reached; double-encoding on the MATCH path must not skip the guard.'
        );
    }

    /**
     * Raw request paths spanning singly-encoded matches, double-encoded MATCH
     * paths, re-encoded special characters, and double-encoded NON-matching
     * paths. In every case the path delegated downstream must remain
     * single-decode equivalent to the raw original request.
     *
     * @psalm-return array<string, array{0: string}>
     */
    public static function delegationPathInvariantCases(): array
    {
        // name                              => [$rawPath]
        return [
            'singly-encoded-prefix'          => ['/%61dmin/secret'],
            'singly-encoded-border-slash'    => ['/admin%2Fsecret'],
            'double-encoded-match'           => ['/admin/%2573ecret'],
            'double-encoded-slash-match'     => ['/admin/%252Fsecret'],
            'encoded-question-mark'          => ['/admin/foo%3Fbar'],
            'encoded-percent'                => ['/admin/foo%25bar'],
            'double-encoded-prefix-nonmatch' => ['/%2561dmin/secret'],
            'double-encoded-border-nonmatch' => ['/admin%252Fsecret'],
        ];
    }

    /**
     * The precise invariant behind the decoded-path restore: a DELEGATING path-
     * segregated middleware must hand downstream a path whose single-decode view
     * is identical to a single decode of the raw original request. This proves
     * the router (which decodes exactly once) sees the SAME effective path it
     * would have seen without the decorator, so no double-encoded request can
     * dispatch a route it would otherwise 404 and no route-resolution discrepancy
     * is introduced. The strtr() re-encoding of the truncated path is what
     * preserves this; this test locks that regression fix in.
     *
     * @dataProvider delegationPathInvariantCases
     */
    public function testDelegatedRequestPreservesSingleDecodeEquivalence(string $rawPath): void
    {
        $uri     = (new Uri())->withPath($rawPath);
        $request = (new ServerRequest())->withUri($uri);
        self::assertInstanceOf(ServerRequestInterface::class, $request);

        // Delegating decorated middleware: delegates WITHOUT altering the path.
        $decorated = new class () implements MiddlewareInterface {
            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ): ResponseInterface {
                return $handler->handle($request);
            }
        };

        // Final handler captures the DOWNSTREAM path for inspection.
        $finalHandler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new Response())->withHeader('X-Seen', $request->getUri()->getPath());
            }
        };

        $decorator = new PathMiddlewareDecorator('/admin', $decorated);
        $response  = $decorator->process($request, $finalHandler);

        $seen = $response->getHeaderLine('X-Seen');

        self::assertSame(
            rawurldecode($rawPath),
            rawurldecode($seen),
            sprintf(
                'For request "%s", the delegated downstream path "%s" must be single-decode '
                . 'equivalent to the raw original: one rawurldecode() of the downstream path must '
                . 'equal one rawurldecode() of the original, so the router single-decode view is '
                . 'unchanged (no encoding-based bypass or route-resolution discrepancy introduced '
                . 'by the decorator).',
                $rawPath,
                $seen
            )
        );
    }
}
