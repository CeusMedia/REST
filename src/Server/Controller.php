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
 *	@package		CeusMedia_REST_Server
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
namespace CeusMedia\REST\Server;

use CeusMedia\HydrogenFramework\Environment as FrameworkEnvironment;
use CeusMedia\REST\Server\Request\JsonRequestBody;
use CeusMedia\REST\Server\Validation\InputValidator;
use CeusMedia\REST\Server\Validation\ValidationException;
use DateTimeInterface;
use InvalidArgumentException;

/**
 *	...
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class Controller
{
	protected Context|FrameworkEnvironment $resources;

	public function __construct( Context|FrameworkEnvironment $context )
	{
		$this->resources	= $context;
	}

	/**
	 *	Reads the request body as a JSON object or array.
	 *	@param	bool	$required	Whether an empty body is a bad request.
	 *	@return	array<array-key,mixed>
	 *	@throws	InvalidArgumentException	If the body is missing, invalid JSON, or has an unsupported content type.
	 */
	protected function getJsonBody( bool $required = TRUE ): array
	{
		$request	= $this->resources->getRequest();
		$header		= $request->getHeader( 'Content-Type', FALSE );
		$value		= NULL !== $header ? $header->getValue() : NULL;
		$contentType	= is_string( $value ) ? $value : NULL;
		return JsonRequestBody::decode( $request->getRawPostData(), $contentType, $required );
	}

	/**
	 *	Validates input with field rules and throws a 422 exception on failure.
	 *	Returns fields having a rule only, so clients cannot smuggle in others, e.g. "isAdmin".
	 *	Use an empty rule list to accept a field without validation. Contents of arrays are not validated.
	 *	@param	array<string,mixed>					$input
	 *	@param	array<string,array<string,mixed>>	$rules
	 *	@return	array<string,mixed>
	 *	@throws	InvalidArgumentException	If the rule configuration is invalid.
	 *	@throws	ValidationException	If one or more fields are invalid.
	 */
	protected function validateInput( array $input, array $rules ): array
	{
		$errors	= InputValidator::validate( $input, $rules );
		if( [] !== $errors )
			throw new ValidationException( $errors );
		return array_intersect_key( $input, $rules );
	}

	/**
	 *	Adds an HTTP response header without replacing existing values.
	 *	@param	string			$name
	 *	@param	string|int|float	$value
	 *	@return	static
	 */
	protected function addResponseHeader( string $name, string|int|float $value ): static
	{
		$this->resources->getResponse()->addHeaderPair( $name, $value );
		return $this;
	}

	/**
	 *	@see   		https://dzone.com/articles/rest-pagination-spring
	 */
	protected function decoratePagination( int $total, int $limit, int $page, array $parameters = [] ): void
	{
		$response	= $this->resources->getResponse();
		$path	= $this->resources->getRequest()->getPath();
		if( 0 !== $limit && $limit < $total ){
			$lastPage	= ceil( $total / $limit );
			if( $page > 1 ){
				$args	= array_diff_key( $parameters, ['limit' => 1, 'page' => 1] );
				$args	= count( $args ) > 0 ? '?'.http_build_query( $parameters ) : '';
				$response->addHeaderPair( 'Link', $path.$args.'; rel=FIRST' );
				if( $page < 3 )
					$response->addHeaderPair( 'Link', $path.$args.'; rel=PREV' );
				else{
					$args	= array_merge( $parameters, [
						'limit'	=> $limit,
						'page'	=> $page - 1,
					] );
					$args	= '?'.http_build_query( $args );
					$response->addHeaderPair( 'Link', $path.$args.'; rel=PREV' );
				}
			}
			if( $page < $lastPage ){
				$args	= array_merge( $parameters, [
					'limit'	=> $limit,
					'page'	=> $page + 1,
				] );
				$args	= '?'.http_build_query( $args );
				$response->addHeaderPair( 'Link', $path.$args.'; rel=NEXT' );

				$args	= array_merge( $parameters, [
					'limit'	=> $limit,
					'page'	=> $lastPage,
				] );
				$args	= '?'.http_build_query( $args );
				$response->addHeaderPair( 'Link', $path.$args.'; rel=LAST' );
			}
		}
	}

	/**
	 *	Sets or replaces an HTTP response header.
	 *	@param	string			$name
	 *	@param	string|int|float	$value
	 *	@return	static
	 */
	protected function setResponseHeader( string $name, string|int|float $value ): static
	{
		$this->resources->getResponse()->setHeader( $name, $value );
		return $this;
	}

	/**
	 *	Sets an entity tag from its opaque value; quotes are added automatically.
	 *	@param	string	$value	Entity tag value, without quotes.
	 *	@param	bool	$weak	Whether to mark the entity tag as weak.
	 *	@return	static
	 *	@throws	InvalidArgumentException	If the entity tag contains invalid characters.
	 */
	protected function setResponseETag( string $value, bool $weak = FALSE ): static
	{
		if( 1 !== preg_match( '/^[\x21\x23-\x7E\x80-\xFF]*$/D', $value ) )
			throw new InvalidArgumentException( 'ETag value contains invalid characters' );
		$etag	= ( $weak ? 'W/' : '' ).'"'.$value.'"';
		return $this->setResponseHeader( 'ETag', $etag );
	}

	/**
	 *	Sets the Last-Modified header in HTTP-date format.
	 *	@param	DateTimeInterface	$lastModified
	 *	@return	static
	 */
	protected function setResponseLastModified( DateTimeInterface $lastModified ): static
	{
		return $this->setResponseHeader( 'Last-Modified', gmdate( DATE_RFC7231, $lastModified->getTimestamp() ) );
	}

	/**
	 *	Sets the Cache-Control response header.
	 *	@param	string	$value
	 *	@return	static
	 */
	protected function setResponseCacheControl( string $value ): static
	{
		return $this->setResponseHeader( 'Cache-Control', $value );
	}

	/**
	 *	Sets the HTTP status of the response.
	 *	@param	int	$status
	 *	@return	static
	 */
	protected function setResponseStatus( int $status ): static
	{
		$this->resources->getResponse()->setStatus( $status );
		return $this;
	}
}
