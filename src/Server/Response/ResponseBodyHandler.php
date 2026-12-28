<?php
declare(strict_types=1);

/**
 *	...
 *
 *	Copyright (c) 2026 Christian Würker (ceusmedia.de)
 *
 *	This program is free software: you can redistribute it and/or modify
 *	It is distributed under the terms of the GNU General Public License as published by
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

/**
 *	Applies HTTP response body rules for HEAD and bodyless status codes.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class ResponseBodyHandler
{
	/**
	 *	Sets the response body, omitting it for HEAD and bodyless status codes.
	 */
	public function setBody( HttpRequest $request, HttpResponse $response, string $body ): void
	{
		$status	= $this->getStatusCode( $response );
		if( $request->getMethod()->isHead()
			|| ( $status >= 100 && $status < 200 )
			|| in_array( $status, [204, 205, 304], TRUE ) )
			$body	= '';
		$response->setBody( $body );
		if( 304 === $status )
			$response->headers->removeByName( 'Content-Length' );
	}

	/**
	 *	Returns the numeric HTTP status code of the response.
	 */
	public function getStatusCode( HttpResponse $response ): int
	{
		$status	= $response->getStatus();
		if( 1 !== preg_match( '/^(\d{3})\b/', $status, $matches ) )
			return 0;
		return (int) $matches[1];
	}
}