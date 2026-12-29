<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Pipeline\RoutingMiddleware;
use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\Router\Route;
use CeusMedia\Router\Router;
use PHPUnit\Framework\TestCase;

class RoutingMiddlewareTest extends TestCase
{
	public function testRoutingResolvesPreparedPathAndPassesRouteDownstream(): void
	{
		$route	= new Route( '/users', 'GET' );
		$router	= new Router();
		$router->addRoute( $route );
		$middleware	= new RoutingMiddleware( new RouteResolver(), $router, [] );
		$requestContext	= $this->createRequestContext();
		$nextCalled	= FALSE;

		$middleware->process( $requestContext, static function( RequestContext $context ) use ( &$nextCalled, $route ): void {
			$nextCalled	= TRUE;
			self::assertNotNull( $context->route );
			self::assertSame( $route->getPattern(), $context->route->getPattern() );
			self::assertSame( $route->getMethod(), $context->route->getMethod() );
			self::assertSame( '', $context->buffer );
		} );

		self::assertTrue( $nextCalled );
	}

	private function createRequestContext(): RequestContext
	{
		return new RequestContext(
			request: new HttpRequest(),
			response: new HttpResponse(),
			path: '/users',
			method: 'GET',
			outputBufferLevel: ob_get_level()
		);
	}
}