<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\AccessCheck\AccessCheckInterface;
use CeusMedia\REST\Server\AccessCheck\AccessCheckRunner;
use CeusMedia\REST\Server\AccessCheck\ResponseObserverInterface as AccessCheckResponseObserverInterface;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\REST\Server\Internal\PhpErrorHandler;
use CeusMedia\REST\Server\Request\ConditionalRequestEvaluator;
use CeusMedia\REST\Server\Request\ContentNegotiator;
use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\REST\Server\Response\ErrorFormatter;
use CeusMedia\REST\Server\Response\ErrorFormatterInterface;
use CeusMedia\REST\Server\Response\ErrorResponder;
use CeusMedia\REST\Server\Response\OptionsResponder;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use CeusMedia\REST\Server\Response\ResponseEmitter;
use CeusMedia\REST\Server\Response\ResponseObserverInterface;
use CeusMedia\REST\Server\Response\ResponseObserverNotifier;
use CeusMedia\REST\Server\Response\SuccessResponder;
use CeusMedia\Router\Router;

/** Owns the request-processing components and their runtime lifecycle. */
final class ServerRuntime
{
	private AccessCheckRunner $accessCheckRunner;

	private ErrorResponder $errorResponder;

	private ResponseObserverNotifier $responseObserverNotifier;

	private ServerKernel $serverKernel;

	private PhpErrorHandler $phpErrorHandler;

	/**
	 * @param array<array-key,FormatInterface> $formats
	 * @param list<int> $nonFatalErrorLevels
	 * @param list<int> $fatalErrorLevels
	 */
	public function __construct(
		ControllerDispatcherInterface $controllerDispatcher,
		private HttpRequest $request,
		private HttpResponse $response,
		Router $router,
		array $formats,
		?string $forceMimeType,
		?string $defaultMimeType,
		bool $exposeErrors,
		array $nonFatalErrorLevels,
		array $fatalErrorLevels,
		ErrorFormatterInterface $errorFormatter = new ErrorFormatter(),
		ResponseEmitter $responseEmitter = new ResponseEmitter()
	) {
		$responseBodyHandler	= new ResponseBodyHandler();
		$contentNegotiator	= new ContentNegotiator();
		$this->errorResponder	= new ErrorResponder(
			formatter: $errorFormatter,
			contentNegotiator: $contentNegotiator,
			formats: $formats,
			forceMimeType: $forceMimeType,
			defaultMimeType: $defaultMimeType,
			responseBodyHandler: $responseBodyHandler
		);
		$this->accessCheckRunner	= new AccessCheckRunner();
		$this->responseObserverNotifier	= new ResponseObserverNotifier();
		$conditionalRequestEvaluator	= new ConditionalRequestEvaluator();
		$successResponder	= new SuccessResponder();
		$optionsResponder	= new OptionsResponder();
		$routeResolver	= new RouteResolver();
		$this->serverKernel	= ServerKernelFactory::create(
			successResponder: $successResponder,
			routeResolver: $routeResolver,
			router: $router,
			optionsResponder: $optionsResponder,
			responseBodyHandler: $responseBodyHandler,
			contentNegotiator: $contentNegotiator,
			formats: $formats,
			forceMimeType: $forceMimeType,
			defaultMimeType: $defaultMimeType,
			accessCheckRunner: $this->accessCheckRunner,
			responseObserverNotifier: $this->responseObserverNotifier,
			controllerDispatcher: $controllerDispatcher,
			conditionalRequestEvaluator: $conditionalRequestEvaluator,
			errorResponder: $this->errorResponder,
			exposeErrors: $exposeErrors
		);
		$this->phpErrorHandler	= new PhpErrorHandler(
			nonFatalErrorLevels: $nonFatalErrorLevels,
			fatalErrorLevels: $fatalErrorLevels,
			exposeErrors: $exposeErrors,
			request: $this->request,
			response: $this->response,
			errorResponder: $this->errorResponder,
			responseEmitter: $responseEmitter
		);
		$this->phpErrorHandler->register();
	}

	public function handleRequest(): HttpResponse
	{
		$requestContext	= RequestContext::fromHttp( $this->request, $this->response );
		$this->phpErrorHandler->setRequestContext( $requestContext );
		return $this->serverKernel->handle( $requestContext );
	}

	public function addAccessCheck( AccessCheckInterface $check ): void
	{
		$this->accessCheckRunner->add( $check );
		if( $check instanceof AccessCheckResponseObserverInterface )
			$this->addResponseObserver( $check );
	}

	public function addResponseObserver( ResponseObserverInterface $observer ): void
	{
		$this->responseObserverNotifier->addObserver( $observer );
	}

	public function addMiddleware( MiddlewareInterface $middleware ): void
	{
		$this->serverKernel->addMiddleware( $middleware );
	}

	public function setErrorFormatter( ErrorFormatterInterface $formatter ): void
	{
		$this->errorResponder->setFormatter( $formatter );
	}
}