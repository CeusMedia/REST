<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\Router\Route;

/** Dispatches a resolved route to its controller action. */
interface ControllerDispatcherInterface
{
	/** @return mixed Controller actions may return arbitrary values; format validation follows dispatch. */
	public function dispatch( Route $route ): mixed;
}