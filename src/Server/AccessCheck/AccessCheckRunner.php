<?php
declare(strict_types=1);

/**
 *	Runs registered access checks.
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

namespace CeusMedia\REST\Server\AccessCheck;

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Router\Route;

/**
 *	Runs registered access checks.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class AccessCheckRunner
{
	/** @var list<AccessCheckInterface> */
	private array $accessChecks	= [];

	public function add( AccessCheckInterface $accessCheck ): void
	{
		$this->accessChecks[]	= $accessCheck;
	}

	/**
	 *	Runs checks in registration order and throws on the first denial.
	 */
	public function check( HttpRequest $request, Route $route ): void
	{
		foreach( $this->accessChecks as $accessCheck )
			$this->enforce( $accessCheck->check( $request, $route ) );
	}

	/**
	 *	Runs checks supporting requests without route and throws on the first denial.
	 */
	public function checkUnrouted( HttpRequest $request ): void
	{
		foreach( $this->accessChecks as $accessCheck )
			if( $accessCheck instanceof UnroutedAccessCheckInterface )
				$this->enforce( $accessCheck->checkUnrouted( $request ) );
	}

	private function enforce( AccessResult $result ): void
	{
		if( !$result->isAllowed() )
			throw new AccessDeniedException( $result->getMessage(), $result->getStatus(), $result->getHeaders() );
	}

}