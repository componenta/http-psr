<?php

declare(strict_types=1);

namespace Componenta\Http;

use Componenta\Config\ContainerValue;
use Componenta\Http\Internal\GlobalServerRequestCreator;
use Componenta\Http\Internal\ServerRequestFactories;
use Nyholm\Psr7Server\ServerRequestCreator;
use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

class ConfigProvider extends \Componenta\Config\ConfigProvider
{
    protected function getFactories(): array
    {
        return [
            ServerRequestCreatorInterface::class => static function (ContainerValue $container): ServerRequestCreatorInterface {
                $factories = new ServerRequestFactories(
                    $container->service(ServerRequestFactoryInterface::class),
                    $container->service(UriFactoryInterface::class),
                    $container->service(StreamFactoryInterface::class),
                );

                $creator = new ServerRequestCreator(
                    $factories,
                    $factories,
                    $container->service(UploadedFileFactoryInterface::class),
                    $factories,
                );

                return new GlobalServerRequestCreator($creator);
            },
        ];
    }
}
