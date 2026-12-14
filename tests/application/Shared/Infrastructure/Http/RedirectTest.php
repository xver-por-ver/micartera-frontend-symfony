<?php

declare(strict_types=1);

namespace Tests\application\Shared\Infrastructure\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Response;
use Xver\MiCartera\Frontend\Symfony\Shared\Infrastructure\Http\Redirect;

#[CoversClass(Redirect::class)]
final class RedirectTest extends KernelTestCase
{
    public function testExternalAbsoluteUrlFallsBackInsteadOfRedirectingToAttacker(): void
    {
        self::bootKernel(['environment' => 'test']);
        $redirect = static::getContainer()->get(Redirect::class);
        $router = static::getContainer()->get('router');

        $response = $redirect->redirectLocal(
            $router,
            'https://attacker.example/en_GB/stock',
            'stockportfolio_index',
            ['_locale' => 'en_GB']
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame('/en_GB/stockportfolio', $response->headers->get('Location'));
    }

    public function testProtocolRelativeUrlFallsBackInsteadOfRedirectingToAttacker(): void
    {
        self::bootKernel(['environment' => 'test']);
        $redirect = static::getContainer()->get(Redirect::class);
        $router = static::getContainer()->get('router');

        $response = $redirect->redirectLocal(
            $router,
            '//attacker.example/en_GB/stock',
            'stockportfolio_index',
            ['_locale' => 'en_GB']
        );

        self::assertSame('/en_GB/stockportfolio', $response->headers->get('Location'));
    }

    public function testEmptyUrlFallsBack(): void
    {
        self::bootKernel(['environment' => 'test']);
        $redirect = static::getContainer()->get(Redirect::class);
        $router = static::getContainer()->get('router');

        $response = $redirect->redirectLocal(
            $router,
            '',
            'stockportfolio_index',
            ['_locale' => 'en_GB']
        );

        self::assertSame('/en_GB/stockportfolio', $response->headers->get('Location'));
    }

    public function testUnknownLocalPathFallsBack(): void
    {
        self::bootKernel(['environment' => 'test']);
        $redirect = static::getContainer()->get(Redirect::class);
        $router = static::getContainer()->get('router');

        $response = $redirect->redirectLocal(
            $router,
            '/en_GB/not-a-route',
            'stockportfolio_index',
            ['_locale' => 'en_GB']
        );

        self::assertSame('/en_GB/stockportfolio', $response->headers->get('Location'));
    }

    public function testLocalUrlRedirectsToMatchedRouteAndPreservesQuery(): void
    {
        self::bootKernel(['environment' => 'test']);
        $redirect = static::getContainer()->get(Redirect::class);
        $router = static::getContainer()->get('router');

        $response = $redirect->redirectLocal(
            $router,
            '/en_GB/stock?page=2',
            'stockportfolio_index',
            ['_locale' => 'en_GB'],
            Response::HTTP_SEE_OTHER
        );

        self::assertSame('/en_GB/stock?page=2', $response->headers->get('Location'));
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
    }
}
