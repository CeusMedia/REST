<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\JSON as JsonFormat;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Pipeline\SuccessResponseMiddleware;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use CeusMedia\REST\Server\Response\SuccessResponder;
use PHPUnit\Framework\TestCase;

class SuccessResponseMiddlewareTest extends TestCase
{
	public function testResponseIsPreparedAfterDownstreamMiddleware(): void
	{
		$format	= new JsonFormat();
		$result	= ['users' => ['Ada']];
		$requestContext	= $this->createRequestContext();
		$requestContext->format	= $format;
		$requestContext->result	= $result;
		$requestContext->buffer	= 'route output';
		$events	= [];
		$responseBodyHandler	= new ResponseBodyHandler();
		$responder	= $this->createMock( SuccessResponder::class );
		$responder->expects( self::once() )
			->method( 'prepareResponse' )
			->with(
				self::identicalTo( $requestContext->request ),
				self::identicalTo( $requestContext->response ),
				self::identicalTo( $result ),
				self::identicalTo( $format ),
				self::identicalTo( 'route output' ),
				self::identicalTo( $responseBodyHandler )
			)
			->willReturnCallback( static function() use ( &$events, $requestContext ): void {
				$requestContext->response->setStatus( 201 );
				$events[] = 'response';
			} );
		$middleware	= $this->createMiddleware( $responder, $responseBodyHandler );

		$middleware->process( $requestContext, static function( RequestContext $context ) use ( &$events, $requestContext ): void {
			self::assertSame( $requestContext, $context );
			$events[]	= 'downstream';
		} );

		self::assertSame( ['downstream', 'response'], $events );
	}

	private function createMiddleware(
		SuccessResponder $responder,
		?ResponseBodyHandler $responseBodyHandler = NULL
	): SuccessResponseMiddleware
	{
		return new SuccessResponseMiddleware(
			successResponder: $responder,
			responseBodyHandler: $responseBodyHandler ?? new ResponseBodyHandler()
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