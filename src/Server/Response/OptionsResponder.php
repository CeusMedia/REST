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
use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\Router\Router;

/**
 *	Builds automatic OPTIONS responses when no explicit route is registered.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class OptionsResponder
{
	/**
	 *	Prepares an automatic OPTIONS response when a route exists but has no explicit OPTIONS handler.
	 *	@param	RouteResolver	$routeResolver
	 *	@param	Router			$router
	 *	@param	ResponseBodyHandler	$responseBodyHandler
	 *	@param	array<array-key,FormatInterface>	$formats	Enabled formats, to respect extensions in the path
	 */
	public function handle(
		HttpRequest $request,
		HttpResponse $response,
		string $path,
		RouteResolver $routeResolver,
		Router $router,
		ResponseBodyHandler $responseBodyHandler,
		array $formats = []
	): bool
	{
		if( !$request->getMethod()->isOptions() )
			return FALSE;
		$requestMethod	= $request->getMethod()->get();
		if( NULL !== $routeResolver->tryResolveRoute( $path, 'OPTIONS', $router, $requestMethod ) )
			return FALSE;
		foreach( $routeResolver->getFormatPaths( $path, $formats ) as [$routePath] )
			if( NULL !== $routeResolver->tryResolveRoute( $routePath, 'OPTIONS', $router, $requestMethod ) )
				return FALSE;
		$allowedMethods	= $routeResolver->getAllowedMethodsForPath( $path, $router, $requestMethod, $formats );
		if( [] === $allowedMethods )
			return FALSE;

		$response->setStatus( 204 );
		$response->setHeader( 'Allow', implode( ', ', $allowedMethods ) );
		$responseBodyHandler->setBody( $request, $response, '' );
		return TRUE;
	}
}