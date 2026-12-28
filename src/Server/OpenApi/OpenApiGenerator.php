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
namespace CeusMedia\REST\Server\OpenApi;

use CeusMedia\Router\Route;
use CeusMedia\Router\Route\PatternParser;
use InvalidArgumentException;
use LogicException;

/**
 *	Creates an OpenAPI document from registered router routes.
 */
class OpenApiGenerator
{
	protected const array HTTP_METHODS	= ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

	/**
	 *	@param	array<Route>							$routes
	 *	@param	array<string,mixed>				$info
	 *	@param	list<array<string,mixed>>	$servers
	 *	@param	array<string,mixed>				$components
	 *	@return	array{openapi:string,info:array<string,mixed>,servers?:list<array<string,mixed>>,components?:array<string,mixed>,paths:array<string,array<string,array<string,mixed>>>}
	 */
	public static function generate( array $routes, array $info, array $servers = [], array $components = [] ): array
	{
		self::validateInfo( $info );
		/** @var array{openapi:string,info:array<string,mixed>,servers?:list<array<string,mixed>>,components?:array<string,mixed>,paths:array<string,array<string,array<string,mixed>>>} $document */
		$document	= [
			'openapi' => '3.1.0',
			'info' => $info,
			'paths' => [],
		];
		if( [] !== $servers )
			$document['servers']	= $servers;
		if( [] !== $components )
			$document['components']	= $components;

		foreach( $routes as $route ){
			$methods	= self::getHttpMethods( $route );
			if( [] === $methods )
				continue;
			$parts		= PatternParser::parse( $route );
			$variants	= self::getPathVariants( $parts );
			foreach( $variants as $variant ){
				$path			= self::getPath( $variant );
				$parameters	= self::getPathParameters( $variant );
				foreach( $methods as $method ){
					$operation	= self::getOperation( $route, $parameters );
					self::addOperation( $document['paths'], $path, strtolower( $method ), $operation );
				}
			}
		}
		self::addImplicitOperations( $document['paths'] );
		self::validateOperationIds( $document['paths'] );
		return $document;
	}

	/**
	 *	@param	array<string,mixed>	$info
	 *	@return	void
	 *	@throws	InvalidArgumentException
	 */
	protected static function validateInfo( array $info ): void
	{
		foreach( ['title', 'version'] as $requiredKey ){
			$value	= $info[$requiredKey] ?? NULL;
			if( !is_string( $value ) || '' === trim( $value ) )
				throw new InvalidArgumentException( 'OpenAPI info requires a non-empty '.$requiredKey );
		}
	}

	/**
	 *	@param	Route		$route
	 *	@return	list<string>
	 */
	protected static function getHttpMethods( Route $route ): array
	{
		$methods	= '*' === $route->getMethod() ? $route->supportedMethods : explode( ',', $route->getMethod() );
		$result		= [];
		foreach( $methods as $method ){
			if( !is_string( $method ) )
				continue;
			$method	= strtoupper( trim( $method ) );
			if( in_array( $method, self::HTTP_METHODS, TRUE ) && !in_array( $method, $result, TRUE ) )
				$result[]	= $method;
		}
		return $result;
	}

	/**
	 *	@param	list<\CeusMedia\Router\Route\PatternPart>	$parts
	 *	@return	list<list<\CeusMedia\Router\Route\PatternPart>>
	 */
	protected static function getPathVariants( array $parts ): array
	{
		$variants	= [];
		$variant	= $parts;
		do{
			$variants[]	= $variant;
			if( [] === $variant || !$variant[array_key_last( $variant )]->optional )
				break;
			array_pop( $variant );
		}while( TRUE );
		return $variants;
	}

	/**
	 *	@param	list<\CeusMedia\Router\Route\PatternPart>	$parts
	 *	@return	string
	 */
	protected static function getPath( array $parts ): string
	{
		$segments	= [];
		foreach( $parts as $part )
			$segments[]	= $part->argument ? '{'.$part->key.'}' : $part->key;
		$path	= implode( '/', $segments );
		if( '' === $path )
			return '/';
		return str_starts_with( $path, '/' ) ? $path : '/'.$path;
	}

	/**
	 *	@param	list<\CeusMedia\Router\Route\PatternPart>	$parts
	 *	@return	list<array{name:string,in:string,required:bool,schema:array{type:string}}>
	 */
	protected static function getPathParameters( array $parts ): array
	{
		$parameters	= [];
		foreach( $parts as $part )
			if( $part->argument )
				$parameters[]	= [
					'name' => $part->key,
					'in' => 'path',
					'required' => TRUE,
					'schema' => ['type' => 'string'],
				];
		return $parameters;
	}

	/**
	 *	@param	Route										$route
	 *	@param	list<array{name:string,in:string,required:bool,schema:array{type:string}}>	$pathParameters
	 *	@return	array<string,mixed>
	 *	@throws	InvalidArgumentException
	 */
	protected static function getOperation( Route $route, array $pathParameters ): array
	{
		$metadata	= $route->getMeta( 'openapi', [] );
		if( !is_array( $metadata ) )
			throw new InvalidArgumentException( 'Route meta.openapi must be an OpenAPI Operation Object' );
		/** @var array<string,mixed> $operation */
		$operation	= $metadata;

		if( !array_key_exists( 'responses', $operation ) )
			$operation['responses']	= ['200' => ['description' => 'Successful response']];
		else if( !is_array( $operation['responses'] ) )
			throw new InvalidArgumentException( 'OpenAPI operation responses must be an array' );

		if( [] !== $pathParameters ){
			$parameters	= $operation['parameters'] ?? [];
			if( !is_array( $parameters ) || !array_is_list( $parameters ) )
				throw new InvalidArgumentException( 'OpenAPI operation parameters must be a list' );
			foreach( $pathParameters as $pathParameter ){
				$exists	= FALSE;
				foreach( $parameters as $parameter )
					if( is_array( $parameter )
						&& 'path' === ( $parameter['in'] ?? NULL )
						&& $pathParameter['name'] === ( $parameter['name'] ?? NULL ) ){
						$exists	= TRUE;
						break;
					}
				if( !$exists )
					$parameters[]	= $pathParameter;
			}
			$operation['parameters']	= $parameters;
		}
		return $operation;
	}

	/**
	 *	@param	array<string,array<string,array<string,mixed>>>	$paths
	 *	@param	string								$path
	 *	@param	string								$method
	 *	@param	array<string,mixed>				$operation
	 *	@return	void
	 *	@throws	LogicException
	 */
	protected static function addOperation( array &$paths, string $path, string $method, array $operation ): void
	{
		if( !array_key_exists( $path, $paths ) ){
			$normalizedPath	= preg_replace( '/\{[^{}]+\}/', '{}', $path );
			foreach( array_keys( $paths ) as $existingPath )
				if( $normalizedPath === preg_replace( '/\{[^{}]+\}/', '{}', $existingPath ) )
					throw new LogicException( 'Multiple routes map to the same OpenAPI path '.$path );
			$paths[$path]	= [];
		}
		if( array_key_exists( $method, $paths[$path] ) )
			throw new LogicException( 'Multiple routes map to OpenAPI operation '.$method.' '.$path );
		$paths[$path][$method]	= $operation;
	}

	/**
	 *	@param	array<string,array<string,array<string,mixed>>>	$paths
	 *	@return	void
	 */
	protected static function addImplicitOperations( array &$paths ): void
	{
		foreach( $paths as &$pathItem ){
			if( isset( $pathItem['get'] ) && !isset( $pathItem['head'] ) ){
				$head	= $pathItem['get'];
				unset( $head['operationId'], $head['requestBody'] );
				if( is_array( $head['responses'] ?? NULL ) ){
					foreach( $head['responses'] as &$response )
						if( is_array( $response ) )
							unset( $response['content'] );
					unset( $response );
				}
				$pathItem['head']	= $head;
			}
			if( [] !== $pathItem && !isset( $pathItem['options'] ) ){
				$order	= ['get', 'head', 'post', 'put', 'patch', 'delete', 'options'];
				$allowed	= array_values( array_intersect( $order, array_keys( $pathItem ) ) );
				$allowHeader	= implode( ', ', array_map( 'strtoupper', $allowed ) );
				$pathItem['options']	= [
					'responses' => [
						'204' => [
							'description' => 'Allowed methods',
							'headers' => [
								'Allow' => [
									'description' => 'Methods supported by this path',
									'schema' => ['type' => 'string'],
									'example' => $allowHeader,
								],
							],
						],
					],
				];
			}
		}
		unset( $pathItem );
	}

	/**
	 *	@param	array<string,array<string,array<string,mixed>>>	$paths
	 *	@return	void
	 *	@throws	InvalidArgumentException|LogicException
	 */
	protected static function validateOperationIds( array $paths ): void
	{
		$operationIds	= [];
		foreach( $paths as $pathItem )
			foreach( $pathItem as $operation ){
				$operationId	= $operation['operationId'] ?? NULL;
				if( NULL === $operationId )
					continue;
				if( !is_string( $operationId ) || '' === trim( $operationId ) )
					throw new InvalidArgumentException( 'OpenAPI operationId must be a non-empty string' );
				if( isset( $operationIds[$operationId] ) )
					throw new LogicException( 'Duplicate OpenAPI operationId '.$operationId );
				$operationIds[$operationId]	= TRUE;
			}
	}
}