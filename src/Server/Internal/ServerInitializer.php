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

use CeusMedia\Common\ADT\Collection\Dictionary;
use CeusMedia\Common\Alg\Obj\Factory as ObjectFactory;
use CeusMedia\Common\Net\HTTP\Method as HttpMethod;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\REST\Server\Response\ResponseHeaderConfigurator;
use CeusMedia\Router\Log;
use CeusMedia\Router\Registry\Source\JsonFile as RouterRegistrySourceJsonFile;
use CeusMedia\Router\Registry\Source\JsonFolder as RouterRegistrySourceJsonFolder;
use CeusMedia\Router\Router;
use ReflectionException;

/**
 *	Initializes configured runtime resources for the REST server.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class ServerInitializer
{
	/**
	 *	Configures response headers, route sources and enabled formats.
	 *	@param	Dictionary	$options
	 *	@return	array<string,FormatInterface>
	 *	@throws	ReflectionException
	 */
	public function initialize(
		Dictionary $options,
		HttpRequest $request,
		HttpResponse $response,
		Router $router,
		ResponseHeaderConfigurator $responseHeaderConfigurator
	): array {
		/** @var array<string,string> $responseHeaders */
		$responseHeaders	= (array) $options->get( 'responseHeaders', [] );
		$accessControl		= $options->get( 'accessControl' );
		/** @var ?string $routesFile */
		$routesFile	= $options->get( 'routesFile' );
		/** @var ?string $routesFolder */
		$routesFolder	= $options->get( 'routesFolder' );
		/** @var array<string,bool> $configuredFormats */
		$configuredFormats	= $options->get( 'formats' );
		$responseHeaderConfigurator->configure(
			request: $request,
			response: $response,
			responseHeaders: $responseHeaders,
			//  NULL or FALSE: no CORS headers
			accessControl: is_array( $accessControl ) ? $accessControl : []
		);
		$this->configureRouterSources( $router, $routesFile, $routesFolder );
		return $this->createFormats( $configuredFormats );
	}

	/**
	 *	Copies request variables from $_SERVER to the environment, if missing there.
	 *	@param	list<string>	$keys
	 */
	public function importServerVariablesToEnvironment( array $keys ): void
	{
		foreach( $keys as $key )
			if( FALSE === getenv( $key ) && isset( $_SERVER[$key] ) && is_string( $_SERVER[$key] ) )
				putenv( $key.'='.$_SERVER[$key] );
	}

	/**
	 *	Creates the configured request context.
	 *	The request rejects unknown HTTP methods by an exception, before there is a server to answer it.
	 *	So they are accepted here, and answered by MethodSupportMiddleware.
	 *	@param string $contextClassName
	 *	@return object
	 *	@throws ReflectionException
	 */
	public function createContext( string $contextClassName ): object
	{
		$supportedMethods	= HttpMethod::$methods;
		$method				= getenv( 'REQUEST_METHOD' );
		if( FALSE !== $method && '' !== $method )
			HttpMethod::$methods[]	= strtoupper( $method );
		try{
			/** @var object $context */
			$context	= ObjectFactory::createObject( $contextClassName );
		}
		finally{
			HttpMethod::$methods	= $supportedMethods;
		}
		return $context;
	}

	/**
	 *	Adds route sources configured by a JSON file or folder.
	 *	@param Router $router
	 *	@param string|NULL $routesFile
	 *	@param string|NULL $routesFolder
	 */
	public function configureRouterSources( Router $router, ?string $routesFile, ?string $routesFolder ): void
	{
		if( NULL !== $routesFile && 0 !== strlen( trim( $routesFile ) ) ){
			$source	= new RouterRegistrySourceJsonFile( trim( $routesFile ) );
			$router->getRegistry()->addSource( $source );
		}

		if( NULL !== $routesFolder && 0 !== strlen( trim( $routesFolder ) ) ){
			$source	= new RouterRegistrySourceJsonFolder( trim( $routesFolder ) );
			$router->getRegistry()->addSource( $source );
		}
	}

	/**
	 *	Creates the enabled response format instances.
	 *	@param array<string,bool> $configuredFormats
	 *	@return array<string,FormatInterface>
	 *	@throws ReflectionException
	 */
	public function createFormats( array $configuredFormats ): array
	{
		$formats	= [];
		foreach( $configuredFormats as $format => $active ){
			if( $active ){
				if( !str_starts_with( $format, '\\' ) )
					$format	= 'CeusMedia\\REST\\Server\\Format\\'.$format;
				/** @var FormatInterface $object */
				$object	= ObjectFactory::createObject( $format );
				$formats[$format] = $object;
				Log::debug( '> support format: '.$format );
			}
		}
		return $formats;
	}
}