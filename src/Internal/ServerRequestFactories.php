<?php

declare(strict_types=1);

namespace Componenta\Http\Internal;

use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;

/** @internal Adapts URI construction for the Nyholm server request creator. */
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

    public function createServerRequest(string $method, $uri, array $serverParams = []): ServerRequestInterface
    {
        return $this->requests->createServerRequest(
            $method,
            $uri instanceof ServerRequestUri ? $uri->uri : $uri,
            $serverParams,
        );
    }
}
