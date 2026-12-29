<?php /** @noinspection PhpMultipleClassDeclarationsInspection */
declare(strict_types=1);

/**
 *	...
 *
 *	Copyright (c) 2007-2023 Christian Würker (ceusmedia.de)
 *
 *	This program is free software: you can redistribute it and/or modify
 *	it under the terms of the GNU General Public License as published by
 *	the Free Software Foundation, either version 3 of the License, or
 *	(at your option) any later version.
 *
 *	This program is distributed in the hope that it will be useful,
 *	but WITHOUT ANY WARRANTY; without even the implied warranty of
 *	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *	GNU General Public License for more details.
 *
 *	You should have received a copy of the GNU General Public License
 *	along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 *	@category		Library
 *	@package		CeusMedia_REST
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
namespace CeusMedia\REST;

use CeusMedia\Common\ADT\Collection\Dictionary;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\HydrogenFramework\Environment as FrameworkEnvironment;
use CeusMedia\REST\Server\AccessCheck\AccessCheckInterface;
use CeusMedia\REST\Server\AccessCheck\Legacy as LegacyAccessCheck;
use CeusMedia\REST\Server\Context;
use CeusMedia\REST\Server\Internal\ControllerInvoker;
use CeusMedia\REST\Server\Internal\OptionsMerger;
use CeusMedia\REST\Server\Internal\ServerInitializer;
use CeusMedia\REST\Server\OpenApi\OpenApiGenerator;
use CeusMedia\REST\Server\Pipeline\MiddlewareInterface;
use CeusMedia\REST\Server\Pipeline\ServerRuntime;
use CeusMedia\REST\Server\Response\ErrorFormatter;
use CeusMedia\REST\Server\Response\ErrorFormatterInterface;
use CeusMedia\REST\Server\Response\ResponseHeaderConfigurator;
use CeusMedia\REST\Server\Response\ResponseEmitter;
use CeusMedia\REST\Server\Response\ResponseObserverInterface;
use CeusMedia\REST\Server\Validation\ValidationException;
use CeusMedia\Router\Log;
use CeusMedia\Router\Registry\Source\SourceInterface as RouterRegistrySourceInterface;
use CeusMedia\Router\Router;
use ReflectionException;
use RuntimeException;

/**
 *	...
 *
 *	@category		Library
 *	@package		CeusMedia_REST
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class Server
{
	protected Dictionary $options;

	protected array $defaultOptions	= [
		'classContext'		=> Server\Context::class,
		'forceMimeType'		=> NULL,
		//  format for "Accept: */*" and requests without an Accept header, first enabled format if not enabled
		'defaultMimeType'	=> 'application/json',
		'routesFile'		=> NULL,
		'routesFolder'		=> NULL,
		'formats'			=> [
			'HTML'		=> TRUE,
			'JSON'		=> TRUE,
			'PHP'		=> TRUE,
			'XML'		=> FALSE,
		],
		//  CORS: origins of websites whose scripts may read responses, none by default
		'accessControl'	=> [
			//  origin, list of origins or '*' for all websites
			'allowOrigin'	=> NULL,
			'allowMethods'	=> 'GET,POST,PUT,PATCH,DELETE,OPTIONS',
			'allowHeaders'	=> 'authorization,content-type',
		],
		//  show messages of internal errors (5xx) to clients – development only
		'exposeErrors'	=> FALSE,
		//  headers added to every response, e.g. self::SECURE_RESPONSE_HEADERS
		'responseHeaders'	=> [],
	];

	/** Recommended headers for APIs with personal data, use as option responseHeaders */
	public const array SECURE_RESPONSE_HEADERS	= [
		'Cache-Control'				=> 'no-store',
		'X-Content-Type-Options'	=> 'nosniff',
		'Referrer-Policy'			=> 'no-referrer',
		'X-Frame-Options'			=> 'DENY',
	];

	/** @var list<int> Error levels which are logged only, the request goes on */
	protected const array NON_FATAL_ERROR_LEVELS	= [E_DEPRECATED, E_USER_DEPRECATED, E_NOTICE, E_USER_NOTICE, E_WARNING, E_USER_WARNING];

	/** @var list<int> Error levels which end the script, handled on shutdown */
	protected const array FATAL_ERROR_LEVELS		= [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];

	/**
	 *	Request variables read via getenv() (also by CeusMedia/Common), but given in $_SERVER only by some SAPIs, e.g. php -S
	 *	@var	list<string>
	 */
	protected const array ENVIRONMENT_KEYS	= ['HTTP_HOST', 'HTTP_REFERER', 'REMOTE_ADDR', 'REQUEST_METHOD', 'REQUEST_SCHEME', 'REQUEST_URI', 'SCRIPT_NAME'];

	/** @var Context|FrameworkEnvironment $context */
	protected Context|FrameworkEnvironment $context;

	private ResponseEmitter $responseEmitter;

	protected ServerRuntime $serverRuntime;

	/**
	 *	Static constructor.
	 *	@param		Dictionary|array		$options
	 *	@throws		ReflectionException
	 */
	public static function create( Dictionary|array $options = [] ): self
	{
		return new self( $options );
	}

	/**
	 *	Constructor.
	 *	@param		Dictionary|array		$options
	 *	@throws		ReflectionException
	 */
	public function __construct( Dictionary|array $options = [] )
	{
		$initializer	= new ServerInitializer();
		$initializer->importServerVariablesToEnvironment( static::ENVIRONMENT_KEYS );
		if( FALSE === getenv( 'HTTP_HOST' ) )
			throw new RuntimeException( 'Server can only run in an HTTP environment' );

		if( $options instanceof Dictionary )
			/** @var array $options */
			$options	= $options->getAll();

		Log::debug( 'REST Server: Construction' );
		$errorFormatter	= new ErrorFormatter();
		$responseHeaderConfigurator	= new ResponseHeaderConfigurator();
		$this->responseEmitter	= new ResponseEmitter();
		$this->options	= new Dictionary( OptionsMerger::merge( $this->defaultOptions, $options ) );
//		Log::debug( '> Options: ', $this->options->getAll() );
		$contextClassName	= $this->options->get( 'classContext' );
		if( !is_string( $contextClassName ) )
			throw new RuntimeException( 'Context class must be a class name' );
		Log::debug( '> Context Class: '.$contextClassName );
		/** @var Context|FrameworkEnvironment $context */
		$context			= $initializer->createContext( $contextClassName );
		$this->context		= $context;
		$formats		= $initializer->initialize(
			options: $this->options,
			request: $this->getRequest(),
			response: $this->getResponse(),
			router: $this->getRouter(),
			responseHeaderConfigurator: $responseHeaderConfigurator
		);
		/** @var ?string $forceMimeType */
		$forceMimeType		= $this->options->get( 'forceMimeType' );

		/** @var ?string $defaultMimeType */
		$defaultMimeType	= $this->options->get( 'defaultMimeType' );

		/** @var bool $exposeErrors */
		$exposeErrors		= TRUE === $this->options->get( 'exposeErrors' );

		$this->serverRuntime	= new ServerRuntime(
			controllerDispatcher: new ControllerInvoker( $this->context, $this->context->getBuffer() ),
			request: $this->getRequest(),
			response: $this->getResponse(),
			router: $this->getRouter(),
			formats: $formats,
			forceMimeType: $forceMimeType,
			defaultMimeType: $defaultMimeType,
			exposeErrors: $exposeErrors,
			nonFatalErrorLevels: static::NON_FATAL_ERROR_LEVELS,
			fatalErrorLevels: static::FATAL_ERROR_LEVELS,
			errorFormatter: $errorFormatter,
			responseEmitter: $this->responseEmitter
		);
	}

	/**
	 *	@param		RouterRegistrySourceInterface		$source
	 *	@return		self
	 */
	public function addRouterRegistrySource( RouterRegistrySourceInterface $source ): self
	{
		$this->getRouter()->getRegistry()->addSource( $source );
		return $this;
	}

	/**
	 *	@return		Router
	 */
	public function getRouter(): Router
	{
		return $this->context->getRouter();
	}

	/**
	 *	Generates an OpenAPI 3.1 document from the registered routes.
	 *	@param	array<string,mixed>				$info
	 *	@param	list<array<string,mixed>>	$servers
	 *	@param	array<string,mixed>				$components
	 *	@return	array{openapi:string,info:array<string,mixed>,servers?:list<array<string,mixed>>,components?:array<string,mixed>,paths:array<string,array<string,array<string,mixed>>>}
	 */
	public function getOpenApiDocument( array $info, array $servers = [], array $components = [] ): array
	{
		return OpenApiGenerator::generate( array_values( $this->getRouter()->getRoutes() ), $info, $servers, $components );
	}

	/**
	 *	@return		HttpRequest
	 */
	public function getRequest(): HttpRequest
	{
		return $this->context->getRequest();
	}

	/**
	 *	@return		HttpResponse
	 */
	public function getResponse(): HttpResponse
	{
		return $this->context->getResponse();
	}

	/**
	 *	@return		Context|FrameworkEnvironment
	 */
	public function getContext(): Context|FrameworkEnvironment
	{
		return $this->context;
	}

	/**
	 *	@todo		abstract logging - use logger interface
	 */
	public function handleRequest(): void
	{
		$response	= $this->serverRuntime->handleRequest();
		$this->responseEmitter->emit( $response );
	}


	/**
	 *	@param		string		$className
	 *	@param		string		$method
	 *	@param		array		$options
	 *	@return		self
	 */
	/**
	 *	Adds an access check, run in order of registration before the controller.
	 *	@param		AccessCheckInterface	$check
	 *	@return		self
	 */
	public function addAccessCheck( AccessCheckInterface $check ): self
	{
		$this->serverRuntime->addAccessCheck( $check );
		return $this;
	}

	/** Registers an observer independently of access-check execution. */
	public function addResponseObserver( ResponseObserverInterface $observer ): self
	{
		$this->serverRuntime->addResponseObserver( $observer );
		return $this;
	}

	/**
	 * Adds middleware which wraps the built-in request-processing pipeline.
	 * @param	MiddlewareInterface	$middleware
	 * @return	self
	 */
	public function addMiddleware( MiddlewareInterface $middleware ): self
	{
		$this->serverRuntime->addMiddleware( $middleware );
		return $this;
	}

	/**
	 *	Registers an access check by class and method, which returns an empty string if granted.
	 *	@param		string		$className
	 *	@param		string		$method
	 *	@param		array<string,mixed>		$options
	 *	@return		self
	 *	@deprecated	use addAccessCheck() with an AccessCheckInterface instead
	 */
	public function registerAccessCheck( string $className, string $method, array $options = [] ): self
	{
		return $this->addAccessCheck( new LegacyAccessCheck( $this->context, $className, $method, $options ) );
	}

	/**
	 *	Sets the builder of error response bodies, e.g. for an own structure or translated messages.
	 *	@param		ErrorFormatterInterface		$formatter
	 *	@return		self
	 */
	public function setErrorFormatter( ErrorFormatterInterface $formatter ): self
	{
		$this->serverRuntime->setErrorFormatter( $formatter );
		return $this;
	}

	public function setResource( string $key, object $object ): self
	{
		$this->context->set( $key, $object );
		return $this;
	}
}
