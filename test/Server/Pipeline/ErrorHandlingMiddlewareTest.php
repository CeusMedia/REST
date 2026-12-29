<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Pipeline\ErrorHandlingMiddleware;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Response\ErrorResponder;
use PHPUnit\Framework\TestCase;

class ErrorHandlingMiddlewareTest extends TestCase
{
	public function testDownstreamExceptionIsPassedToErrorHandler(): void
	{
		$exception	= new RuntimeException( 'request failed' );
		$requestContext	= $this->createRequestContext();
		$responder	= $this->createMock( ErrorResponder::class );
		$responder->expects( self::once() )
			->method( 'handleException' )
			->with( $exception, $requestContext->response, FALSE )
			->willReturn( 'request failed' );
		$responder->expects( self::once() )->method( 'getStatusCode' )->willReturn( 500 );
		$responder->expects( self::once() )->method( 'prepareConfiguredError' );
		$middleware	= $this->createMiddleware( $responder );

		$initialBufferLevel	= ob_get_level();
		$middleware->process( $requestContext, static function() use ( $exception ): void {
			ob_start();
			echo 'partial output';
			throw $exception;
		} );

		self::assertSame( $initialBufferLevel, ob_get_level() );
	}

	public function testSuccessfulDownstreamDoesNotCallErrorHandler(): void
	{
		$responder	= $this->createMock( ErrorResponder::class );
		$responder->expects( self::never() )->method( 'handleException' );
		$responder->expects( self::never() )->method( 'prepareConfiguredError' );
		$middleware	= $this->createMiddleware( $responder );
		$nextCalled	= FALSE;

		$middleware->process( $this->createRequestContext(), static function() use ( &$nextCalled ): void {
			$nextCalled	= TRUE;
		} );

		self::assertTrue( $nextCalled );
	}

	public function testErrorHandlerExceptionPropagates(): void
	{
		$handlerException	= new RuntimeException( 'error handler failed' );
		$responder	= $this->createMock( ErrorResponder::class );
		$responder->expects( self::once() )
			->method( 'handleException' )
			->willThrowException( $handlerException );
		$middleware	= $this->createMiddleware( $responder );

		try{
			$middleware->process( $this->createRequestContext(), static function(): void {
				throw new RuntimeException( 'request failed' );
			} );
			self::fail( 'Expected error handler exception to propagate' );
		}
		catch( RuntimeException $exception ){
			self::assertSame( $handlerException, $exception );
		}
	}

	private function createMiddleware( ErrorResponder $responder ): ErrorHandlingMiddleware
	{
		return new ErrorHandlingMiddleware(
			errorResponder: $responder,
			exposeErrors: FALSE
		);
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