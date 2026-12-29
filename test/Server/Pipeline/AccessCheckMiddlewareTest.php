<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\AccessCheck\AccessCheckInterface;
use CeusMedia\REST\Server\AccessCheck\AccessCheckRunner;
use CeusMedia\REST\Server\AccessCheck\AccessDeniedException;
use CeusMedia\REST\Server\AccessCheck\AccessResult;
use CeusMedia\REST\Server\Pipeline\AccessCheckMiddleware;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\Router\Route;
use PHPUnit\Framework\TestCase;

class AccessCheckMiddlewareTest extends TestCase
{
	public function testAccessCheckRunsBeforePassingRequestDownstream(): void
	{
		$route	= new Route( '/users', 'GET' );
		$events	= [];
		$requestContext	= $this->createRequestContext();
		$requestContext->route	= $route;
		$accessCheck	= $this->createMock( AccessCheckInterface::class );
		$accessCheck->expects( self::once() )
			->method( 'check' )
			->with( self::identicalTo( $requestContext->request ), self::identicalTo( $route ) )
			->willReturnCallback( static function() use ( &$events ): AccessResult {
				$events[]	= 'access';
				return AccessResult::allow();
			} );
		$runner	= new AccessCheckRunner();
		$runner->add( $accessCheck );
		$middleware	= new AccessCheckMiddleware( $runner );

		$middleware->process( $requestContext, static function( RequestContext $context ) use ( &$events, $route ): void {
			self::assertSame( $route, $context->route );
			$events[]	= 'next';
		} );

		self::assertSame( ['access', 'next'], $events );
	}

	public function testDeniedAccessDoesNotPassRequestDownstream(): void
	{
		$requestContext	= $this->createRequestContext();
		$requestContext->route	= new Route( '/users', 'GET' );
		$accessCheck	= $this->createMock( AccessCheckInterface::class );
		$accessCheck->expects( self::once() )
			->method( 'check' )
			->willReturn( AccessResult::deny( 403, 'Access denied' ) );
		$runner	= new AccessCheckRunner();
		$runner->add( $accessCheck );
		$middleware	= new AccessCheckMiddleware( $runner );
		$nextCalled	= FALSE;

		try{
			$middleware->process( $requestContext, static function( RequestContext $context ) use ( &$nextCalled ): void {
				$nextCalled	= TRUE;
			} );
			self::fail( 'Expected access denial to propagate' );
		}
		catch( AccessDeniedException $e ){
			self::assertSame( 'Access denied', $e->getMessage() );
		}

		self::assertFalse( $nextCalled );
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