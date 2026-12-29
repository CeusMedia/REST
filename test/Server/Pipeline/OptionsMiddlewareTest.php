<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\JSON as JsonFormat;
use CeusMedia\REST\Server\Pipeline\OptionsMiddleware;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\REST\Server\Response\OptionsResponder;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use CeusMedia\Router\Route;
use CeusMedia\Router\Router;
use PHPUnit\Framework\TestCase;

class OptionsMiddlewareTest extends TestCase
{
	public function testAutomaticOptionsResponseShortCircuitsDownstream(): void
	{
		$router	= new Router();
		$router->addRoute( new Route( '/users', 'GET' ) );
		$middleware	= $this->createMiddleware( $router );
		$nextCalled	= FALSE;
		$requestContext	= $this->createRequestContext();
		$middleware->process( $requestContext, static function() use ( &$nextCalled ): void {
			$nextCalled	= TRUE;
		} );

		self::assertFalse( $nextCalled );
		self::assertSame( 204, (new ResponseBodyHandler())->getStatusCode( $requestContext->response ) );
	}

	public function testUnmatchedOptionsRequestContinuesToRouteResolution(): void
	{
		$nextCalled	= FALSE;
		$middleware	= $this->createMiddleware( new Router() );

		$middleware->process( $this->createRequestContext(), static function() use ( &$nextCalled ): void {
			$nextCalled	= TRUE;
		} );

		self::assertTrue( $nextCalled );
	}

	public function testAutomaticOptionsResponseIncludesMethodsByFormatExtension(): void
	{
		$router	= new Router();
		$router->addRoute( new Route( '/users', 'GET' ) );
		$router->addRoute( new Route( '/:name', 'DELETE' ) );
		$requestContext	= $this->createRequestContext( '/users.json' );

		$this->createMiddleware( $router )->process( $requestContext, static function(): void {
			self::fail( 'Expected automatic response' );
		} );

		self::assertSame( 'GET, HEAD, DELETE, OPTIONS', $requestContext->response->getHeader( 'Allow', TRUE )->getValue() );
	}

	public function testExplicitOptionsRouteIsUsedForPathWithFormatExtension(): void
	{
		$router	= new Router();
		$router->addRoute( new Route( '/users', 'GET' ) );
		$router->addRoute( new Route( '/users', 'OPTIONS' ) );
		$nextCalled	= FALSE;

		$this->createMiddleware( $router )->process( $this->createRequestContext( '/users.json' ), static function() use ( &$nextCalled ): void {
			$nextCalled	= TRUE;
		} );

		self::assertTrue( $nextCalled );
	}

	private function createMiddleware( Router $router ): OptionsMiddleware
	{
		return new OptionsMiddleware( new OptionsResponder(), new RouteResolver(), $router, new ResponseBodyHandler(), [new JsonFormat()] );
	}

	private function createRequestContext( string $path = '/users' ): RequestContext
	{
		$request	= new HttpRequest();
		$request->getMethod()->set( 'OPTIONS' );
		return new RequestContext(
			request: $request,
			response: new HttpResponse(),
			path: $path,
			method: 'OPTIONS',
			outputBufferLevel: ob_get_level()
		);
	}
}