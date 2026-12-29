<?php
declare(strict_types=1);

use CeusMedia\REST\Server\Internal\ExceptionOrigin;
use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use PHPUnit\Framework\TestCase;

class ExceptionOriginTest extends TestCase
{
	private string $folder;

	/** @var array{root: array{name: string, pretty_version: string, version: string, reference: string|null, type: string, install_path: string, aliases: string[], dev: bool}, versions: array<string, array{pretty_version?: string, version?: string, reference?: string|null, type?: string, install_path?: string, aliases?: string[], dev_requirement: bool, replaced?: string[], provided?: string[]}>} */
	private array $installed;

	protected function setUp(): void
	{
		$this->installed	= InstalledVersions::getAllRawData()[0];
		$this->folder	= sys_get_temp_dir().'/rest-origin-'.bin2hex( random_bytes( 6 ) );
		foreach( ['app/vendor/acme', 'lib/demo', 'lib-other'] as $path )
			mkdir( $this->folder.'/'.$path, 0700, TRUE );
		symlink( $this->folder.'/lib', $this->folder.'/app/vendor/acme/lib' );
		$this->folder	= (string) realpath( $this->folder );
	}

	protected function tearDown(): void
	{
		//  restore data of the actual installation
		InstalledVersions::reload( $this->installed );
		unlink( $this->folder.'/app/vendor/acme/lib' );
		foreach( ['app/vendor/acme', 'app/vendor', 'app', 'lib/demo', 'lib', 'lib-other', ''] as $path )
			rmdir( $this->folder.'/'.$path );
	}

	public function testMessagesOfLinkedPackageAreNotPublic(): void
	{
		self::assertTrue( $this->isPublic( 'lib/src/Client.php' ), 'not installed' );

		$this->install( 'app', 'app/vendor/acme/lib' );
		self::assertFalse( $this->isPublic( 'lib/src/Client.php' ) );
		self::assertTrue( $this->isPublic( 'app/src/Controller.php' ), 'application' );
		self::assertTrue( $this->isPublic( 'lib-other/Client.php' ), 'other folder with same prefix' );
	}

	public function testMessagesOfApplicationWithinPackageArePublic(): void
	{
		$this->install( 'lib/demo', 'app/vendor/acme/lib' );
		self::assertTrue( $this->isPublic( 'lib/demo/index.php' ) );
		self::assertFalse( $this->isPublic( 'lib/src/Client.php' ) );
	}

	public function testFoldersExcludedByOpenBasedirCauseNoWarning(): void
	{
		$source	= dirname( (string) ( new ReflectionClass( ExceptionOrigin::class ) )->getFileName(), 3 );
		$vendor	= dirname( (string) ( new ReflectionClass( ClassLoader::class ) )->getFileName(), 2 );
		//  the folder of the application is not allowed, only those of its code
		$code	= 'require '.var_export( $vendor.'/autoload.php', TRUE ).';'
			.'set_error_handler( static function( int $level, string $message ): bool {'
			.' if( 0 !== ( error_reporting() & $level ) ) echo $message; return TRUE; }, E_WARNING );'
			.'$e = new RuntimeException( "details", 404 );'
			.'( new ReflectionProperty( Exception::class, "file" ) )->setValue( $e, '.var_export( $vendor.'/acme/Client.php', TRUE ).' );'
			.'echo '.ExceptionOrigin::class.'::hasPublicMessage( $e ) ? "public" : "hidden";';
		$command	= [PHP_BINARY, '-d', 'open_basedir='.$source.PATH_SEPARATOR.$vendor, '-r', $code];
		exec( implode( ' ', array_map( escapeshellarg( ... ), $command ) ).' 2>&1', $output, $exitCode );
		self::assertSame( [0, 'hidden'], [$exitCode, implode( "\n", $output )] );
	}

	private function install( string $application, string $package ): void
	{
		$root	= [
			'pretty_version' => '1.0.0', 'version' => '1.0.0.0', 'reference' => NULL, 'type' => 'project',
			'install_path' => $this->folder.'/'.$application, 'aliases' => [],
		];
		InstalledVersions::reload( [
			'root'		=> $root + ['name' => 'acme/app', 'dev' => TRUE],
			'versions'	=> [
				'acme/app'		=> $root + ['dev_requirement' => FALSE],
				'acme/lib'		=> ['install_path' => $this->folder.'/'.$package, 'dev_requirement' => FALSE] + $root,
				'acme/virtual'	=> ['dev_requirement' => FALSE, 'provided' => ['1.0']],
			],
		] );
	}

	private function isPublic( string $file ): bool
	{
		$exception	= new RuntimeException( 'details', 404 );
		( new ReflectionProperty( Exception::class, 'file' ) )->setValue( $exception, $this->folder.'/'.$file );
		return ExceptionOrigin::hasPublicMessage( $exception );
	}
}
