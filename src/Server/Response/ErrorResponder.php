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

use CeusMedia\Common\Exception\Access as AccessException;
use CeusMedia\Common\Exception\NotFound as NotFoundException;
use CeusMedia\Common\Exception\Runtime as CommonRuntimeException;
use CeusMedia\Common\Exception\Validation as CommonValidationException;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\Common\Net\HTTP\Status as HttpStatus;
use CeusMedia\REST\Server\AccessCheck\AccessDeniedException;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\REST\Server\Internal\ExceptionOrigin;
use CeusMedia\REST\Server\Pipeline\MethodNotImplementedException;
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
	 *	Client errors (4xx) of the application show their message. Internal errors (5xx) and client errors of installed
	 *	packages show a generic text only, unless exposeErrors is set, and are logged.
	 *	@param	Throwable		$exception
	 *	@return	string
	 */
	public function handleException( Throwable $exception, HttpResponse $response, bool $exposeErrors ): string
	{
		if( $exception instanceof ResolverException ){
			$response->setStatus( 404 );
			return 'No content found for this route';
		}
		//  no internal error: do not log, otherwise scanners could fill the log
		if( $exception instanceof MethodNotImplementedException ){
			$response->setStatus( 501 );
			return $exception->getMessage();
		}
		if( $exception instanceof AccessDeniedException ){
			$response->setStatus( self::getErrorStatus( $exception ) ?? 403 );
			foreach( $exception->getHeaders() as $name => $value )
				$response->addHeaderPair( $name, $value, TRUE );
			return $exception->getMessage();
		}
		$status	= $exception instanceof OutOfRangeException ? 404 : self::getErrorStatus( $exception ) ?? self::getStatusByType( $exception ) ?? 500;
		$response->setStatus( $status );
		if( $status < 500 && ExceptionOrigin::hasPublicMessage( $exception ) )
			return $exception->getMessage();
		$hints		= self::getHints( $exception );
		$summary	= get_class( $exception ).': '.$exception->getMessage().$hints;
		Log::error( 'REST Server: '.$summary, ['file' => $exception->getFile(), 'line' => $exception->getLine()] );
		//  error_log() stops at null bytes, contained in names of anonymous classes and maybe in messages
		//  hints come first, since web servers may cut long entries within the trace
		error_log( 'REST Server: '.str_replace( "\0", '\0', ( '' !== $hints ? $summary."\n" : '' ).$exception ) );
		return $exposeErrors ? $exception->getMessage() : HttpStatus::getText( $status < 500 ? $status : 500 );
	}

	/**
	 *	Returns description and suggestion of exceptions of CeusMedia/Common, including previous exceptions, for logs only.
	 *	@return	string		Lines with leading line break, empty if there are none
	 */
	private static function getHints( Throwable $exception ): string
	{
		$hints	= '';
		for( $current = $exception; NULL !== $current; $current = $current->getPrevious() ){
			if( !$current instanceof CommonRuntimeException )
				continue;
			$origin	= $current !== $exception ? ' ('.get_class( $current ).')' : '';
			if( '' !== trim( $current->getDescription() ) )
				$hints	.= "\nDescription".$origin.': '.trim( $current->getDescription() );
			if( '' !== trim( $current->getSuggestion() ) )
				$hints	.= "\nSuggestion".$origin.': '.trim( $current->getSuggestion() );
		}
		return $hints;
	}

	/**
	 *	Returns the exception code if it is an HTTP error status.
	 *	Other codes have another meaning, e.g. PDOException has SQLSTATE codes like "42S02", which are strings.
	 *	@return	int|NULL
	 */
	private static function getErrorStatus( Throwable $exception ): ?int
	{
		$code	= $exception->getCode();
		return is_int( $code ) && $code >= 400 && $code <= 599 && HttpStatus::isCode( $code ) ? $code : NULL;
	}

	/**
	 *	Returns the status for exceptions of CeusMedia/Common without HTTP status as code.
	 *	Within installed packages these are internal errors, e.g. a missing configuration is no missing resource.
	 *	@return	int|NULL
	 */
	private static function getStatusByType( Throwable $exception ): ?int
	{
		$status	= match( TRUE ){
			$exception instanceof NotFoundException		=> 404,
			$exception instanceof AccessException		=> 403,
			$exception instanceof CommonValidationException	=> 422,
			default										=> NULL,
		};
		return NULL !== $status && ExceptionOrigin::hasPublicMessage( $exception ) ? $status : NULL;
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
		$contentNegotiator->addVaryHeader( $response, $formatByExtension, $forceMimeType );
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