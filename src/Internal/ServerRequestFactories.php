<?php

declare(strict_types=1);

namespace Componenta\Http\Internal;

use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;
use Slim\Psr7\Factory\ServerRequestFactory as SlimServerRequestFactory;
use Slim\Psr7\Headers as SlimHeaders;
use Slim\Psr7\Request as SlimRequest;

/** @internal Adapts the selected PSR-17 factories for the Nyholm server request creator. */
final readonly class ServerRequestFactories implements ServerRequestFactoryInterface, UriFactoryInterface, StreamFactoryInterface
{
    public function __construct(
        private ServerRequestFactoryInterface $requests,
        private UriFactoryInterface $uris,
        private StreamFactoryInterface $streams,
    ) {}

    public function createStream(string $content = ''): StreamInterface
    {
        return $this->streams->createStream($content);
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        return $this->streams->createStreamFromResource($resource);
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        // Nyholm calls this only for UPLOAD_ERR_OK and turns RuntimeException
        // into a successful empty upload. Reject the inconsistent file spec.
        if (!is_file($filename) || !is_readable($filename)) {
            throw new \InvalidArgumentException('Expected a readable temporary upload file.');
        }

        try {
            return $this->streams->createStreamFromFile($filename, $mode);
        } catch (\RuntimeException $exception) {
            throw new \InvalidArgumentException('Cannot open the uploaded file.', previous: $exception);
        }
    }

    public function createUri(string $uri = ''): UriInterface
    {
        return new ServerRequestUri($this->uris->createUri($uri));
    }

    /** @param array<array-key, mixed> $serverParams */
    public function createServerRequest(string $method, $uri, array $serverParams = []): ServerRequestInterface
    {
        $uri = $uri instanceof ServerRequestUri ? $uri->uri : $uri;
        if ($serverParams === [] || $this->requests::class !== SlimServerRequestFactory::class) {
            return $this->requests->createServerRequest($method, $uri, $serverParams);
        }

        // Slim reads ambient headers and cookies when server parameters are present.
        // The request creator supplies those fields from its own inputs.
        $request = $this->requests->createServerRequest($method, $uri);

        return new SlimRequest(
            $request->getMethod(),
            $request->getUri(),
            new SlimHeaders(),
            [],
            $serverParams,
            $request->getBody(),
        );
    }
}
