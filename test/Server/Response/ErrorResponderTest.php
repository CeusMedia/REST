<?php
declare(strict_types=1);

use CeusMedia\Common\Exception\Access as AccessException;
use CeusMedia\Common\Exception\NotFound as NotFoundException;
use CeusMedia\Common\Exception\Runtime as CommonRuntimeException;
use CeusMedia\Common\Exception\Validation as CommonValidationException;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Client;
use CeusMedia\REST\Client\ResponseException;
use CeusMedia\REST\Server\AccessCheck\AccessDeniedException;
use CeusMedia\REST\Server\Response\ErrorFormatter;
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

	public function testOriginOfExceptionsMadeByCreateIsFoundInTrace(): void
	{
		$message	= 'GET http://billing.internal/users/7 failed';
		$own		= CommonRuntimeException::create( $message, 404 );
		self::assertSame( [404, $message], $this->handle( $own ), 'created by application' );

		//  created within a package, but naming a file of the application
		$foreign	= $this->inPackage( CommonRuntimeException::create( $message, 404 ), TRUE );
		self::assertStringNotContainsString( '/acme/', $foreign->getFile() );
		self::assertSame( [404, 'Not Found'], $this->handle( $foreign ) );
		self::assertStringContainsString( $message, (string) file_get_contents( $this->logFile ) );

		//  called by a PHP function, which is noted without file
		[$foreign]	= array_map( CommonRuntimeException::create( ... ), [$message], [404] );
		self::assertArrayNotHasKey( 'file', $foreign->getTrace()[0] );
		self::assertSame( [404, 'Not Found'], $this->handle( $this->inPackage( $foreign, TRUE, 1 ) ) );
	}

	public function testCommonExceptionsHaveStatusByType(): void
	{
		self::assertSame( [403, 'Not yours'], $this->handle( new AccessException( 'Not yours' ) ) );
		self::assertSame( [422, 'Invalid'], $this->handle( new CommonValidationException( 'Invalid' ) ) );
		self::assertSame( [401, 'Log in'], $this->handle( new AccessException( 'Log in', 401 ) ), 'code takes precedence' );
		self::assertSame( [503, 'Internal Server Error'], $this->handle( new AccessException( 'details', 503 ) ) );
		self::assertSame( [500, 'Internal Server Error'], $this->handle( new CommonRuntimeException( 'details' ) ), 'other type' );
		self::assertSame( [500, 'Internal Server Error'], $this->handle( $this->inPackage( new AccessException( 'details' ) ) ), 'internal error' );
	}

	public function testDescriptionAndSuggestionAreLoggedOnly(): void
	{
		$previous	= ( new CommonRuntimeException( 'No route to host' ) )->setSuggestion( 'Start the service' );
		$exception	= ( new CommonRuntimeException( 'Storage failed', 0, new LogicException( 'between', 0, $previous ) ) )
			->setDescription( 'Host storage.internal is down' )
			->setSuggestion( 'Check option "storage"' );
		self::assertSame( [500, 'Internal Server Error'], $this->handle( $exception ) );
		self::assertSame( [500, 'Storage failed'], $this->handle( $exception, TRUE ), 'exposed' );

		$log	= (string) file_get_contents( $this->logFile );
		self::assertStringContainsString( "\nDescription: Host storage.internal is down\nSuggestion: Check option \"storage\"\n", $log );
		self::assertStringContainsString( "\nSuggestion (".CommonRuntimeException::class."): Start the service\n", $log );
		self::assertStringNotContainsString( "\nDescription (", $log, 'empty ones are omitted' );
	}

	public function testOwnExceptionsAreCommonExceptions(): void
	{
		$previous	= new LogicException( 'cause' );
		$errors		= ['name' => ['Missing']];
		$validation	= new ValidationException( $errors, 'Invalid', $previous );
		self::assertInstanceOf( CommonValidationException::class, $validation );
		self::assertSame( [$errors, 422, $previous], [$validation->getErrors(), $validation->getCode(), $validation->getPrevious()] );
		self::assertStringContainsString( 'Fill in', (string) $validation->setSuggestion( 'Fill in' )->getJson() );

		$denied	= new AccessDeniedException( 'No', 429, ['Retry-After' => '5'], $previous );
		self::assertInstanceOf( AccessException::class, $denied );
		self::assertSame( [['Retry-After' => '5'], 429, $previous], [$denied->getHeaders(), $denied->getCode(), $denied->getPrevious()] );
	}

	public function testOwnExceptionsCanBeMadeByCreate(): void
	{
		$previous	= new LogicException( 'cause' );
		$validation	= ValidationException::create( 'Invalid', 0, $previous );
		self::assertSame( [422, 'Invalid'], $this->handle( $validation ) );
		self::assertSame( [$previous, __FILE__], [$validation->getPrevious(), $validation->getFile()] );
		self::assertSame( 400, ValidationException::create( 'Invalid', 400 )->getCode() );

		$denied	= AccessDeniedException::create( 'No', 0, $previous );
		self::assertSame( [401, 'No'], $this->handle( $denied ) );
		self::assertSame( [$previous, __FILE__], [$denied->getPrevious(), $denied->getFile()] );
		self::assertSame( 403, AccessDeniedException::create( 'No', 403 )->getCode() );
	}

	public function testCreateReturnsInstanceOfDerivedClass(): void
	{
		$validation	= new class( [] ) extends ValidationException {};
		$created	= $validation::create( 'Invalid' );
		self::assertSame( $validation::class, $created::class );
		self::assertSame( [422, 'Invalid', __FILE__], [$created->getCode(), $created->getMessage(), $created->getFile()] );

		$denied		= new class extends AccessDeniedException {};
		$created	= $denied::create( 'No', 403 );
		self::assertSame( $denied::class, $created::class );
		self::assertSame( [403, 'No', __FILE__], [$created->getCode(), $created->getMessage(), $created->getFile()] );
	}

	public function testNotFoundOfCommonHasStatusByType(): void
	{
		if( !class_exists( NotFoundException::class ) )
			self::markTestSkipped( 'Needs CeusMedia/Common 1.2' );
		self::assertSame( [404, 'No such user'], $this->handle( new NotFoundException( 'No such user' ) ) );
		self::assertSame( [404, 'No such user'], $this->handle( NotFoundException::create( 'No such user' ) ) );
		self::assertSame( [500, 'Internal Server Error'], $this->handle( $this->inPackage( new NotFoundException( 'details' ) ) ) );
	}

	public function testErrorsOfCommonValidationAreSentAsFields(): void
	{
		$formatter	= new ErrorFormatter();
		$errors		= ['name' => ['Missing']];
		$exception	= new CommonValidationException( 'Invalid', 0, NULL, $errors );
		self::assertSame( ['error' => ['status' => 422, 'message' => 'Invalid', 'fields' => $errors]], $formatter->format( 422, 'Invalid', $exception ) );
		self::assertSame( ['error' => ['status' => 500, 'message' => 'x']], $formatter->format( 500, 'x', $exception ), 'internal error' );
		self::assertSame( ['error' => ['status' => 422, 'message' => 'x']], $formatter->format( 422, 'x', new CommonValidationException( 'x' ) ), 'no errors' );
		self::assertSame( ['error' => ['status' => 422, 'message' => 'x']], $formatter->format( 422, 'x', $this->inPackage( $exception ) ), 'installed package' );
	}

	public function testResponseOfOtherServiceReportedByClientIsHidden(): void
	{
		$exception	= new ResponseException( 'internal details', 404 );
		self::assertSame( [404, 'internal details'], $this->handle( $exception ), 'created by application' );

		$clientFile	= ( new ReflectionClass( Client::class ) )->getFileName();
		( new ReflectionProperty( Exception::class, 'file' ) )->setValue( $exception, $clientFile );
		self::assertSame( [404, 'Not Found'], $this->handle( $exception ) );
		self::assertStringContainsString( 'internal details', (string) file_get_contents( $this->logFile ) );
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

	/** Lets an exception look like created within an installed package, by create() if noted in trace only. */
	private function inPackage( Exception $exception, bool $inTraceOnly = FALSE, int $frame = 0 ): Exception
	{
		$vendorPath	= dirname( (string) ( new ReflectionClass( ClassLoader::class ) )->getFileName(), 2 );
		$file		= $vendorPath.'/acme/client/src/Client.php';
		if( !$inTraceOnly ){
			( new ReflectionProperty( Exception::class, 'file' ) )->setValue( $exception, $file );
			return $exception;
		}
		$trace		= $exception->getTrace();
		self::assertSame( 'create', $trace[0]['function'] ?? NULL );
		$trace[$frame]['file']	= $file;
		( new ReflectionProperty( Exception::class, 'trace' ) )->setValue( $exception, $trace );
		( new ReflectionProperty( Exception::class, 'file' ) )->setValue( $exception, __FILE__ );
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
