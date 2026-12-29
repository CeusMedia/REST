<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Header\Field as HeaderField;
use CeusMedia\Common\Net\HTTP\Method as HttpMethod;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\REST\Server;
use CeusMedia\REST\Server\AccessCheck\AccessCheckInterface;
use CeusMedia\REST\Server\AccessCheck\AccessResult;
use CeusMedia\REST\Server\AccessCheck\ResponseObserverInterface;
use CeusMedia\REST\Server\Pipeline\MiddlewareInterface;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Request\ContentNegotiator;
use CeusMedia\REST\Server\Response\ResponseObserverInterface as IndependentResponseObserverInterface;
use CeusMedia\Router\Registry\Source\Memory as MemorySource;
use CeusMedia\Router\Route;
use CeusMedia\Cache\Adapter\Memory as MemoryCache;
use CeusMedia\REST\Server\AccessCheck\RateLimit;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/Fixture/Controller_Errors.php';

/**
 *	Error handling of the server: negotiated format, no details for clients, 204 for NULL.
 */
class ServerTest extends TestCase
{
	private array $server;
	private string|false $errorLog;
	/** FALSE: request variables are available in $_SERVER only, like with the built-in web server. */
	private bool $useEnvironment	= TRUE;

	protected function setUp(): void
	{
		$this->server	= $_SERVER;
		//  errors are logged on purpose, keep the test output clean
		$this->errorLog	= ini_set( 'error_log', sys_get_temp_dir().'/rest-server-test.log' );
	}

	protected function tearDown(): void
	{
		$_SERVER	= $this->server;
		ini_set( 'error_log', FALSE !== $this->errorLog ? $this->errorLog : '' );
		foreach( ['HTTP_HOST', 'REQUEST_METHOD', 'REQUEST_URI', 'SCRIPT_NAME', 'HTTP_ACCEPT'] as $key )
			putenv( $key );
	}

	public function testResult(): void
	{
		[$status, $body]	= $this->call( 'ok' );
		self::assertSame( 200, $status );
		self::assertSame( ['ok' => TRUE], json_decode( $body, TRUE ) );
	}

	public function testCustomMiddlewareWrapsTheBuiltInPipeline(): void
	{
		$events	= [];
		$record	= static function( string $event ) use ( &$events ): void { $events[] = $event; };
		$middleware	= new class( $record ) implements MiddlewareInterface {
			public function __construct( private Closure $record ) {}

			public function process( RequestContext $requestContext, callable $next ): void
			{
				($this->record)( 'before' );
				$next( $requestContext );
				($this->record)( 'after:'.$requestContext->response->getStatus() );
				$requestContext->response->addHeaderPair( 'X-Pipeline-Middleware', 'complete', TRUE );
			}
		};
		$setup	= static function( Server $server ) use ( $middleware ): void {
			$server->addMiddleware( $middleware );
		};
		[$status, , $headers]	= $this->call( 'ok', setup: $setup );

		self::assertSame( 200, $status );
		self::assertSame( ['before', 'after:200 OK'], $events );
		self::assertSame( 'complete', $headers['x-pipeline-middleware'] ?? NULL );
	}

	public function testCustomMiddlewareExceptionsAreHandledByThePipeline(): void
	{
		$middleware	= new class implements MiddlewareInterface {
			public function process( RequestContext $requestContext, callable $next ): void
			{
				throw new RuntimeException( 'middleware failed' );
			}
		};
		$setup	= static function( Server $server ) use ( $middleware ): void {
			$server->addMiddleware( $middleware );
		};
		[$status, $body]	= $this->call( 'ok', setup: $setup );

		self::assertSame( 500, $status );
		self::assertSame( 'Internal Server Error', $this->decode( $body )['error']['message'] ?? NULL );
	}

	public function testResponseObserverReceivesStatusAfterMiddlewareFailureIsHandled(): void
	{
		$statuses	= [];
		$observer	= new class( static function( int $status ) use ( &$statuses ): void {
			$statuses[]	= $status;
		} ) implements IndependentResponseObserverInterface {
			public function __construct( private Closure $record ) {}

			public function observeResponse( HttpRequest $request, Route $route, int $status ): void
			{
				($this->record)( $status );
			}
		};
		$middleware	= new class implements MiddlewareInterface {
			public function process( RequestContext $requestContext, callable $next ): void
			{
				$next( $requestContext );
				throw new RuntimeException( 'middleware failed after response preparation' );
			}
		};
		$setup	= static function( Server $server ) use ( $observer, $middleware ): void {
			$server->addResponseObserver( $observer );
			$server->addMiddleware( $middleware );
		};
		[$status] = $this->call( 'ok', setup: $setup );

		self::assertSame( 500, $status );
		self::assertSame( [500], $statuses );
	}

	public function testAccessCheckCanObservePreparedResponseStatus(): void
	{
		$statuses	= [];
		$record	= static function( int $status ) use ( &$statuses ): void { $statuses[] = $status; };
		$check	= new class( $record ) implements AccessCheckInterface, ResponseObserverInterface {
			public function __construct( private Closure $record ) {}

			public function check( HttpRequest $request, Route $route ): AccessResult
			{
				return AccessResult::allow();
			}

			public function observeResponse( HttpRequest $request, Route $route, int $status ): void
			{
				($this->record)( $status );
			}
		};
		$setup	= static function( Server $server ) use ( $check ): void {
			$server->addAccessCheck( $check );
		};
		[$status] = $this->call( 'ok', setup: $setup );

		self::assertSame( 200, $status );
		self::assertSame( [200], $statuses );
	}

	public function testResponseObserverCanBeRegisteredWithoutAccessCheck(): void
	{
		$statuses	= [];
		$record	= static function( int $status ) use ( &$statuses ): void { $statuses[] = $status; };
		$observer	= new class( $record ) implements IndependentResponseObserverInterface {
			public function __construct( private Closure $record ) {}

			public function observeResponse( HttpRequest $request, Route $route, int $status ): void
			{
				($this->record)( $status );
			}
		};
		$setup	= static function( Server $server ) use ( $observer ): void {
			$server->addResponseObserver( $observer );
		};
		[$status] = $this->call( 'ok', setup: $setup );

		self::assertSame( 200, $status );
		self::assertSame( [200], $statuses );
	}

	public function testServerGeneratesOpenApiFromRegisteredRoutes(): void
	{
		/** @var array{openapi:string,info:array<string,mixed>,servers?:list<array<string,mixed>>,components?:array<string,mixed>,paths:array<string,array<string,array<string,mixed>>>} $document */
		$document	= [];
		$setup		= static function( Server $server ) use ( &$document ): void {
			$document	= $server->getOpenApiDocument( ['title' => 'Errors API', 'version' => '1.0.0'] );
		};
		$this->call( 'ok', setup: $setup );

		self::assertSame( '3.1.0', $document['openapi'] );
		self::assertArrayHasKey( '/errors/ok', $document['paths'] );
		$path	= $document['paths']['/errors/ok'] ?? [];
		self::assertArrayHasKey( 'get', $path );
	}

	public function testControllerCanSetCreatedStatusAndLocation(): void
	{
		[$status, $body, $headers]	= $this->call( 'created' );
		self::assertSame( 201, $status );
		self::assertSame( ['id' => 42], json_decode( $body, TRUE ) );
		self::assertSame( '/errors/42', $headers['location'] ?? NULL );
	}

	public function testAcceptedStatusSurvivesNullResult(): void
	{
		[$status, $body]	= $this->call( 'accepted' );
		self::assertSame( 202, $status );
		self::assertSame( '', $body );
	}

	public function testMethodNotAllowedIncludesAllowHeader(): void
	{
		[$status, , $headers]	= $this->call( 'ok', method: 'POST' );
		self::assertSame( 405, $status );
		self::assertSame( 'GET, HEAD, OPTIONS', $headers['allow'] ?? NULL );
	}

	public function testOptionsReturnsAllowedMethodsWithoutCallingController(): void
	{
		[$status, $body, $headers]	= $this->call( 'ok', method: 'OPTIONS' );
		self::assertSame( 204, $status );
		self::assertSame( '', $body );
		self::assertSame( 'GET, HEAD, OPTIONS', $headers['allow'] ?? NULL );
	}

	public function testExplicitOptionsRouteTakesPrecedenceOverAutomaticResponse(): void
	{
		$setup	= static function( Server $server ): void {
			$source	= new MemorySource();
			$route	= new Route( '/errors/ok', 'OPTIONS' );
			$route->setController( 'Controller_Errors' );
			$route->setAction( 'created' );
			$source->routes[]	= $route;
			$server->addRouterRegistrySource( $source );
		};
		[$status, $body]	= $this->call( 'ok', setup: $setup, method: 'OPTIONS' );

		self::assertSame( 201, $status );
		self::assertSame( ['id' => 42], json_decode( $body, TRUE ) );
	}

	public function testHeadUsesGetRouteAndSuppressesBody(): void
	{
		[$status, $body]	= $this->call( 'ok', method: 'HEAD' );
		self::assertSame( 200, $status );
		self::assertSame( '', $body );
	}

	public function testHeadErrorSuppressesBody(): void
	{
		[$status, $body]	= $this->call( 'ok', [], '/missing', method: 'HEAD' );
		self::assertSame( 404, $status );
		self::assertSame( '', $body );
	}

	public function testNotModifiedSuppressesBody(): void
	{
		[$status, $body]	= $this->call( 'notModified' );
		self::assertSame( 304, $status );
		self::assertSame( '', $body );
	}

	public function testMatchingETagReturnsNotModifiedAndRetainsCacheHeaders(): void
	{
		[$status, $body, $headers] = $this->call(
			'cached',
			requestHeaders: ['If-None-Match' => '"v1"']
		);
		self::assertSame( 304, $status );
		self::assertSame( '', $body );
		self::assertSame( '"v1"', $headers['etag'] ?? NULL );
		self::assertSame( 'public, max-age=60', $headers['cache-control'] ?? NULL );
		self::assertSame( 'Wed, 21 Oct 2015 07:28:00 GMT', $headers['last-modified'] ?? NULL );
		self::assertArrayNotHasKey( 'content-length', $headers );
	}

	public function testIfNoneMatchUsesWeakComparisonAndSupportsWildcard(): void
	{
		[$status] = $this->call( 'cached', requestHeaders: ['If-None-Match' => 'W/"v1"'] );
		self::assertSame( 304, $status );

		[$status] = $this->call( 'cached', requestHeaders: ['If-None-Match' => '"other", "v1"'] );
		self::assertSame( 304, $status );

		[$status] = $this->call( 'cached', requestHeaders: ['If-None-Match' => '*, "v1"'] );
		self::assertSame( 200, $status );

		[$status] = $this->call( 'cached', requestHeaders: ['If-None-Match' => '*'] );
		self::assertSame( 304, $status );
	}

	public function testHeadRequestUsesConditionalValidators(): void
	{
		[$status, $body] = $this->call(
			'cached',
			method: 'HEAD',
			requestHeaders: ['If-None-Match' => '"v1"']
		);
		self::assertSame( 304, $status );
		self::assertSame( '', $body );
	}

	public function testIfNoneMatchTakesPrecedenceOverIfModifiedSince(): void
	{
		[$status, $body] = $this->call(
			'cached',
			requestHeaders: [
				'If-None-Match' => '"other"',
				'If-Modified-Since' => 'Thu, 22 Oct 2015 07:28:00 GMT',
			]
		);
		self::assertSame( 200, $status );
		self::assertSame( ['version' => 1], json_decode( $body, TRUE ) );
	}

	public function testIfModifiedSinceReturnsNotModifiedForCurrentRepresentation(): void
	{
		[$status, $body] = $this->call(
			'cached',
			requestHeaders: ['If-Modified-Since' => 'Wed, 21 Oct 2015 07:28:00 GMT']
		);
		self::assertSame( 304, $status );
		self::assertSame( '', $body );

		[$status] = $this->call(
			'cached',
			requestHeaders: ['If-Modified-Since' => 'Tue, 20 Oct 2015 07:28:00 GMT']
		);
		self::assertSame( 200, $status );
	}

	public function testConditionalCacheDoesNotChangePostResponseToNotModified(): void
	{
		[$status, $body] = $this->call(
			'cached',
			path: '/errors/cached',
			method: 'POST',
			requestHeaders: ['If-None-Match' => '"v1"']
		);
		self::assertSame( 200, $status );
		self::assertSame( ['version' => 1], json_decode( $body, TRUE ) );
	}

	public function testResetContentSuppressesBody(): void
	{
		[$status, $body]	= $this->call( 'resetContent' );
		self::assertSame( 205, $status );
		self::assertSame( '', $body );
	}

	public function testNullResultIsNoContent(): void
	{
		[$status, $body]	= $this->call( 'nothing' );
		self::assertSame( 204, $status );
		self::assertSame( '', $body );
	}

	public function testNoticesDoNotStopTheRequest(): void
	{
		[$status, $body]	= $this->call( 'notice' );
		self::assertSame( 200, $status );
		self::assertSame( ['still' => 'running'], json_decode( $body, TRUE ) );
	}

	public function testInternalErrorsShowNoDetails(): void
	{
		foreach( ['exception', 'typeError'] as $action ){
			[$status, $body]	= $this->call( $action );
			self::assertSame( 500, $status, $action );
			self::assertSame( ['error' => ['status' => 500, 'message' => 'Internal Server Error']], json_decode( $body, TRUE ), $action );
			self::assertStringNotContainsString( 'secret', $body );
			self::assertStringNotContainsString( '.php', $body );
		}
	}

	public function testOutputFromFailedControllerIsDiscarded(): void
	{
		[$status, $body] = $this->call( 'outputException' );
		self::assertSame( 500, $status );
		self::assertSame( ['error' => ['status' => 500, 'message' => 'Internal Server Error']], json_decode( $body, TRUE ) );
		self::assertStringNotContainsString( 'partial output', $body );
	}

	public function testOutputFromSuccessfulControllerIsRejected(): void
	{
		[$status, $body] = $this->call( 'output' );
		self::assertSame( 500, $status );
		self::assertSame( ['error' => ['status' => 500, 'message' => 'Internal Server Error']], json_decode( $body, TRUE ) );
		self::assertStringNotContainsString( 'unexpected output', $body );
	}

	public function testExposeErrorsForDevelopment(): void
	{
		[, $body]	= $this->call( 'exception', ['exposeErrors' => TRUE] );
		self::assertStringContainsString( 'secret detail', $body );
	}

	public function testClientErrorsKeepStatusAndMessage(): void
	{
		[$status, $body]	= $this->call( 'clientError' );
		self::assertSame( 422, $status );
		self::assertSame( 'Field "name" is missing', $this->decode( $body )['error']['message'] ?? NULL );
	}

	public function testUnknownRouteAsJson(): void
	{
		[$status, $body]	= $this->call( 'ok', [], '/unknown' );
		self::assertSame( 404, $status );
		self::assertSame( 404, $this->decode( $body )['error']['status'] ?? NULL );
	}

	public function testFormatByExtension(): void
	{
		//  extension wins over forceMimeType (JSON by default in these tests)
		[$status, $body, $headers]	= $this->call( 'ok', [], '/errors/ok.php' );
		self::assertSame( 200, $status );
		self::assertSame( serialize( ['ok' => TRUE] ), $body );
		self::assertStringStartsWith( 'application/x-php', $headers['content-type'] ?? '' );

		//  without forceMimeType: extension wins over Accept header
		[$status, $body]	= $this->call( 'ok', ['forceMimeType' => 'text/html'], '/errors/ok.json' );
		self::assertSame( 200, $status );
		self::assertSame( ['ok' => TRUE], json_decode( $body, TRUE ) );
	}

	public function testRequestVariablesFromServerOnly(): void
	{
		$this->useEnvironment	= FALSE;
		[$status, $body]	= $this->call( 'ok', [], '/errors/ok' );
		self::assertSame( 200, $status );
		self::assertSame( ['ok' => TRUE], json_decode( $body, TRUE ) );
		self::assertSame( '/errors/ok', getenv( 'REQUEST_URI' ), 'imported to environment' );

		//  environment wins when already set, even if $_SERVER has a different request URI
		putenv( 'REQUEST_URI=/errors/ok' );
		[$status]	= $this->call( 'nothing', [], NULL, NULL, 'application/json', FALSE );
		self::assertSame( 200, $status );
	}

	public function testFormatByAcceptHeaderWithoutForceMimeType(): void
	{
		foreach( [NULL, ''] as $forceMimeType ){
			[$status, $body]	= $this->call( 'ok', ['forceMimeType' => $forceMimeType] );
			self::assertSame( 200, $status, var_export( $forceMimeType, TRUE ) );
			self::assertSame( ['ok' => TRUE], json_decode( $body, TRUE ) );
		}
		[$status, $body]	= $this->call( 'ok', ['forceMimeType' => NULL], NULL, NULL, 'application/x-php' );
		self::assertSame( 200, $status );
		self::assertSame( serialize( ['ok' => TRUE] ), $body );
	}

	public function testAcceptWildcards(): void
	{
		$noForce	= ['forceMimeType' => NULL];
		foreach( ['*/*', 'application/*', 'image/png, */*;q=0.1'] as $accept ){
			[$status, $body, $headers]	= $this->call( 'ok', $noForce, NULL, NULL, $accept );
			self::assertSame( 200, $status, $accept );
			self::assertSame( ['ok' => TRUE], json_decode( $body, TRUE ), $accept.': default format JSON' );
			self::assertStringStartsWith( 'application/json', $headers['content-type'] ?? '', $accept );
		}
		//  without Accept header every format is acceptable
		[$status, $body]	= $this->call( 'ok', $noForce, NULL, NULL, NULL );
		self::assertSame( 200, $status );
		self::assertSame( ['ok' => TRUE], json_decode( $body, TRUE ) );
		//  default format by option
		[$status, $body]	= $this->call( 'ok', $noForce + ['defaultMimeType' => 'application/x-php'], NULL, NULL, '*/*' );
		self::assertSame( 200, $status );
		self::assertSame( serialize( ['ok' => TRUE] ), $body );
	}

	public function testAcceptQualities(): void
	{
		$noForce	= ['forceMimeType' => NULL];
		[, $body]	= $this->call( 'ok', $noForce, NULL, NULL, 'application/json;q=0.5, application/x-php' );
		self::assertSame( serialize( ['ok' => TRUE] ), $body, 'higher quality wins' );
		[, , $headers]	= $this->call( 'ok', $noForce, NULL, NULL, 'application/json;q=0, */*' );
		self::assertStringStartsWith( 'text/html', $headers['content-type'] ?? '', 'quality 0 is not acceptable' );
	}

	public function testNotAcceptableBeforeController(): void
	{
		//  the controller would fail with 500, so 406 shows it has not been called
		[$status, $body]	= $this->call( 'exception', ['forceMimeType' => NULL], NULL, NULL, 'image/png' );
		self::assertSame( 406, $status );
		self::assertSame( '406 Not Acceptable', $body );
	}

	public function testUnsupportedForcedMimeTypeIsServerError(): void
	{
		[$status, $body]	= $this->call( 'ok', ['forceMimeType' => 'application/xml'] );
		self::assertSame( 500, $status );
		self::assertStringNotContainsString( 'application/xml', $body );
	}

	public function testParseAcceptHeader(): void
	{
		self::assertSame( [
			'text/html'			=> 1.0,
			'application/xml'	=> 1.0,
			'text/css'			=> 1.0,
			'text/xml'			=> 1.0,
			'application/*'		=> 1.0,
			'*/*'				=> 0.8,
		], (new ContentNegotiator())->parseAcceptHeader( 'application/*, */*;q=0.8, text/html;level=1, Application/XML, text/css, text/xml;q=1.0, invalid' ) );
	}

	public function testForceMimeTypeWithoutAcceptHeader(): void
	{
		[$status, $body]	= $this->call( 'ok', [], NULL, NULL, NULL );
		self::assertSame( 200, $status );
		self::assertSame( ['ok' => TRUE], json_decode( $body, TRUE ) );
	}

	public function testFormatByExtensionAlsoForErrors(): void
	{
		[$status, $body]	= $this->call( 'exception', [], '/errors/exception.php' );
		self::assertSame( 500, $status );
		self::assertSame( ['error' => ['status' => 500, 'message' => 'Internal Server Error']], unserialize( $body ) );
	}

	public function testUnknownExtensionOrRouteIsNotFound(): void
	{
		self::assertSame( 404, $this->call( 'ok', [], '/errors/ok.txt' )[0] );
		self::assertSame( 404, $this->call( 'ok', [], '/unknown.json' )[0] );
		//  disabled format
		self::assertSame( 404, $this->call( 'ok', [], '/errors/ok.xml' )[0] );
	}

	public function testRouteWithDotIsResolvedAsItIs(): void
	{
		[$status, $body]	= $this->call( 'ok', [], '/files/report.php', static function( Server $server ): void {
			$route	= new Route( '/files/report.php', 'GET' );
			$route->setController( 'Controller_Errors' );
			$route->setAction( 'ok' );
			$source	= new MemorySource();
			$source->routes[]	= $route;
			$server->addRouterRegistrySource( $source );
		} );
		self::assertSame( 200, $status );
		self::assertSame( ['ok' => TRUE], json_decode( $body, TRUE ), 'not PHP, the dot belongs to the route' );
	}

	public function testDeniedAccessAsJsonWithoutExit(): void
	{
		[$status, $body]	= $this->call( 'ok', [], NULL, static function( Server $server ): void {
			$server->registerAccessCheck( \CeusMedia\REST\Server\AccessCheck\Auth::class, 'perform', ['tokens' => ['abc']] );
		} );
		self::assertSame( 401, $status );
		self::assertSame( ['error' => ['status' => 401, 'message' => 'Access denied']], json_decode( $body, TRUE ) );
	}

	public function testRateLimitAnswerWithRetryAfter(): void
	{
		$cache	= new \CeusMedia\Cache\Adapter\Memory( NULL );
		$setup	= static function( Server $server ) use ( $cache ): void {
			$server->addAccessCheck( new \CeusMedia\REST\Server\AccessCheck\RateLimit( $cache, ['default' => [1, 3600]], 'default' ) );
		};
		self::assertSame( 200, $this->call( 'ok', [], NULL, $setup )[0] );
		[$status, $body, $headers]	= $this->call( 'ok', [], NULL, $setup );
		self::assertSame( 429, $status );
		self::assertSame( 'Too Many Requests', $this->decode( $body )['error']['message'] ?? NULL );
		self::assertArrayHasKey( 'retry-after', $headers );
	}

	public function testFailureLimitCountsFailedResponses(): void
	{
		$cache	= new \CeusMedia\Cache\Adapter\Memory( NULL );
		$setup	= static function( Server $server ) use ( $cache ): void {
			$server->addAccessCheck( new \CeusMedia\REST\Server\AccessCheck\FailureLimit( $cache, ['test' => [2, 900]], [422] ) );
		};
		self::assertSame( 200, $this->call( 'ok', [], NULL, $setup )[0], 'success is not counted' );
		self::assertSame( 422, $this->call( 'clientError', [], NULL, $setup )[0] );
		self::assertSame( 500, $this->call( 'exception', [], NULL, $setup )[0], 'other status is not counted' );
		self::assertSame( 422, $this->call( 'clientError', [], NULL, $setup )[0] );
		[$status, $body, $headers]	= $this->call( 'ok', [], NULL, $setup );
		self::assertSame( 429, $status );
		self::assertSame( 'Too Many Failed Attempts', $this->decode( $body )['error']['message'] ?? NULL );
		self::assertContains( $headers['retry-after'] ?? NULL, ['899', '900'], 'period of the first failure (real clock)' );
	}

	public function testResponseHeadersAlsoOnErrors(): void
	{
		[$status, , $headers]	= $this->call( 'exception', ['responseHeaders' => Server::SECURE_RESPONSE_HEADERS] );
		self::assertSame( 500, $status );
		self::assertSame( 'no-store', $headers['cache-control'] ?? NULL );
		self::assertSame( 'nosniff', $headers['x-content-type-options'] ?? NULL );
	}

	public function testUnknownMethodIsNotImplementedAndNotLogged(): void
	{
		$methods	= HttpMethod::$methods;
		$logFile	= (string) tempnam( sys_get_temp_dir(), 'rest-method-' );
		$errorLog	= ini_set( 'error_log', $logFile );
		try{
			foreach( ['/errors/ok', '/unknown'] as $path ){
				[$status, $body]	= $this->call( 'ok', path: $path, method: 'PROPFIND' );
				self::assertSame( 501, $status );
				self::assertSame( ['error' => ['status' => 501, 'message' => 'Not Implemented']], json_decode( $body, TRUE ) );
			}
			self::assertSame( '', file_get_contents( $logFile ) );
		}
		finally{
			ini_set( 'error_log', (string) $errorLog );
			unlink( $logFile );
		}
		self::assertSame( $methods, HttpMethod::$methods, 'supported methods are not changed permanently' );
	}

	public function testCorsIsDisabledByDefaultAndByEmptySettings(): void
	{
		foreach( [[], ['accessControl' => NULL], ['accessControl' => FALSE], ['accessControl' => ['allowOrigin' => NULL]], ['accessControl' => ['allowOrigin' => FALSE]], ['accessControl' => ['allowOrigin' => '']]] as $options ){
			[$status, , $headers]	= $this->call( 'ok', $options );
			self::assertSame( 200, $status );
			self::assertSame( [], array_filter( array_keys( $headers ), static fn( string $name ): bool => str_starts_with( $name, 'access-control-' ) ) );
		}
	}

	public function testConfiguredResponseHeadersAndCorsHeaders(): void
	{
		[, , $headers]	= $this->call( 'ok', ['responseHeaders' => ['X-Request-Policy' => 'safe'], 'accessControl' => ['allowOrigin' => '*']] );
		self::assertSame( 'safe', $headers['x-request-policy'] ?? NULL );
		self::assertSame( '*', $headers['access-control-allow-origin'] ?? NULL );
		self::assertSame( 'GET,POST,PUT,PATCH,DELETE,OPTIONS', $headers['access-control-allow-methods'] ?? NULL );
		self::assertSame( 'authorization,content-type', $headers['access-control-allow-headers'] ?? NULL );
	}

	public function testErrorFormatterWithMessagesByStatus(): void
	{
		$setup	= static function( Server $server ): void {
		$server->setErrorFormatter( new \CeusMedia\REST\Server\Response\ErrorFormatter( [500 => 'Interner Fehler.'] ) );
		};
		[$status, $body]	= $this->call( 'exception', [], NULL, $setup );
		self::assertSame( 500, $status );
		self::assertSame( ['error' => ['status' => 500, 'message' => 'Interner Fehler.']], json_decode( $body, TRUE ) );
		//  other statuses keep their message
		[, $body]	= $this->call( 'clientError', [], NULL, $setup );
		self::assertSame( 'Field "name" is missing', $this->decode( $body )['error']['message'] ?? NULL );
	}

	public function testRateLimitCoversRequestsWithoutRoute(): void
	{
		foreach( [[404, 'GET', '/unknown'], [405, 'DELETE', '/errors/ok'], [204, 'OPTIONS', '/errors/ok'], [501, 'PROPFIND', '/errors/ok']] as [$expected, $method, $path] ){
			$check	= new RateLimit( new MemoryCache( NULL ), ['api' => [2, 3600]], 'api', 'rateLimit', static fn(): int => 1_000_000_040 );
			$setup	= static function( Server $server ) use ( $check ): void {
				$server->addAccessCheck( $check );
			};
			$statuses	= [];
			$headers	= [];
			for( $i = 0; $i < 3; $i++ )
				[$statuses[], , $headers]	= $this->call( 'ok', path: $path, method: $method, setup: $setup );
			self::assertSame( [$expected, $expected, 429], $statuses );
			self::assertArrayHasKey( 'retry-after', $headers );

			[$status]	= $this->call( 'ok', setup: $setup );
			self::assertSame( 200, $status, 'counter of routed requests is not affected' );
		}
	}

	public function testInputValidationReturnsFieldsWithRulesOnly(): void
	{
		[$status, $body] = $this->call( 'validInput' );
		self::assertSame( 200, $status );
		self::assertSame( ['name' => 'Eve', 'comment' => 'free text'], json_decode( $body, TRUE ) );
	}

	public function testInputValidationReturnsStructuredFieldErrors(): void
	{
		[$status, $body] = $this->call( 'invalidInput' );
		self::assertSame( 422, $status );
		self::assertSame( [
			'error' => [
				'status' => 422,
				'message' => 'Validation failed',
				'fields' => ['email' => ['Must be a valid email address.']],
			],
		], json_decode( $body, TRUE ) );
	}

	public function testOwnErrorFormatGetsSafeMessageAndException(): void
	{
		$formatter	= new class implements \CeusMedia\REST\Server\Response\ErrorFormatterInterface {
			public function format( int $status, string $message, ?Throwable $exception = NULL ): array
			{
				return ['code' => 'e'.$status, 'text' => $message, 'type' => NULL !== $exception ? get_class( $exception ) : NULL];
			}
		};
		$setup	= static function( Server $server ) use ( $formatter ): void {
			$server->setErrorFormatter( $formatter );
		};
		[$status, $body]	= $this->call( 'exception', [], NULL, $setup );
		self::assertSame( 500, $status );
		self::assertSame( ['code' => 'e500', 'text' => 'Internal Server Error', 'type' => RuntimeException::class], json_decode( $body, TRUE ) );
		self::assertStringNotContainsString( 'secret', $body );

		[$status, $body]	= $this->call( 'ok', [], '/unknown', $setup );
		self::assertSame( 404, $status );
		self::assertMatchesRegularExpression( '/"code":\s*"e404"/', $body );
	}

	public function testFailingErrorFormatterFallsBackToText(): void
	{
		$formatter	= new class implements \CeusMedia\REST\Server\Response\ErrorFormatterInterface {
			public function format( int $status, string $message, ?Throwable $exception = NULL ): array
			{
				throw new LogicException( 'broken formatter' );
			}
		};
		[$status, $body]	= $this->call( 'exception', [], NULL, static function( Server $server ) use ( $formatter ): void {
			$server->setErrorFormatter( $formatter );
		} );
		self::assertSame( 500, $status );
		self::assertSame( '500 Internal Server Error', $body );
	}

	/**
	 *	@return		array{error?: array{status?: int, message?: string}}
	 */
	private function decode( string $body ): array
	{
		/** @var array{error?: array{status?: int, message?: string}} $data */
		$data	= json_decode( $body, TRUE, 512, JSON_THROW_ON_ERROR );
		return $data;
	}

	/**
	 *	@return		array{int, string, array<string,string>}		Status, body and headers (lower case names)
	 *	@param	array<string,string>	$requestHeaders
	 */
	private function call( string $action, array $options = [], ?string $path = NULL, ?callable $setup = NULL, ?string $accept = 'application/json', bool $clearEnvironment = TRUE, string $method = 'GET', array $requestHeaders = [] ): array
	{
		$path	??= '/errors/'.$action;
		foreach( ['HTTP_HOST' => 'localhost', 'REQUEST_METHOD' => $method, 'REQUEST_URI' => $path, 'SCRIPT_NAME' => '/index.php', 'HTTP_ACCEPT' => $accept] as $key => $value ){
			if( NULL === $value ){
				putenv( $key );
				unset( $_SERVER[$key] );
				continue;
			}
			if( $this->useEnvironment )
				putenv( $key.'='.$value );
			else if( $clearEnvironment )
				putenv( $key );
			$_SERVER[$key]	= $value;
		}
		//  the server context opens its own output buffer: collect everything above the current level
		$level	= ob_get_level();
		$server	= new Server( $options + ['forceMimeType' => 'application/json'] );
		$source	= new MemorySource();
		foreach( ['ok', 'output', 'created', 'accepted', 'cached', 'notModified', 'resetContent', 'nothing', 'notice', 'exception', 'outputException', 'typeError', 'clientError', 'validInput', 'invalidInput'] as $name ){
			$route	= new Route( '/errors/'.$name, 'GET' );
			$route->setController( 'Controller_Errors' );
			$route->setAction( $name );
			$route->setMeta( ['failureLimit' => 'test'] );
			$source->routes[]	= $route;
		}
		$postCacheRoute	= new Route( '/errors/cached', 'POST' );
		$postCacheRoute->setController( 'Controller_Errors' );
		$postCacheRoute->setAction( 'cached' );
		$source->routes[]	= $postCacheRoute;
		$server->addRouterRegistrySource( $source );
		foreach( $requestHeaders as $name => $value )
			$server->getRequest()->addHeader( new HeaderField( $name, $value ) );
		if( NULL !== $setup )
			$setup( $server );

		ob_start();
		$server->handleRequest();
		$body	= '';
		while( ob_get_level() > $level )
			$body	= (string) ob_get_clean().$body;
		restore_error_handler();
		$status	= (int) $server->getResponse()->getStatus();
		$headers	= [];
		foreach( $server->getResponse()->getHeaders() as $field ){
			if( !$field instanceof HeaderField )
				continue;
			$name	= $field->getName();
			$value	= $field->getValue();
			$headers[strtolower( $name )]	= is_scalar( $value ) ? (string) $value : '';
		}
		return [$status, $body, $headers];
	}
}
