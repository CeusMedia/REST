<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Response;

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Router\Route;

/** Observes a prepared response before it is sent. */
interface ResponseObserverInterface
{
	public function observeResponse( HttpRequest $request, Route $route, int $status ): void;
}