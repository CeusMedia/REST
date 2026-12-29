<?php
declare(strict_types=1);

/**
 *	Invokes controller actions for resolved routes.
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

use CeusMedia\Common\Alg\Obj\Factory as ObjectFactory;
use CeusMedia\Common\Alg\Obj\MethodFactory;
use CeusMedia\Common\UI\OutputBuffer;
use CeusMedia\REST\Server\Pipeline\ControllerDispatcherInterface;
use CeusMedia\Router\Route;
use RangeException;
use RuntimeException;

/**
 *	Creates route controllers, calls their configured actions, and validates their output.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class ControllerInvoker implements ControllerDispatcherInterface
{
	public function __construct(
		private object $context,
		private OutputBuffer $buffer
	) {}

	/**
	 *	Instantiates the route controller with its context and invokes the action.
	 *	@param	Route			$route
	 *	@return	mixed Controller actions may return arbitrary values; format validation follows dispatch.
	 *	@throws	\ReflectionException
	 */
	public function dispatch( Route $route ): mixed
	{
		if( !class_exists( $route->getController() ) )
			throw new RangeException( 'Class "'.$route->getController().'" is not existing' );
		$object	= ObjectFactory::createObject( $route->getController(), [$this->context] );
		$factory	= new MethodFactory( $object );
		$result	= $factory->callMethod( $route->getAction(), $route->getArguments() );
		if( $this->buffer->has() )
			throw new RuntimeException( $this->buffer->get( TRUE ), 500 );
		return $result;
	}
}