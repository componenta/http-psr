<?php

declare(strict_types=1);

use Componenta\Config\{Config, ConfigKey, ContainerValue, Environment};
use Componenta\Http\{ConfigProvider, ServerRequestAware, ServerRequestAwareInterface, ServerRequestProviderInterface};
use Composer\InstalledVersions;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\{ServerRequestFactoryInterface, StreamFactoryInterface, UploadedFileFactoryInterface, UriFactoryInterface};

require __DIR__ . '/vendor/autoload.php';

if (InstalledVersions::isInstalled('componenta/di')) {
    throw new RuntimeException('The production graph must install independently of the development container.');
}

$factory = new Psr17Factory();
$first = $factory->createServerRequest('GET', '/initial');
$next = $factory->createServerRequest('POST', '/replacement');
$consumer = new class implements ServerRequestAwareInterface, ServerRequestProviderInterface {
    use ServerRequestAware;
};
$sibling = new $consumer();
$consumer->serverRequest = $first;
$sibling->serverRequest = $next;
if ($consumer->serverRequest !== $first || $sibling->serverRequest !== $next) {
    throw new RuntimeException('Request properties must retain independent object identities.');
}
$consumer->serverRequest = $next;
$sibling->serverRequest = $first;
if ($consumer->serverRequest !== $next || $sibling->serverRequest !== $first) {
    throw new RuntimeException('Replacing one request must not change another instance.');
}

$container = new class($factory) implements ContainerInterface {
    public function __construct(private Psr17Factory $factory) {}

    public function get(string $id): object
    {
        if (!$this->has($id)) {
            throw new class($id) extends RuntimeException implements \Psr\Container\NotFoundExceptionInterface {};
        }

        return $this->factory;
    }

    public function has(string $id): bool
    {
        return in_array($id, [
            ServerRequestFactoryInterface::class,
            UriFactoryInterface::class,
            StreamFactoryInterface::class,
            UploadedFileFactoryInterface::class,
        ], true);
    }
};
$definition = (new ConfigProvider())()[ConfigKey::DEPENDENCIES][ConfigKey::FACTORIES][ServerRequestCreatorInterface::class];
$creator = $definition(new ContainerValue($container, new Config([], new Environment([]))));
$request = $creator->fromArrays(
    server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/orders', 'SERVER_NAME' => 'example.test', 'SERVER_PORT' => '80'],
    headers: ['Content-Type' => 'text/plain'],
    body: 'fixture body',
);
if ($request->getMethod() !== 'POST' || (string) $request->getUri() !== 'http://example.test/orders'
    || $request->getHeaderLine('Content-Type') !== 'text/plain' || (string) $request->getBody() !== 'fixture body'
) {
    throw new RuntimeException('The production factories did not assemble the expected server request.');
}

printf("HTTP PSR production contract passed on PHP %s.\n", PHP_VERSION);
