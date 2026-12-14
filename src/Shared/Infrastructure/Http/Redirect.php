<?php

declare(strict_types=1);

namespace Xver\MiCartera\Frontend\Symfony\Shared\Infrastructure\Http;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Routing\Matcher\UrlMatcher;

final class Redirect extends AbstractController
{
    public function redirectLocal(
        RouterInterface $router,
        string $url,
        string $fallbackRoute,
        array $fallbackParameters = [],
        int $redirectResponseCode = Response::HTTP_SEE_OTHER
    ): Response {
        $valid = true;
        if ('' === $url) {
            $valid = false;
        }
        $urlHost = parse_url($url, PHP_URL_HOST);
        if (is_string($urlHost) && 0 !== strcasecmp($urlHost, $router->getContext()->getHost())) {
            $valid = false;
        }
        $urlPath = parse_url($url, PHP_URL_PATH);
        if ($valid && is_string($urlPath)) {
            try {
                $context = clone $router->getContext();
                $context->setMethod('GET');
                $params = parse_url($url, PHP_URL_QUERY);
                $parameters = [];
                if (is_string($params)) {
                    parse_str($params, $parameters);
                }
                $attributes = new UrlMatcher($router->getRouteCollection(), $context)->match($urlPath);
                if (isset($attributes['_route']) && is_string($attributes['_route'])) {
                    $routeParameters = array_diff_key($attributes, ['_route' => true, '_controller' => true]);
                    $routeParameters = array_replace($routeParameters, $parameters);

                    return $this->redirectToRoute($attributes['_route'], $routeParameters, $redirectResponseCode);
                }
            } catch (ResourceNotFoundException) {
                // Fall back to the route below when the url is not a known route.
            }
        }

        return $this->redirectToRoute($fallbackRoute, $fallbackParameters, $redirectResponseCode);
    }
}
