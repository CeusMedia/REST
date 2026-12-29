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

	public function testAllowedMethodsAreCollectedFromAllMatchingRoutes(): void
	{
		$router	= new Router();
		$router->addRoute( new Route( '/users', 'GET' ) );
		$router->addRoute( new Route( '/users', 'POST' ) );
		$router->addRoute( new Route( '/other', 'PUT' ) );
		$router->addRoute( new Route( '/:name', 'DELETE' ) );
		$router->setMethod( 'PUT' );

		$methods	= ( new RouteResolver() )->getAllowedMethodsForPath( '/users', $router, 'PUT' );

		self::assertSame( ['GET', 'HEAD', 'POST', 'DELETE', 'OPTIONS'], $methods );
		//  method of the router is restored
		self::assertSame( '/other', $router->resolve( '/other' )?->getPattern() );
	}

	public function testAllowedMethodsResolveOncePerMethodRegardlessOfRouteCount(): void
	{
		$router	= new class extends Router {
			public int $resolveCount	= 0;

			public function resolve( string $path, bool $strict = TRUE ): ?Route
			{
				$this->resolveCount++;
				return parent::resolve( $path, $strict );
			}
		};
		foreach( range( 1, 20 ) as $number )
			foreach( ['GET', 'POST'] as $method )
				$router->addRoute( new Route( '/resource'.$number, $method ) );

		self::assertSame( [], ( new RouteResolver() )->getAllowedMethodsForPath( '/missing', $router, 'GET' ) );
		self::assertSame( 2, $router->resolveCount );
	}

	public function testFormatExtensionTakesPrecedenceOverRouteOfOtherMethod(): void
	{
		$router	= new Router();
		$router->addRoute( new Route( '/users', 'GET' ) );
		$router->addRoute( new Route( '/:name', 'DELETE' ) );
		$format	= new JsonFormat();
		$formatByExtension	= NULL;

		$route	= ( new RouteResolver() )->resolve( '/users.json', 'GET', [$format], $router, new HttpResponse(), $formatByExtension );

		self::assertSame( '/users', $route->getPattern() );
		self::assertSame( $format, $formatByExtension );
	}

	public function testRouteMatchingPathWithExtensionTakesPrecedenceOverFormat(): void
	{
		$router	= new Router();
		$router->addRoute( new Route( '/users', 'GET' ) );
		$router->addRoute( new Route( '/:name', 'GET' ) );
		$formatByExtension	= NULL;

		$route	= ( new RouteResolver() )->resolve( '/users.json', 'GET', [new JsonFormat()], $router, new HttpResponse(), $formatByExtension );

		self::assertSame( '/:name', $route->getPattern() );
		self::assertNull( $formatByExtension );
	}

	public function testMethodNotAllowedIfNeitherPathNorFormatExtensionMatchesMethod(): void
	{
		$router	= new Router();
		$router->addRoute( new Route( '/users', 'GET' ) );
		$format	= new JsonFormat();
		$response	= new HttpResponse();
		$formatByExtension	= NULL;

		try{
			( new RouteResolver() )->resolve( '/users.json', 'POST', [$format], $router, $response, $formatByExtension );
			self::fail( 'Expected exception for method not allowed' );
		}
		catch( RuntimeException $e ){
			self::assertSame( 405, $e->getCode() );
		}
		self::assertSame( $format, $formatByExtension );
		self::assertTrue( $response->hasHeader( 'Allow' ) );
	}

	public function testMethodNotAllowedListsMethodsOfPathAndFormatExtension(): void
	{
		$router	= new Router();
		$router->addRoute( new Route( '/users', 'GET' ) );
		$router->addRoute( new Route( '/:name', 'DELETE' ) );
		$response	= new HttpResponse();
		$formatByExtension	= NULL;

		try{
			( new RouteResolver() )->resolve( '/users.json', 'POST', [new JsonFormat()], $router, $response, $formatByExtension );
			self::fail( 'Expected exception for method not allowed' );
		}
		catch( RuntimeException $e ){
			self::assertSame( 405, $e->getCode() );
		}
		self::assertSame( 'GET, HEAD, DELETE, OPTIONS', $response->getHeader( 'Allow', TRUE )->getValue() );
	}
}
