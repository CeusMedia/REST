<?php
declare(strict_types=1);

/**
 *	Exception of a failed access check.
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
 *	@package		CeusMedia_REST_Server_AccessCheck
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */

namespace CeusMedia\REST\Server\AccessCheck;

use CeusMedia\Common\Exception\Access as AccessException;
use CeusMedia\Common\Exception\Traits\Descriptive as DescriptiveTrait;
use CeusMedia\Common\Exception\Traits\Jsonable as JsonableTrait;
use CeusMedia\REST\Server\Response\PublicMessageInterface;
use Throwable;

/**
 *	Exception of a failed access check, answered with status 401 (or the given code) in the negotiated format.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_AccessCheck
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class AccessDeniedException extends AccessException implements PublicMessageInterface
{
	//  used again, since views and getJson() of CeusMedia/Common do not look for traits of parent classes
	use DescriptiveTrait;
	use JsonableTrait;

	/**
	 *	@param	string					$message
	 *	@param	int						$code		HTTP status
	 *	@param	array<string,string>	$headers	Additional response headers, e.g. Retry-After
	 *	@param	Throwable|NULL			$previous
	 */
	public function __construct( string $message = 'Access denied', int $code = 401, protected array $headers = [], ?Throwable $previous = NULL )
	{
		parent::__construct( $message, $code, $previous );
	}

	/**
	 *	Overridden, since the constructor has other arguments than the one of the parent class.
	 *	Derived classes with other constructor arguments need to override this method, too.
	 *	@param	int		$code		HTTP status, default: 401
	 */
	public static function create( string $message = 'Access denied', int $code = 0, ?Throwable $previous = NULL ): static
	{
		$class		= static::class;
		$exception	= new $class( $message, 0 !== $code ? $code : 401, [], $previous );
		//  name the caller as origin, not this method
		$caller				= $exception->getTrace()[0] ?? [];
		$exception->file	= $caller['file'] ?? $exception->file;
		$exception->line	= $caller['line'] ?? $exception->line;
		return $exception;
	}

	/**
	 *	@return		array<string,string>
	 */
	public function getHeaders(): array
	{
		return $this->headers;
	}
}