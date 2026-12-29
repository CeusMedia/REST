<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Response;

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Router\Log;
use CeusMedia\Router\Route;
use Throwable;

/**
 * Notifies observers after a response status is determined.
 */
final class ResponseObserverNotifier
{
	/** @var list<ResponseObserverInterface> */
	private array $observers	= [];

	public function addObserver( ResponseObserverInterface $observer ): void
	{
		$this->observers[]	= $observer;
	}

	/**
	 * Notifies response observers; observer errors are logged without changing the response.
	 */
	public function notify( HttpRequest $request, Route $route, int $status ): void
	{
		foreach( $this->observers as $observer ){
			try{
				$observer->observeResponse( $request, $route, $status );
			}
			catch( Throwable $e ){
				Log::error( 'REST Server: response observer '.get_class( $observer ).': '.$e->getMessage() );
				error_log( 'REST Server: response observer: '.$e );
			}
		}
	}
}