<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Context;
use CeusMedia\REST\Server\Controller;
use CeusMedia\REST\Server\Internal\ControllerInvoker;
use CeusMedia\REST\Server\Pipeline\ControllerDispatchMiddleware;
use CeusMedia\REST\Server\Pipeline\ControllerDispatcherInterface;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use CeusMedia\Router\Route;
use PHPUnit\Framework\TestCase;

class ControllerDispatchMiddlewareTest extends TestCase
{
	public function testInjectedDispatcherReceivesResolvedRoute(): void
	{
		$route	= new Route( '/users', 'GET' );
		$requestContext	= $this->createRequestContext();
		$requestContext->route	= $route;
		$dispatcher	= $this->createMock( ControllerDispatcherInterface::class );
		$dispatcher->expects( self::once() )
			->method( 'dispatch' )
			->with( self::identicalTo( $route ) )
			->willReturn( ['users' => ['Ada']] );
		$middleware	= new ControllerDispatchMiddleware( $dispatcher );

		$middleware->process( $requestContext, static function( RequestContext $context ): void {
			self::assertSame( ['users' => ['Ada']], $context->result );
		} );
	}

	public function testControllerResultIsStoredBeforePassingRequestDownstream(): void
	{
		$environment	= new Context();
		$controller	= new Controller_PipelineDispatch( $environment );
		$route	= new Route( '/users', 'GET' );
		$result	= ['users' => ['Ada']];
		$events	= [];
		$requestContext	= $this->createRequestContext();
		$requestContext->route	= $route;
		$route->setController( $controller::class );
		$route->setAction( 'index' );
		$middleware	= new ControllerDispatchMiddleware(
			new ControllerInvoker( $environment, $environment->getBuffer() )
		);

		$middleware->process( $requestContext, static function( RequestContext $context ) use ( &$events, $result ): void {
			self::assertSame( $result, $context->result );
			$events[]	= 'next';
		} );

		self::assertSame( ['next'], $events );
		self::assertSame( 202, (new ResponseBodyHandler())->getStatusCode( $environment->getResponse() ) );
		$environment->getBuffer()->close();
	}

	public function testDispatchFailureDoesNotPassRequestDownstream(): void
	{
		$environment	= new Context();
		$controller	= new Controller_PipelineDispatch( $environment );
		$route	= new Route( '/users', 'GET' );
		$route->setController( $controller::class );
		$route->setAction( 'fail' );
		$requestContext	= $this->createRequestContext();
		$requestContext->route	= $route;
		$middleware	= new ControllerDispatchMiddleware(
			new ControllerInvoker( $environment, $environment->getBuffer() )
		);
		$nextCalled	= FALSE;

		try{
			$middleware->process( $requestContext, static function( RequestContext $context ) use ( &$nextCalled ): void {
				$nextCalled	= TRUE;
			} );
			self::fail( 'Expected controller failure to propagate' );
		}
		catch( RuntimeException $e ){
			self::assertSame( 'Controller failed', $e->getMessage() );
		}

		self::assertFalse( $nextCalled );
		$environment->getBuffer()->close();
	}

	public function testControllerOutputIsRejectedByInvokerBeforePassingRequestDownstream(): void
	{
		$environment	= new Context();
		$route	= new Route( '/users', 'GET' );
		$route->setController( Controller_PipelineDispatch::class );
		$route->setAction( 'output' );
		$requestContext	= $this->createRequestContext();
		$requestContext->route	= $route;
		$middleware	= new ControllerDispatchMiddleware(
			new ControllerInvoker( $environment, $environment->getBuffer() )
		);
		$nextCalled	= FALSE;

		try{
			$middleware->process( $requestContext, static function( RequestContext $context ) use ( &$nextCalled ): void {
				$nextCalled	= TRUE;
			} );
			self::fail( 'Expected unexpected controller output to fail' );
		}
		catch( RuntimeException $e ){
			self::assertSame( 'unexpected output', $e->getMessage() );
			self::assertSame( 500, $e->getCode() );
		}

		self::assertFalse( $nextCalled );
		$environment->getBuffer()->close();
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

class Controller_PipelineDispatch extends Controller
{
	public function index(): array
	{
		$this->setResponseStatus( 202 );
		return ['users' => ['Ada']];
	}

	public function fail(): never
	{
		throw new RuntimeException( 'Controller failed' );
	}

	public function output(): array
	{
		echo 'unexpected output';
		return [];
	}
}