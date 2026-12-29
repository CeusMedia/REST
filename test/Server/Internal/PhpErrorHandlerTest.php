<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Internal\PhpErrorHandler;
use CeusMedia\REST\Server\Response\ErrorResponder;
use CeusMedia\REST\Server\Response\ResponseEmitter;
use PHPUnit\Framework\TestCase;

class PhpErrorHandlerTest extends TestCase
{
	public function testSuppressedErrorIsNotHandled(): void
	{
		$errorReporting	= error_reporting();
		error_reporting( 0 );
		try{
			$handled	= $this->createHandler( [E_USER_NOTICE] )->handleError( E_USER_NOTICE, 'suppressed', __FILE__, __LINE__ );
		}
		finally{
			error_reporting( $errorReporting );
		}
		self::assertFalse( $handled );
	}

	public function testFatalErrorIsConvertedToErrorException(): void
	{
		$errorReporting	= error_reporting();
		error_reporting( E_ALL );
		$this->expectException( \ErrorException::class );
		try{
			$this->createHandler()->handleError( E_USER_ERROR, 'fatal', __FILE__, __LINE__ );
		}
		finally{
			error_reporting( $errorReporting );
		}
	}

	public function testRegisterInstallsThisHandlerAsThePhpErrorCallback(): void
	{
		$handler	= $this->createHandler();
		set_error_handler( static fn(): bool => FALSE );
		try{
			$handler->register();
			$registeredHandler	= set_error_handler( static fn(): bool => FALSE );
			self::assertSame( [$handler, 'handleError'], $registeredHandler );
		}
		finally{
			restore_error_handler();
			restore_error_handler();
			restore_error_handler();
		}
	}

	public function testFatalErrorIsAnsweredInFormatOfPathExtension(): void
	{
		$output	= $this->requestFatalError( '/fatal.json' );

		self::assertJson( $output );
		self::assertStringContainsString( '"status": 500', $output );
		self::assertStringContainsString( 'fatalErrorFixture', $output );
	}

	public function testFatalErrorWithoutPathExtensionIsAnsweredInAcceptedFormat(): void
	{
		$output	= $this->requestFatalError( '/fatal' );

		self::assertStringContainsString( 'fatalErrorFixture', $output );
		self::assertFalse( json_validate( $output ), $output );
	}

	/** Requests a fatal error with Accept: text/html in an own process, since it ends the script. */
	private function requestFatalError( string $path ): string
	{
		$process	= proc_open(
			[PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', dirname( __DIR__ ).'/Fixture/fatal_error_server.php'],
			[1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes,
			NULL,
			['HTTP_HOST' => 'localhost', 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $path, 'HTTP_ACCEPT' => 'text/html', 'XDEBUG_MODE' => 'off']
		);
		self::assertIsResource( $process );
		$output	= (string) stream_get_contents( $pipes[1] );
		fclose( $pipes[1] );
		proc_close( $process );
		return $output;
	}

	/** @param list<int> $nonFatalErrorLevels */
	private function createHandler( array $nonFatalErrorLevels = [] ): PhpErrorHandler
	{
		return new PhpErrorHandler(
			nonFatalErrorLevels: $nonFatalErrorLevels,
			fatalErrorLevels: [],
			exposeErrors: FALSE,
			request: new HttpRequest(),
			response: new HttpResponse(),
			errorResponder: new ErrorResponder(),
			responseEmitter: new ResponseEmitter()
		);
	}
}