<?php

declare(strict_types=1);

namespace Componenta\Http\Internal;

use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;

/** @internal Preserves string zero when SAPI headers must be read from server parameters. */
final readonly class GlobalServerRequestCreator implements ServerRequestCreatorInterface
{
    public function __construct(private ServerRequestCreatorInterface $creator) {}

    public function fromGlobals(): ServerRequestInterface
    {
        if (\function_exists('getallheaders')) {
            return $this->creator->fromGlobals();
        }

        /** @var array<string, mixed> $server SAPI server parameter names are strings. */
        $server = $_SERVER;
        $server['REQUEST_METHOD'] ??= 'GET';
        $headers = self::getHeadersFromServer($server);
        $post = null;

        if ($server['REQUEST_METHOD'] === 'POST' && isset($headers['content-type'])) {
            /** @var string $contentType */
            $contentType = $headers['content-type'];
            $mediaType = strtolower(trim(explode(';', $contentType, 2)[0]));
            if (in_array($mediaType, ['application/x-www-form-urlencoded', 'multipart/form-data'], true)) {
                $post = $_POST;
            }
        }

        return $this->creator->fromArrays($server, $headers, $_COOKIE, $_GET, $post, $_FILES, fopen('php://input', 'r') ?: null);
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
        return $this->creator->fromArrays($server, $headers, $cookie, $get, $post, $files, $body);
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
