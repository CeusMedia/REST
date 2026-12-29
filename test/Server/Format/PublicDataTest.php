<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\REST\Server\Format\PHP as PhpFormat;
use CeusMedia\REST\Server\Format\XML as XmlFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Formats based on serialize() must not send more than format JSON does. */
class PublicDataTest extends TestCase
{
	/** @return array<string,array{FormatInterface}> */
	public static function provideFormats(): array
	{
		return ['PHP' => [new PhpFormat()], 'XML' => [new XmlFormat()]];
	}

	#[DataProvider( 'provideFormats' )]
	public function testProtectedAndPrivatePropertiesAreNotSent( FormatInterface $format ): void
	{
		$user	= $this->createUser();
		foreach( [$user, ['users' => [$user]], (object) ['user' => $user]] as $content ){
			$output	= $format->transform( new HttpResponse(), $content );
			self::assertStringContainsString( 'Eve', $output );
			self::assertStringNotContainsString( 'secret', $output );
			self::assertStringNotContainsString( 'O:', $output );
		}
	}

	public function testDataEqualsFormatJson(): void
	{
		$content	= [
			'user'		=> $this->createUser(),
			'date'		=> new DateTimeImmutable( '2026-12-29T12:00:00+00:00' ),
			'list'		=> new ArrayObject( ['a', 'b'] ),
			'custom'	=> new class implements JsonSerializable {
				public string $hidden	= 'secret';

				/** @return array<string,bool> */
				public function jsonSerialize(): array
				{
					return ['shown' => TRUE];
				}
			},
			'values'	=> [1, 1.5, TRUE, NULL, 'text', []],
		];
		self::assertSame( json_decode( json_encode( $content, JSON_THROW_ON_ERROR ), TRUE ), $this->transform( $content ) );
	}

	public function testGetHookOfPropertyIsRespected(): void
	{
		$content	= new class {
			public string $token = 'secret' {
				get => str_repeat( '*', strlen( $this->token ) );
			}
		};
		self::assertSame( ['token' => '******'], $this->transform( $content ) );
	}

	public function testBinaryStringsAreKept(): void
	{
		self::assertSame( ["\xFF\x00"], $this->transform( ["\xFF\x00"] ) );
	}

	public function testCircularReferenceIsRejected(): void
	{
		$node	= new stdClass();
		$node->self	= $node;
		$this->expectException( RuntimeException::class );
		$this->transform( $node );
	}

	private function createUser(): object
	{
		return new class {
			public string $name	= 'Eve';
			protected string $passwordHash	= 'secret-hash';
			private string $apiKey	= 'secret-key';

			public function hasCredentials(): bool
			{
				return '' !== $this->passwordHash.$this->apiKey;
			}
		};
	}

	/** @param object|array<array-key,mixed> $content */
	private function transform( object|array $content ): mixed
	{
		return unserialize( ( new PhpFormat() )->transform( new HttpResponse(), $content ), ['allowed_classes' => FALSE] );
	}
}
