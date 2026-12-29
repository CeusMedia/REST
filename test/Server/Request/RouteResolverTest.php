<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\JSON as JsonFormat;
use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\Router\Route;
use CeusMedia\Router\Router;
use PHPUnit\Framework\TestCase;

class RouteResolverTest extends TestCase
{
	public function testNormalizePathRemovesQueryAndFragment(): void
	{
		$resolver	= new RouteResolver();

		self::assertSame( '/users', $resolver->normalizePath( '/users?active=1#top' ) );
		self::assertSame( '/users', $resolver->normalizePath( '/users#top?active=1' ) );
		self::assertSame( '/users', $resolver->normalizePath( '/users' ) );
	}

	public function testResolveReturnsRouteAndFormatSelectedByExtension(): void
	{
		$resolver	= new RouteResolver();
		$router	= new Router();
		$route	= new Route( '/users', 'GET' );
		$router->addRoute( $route );
		$format	= new JsonFormat();
		$formatByExtension	= NULL;

		$resolvedRoute	= $resolver->resolve(
			path: '/users.json',
			method: 'GET',
			formats: [$format],
			router: $router,
			response: new HttpResponse(),
			formatByExtension: $formatByExtension
		);

		self::assertSame( $route->getPattern(), $resolvedRoute->getPattern() );
		self::assertSame( $route->getMethod(), $resolvedRoute->getMethod() );
		self::assertSame( $format, $formatByExtension );
	}
}