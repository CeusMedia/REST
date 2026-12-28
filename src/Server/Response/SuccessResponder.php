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

namespace CeusMedia\REST\Server\Response;

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\Router\Log;

/**
 *	Prepares successful route responses.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class SuccessResponder
{
	/**
	 *	Builds a successful response, including bodyless responses.
	 *	@param object|array|string|int|float|bool|null $result
	 */
	public function prepareResponse(
		HttpRequest $request,
		HttpResponse $response,
		mixed $result,
		FormatInterface $format,
		string $buffer,
		ResponseBodyHandler $responseBodyHandler
	): void
	{
		$status	= $responseBodyHandler->getStatusCode( $response );
		if( NULL === $result || 304 === $status ){
			//  preserve an explicit status (e.g. 202); otherwise NULL means no content
			if( 200 === $status )
				$response->setStatus( 204 );
			$responseBodyHandler->setBody( $request, $response, '' );
			return;
		}
		Log::debug( 'REST Server: handleRequest: result:', $result );
		$content	= $format->transform( $response, $result );
		$responseBodyHandler->setBody( $request, $response, $content.$buffer );
	}
}