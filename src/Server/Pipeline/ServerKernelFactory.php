<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\AccessCheck\AccessCheckRunner;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\REST\Server\Request\ConditionalRequestEvaluator;
use CeusMedia\REST\Server\Request\ContentNegotiator;
use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\REST\Server\Response\OptionsResponder;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use CeusMedia\REST\Server\Response\ErrorResponder;
use CeusMedia\REST\Server\Response\ResponseObserverNotifier;
use CeusMedia\REST\Server\Response\SuccessResponder;
use CeusMedia\Router\Router;

/**
 * Creates the server request pipeline from its request and response components.
 */
final class ServerKernelFactory
{
	/**
	 * @param array<array-key,FormatInterface> $formats
	 */
	public static function create(
		SuccessResponder $successResponder,
		RouteResolver $routeResolver,
		Router $router,
		OptionsResponder $optionsResponder,
		ResponseBodyHandler $responseBodyHandler,
		ContentNegotiator $contentNegotiator,
		array $formats,
		?string $forceMimeType,
		?string $defaultMimeType,
		AccessCheckRunner $accessCheckRunner,
		ResponseObserverNotifier $responseObserverNotifier,
		ControllerDispatcherInterface $controllerDispatcher,
		ConditionalRequestEvaluator $conditionalRequestEvaluator,
		ErrorResponder $errorResponder,
		bool $exposeErrors
	): ServerKernel {
		return new ServerKernel(
			middleware: [
				new UnroutedAccessCheckMiddleware( $accessCheckRunner ),
				new MethodSupportMiddleware(),
				new RequestPreparationMiddleware( $routeResolver, $router ),
				new OptionsMiddleware( $optionsResponder, $routeResolver, $router, $responseBodyHandler, $formats ),
				new RoutingMiddleware( $routeResolver, $router, $formats ),
				new AccessCheckMiddleware( $accessCheckRunner ),
				new ContentNegotiationMiddleware( $contentNegotiator, $formats, $forceMimeType, $defaultMimeType ),
				new ControllerDispatchMiddleware( $controllerDispatcher ),
				new ConditionalRequestMiddleware( $conditionalRequestEvaluator, $responseBodyHandler ),
				new SuccessResponseMiddleware(
					successResponder: $successResponder,
					responseBodyHandler: $responseBodyHandler
				)
			],
			outerMiddleware: [
				new ResponseObserverMiddleware( $responseObserverNotifier, $responseBodyHandler ),
				new ErrorHandlingMiddleware(
					errorResponder: $errorResponder,
					exposeErrors: $exposeErrors
				)
			]
		);
	}
}