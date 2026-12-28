<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Pipeline\ResponseObserverMiddleware;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use CeusMedia\REST\Server\Response\ResponseObserverInterface;
use CeusMedia\REST\Server\Response\ResponseObserverNotifier;
use CeusMedia\Router\Route;
use PHPUnit\Framework\TestCase;

class ResponseObserverMiddlewareTest extends TestCase
{
	public function testObserverReceivesFinalStatusAfterDownstreamPipeline(): void
	{
		$route	= new Route( '/users', 'GET' );
		$requestContext	= $this->createRequestContext();
		$requestContext->route	= $route;
		$observed	= [];
		$notifier	= new ResponseObserverNotifier();
		$notifier->addObserver( new class( static function( HttpRequest $request, Route $route, int $status ) use ( &$observed ): void {
			$observed[]	= [$request, $route, $status];
		} ) implements ResponseObserverInterface {
			public function __construct( private Closure $record ) {}

			public function observeResponse( HttpRequest $request, Route $route, int $status ): void
			{
				($this->record)( $request, $route, $status );
			}
		} );
		$middleware	= new ResponseObserverMiddleware( $notifier, new ResponseBodyHandler() );

		$middleware->process( $requestContext, static function( RequestContext $context ): void {
			$context->response->setStatus( 201 );
		} );

		self::assertSame( [[$requestContext->request, $route, 201]], $observed );
	}

	public function testUnresolvedRouteDoesNotNotifyObservers(): void
	{
		$observer	= $this->createMock( ResponseObserverInterface::class );
		$observer->expects( self::never() )->method( 'observeResponse' );
		$notifier	= new ResponseObserverNotifier();
		$notifier->addObserver( $observer );
		$middleware	= new ResponseObserverMiddleware( $notifier, new ResponseBodyHandler() );

		$middleware->process( $this->createRequestContext(), static function(): void {} );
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