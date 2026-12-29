<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Header\Field as HeaderField;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\AccessCheck\AccessDeniedException;
use CeusMedia\REST\Server\Pipeline\ControllerDispatcherInterface;
use CeusMedia\REST\Server\Pipeline\ControllerDispatchMiddleware;
use CeusMedia\REST\Server\Pipeline\ErrorHandlingMiddleware;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Response\ErrorResponder;
use CeusMedia\Router\Route;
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

	public function testCacheHeadersOfFailedControllerAreDropped(): void
	{
		$requestContext	= $this->createRequestContext();
		$this->processFailingController( $requestContext, new RuntimeException( 'nope', 403 ) );

		self::assertSame( ['x-custom: kept'], $this->getHeaders( $requestContext ) );
	}

	public function testCacheHeadersSetBeforeControllerAreRestored(): void
	{
		$requestContext	= $this->createRequestContext();
		$requestContext->response->addHeaderPair( 'Cache-Control', 'no-store' );
		$this->processFailingController( $requestContext, new RuntimeException( 'nope', 403 ) );

		self::assertSame( ['cache-control: no-store', 'x-custom: kept'], $this->getHeaders( $requestContext ) );
	}

	public function testCacheHeadersOfExceptionAreSent(): void
	{
		$requestContext	= $this->createRequestContext();
		$this->processFailingController( $requestContext, new AccessDeniedException( 'nope', 429, ['Cache-Control' => 'private'] ) );

		self::assertSame( ['cache-control: private', 'x-custom: kept'], $this->getHeaders( $requestContext ) );
	}

	private function processFailingController( RequestContext $requestContext, Throwable $exception ): void
	{
		$requestContext->route	= new Route( '/users', 'GET' );
		$dispatcher	= self::createStub( ControllerDispatcherInterface::class );
		$dispatcher->method( 'dispatch' )->willReturnCallback( static function() use ( $requestContext, $exception ): never {
			$requestContext->response->setHeader( 'Cache-Control', 'public, max-age=600' );
			$requestContext->response->setHeader( 'ETag', '"v1"' );
			$requestContext->response->setHeader( 'Last-Modified', 'Wed, 21 Oct 2015 07:28:00 GMT' );
			$requestContext->response->setHeader( 'X-Custom', 'kept' );
			throw $exception;
		} );
		$dispatchMiddleware	= new ControllerDispatchMiddleware( $dispatcher );
		$this->createMiddleware( new ErrorResponder() )->process( $requestContext, static function( RequestContext $context ) use ( $dispatchMiddleware ): void {
			$dispatchMiddleware->process( $context, static function(): void {} );
		} );
	}

	/** @return list<string> Sorted headers except those of content negotiation */
	private function getHeaders( RequestContext $requestContext ): array
	{
		$headers	= [];
		foreach( $requestContext->response->getHeaders() as $header )
			if( $header instanceof HeaderField && !in_array( strtolower( $header->getName() ), ['content-type', 'vary', 'content-length'], TRUE ) )
				$headers[]	= strtolower( $header->toString() );
		sort( $headers );
		return $headers;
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