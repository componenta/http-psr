<?php

declare(strict_types=1);

namespace Componenta\Http\Internal;

use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;
use Slim\Psr7\Factory\ServerRequestFactory as SlimServerRequestFactory;
use Slim\Psr7\Headers as SlimHeaders;
use Slim\Psr7\Request as SlimRequest;

/** @internal Adapts the selected PSR-17 factories for the Nyholm server request creator. */
final readonly class ServerRequestFactories implements ServerRequestFactoryInterface, UriFactoryInterface
{
    public function __construct(
        private ServerRequestFactoryInterface $requests,
        private UriFactoryInterface $uris,
    ) {}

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
