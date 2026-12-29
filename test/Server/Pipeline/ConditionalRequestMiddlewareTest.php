<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Pipeline\ConditionalRequestMiddleware;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Request\ConditionalRequestEvaluator;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use PHPUnit\Framework\TestCase;

class ConditionalRequestMiddlewareTest extends TestCase
{
	public function testMatchingValidatorSetsNotModifiedStatusBeforePassingDownstream(): void
	{
		$request	= new HttpRequest();
		$request->addHeaderPair( 'If-None-Match', 'W/"v1"' );
		$response	= new HttpResponse();
		$response->addHeaderPair( 'ETag', '"v1"' );
		$middleware	= new ConditionalRequestMiddleware( new ConditionalRequestEvaluator(), new ResponseBodyHandler() );
		$requestContext	= $this->createRequestContext( $request, $response );

		$middleware->process( $requestContext, static function( RequestContext $context ) use ( $requestContext ): void {
			self::assertSame( $requestContext, $context );
			self::assertSame( '304 Not Modified', $context->response->getStatus() );
		} );
	}

	public function testUnmatchedValidatorDoesNotChangeResponseStatus(): void
	{
		$request	= new HttpRequest();
		$request->addHeaderPair( 'If-None-Match', '"other"' );
		$response	= new HttpResponse();
		$response->addHeaderPair( 'ETag', '"v1"' );
		$nextCalled	= FALSE;
		$middleware	= new ConditionalRequestMiddleware( new ConditionalRequestEvaluator(), new ResponseBodyHandler() );

		$middleware->process( $this->createRequestContext( $request, $response ), static function() use ( &$nextCalled, $response ): void {
			$nextCalled	= TRUE;
			self::assertSame( '200 OK', $response->getStatus() );
		} );

		self::assertTrue( $nextCalled );
	}

	private function createRequestContext( HttpRequest $request, HttpResponse $response ): RequestContext
	{
		return new RequestContext(
			request: $request,
			response: $response,
			path: '/users',
			method: 'GET',
			outputBufferLevel: ob_get_level()
		);
	}
}