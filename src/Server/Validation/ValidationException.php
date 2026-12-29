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
namespace CeusMedia\REST\Server\Validation;

use CeusMedia\Common\Exception\Validation as CommonValidationException;
use CeusMedia\Common\Exception\Traits\Descriptive as DescriptiveTrait;
use CeusMedia\Common\Exception\Traits\Jsonable as JsonableTrait;
use CeusMedia\REST\Server\Response\PublicMessageInterface;
use Throwable;

/**
 *	Carries field-level input validation errors for an HTTP 422 response.
 */
class ValidationException extends CommonValidationException implements PublicMessageInterface
{
	//  used again, since views and getJson() of CeusMedia/Common do not look for traits of parent classes
	use DescriptiveTrait;
	use JsonableTrait;

	/**
	 *	@param	array<string,list<string>>	$errors		Messages by field
	 */
	public function __construct( array $errors, string $message = 'Validation failed', ?Throwable $previous = NULL )
	{
		parent::__construct( $message, 422, $previous, $errors );
	}

	/**
	 *	Overridden, since the constructor has other arguments than the one of the parent class.
	 *	Derived classes with other constructor arguments need to override this method, too.
	 *	Set errors by setErrors().
	 *	@param	int		$code		HTTP status, default: 422
	 */
	public static function create( string $message = 'Validation failed', int $code = 0, ?Throwable $previous = NULL ): static
	{
		$class		= static::class;
		$exception	= new $class( [], $message, $previous );
		if( 0 !== $code )
			$exception->setCode( $code );
		//  name the caller as origin, not this method
		$caller				= $exception->getTrace()[0] ?? [];
		$exception->file	= $caller['file'] ?? $exception->file;
		$exception->line	= $caller['line'] ?? $exception->line;
		return $exception;
	}

	/**
	 *	@return	array<string,list<string>>
	 */
	public function getErrors(): array
	{
		/** @var array<string,list<string>> $errors */
		$errors	= $this->errors;
		return $errors;
	}
}