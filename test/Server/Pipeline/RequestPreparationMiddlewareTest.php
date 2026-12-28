<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Pipeline\RequestPreparationMiddleware;
use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\Router\Route;
use CeusMedia\Router\Router;
use PHPUnit\Framework\TestCase;

class RequestPreparationMiddlewareTest extends TestCase
{
	public function testNormalizesPathAndSetsRouterMethodBeforePassingDownstream(): void
	{
		$router	= new Router();
		$route	= new Route( '/users', 'GET' );
		$router->addRoute( $route );
		$middleware	= new RequestPreparationMiddleware( new RouteResolver(), $router );
		$requestContext	= new RequestContext(
			request: new HttpRequest(),
			response: new HttpResponse(),
			path: '/users?active=1',
			method: 'GET',
			outputBufferLevel: ob_get_level()
		);
		$nextCalled	= FALSE;
		$normalizedPath	= NULL;

		$middleware->process( $requestContext, static function( RequestContext $context ) use ( &$nextCalled, &$normalizedPath ): void {
			$nextCalled	= TRUE;
			$normalizedPath	= $context->path;
		} );

		self::assertTrue( $nextCalled );
		self::assertSame( '/users', $normalizedPath );
		$resolvedRoute	= $router->resolve( '/users' );
		self::assertNotNull( $resolvedRoute );
		self::assertSame( '/users', $resolvedRoute->getPattern() );
		self::assertSame( 'GET', $resolvedRoute->getMethod() );
	}
}