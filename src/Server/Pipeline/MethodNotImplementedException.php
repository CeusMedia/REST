k<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\Common\Exception\NotSupported as NotSupportedException;
use CeusMedia\Common\Exception\Traits\Descriptive as DescriptiveTrait;
use CeusMedia\Common\Exception\Traits\Jsonable as JsonableTrait;

/**
 * The HTTP method of the request is unknown. Caused by the client, although answered with status 501.
 */
final class MethodNotImplementedException extends NotSupportedException
{
	//  used again, since views and getJson() of CeusMedia/Common do not look for traits of parent classes
	use DescriptiveTrait;
	use JsonableTrait;
}
