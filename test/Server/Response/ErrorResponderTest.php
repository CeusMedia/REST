<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\AccessCheck\AccessDeniedException;
use CeusMedia\REST\Server\Response\ErrorResponder;
use CeusMedia\REST\Server\Response\PublicMessageInterface;
use CeusMedia\REST\Server\Validation\ValidationException;
use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ErrorResponderTest extends TestCase
{
	private string $logFile;

	private string|false $errorLog;

	protected function setUp(): void
	{
		$this->logFile	= (string) tempnam( sys_get_temp_dir(), 'rest-errors-' );
		$this->errorLog	= ini_set( 'error_log', $this->logFile );
	}

	protected function tearDown(): void
	{
		ini_set( 'error_log', (string) $this->errorLog );
		unlink( $this->logFile );
	}

	/** @return array<string,array{string}> */
	public static function provideSqlStates(): array
	{
		return ['table not found' => ['42S02'], 'lock not available' => ['55P03'], 'syntax error' => ['42000'], 'general' => ['HY000']];
	}

	#[DataProvider( 'provideSqlStates' )]
	public function testSqlStateIsNoHttpStatus( string $sqlState ): void
	{
		$exception	= new class( 'Table secret_users not found', $sqlState ) extends PDOException {
			public function __construct( string $message, string $sqlState )
			{
				parent::__construct( $message );
				$this->code	= $sqlState;
			}
		};
		self::assertSame( [500, 'Internal Server Error'], $this->handle( $exception ) );
		self::assertStringContainsString( 'Table secret_users not found', (string) file_get_contents( $this->logFile ) );
	}

	public function testUnknownStatusIsAnsweredAsInternalError(): void
	{
		self::assertSame( [500, 'Internal Server Error'], $this->handle( new RuntimeException( 'details', 477 ) ) );
		self::assertSame( [500, 'Internal Server Error'], $this->handle( new RuntimeException( 'details', 1045 ) ) );
	}

	public function testHttpStatusOfExceptionIsKept(): void
	{
		self::assertSame( [409, 'Conflict of names'], $this->handle( new RuntimeException( 'Conflict of names', 409 ) ) );
		self::assertSame( [503, 'Internal Server Error'], $this->handle( new RuntimeException( 'details', 503 ) ) );
		self::assertSame( [429, 'Too many'], $this->handle( new AccessDeniedException( 'Too many', 429 ) ) );
	}

	public function testAccessIsDeniedWithInvalidStatusToo(): void
	{
		self::assertSame( [403, 'No'], $this->handle( new AccessDeniedException( 'No', 477 ) ) );
		self::assertSame( [403, 'No'], $this->handle( new AccessDeniedException( 'No', 200 ) ) );
	}

	public function testMessageOfInstalledPackageIsHiddenAndLogged(): void
	{
		$message	= 'GET http://billing.internal/users/7 failed';
		self::assertSame( [404, 'Not Found'], $this->handle( $this->inPackage( new RuntimeException( $message, 404 ) ) ) );
		self::assertStringContainsString( $message, (string) file_get_contents( $this->logFile ) );
		self::assertSame( [404, 'Not Found'], $this->handle( $this->inPackage( new OutOfRangeException( $message ) ) ) );
		self::assertSame( [404, $message], $this->handle( $this->inPackage( new RuntimeException( $message, 404 ) ), TRUE ), 'exposed' );
	}

	public function testPublicMessageOfInstalledPackageIsShown(): void
	{
		$exception	= new class( 'Name is taken', 409 ) extends RuntimeException implements PublicMessageInterface {};
		self::assertSame( [409, 'Name is taken'], $this->handle( $this->inPackage( $exception ) ) );
		self::assertSame( [422, 'Validation failed'], $this->handle( $this->inPackage( new ValidationException( [] ) ) ) );
	}

	public function testMessageOfApplicationIsShownAndNotLogged(): void
	{
		self::assertSame( [404, 'User not found'], $this->handle( new OutOfRangeException( 'User not found' ) ) );
		self::assertSame( [409, 'Name is taken'], $this->handle( new RuntimeException( 'Name is taken', 409 ) ) );
		self::assertSame( '', file_get_contents( $this->logFile ) );
	}

	/** Lets an exception look like created within an installed package. */
	private function inPackage( Exception $exception ): Exception
	{
		$vendorPath	= dirname( (string) ( new ReflectionClass( ClassLoader::class ) )->getFileName(), 2 );
		( new ReflectionProperty( Exception::class, 'file' ) )->setValue( $exception, $vendorPath.'/acme/client/src/Client.php' );
		return $exception;
	}

	/** @return array{int,string} Status and message for the client */
	private function handle( Throwable $exception, bool $exposeErrors = FALSE ): array
	{
		$response	= new HttpResponse();
		$responder	= new ErrorResponder();
		$message	= $responder->handleException( $exception, $response, $exposeErrors );
		return [$responder->getStatusCode( $response ), $message];
	}
}
