<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Pipeline\MiddlewareInterface;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Pipeline\ServerKernel;
use PHPUnit\Framework\TestCase;

class ServerKernelTest extends TestCase
{
	public function testMiddlewareWrapsTerminalPipelineStageInRegistrationOrder(): void
	{
		$events	= [];
		$createMiddleware	= static function( string $name ) use ( &$events ): MiddlewareInterface {
			$before	= static function() use ( &$events, $name ): void { $events[] = $name.':before'; };
			$after	= static function() use ( &$events, $name ): void { $events[] = $name.':after'; };
			return new class( $before, $after ) implements MiddlewareInterface {
				public function __construct( private \Closure $before, private \Closure $after ) {}

				public function process( RequestContext $requestContext, callable $next ): void
				{
					($this->before)();
					$next( $requestContext );
					($this->after)();
				}
			};
		};
		$terminal	= new class( static function() use ( &$events ): void { $events[] = 'handler'; } ) implements MiddlewareInterface {
			public function __construct( private \Closure $record ) {}

			public function process( RequestContext $requestContext, callable $next ): void
			{
				($this->record)();
				$requestContext->setAttribute( 'handled', TRUE );
			}
		};
		$kernel	= new ServerKernel( [$createMiddleware( 'first' ), $createMiddleware( 'second' ), $terminal] );
		$context	= $this->createRequestContext();

		$kernel->handle( $context );

		self::assertSame( ['first:before', 'second:before', 'handler', 'second:after', 'first:after'], $events );
		self::assertTrue( $context->getAttribute( 'handled' ) );
	}

	public function testMiddlewareCanShortCircuitLaterPipelineStages(): void
	{
		$middleware	= new class implements MiddlewareInterface {
			public function process( RequestContext $requestContext, callable $next ): void
			{
				$requestContext->setAttribute( 'short-circuited', TRUE );
			}
		};
		$terminal	= new class implements MiddlewareInterface {
			public bool $called = FALSE;

			public function process( RequestContext $requestContext, callable $next ): void
			{
				$this->called = TRUE;
			}
		};
		$kernel	= new ServerKernel( [$middleware, $terminal] );
		$context	= $this->createRequestContext();

		$kernel->handle( $context );

		self::assertFalse( $terminal->called );
		self::assertTrue( $context->getAttribute( 'short-circuited' ) );
	}

	public function testKernelReturnsTheResponseAfterMiddlewareCompletes(): void
	{
		$middleware	= new class implements MiddlewareInterface {
			public function process( RequestContext $requestContext, callable $next ): void
			{
				$next( $requestContext );
				$requestContext->setAttribute( 'completed', TRUE );
			}
		};
		$context	= $this->createRequestContext();

		$response	= (new ServerKernel( [$middleware] ))->handle( $context );

		self::assertTrue( $context->getAttribute( 'completed' ) );
		self::assertSame( $context->response, $response );
	}

	public function testAddedMiddlewareWrapsConfiguredPipelineInRegistrationOrder(): void
	{
		$events	= [];
		$record	= static function( string $event ) use ( &$events ): void { $events[] = $event; };
		$createMiddleware	= static function( string $name ) use ( $record ): MiddlewareInterface {
			return new class( $name, $record ) implements MiddlewareInterface {
				public function __construct( private string $name, private \Closure $record ) {}

				public function process( RequestContext $requestContext, callable $next ): void
				{
					($this->record)( $this->name.':before' );
					$next( $requestContext );
					($this->record)( $this->name.':after' );
				}
			};
		};
		$kernel	= new ServerKernel( [$createMiddleware( 'core' )], [$createMiddleware( 'outer' )] );
		$kernel->addMiddleware( $createMiddleware( 'first' ) );
		$kernel->addMiddleware( $createMiddleware( 'second' ) );

		$kernel->handle( $this->createRequestContext() );

		self::assertSame( [
			'outer:before', 'first:before', 'second:before', 'core:before',
			'core:after', 'second:after', 'first:after', 'outer:after',
		], $events );
	}

	private function createRequestContext(): RequestContext
	{
		return new RequestContext(
			request: new HttpRequest(),
			response: new HttpResponse(),
			path: '/items',
			method: 'GET',
			outputBufferLevel: ob_get_level()
		);
	}
}