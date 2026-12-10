<?php

declare(strict_types=1);

namespace Laminas\Stratigility\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function rawurldecode;
use function rtrim;
use function stripos;
use function strlen;
use function strpos;
use function strtr;
use function substr;

/**
 * Segregates a middleware to a URI path prefix.
 *
 * Security: the request path is canonicalized exactly once, via
 * rawurldecode(), mirroring Mezzio's FastRouteRouter::match() (which also
 * decodes a single time). Matching, border detection, and truncation all use
 * that one decoded view, preventing percent-encoded prefixes or border slashes
 * from evading the guard while the router still dispatches the decoded route.
 * On a non-match the original raw request is forwarded unchanged, preserving
 * the router's single decode and avoiding a double-decoding bypass.
 */
final class PathMiddlewareDecorator implements MiddlewareInterface
{
    private MiddlewareInterface $middleware;

    /** @var string Path prefix under which the middleware is segregated.  */
    private string $prefix;

    public function __construct(string $prefix, MiddlewareInterface $middleware)
    {
        $this->prefix     = $this->normalizePrefix($prefix);
        $this->middleware = $middleware;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Decode the path exactly once for matching, mirroring the router's own
        // single rawurldecode() so percent-encoded prefixes/borders cannot evade
        // the guard. The configured prefix is a developer literal (not decoded).
        $path = rawurldecode($request->getUri()->getPath()) ?: '/';

        // Current path is shorter than decorator path
        if (strlen($path) < strlen($this->prefix)) {
            return $handler->handle($request);
        }

        // Current path does not match decorator path
        if (0 !== stripos($path, $this->prefix)) {
            return $handler->handle($request);
        }

        // Skip if match is not at a border ('/' or end)
        $border = $this->getBorder($path);
        if ($border && '/' !== $border) {
            return $handler->handle($request);
        }

        // Trim off the part of the url that matches the prefix if it is not / only.
        // Truncation operates on the DECODED $path, not the raw URI path.
        $requestToProcess = $this->prefix !== '/'
            ? $this->prepareRequestWithTruncatedPrefix($request, $path)
            : $request;

        // Process our middleware.
        // If the middleware calls on the handler, the handler should be provided
        // the original request, as this indicates we've left the path-segregated
        // layer.
        return $this->middleware->process(
            $requestToProcess,
            $this->prepareHandlerForOriginalRequest($handler)
        );
    }

    private function getBorder(string $path): string
    {
        if ($this->prefix === '/') {
            return '/';
        }

        $length = strlen($this->prefix);
        return strlen($path) > $length ? $path[$length] : '';
    }

    private function prepareRequestWithTruncatedPrefix(
        ServerRequestInterface $request,
        string $decodedPath
    ): ServerRequestInterface {
        $uri  = $request->getUri();
        $path = $this->getTruncatedPath($this->prefix, $decodedPath);

        // rawurldecode() above may have produced literal '%', '?' or '#'
        // (from %25, %3F, %23). PSR-7 Uri::withPath() throws on '?'/'#', and
        // a bare '%' would be misparsed by the router, so re-encode them.
        // strtr() is single-pass, so the replacements (%3F/%23/%25) are not
        // double-encoded.
        $path = strtr($path, ['%' => '%25', '?' => '%3F', '#' => '%23']);
        $new  = $uri->withPath($path);
        return $request->withUri($new);
    }

    private function getTruncatedPath(string $segment, string $path): string
    {
        if ($segment === $path) {
            // Decorated path and current path are the same; return empty string
            return '';
        }

        // Strip decorated path from start of current path
        return substr($path, strlen($segment));
    }

    private function prepareHandlerForOriginalRequest(RequestHandlerInterface $handler): RequestHandlerInterface
    {
        return new class ($handler, $this->prefix) implements RequestHandlerInterface {
            private RequestHandlerInterface $handler;

            private string $prefix;

            public function __construct(RequestHandlerInterface $handler, string $prefix)
            {
                $this->handler = $handler;
                $this->prefix  = $prefix;
            }

            /**
             * Invokes the composed handler with the canonical DECODED path restored.
             *
             * The decorated middleware may have changed the truncated path; this
             * re-prepends the configured prefix to that (decoded) path, reconstructing
             * the canonical decoded path (e.g. "/admin/secret") while respecting any
             * path changes made by the decorated middleware. The downstream router
             * decodes the path a second time, which is a no-op for singly-encoded
             * paths.
             *
             * {@inheritDoc}
             */
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $uri = $request->getUri();
                $uri = $uri->withPath($this->prefix . $uri->getPath());
                return $this->handler->handle($request->withUri($uri));
            }
        };
    }

    /**
     * Ensures that the right-most slash is trimmed for prefixes of more than
     * one character, and that the prefix begins with a slash.
     */
    private function normalizePrefix(string $prefix): string
    {
        $prefix = strlen($prefix) > 1 ? rtrim($prefix, '/') : $prefix;
        if (0 !== strpos($prefix, '/')) {
            $prefix = '/' . $prefix;
        }
        return $prefix;
    }
}
