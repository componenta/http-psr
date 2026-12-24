<?php

declare(strict_types=1);

namespace Componenta\Http\Internal;

use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;

/** @internal Applies the same incoming header rules to SAPI and explicit requests. */
final readonly class GlobalServerRequestCreator implements ServerRequestCreatorInterface
{
    public function __construct(private ServerRequestCreatorInterface $creator) {}

    public function fromGlobals(): ServerRequestInterface
    {
        /** @var array<string, mixed> $server SAPI server parameter names are strings. */
        $server = $_SERVER;
        $server['REQUEST_METHOD'] ??= 'GET';
        $headers = \function_exists('getallheaders') ? \getallheaders() : self::getHeadersFromServer($server);
        $post = null;

        if ($server['REQUEST_METHOD'] === 'POST') {
            $contentType = array_change_key_case($headers)['content-type'] ?? null;
            if (is_string($contentType)) {
                $mediaType = strtolower(trim(explode(';', $contentType, 2)[0]));
                if (in_array($mediaType, ['application/x-www-form-urlencoded', 'multipart/form-data'], true)) {
                    $post = $_POST;
                }
            }
        }

        return $this->fromArrays($server, $headers, $_COOKIE, $_GET, $post, $_FILES, fopen('php://input', 'r') ?: null);
    }

    /**
     * @param array<array-key, mixed> $server
     * @param array<array-key, mixed> $headers
     * @param array<array-key, mixed> $cookie
     * @param array<array-key, mixed> $get
     * @param array<array-key, mixed>|null $post
     * @param array<array-key, mixed> $files
     * @param StreamInterface|resource|string|null $body
     */
    public function fromArrays(
        array $server,
        array $headers = [],
        array $cookie = [],
        array $get = [],
        ?array $post = null,
        array $files = [],
        $body = null,
    ): ServerRequestInterface {
        // PSR-17 already derives Host from the URI. Nyholm appends every
        // supplied header, so apply the explicit field as a replacement.
        $host = [];
        foreach ($headers as $name => $value) {
            if (is_string($name) && strcasecmp($name, 'Host') === 0) {
                $host[$name] = $value;
                unset($headers[$name]);
            }
        }
        $request = $this->creator->fromArrays($server, $headers, $cookie, $get, $post, $files, $body);
        if ($host !== []) {
            $request = $request->withoutHeader('Host');
            /** @var string|array<array-key, string> $value PSR-7 validates each supplied header value. */
            foreach ($host as $name => $value) {
                $request = $request->withAddedHeader($name, $value);
            }
        }

        return $request;
    }

    /**
     * @param array<string, mixed> $server
     * @return array<array-key, mixed>
     */
    public static function getHeadersFromServer(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (str_starts_with($key, 'REDIRECT_')) {
                $key = substr($key, 9);
                if (array_key_exists($key, $server)) {
                    continue;
                }
            }

            if (!$value && $value !== '0') {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtr(strtolower(substr($key, 5)), '_', '-')] = $value;
            } elseif (str_starts_with($key, 'CONTENT_')) {
                $headers['content-' . strtolower(substr($key, 8))] = $value;
            }
        }

        return $headers;
    }
}
