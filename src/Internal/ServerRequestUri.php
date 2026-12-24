<?php

declare(strict_types=1);

namespace Componenta\Http\Internal;

use Psr\Http\Message\UriInterface;

/** @internal Accepts the decimal port strings passed by Nyholm while building a URI. */
final readonly class ServerRequestUri implements UriInterface
{
    public function __construct(public UriInterface $uri) {}

    public function getScheme(): string
    {
        return $this->uri->getScheme();
    }

    public function getAuthority(): string
    {
        return $this->uri->getAuthority();
    }

    public function getUserInfo(): string
    {
        return $this->uri->getUserInfo();
    }

    public function getHost(): string
    {
        return $this->uri->getHost();
    }

    public function getPort(): ?int
    {
        return $this->uri->getPort();
    }

    public function getPath(): string
    {
        return $this->uri->getPath();
    }

    public function getQuery(): string
    {
        return $this->uri->getQuery();
    }

    public function getFragment(): string
    {
        return $this->uri->getFragment();
    }

    public function withScheme(string $scheme): UriInterface
    {
        return new self($this->uri->withScheme($scheme));
    }

    public function withUserInfo(string $user, ?string $password = null): UriInterface
    {
        return new self($this->uri->withUserInfo($user, $password));
    }

    public function withHost(string $host): UriInterface
    {
        return new self($this->uri->withHost($host));
    }

    /** @param mixed $port Nyholm also passes raw server parameters. */
    public function withPort(mixed $port): UriInterface
    {
        if (is_string($port) && preg_match('/\A[0-9]+\z/D', $port) === 1) {
            $port = (int) $port;
        }

        // Delegate validation of other inputs to the original URI implementation.
        // @phpstan-ignore argument.type
        return new self($this->uri->withPort($port));
    }

    public function withPath(string $path): UriInterface
    {
        return new self($this->uri->withPath($path));
    }

    public function withQuery(string $query): UriInterface
    {
        return new self($this->uri->withQuery($query));
    }

    public function withFragment(string $fragment): UriInterface
    {
        return new self($this->uri->withFragment($fragment));
    }

    public function __toString(): string
    {
        return (string) $this->uri;
    }
}
