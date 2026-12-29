<?php
declare(strict_types=1);

use CeusMedia\REST\Server\Internal\OptionsMerger;
use PHPUnit\Framework\TestCase;

class OptionsMergerTest extends TestCase
{
	public function testMergeRecursivelyOverridesNestedValues(): void
	{
		$defaults	= [
			'formats' => ['JSON' => TRUE, 'XML' => FALSE],
			'responseHeaders' => ['X-Policy' => 'default'],
		];
		$overrides	= [
			'formats' => ['XML' => TRUE],
			'responseHeaders' => ['X-Policy' => 'custom', 'X-Extra' => 'enabled'],
		];

		self::assertSame( [
			'formats' => ['JSON' => TRUE, 'XML' => TRUE],
			'responseHeaders' => ['X-Policy' => 'custom', 'X-Extra' => 'enabled'],
		], OptionsMerger::merge( $defaults, $overrides ) );
		self::assertSame( ['formats' => ['JSON' => TRUE, 'XML' => FALSE], 'responseHeaders' => ['X-Policy' => 'default']], $defaults );
		self::assertSame( ['formats' => ['XML' => TRUE], 'responseHeaders' => ['X-Policy' => 'custom', 'X-Extra' => 'enabled']], $overrides );
	}

	public function testOverrideReplacesScalarOrNonMatchingArray(): void
	{
		self::assertSame( ['formats' => FALSE, 'labels' => ['custom']], OptionsMerger::merge(
			['formats' => ['JSON' => TRUE], 'labels' => 'default'],
			['formats' => FALSE, 'labels' => ['custom']]
		) );
	}
}