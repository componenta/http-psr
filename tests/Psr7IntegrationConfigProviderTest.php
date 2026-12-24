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

it('preserves string zero and header order in the server fallback', function (): void {
    $composition = (new ConfigFactory())->create(
        new Environment([]),
        new ConfigProvider(),
        new Componenta\Http\Psr7\Nyholm\ConfigProvider(),
    );
    $container = (new ContainerFactory())->create($composition->config, $composition->dependencies);
    $creator = $container->get(ServerRequestCreatorInterface::class);

    $headers = $creator::getHeadersFromServer([
        'HTTP_X_ATTEMPT' => '1',
        'REDIRECT_HTTP_X_REPORT_FORMAT' => 'csv',
        'HTTP_X_RETRY_COUNT' => '0',
        'HTTP_X_REPORT_FORMAT' => 'pdf',
        'REDIRECT_HTTP_X_REPORT_CONTEXT' => 'outer-request',
    ]);

    expect($headers)->toBe([
        'x-attempt' => '1',
        'x-retry-count' => '0',
        'x-report-format' => 'pdf',
        'x-report-context' => 'outer-request',
    ]);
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
            headers: ['Content-Type' => 'multipart/form-data; boundary=example', 'hOsT' => 'uploads.example.test:8443'],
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
            ->and($request->getHeader('Host'))->toBe(['uploads.example.test:8443'])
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

it('preserves one Host field and the parsed form when reading globals', function (): void {
    $composition = (new ConfigFactory())->create(
        new Environment([]), new ConfigProvider(), new Componenta\Http\Psr7\Nyholm\ConfigProvider(),
    );
    $creator = (new ContainerFactory())->create($composition->config, $composition->dependencies)
        ->get(ServerRequestCreatorInterface::class);
    $previous = [$_SERVER, $_POST, $_FILES];
    try {
        $_SERVER = [
            'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/files',
            'HTTP_HOST' => 'shop.example.test:8443', 'HTTPS' => 'on',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8',
            'HTTP_X_COUNT' => '0',
        ];
        $_POST = ['title' => 'Archive'];
        $_FILES = [];
        $request = $creator->fromGlobals();
    } finally {
        [$_SERVER, $_POST, $_FILES] = $previous;
    }

    expect($request->getHeader('Host'))->toBe(['shop.example.test:8443'])
        ->and($request->getHeaderLine('X-Count'))->toBe('0')
        ->and($request->getParsedBody())->toBe(['title' => 'Archive']);
});

it('distinguishes an unreadable upload from empty files and SAPI errors', function (string $provider): void {
    $composition = (new ConfigFactory())->create(new Environment([]), new ConfigProvider(), new $provider());
    $creator = (new ContainerFactory())->create($composition->config, $composition->dependencies)
        ->get(ServerRequestCreatorInterface::class);
    $server = ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'uploads.example.test'];
    $path = tempnam(sys_get_temp_dir(), 'componenta-upload-');
    expect($path)->toBeString();
    $file = ['tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => 0, 'name' => 'empty.txt', 'type' => 'text/plain'];
    $empty = null;
    try {
        $uploads = $creator->fromArrays($server, files: [
            'empty' => $file,
            'missing' => ['tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE] + $file,
            'partial' => ['tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL] + $file,
        ])->getUploadedFiles();
        $empty = $uploads['empty'];
        expect($empty->getError())->toBe(UPLOAD_ERR_OK)
            ->and((string) $empty->getStream())->toBe('')
            ->and($uploads['missing']->getError())->toBe(UPLOAD_ERR_NO_FILE)
            ->and($uploads['partial']->getError())->toBe(UPLOAD_ERR_PARTIAL);
    } finally {
        $empty?->getStream()->close();
        unlink($path);
    }

    expect(fn () => $creator->fromArrays($server, files: [
        'form' => ['document' => ['size' => 7] + $file],
    ]))->toThrow(InvalidArgumentException::class);
})->with([
    Componenta\Http\Psr7\Diactoros\ConfigProvider::class,
    Componenta\Http\Psr7\Guzzle\ConfigProvider::class,
    Componenta\Http\Psr7\Nyholm\ConfigProvider::class,
    Componenta\Http\Psr7\Slim\ConfigProvider::class,
]);

it('builds a Slim request from explicit inputs independently of the current HTTP context', function (): void {
    $composition = (new ConfigFactory())->create(
        new Environment([]),
        new ConfigProvider(),
        new Componenta\Http\Psr7\Slim\ConfigProvider(),
    );
    $container = (new ContainerFactory())->create($composition->config, $composition->dependencies);
    $creator = $container->get(ServerRequestCreatorInterface::class);
    $server = [
        'REQUEST_METHOD' => 'GET',
        'REQUEST_URI' => '/reports',
        'SERVER_NAME' => 'reports.example.test',
        'SERVER_PORT' => '80',
        'SERVER_PROTOCOL' => 'HTTP/1.1',
    ];

    $previousServer = $_SERVER;
    try {
        $_SERVER['HTTP_X_REPORT_FORMAT'] = 'csv';
        $_SERVER['HTTP_X_REPORT_CONTEXT'] = 'outer-request';
        $_SERVER['HTTP_COOKIE'] = 'theme=dark';
        $request = $creator->fromArrays(
            server: $server,
            headers: ['X-Report-Format' => ['pdf', 'text']],
            body: '',
        );
    } finally {
        $_SERVER = $previousServer;
    }

    expect($container->get(ServerRequestFactoryInterface::class)::class)->toBe(Slim\Psr7\Factory\ServerRequestFactory::class)
        ->and($request)->toBeInstanceOf(Slim\Psr7\Request::class)
        ->and($request->getUri())->toBeInstanceOf(Slim\Psr7\Uri::class)
        ->and($request->getServerParams())->toBe($server)
        ->and($request->getHeader('X-Report-Format'))->toBe(['pdf', 'text'])
        ->and($request->getHeader('X-Report-Context'))->toBe([])
        ->and($request->getCookieParams())->toBe([]);
});
