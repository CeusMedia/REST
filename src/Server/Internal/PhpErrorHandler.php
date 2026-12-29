<?php
declare(strict_types=1);

/**
 *	...
 *
 *	Copyright (c) 2026 Christian Würker (ceusmedia.de)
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
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */

namespace CeusMedia\REST\Server\Internal;

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Response\ErrorResponder;
use CeusMedia\REST\Server\Response\ResponseEmitter;
use CeusMedia\Router\Log;
use ErrorException;

/**
 *	Handles PHP errors and fatal shutdown errors for the REST server.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class PhpErrorHandler
{
	/** Context of the current request, holds the format selected by a path extension */
	private ?RequestContext $requestContext	= NULL;

	/**
	 * @param list<int> $nonFatalErrorLevels
	 * @param list<int> $fatalErrorLevels
	 */
	public function __construct(
		private array $nonFatalErrorLevels,
		private array $fatalErrorLevels,
		private bool $exposeErrors,
		private HttpRequest $request,
		private HttpResponse $response,
		private ErrorResponder $errorResponder,
		private ResponseEmitter $responseEmitter
	) {}

	/** Sets the context of the request being handled, so fatal errors are answered in its format. */
	public function setRequestContext( RequestContext $requestContext ): void
	{
		$this->requestContext	= $requestContext;
	}

	/** Registers this component as the PHP error and shutdown handler. */
	public function register(): void
	{
		set_error_handler( [$this, 'handleError'] );
		register_shutdown_function( [$this, 'handleFatalError'] );
	}

	/**
	 *	Logs non-fatal errors and converts other reported errors to exceptions.
	 *	@return	bool
	 *	@throws	ErrorException
	 */
	public function handleError( int $code, string $message, string $file, int $line ): bool
	{
		if( 0 === ( error_reporting() & $code ) )
			return FALSE;
		if( in_array( $code, $this->nonFatalErrorLevels, TRUE ) ){
			Log::warn( sprintf( 'PHP error %d: %s in %s:%d', $code, $message, $file, $line ) );
			error_log( sprintf( 'PHP error %d: %s in %s:%d', $code, $message, $file, $line ) );
			return TRUE;
		}
		throw new ErrorException( $message, 0, $code, $file, $line );
	}

	/**
	 *	Logs a fatal shutdown error, clears output buffers and sends a generic 500 response.
	 */
	public function handleFatalError(): void
	{
		$error	= error_get_last();
		if( NULL === $error || !in_array( $error['type'], $this->fatalErrorLevels, TRUE ) )
			return;
		Log::error( $error['message'], $error );
		error_log( sprintf( 'PHP fatal error: %s in %s:%d', $error['message'], $error['file'], $error['line'] ) );
		while( ob_get_level() > 0 )
			ob_end_clean();
		$this->requestContext?->restoreCacheHeaders();
		$this->errorResponder->prepareConfiguredError(
			request: $this->request,
			response: $this->response,
			status: 500,
			message: $this->exposeErrors ? $error['message'] : 'Internal Server Error',
			exception: NULL,
			formatByExtension: $this->requestContext?->formatByExtension
		);
		$this->responseEmitter->emit( $this->response );
	}
}