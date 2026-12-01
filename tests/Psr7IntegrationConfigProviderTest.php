<?php

declare(strict_types=1);

use Componenta\Config\ConfigFactory;
use Componenta\Config\ConfigKey;
use Componenta\Config\Environment;
use Componenta\DI\ContainerFactory;
use Componenta\Http\ConfigProvider;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

it('creates incoming requests through the configured PSR factories', function (): void {
    $factory = new Psr17Factory();
    $composition = (new ConfigFactory())->create(new Environment([]),
        new ConfigProvider(),
        static fn (): array => [
            ConfigKey::DEPENDENCIES => [
                ConfigKey::SERVICES => [
                    ServerRequestFactoryInterface::class => $factory,
                    UriFactoryInterface::class => $factory,
                    StreamFactoryInterface::class => $factory,
                    UploadedFileFactoryInterface::class => $factory,
                ],
            ],
        ],
    );
    $container = (new ContainerFactory())->create($composition->config, $composition->dependencies);
    $creator = $container->get(ServerRequestCreatorInterface::class);

    $request = $creator->fromArrays(
        server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/orders?id=1', 'QUERY_STRING' => 'id=1', 'SERVER_NAME' => 'example.test', 'SERVER_PORT' => '80'],
        headers: ['Content-Type' => 'application/x-www-form-urlencoded'],
        cookie: ['session' => 'test-session'],
        get: ['id' => '1'],
        post: ['name' => 'Ada'],
        body: 'name=Ada',
    );

    expect($request->getMethod())->toBe('POST')
        ->and((string) $request->getUri())->toBe('http://example.test/orders?id=1')
        ->and($request->getCookieParams())->toBe(['session' => 'test-session'])
        ->and($request->getQueryParams())->toBe(['id' => '1'])
        ->and($request->getParsedBody())->toBe(['name' => 'Ada'])
        ->and($request->getHeaderLine('Content-Type'))->toBe('application/x-www-form-urlencoded')
        ->and((string) $request->getBody())->toBe('name=Ada');
});

it('builds an uploaded form request with the selected PSR-7 adapter', function (string $provider, string $requestClass, string $uriClass): void {
    $composition = (new ConfigFactory())->create(new Environment([]), new ConfigProvider(), new $provider());
    $container = (new ContainerFactory())->create($composition->config, $composition->dependencies);
    $creator = $container->get(ServerRequestCreatorInterface::class);

    $contents = "file\0bytes";
    $path = tempnam(sys_get_temp_dir(), 'componenta-psr-upload-');
    expect($path)->toBeString();
    $upload = null;
    try {
        file_put_contents($path, $contents);
        $request = $creator->fromArrays(
            server: [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/files?album=one',
                'QUERY_STRING' => 'album=one',
                'SERVER_NAME' => 'uploads.example.test',
                'SERVER_PORT' => '443',
                'HTTP_HOST' => 'uploads.example.test:8443',
                'HTTPS' => 'on',
            ],
            headers: ['Content-Type' => 'multipart/form-data; boundary=example'],
            cookie: ['session' => 'test-session'],
            get: ['album' => 'one'],
            post: ['title' => 'Archive'],
            files: [
                'form' => [
                    'name' => ['document' => 'original.bin'],
                    'type' => ['document' => 'application/octet-stream'],
                    'tmp_name' => ['document' => $path],
                    'error' => ['document' => UPLOAD_ERR_OK],
                    'size' => ['document' => strlen($contents)],
                ],
            ],
            body: 'multipart body from SAPI',
        );
        $upload = $request->getUploadedFiles()['form']['document'];

        expect($request)->toBeInstanceOf($requestClass)
            ->and($request->getMethod())->toBe('POST')
            ->and($request->getUri())->toBeInstanceOf($uriClass)
            ->and((string) $request->getUri())->toBe('https://uploads.example.test:8443/files?album=one')
            ->and($request->getServerParams()['SERVER_PORT'])->toBe('443')
            ->and($request->getServerParams()['HTTP_HOST'])->toBe('uploads.example.test:8443')
            ->and($request->getHeaderLine('Content-Type'))->toBe('multipart/form-data; boundary=example')
            ->and($request->getCookieParams())->toBe(['session' => 'test-session'])
            ->and($request->getQueryParams())->toBe(['album' => 'one'])
            ->and($request->getParsedBody())->toBe(['title' => 'Archive'])
            ->and((string) $request->getBody())->toBe('multipart body from SAPI')
            ->and($upload->getClientFilename())->toBe('original.bin')
            ->and($upload->getError())->toBe(UPLOAD_ERR_OK)
            ->and((string) $upload->getStream())->toBe($contents);
    } finally {
        $upload?->getStream()->close();
        unlink($path);
    }
})->with([
    'Diactoros' => [
        Componenta\Http\Psr7\Diactoros\ConfigProvider::class, Laminas\Diactoros\ServerRequest::class, Laminas\Diactoros\Uri::class,
    ],
    'Guzzle' => [
        Componenta\Http\Psr7\Guzzle\ConfigProvider::class, GuzzleHttp\Psr7\ServerRequest::class, GuzzleHttp\Psr7\Uri::class,
    ],
    'Nyholm' => [
        Componenta\Http\Psr7\Nyholm\ConfigProvider::class, Nyholm\Psr7\ServerRequest::class, Nyholm\Psr7\Uri::class,
    ],
    'Slim' => [
        Componenta\Http\Psr7\Slim\ConfigProvider::class, Slim\Psr7\Request::class, Slim\Psr7\Uri::class,
    ],
]);
