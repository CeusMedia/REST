<?php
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
namespace CeusMedia\REST\Server\Response;

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\AccessCheck\AccessDeniedException;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\REST\Server\Request\ContentNegotiator;
use CeusMedia\Router\Log;
use CeusMedia\Router\ResolverException;
use CeusMedia\Router\Route;
use OutOfRangeException;
use Throwable;

/**
 *	Builds safe error responses for the REST server.
 *
 *	@category		Library
 *	@package		CeusMedia_REST
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class ErrorResponder
{
	/** @var array<array-key,FormatInterface> */
	private array $formats;

	private ResponseBodyHandler $responseBodyHandler;

	/**
	 * @param array<array-key,FormatInterface> $formats
	 */
	public function __construct(
		private ErrorFormatterInterface $formatter = new ErrorFormatter(),
		private ContentNegotiator $contentNegotiator = new ContentNegotiator(),
		array $formats = [],
		private ?string $forceMimeType = NULL,
		private ?string $defaultMimeType = NULL,
		?ResponseBodyHandler $responseBodyHandler = NULL
	) {
		$this->formats	= $formats;
		$this->responseBodyHandler	= $responseBodyHandler ?? new ResponseBodyHandler();
	}

	public function setFormatter( ErrorFormatterInterface $formatter ): void
	{
		$this->formatter	= $formatter;
	}

	/**
	 *	Builds an error response in the negotiated format, falling back to plain text.
	 *	@param array<array-key,FormatInterface> $formats
	 */
	public function prepareError(
		HttpRequest $request,
		HttpResponse $response,
		int $status,
		string $message,
		?Throwable $exception,
		ContentNegotiator $contentNegotiator,
		array $formats,
		?string $forceMimeType,
		?string $defaultMimeType,
		?FormatInterface $formatByExtension,
		ResponseBodyHandler $responseBodyHandler
	): void
	{
		$body	= $this->buildResponseBody(
			response: $response,
			status: $status,
			message: $message,
			exception: $exception,
			request: $request,
			contentNegotiator: $contentNegotiator,
			formats: $formats,
			forceMimeType: $forceMimeType,
			defaultMimeType: $defaultMimeType,
			formatByExtension: $formatByExtension
		);
		$responseBodyHandler->setBody( $request, $response, $body );
	}

	/**
	 * Builds an error response using this responder's configured formats and negotiation rules.
	 */
	public function prepareConfiguredError(
		HttpRequest $request,
		HttpResponse $response,
		int $status,
		string $message,
		?Throwable $exception,
		?FormatInterface $formatByExtension
	): void
	{
		$this->prepareError(
			request: $request,
			response: $response,
			status: $status,
			message: $message,
			exception: $exception,
			contentNegotiator: $this->contentNegotiator,
			formats: $this->formats,
			forceMimeType: $this->forceMimeType,
			defaultMimeType: $this->defaultMimeType,
			formatByExtension: $formatByExtension,
			responseBodyHandler: $this->responseBodyHandler
		);
	}

	public function getStatusCode( HttpResponse $response ): int
	{
		return $this->responseBodyHandler->getStatusCode( $response );
	}

	/**
	 *	Sets the response status for an exception and returns the message for the client.
	 *	Client errors (4xx) show their message; internal errors (5xx) only a generic text unless exposeErrors is set.
	 *	Details are logged.
	 *	@param	Throwable		$exception
	 *	@return	string
	 */
	public function handleException( Throwable $exception, HttpResponse $response, bool $exposeErrors ): string
	{
		if( $exception instanceof ResolverException ){
			$response->setStatus( 404 );
			return 'No content found for this route';
		}
		if( $exception instanceof AccessDeniedException ){
			$response->setStatus( $exception->getCode() );
			foreach( $exception->getHeaders() as $name => $value )
				$response->addHeaderPair( $name, $value, TRUE );
			return $exception->getMessage();
		}
		if( $exception instanceof OutOfRangeException ){
			$response->setStatus( 404 );
			return $exception->getMessage();
		}
		$code	= $exception->getCode();
		$status	= $code >= 400 && $code <= 599 ? $code : 500;
		$response->setStatus( $status );
		if( $status < 500 )
			return $exception->getMessage();
		Log::error( 'REST Server: '.get_class( $exception ).': '.$exception->getMessage(), ['file' => $exception->getFile(), 'line' => $exception->getLine()] );
		error_log( 'REST Server: '.$exception );
		return $exposeErrors ? $exception->getMessage() : 'Internal Server Error';
	}

	/**
	 *	Builds an error body in the negotiated format, falling back to plain text.
	 *	@param	HttpResponse				$response
	 *	@param	int						$status
	 *	@param	string					$message
	 *	@param	Throwable|NULL			$exception
	 *	@param array<array-key,FormatInterface> $formats
	 *	@return	string
	 */
	public function buildResponseBody(
		HttpResponse $response,
		int $status,
		string $message,
		?Throwable $exception,
		HttpRequest $request,
		ContentNegotiator $contentNegotiator,
		array $formats,
		?string $forceMimeType,
		?string $defaultMimeType,
		?FormatInterface $formatByExtension
	): string
	{
		$response->setStatus( $status );
		try{
			$format	= $contentNegotiator->negotiate(
				formatByExtension: $formatByExtension,
				forceMimeType: $forceMimeType,
				acceptHeader: $contentNegotiator->getAcceptHeaderValue( $request ),
				formats: $formats,
				defaultMimeType: $defaultMimeType
			);
			return $format->transform( $response, $this->formatter->format( $status, $message, $exception ) );
		}
		catch( Throwable ){
			$response->addHeaderPair( 'Content-Type', 'text/plain; charset=utf-8', TRUE );
			return $status.' '.$message;
		}
	}
}