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
namespace CeusMedia\REST\Server\Request;

use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\Router\Log;
use CeusMedia\Router\ResolverException;
use CeusMedia\Router\Route;
use CeusMedia\Router\Router;
use RuntimeException;

/**
 *	Resolves routes for request methods, including HEAD fallback and format extensions.
 *
 *	@category		Library
 *	@package		CeusMedia_REST
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class RouteResolver
{
	/**
	 *	Removes query parameters and fragments from a request path.
	 *	@param	string	$path
	 *	@return	string
	 */
	public function normalizePath( string $path ): string
	{
		if( str_contains( $path, '#' ) )
			$path	= substr( $path, 0, (int) strpos( $path, '#' ) );
		if( str_contains( $path, '?' ) )
			$path	= substr( $path, 0, (int) strpos( $path, '?' ) );
		return $path;
	}

	/**
	 *	Sets Allow and throws the standard 405 error.
	 *	@param	HttpResponse	$response
	 *	@param	list<string>	$allowedMethods
	 *	@return	never
	 */
	public function throwMethodNotAllowed( HttpResponse $response, array $allowedMethods ): never
	{
		$response->setHeader( 'Allow', implode( ', ', $allowedMethods ) );
		throw new RuntimeException( 'Method Not Allowed', 405 );
	}

	/**
	 *	Resolves a route directly or by a supported format extension.
	 *	@param	string												$path
	 *	@param	string												$method
	 *	@param	array<array-key,FormatInterface>				$formats
	 *	@param	Router											$router
	 *	@param	HttpResponse									$response
	 *	@param	FormatInterface|NULL							$formatByExtension
	 *	@return	Route
	 *	@throws	ResolverException
	 */
	public function resolve(
		string $path,
		string $method,
		array $formats,
		Router $router,
		HttpResponse $response,
		?FormatInterface &$formatByExtension
	): Route
	{
		$formatByExtension	= NULL;
		$route	= $this->tryResolveRouteForRequest( $path, $method, $router, $method );
		if( NULL !== $route )
			return $route;

		//  try all format extensions before answering 405: another route may match the path including its extension by another method
		$formatPaths	= $this->getFormatPaths( $path, $formats );
		foreach( $formatPaths as [$routePath, $format] ){
			$route	= $this->tryResolveRouteForRequest( $routePath, $method, $router, $method );
			if( NULL !== $route ){
				Log::debug( 'REST Server: resolveRoute: format by extension '.$format->getExtension() );
				$formatByExtension	= $format;
				return $route;
			}
		}

		$allowedMethods	= $this->getAllowedMethodsForPath( $path, $router, $method, $formats );
		if( [] === $allowedMethods )
			throw new ResolverException( 'Route is not resolvable' );

		//  the extension selects the format of the error only if no route matches the path including its extension
		if( [] === $this->getAllowedMethodsForPath( $path, $router, $method ) ){
			foreach( $formatPaths as [$routePath, $format] ){
				if( [] !== $this->getAllowedMethodsForPath( $routePath, $router, $method ) ){
					$formatByExtension	= $format;
					break;
				}
			}
		}
		$this->throwMethodNotAllowed( $response, $allowedMethods );
	}

	/**
	 *	Returns the path without extension for every format whose extension ends the path, e.g. /users for /users.json.
	 *	@param	string							$path
	 *	@param	array<array-key,FormatInterface>	$formats
	 *	@return	list<array{string,FormatInterface}>
	 */
	public function getFormatPaths( string $path, array $formats ): array
	{
		$formatPaths	= [];
		foreach( $formats as $format ){
			$extension	= $format->getExtension();
			if( '' !== $extension && str_ends_with( $path, $extension ) && $path !== $extension )
				$formatPaths[]	= [substr( $path, 0, -strlen( $extension ) ), $format];
		}
		return $formatPaths;
	}

	/**
	 *	Resolves a path using the request method, falling back from HEAD to GET.
	 *	@param	string	$path
	 *	@param	string	$method
	 *	@param	string	$requestMethod
	 *	@return	Route|NULL
	 */
	public function tryResolveRouteForRequest( string $path, string $method, Router $router, string $requestMethod ): ?Route
	{
		$route	= $this->tryResolveRoute( $path, $method, $router, $requestMethod );
		if( NULL === $route && 'HEAD' === $method )
			$route	= $this->tryResolveRoute( $path, 'GET', $router, $requestMethod );
		return $route;
	}

	/**
	 *	Tries to resolve a route for one HTTP method without changing the request's method.
	 *	@param	string	$path
	 *	@param	string	$method
	 *	@param	string	$requestMethod
	 *	@return	Route|NULL
	 */
	public function tryResolveRoute( string $path, string $method, Router $router, string $requestMethod ): ?Route
	{
		$router->setMethod( $method );
		try{
			return $router->resolve( $path );
		}
		catch( ResolverException ){
			return NULL;
		}
		finally{
			$router->setMethod( $requestMethod );
		}
	}

	/**
	 *	Returns methods that resolve to a route for this path, plus implicit HEAD and OPTIONS.
	 *	If formats are given, methods available by format extension (e.g. /users.json) are included.
	 *	@param	string	$path
	 *	@param	Router	$router
	 *	@param	string	$requestMethod
	 *	@param	array<array-key,FormatInterface>	$formats
	 *	@return	list<string>
	 */
	public function getAllowedMethodsForPath( string $path, Router $router, string $requestMethod, array $formats = [] ): array
	{
		//  collect distinct methods first: resolving runs through all routes, so do it once per method, not per route
		$candidates	= [];
		/** @var array<array-key,Route> $routes */
		$routes	= $router->getRoutes();
		foreach( $routes as $route ){
			$methods	= '*' === $route->getMethod() ? $route->supportedMethods : explode( ',', $route->getMethod() );
			foreach( $methods as $method ){
				if( !is_string( $method ) )
					continue;
				$method	= strtoupper( trim( $method ) );
				if( '' !== $method && 'CLI' !== $method )
					$candidates[$method]	= $method;
			}
		}

		$allowed	= [];
		$paths	= [$path, ...array_column( $this->getFormatPaths( $path, $formats ), 0 )];
		foreach( $candidates as $method ){
			foreach( $paths as $candidatePath ){
				if( NULL !== $this->tryResolveRoute( $candidatePath, $method, $router, $requestMethod ) ){
					$allowed[$method]	= TRUE;
					break;
				}
			}
		}
		if( isset( $allowed['GET'] ) )
			$allowed['HEAD']	= TRUE;
		if( [] !== $allowed )
			$allowed['OPTIONS']	= TRUE;

		$order	= ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];
		$methods	= array_values( array_intersect( $order, array_keys( $allowed ) ) );
		foreach( array_keys( $allowed ) as $method )
			if( !in_array( $method, $methods, TRUE ) )
				$methods[]	= $method;
		return $methods;
	}
}