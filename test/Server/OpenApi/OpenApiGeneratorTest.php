<?php
declare(strict_types=1);

use CeusMedia\REST\Server\OpenApi\OpenApiGenerator;
use CeusMedia\Router\Route;
use PHPUnit\Framework\TestCase;

class OpenApiGeneratorTest extends TestCase
{
	public function testGeneratesDocumentedOperationsAndImplicitMethods(): void
	{
		$route	= new Route( '/users/:userId', 'GET' );
		$route->setMeta( [
			'openapi' => [
				'summary' => 'Get a user',
				'operationId' => 'getUser',
				'tags' => ['Users'],
				'responses' => [
					'200' => [
						'description' => 'The user',
						'content' => ['application/json' => ['schema' => ['type' => 'object']]],
					],
				],
			],
		] );

		$document	= OpenApiGenerator::generate(
			[$route],
			['title' => 'Users API', 'version' => '1.0.0'],
			[['url' => 'https://api.example.test']],
			['schemas' => ['User' => ['type' => 'object']]]
		);

		self::assertSame( '3.1.0', $document['openapi'] );
		self::assertSame( 'Users API', $document['info']['title'] );
		self::assertSame( 'https://api.example.test', $document['servers'][0]['url'] ?? NULL );
		$components	= $document['components'] ?? [];
		$schemas	= $components['schemas'] ?? [];
		self::assertIsArray( $schemas );
		self::assertSame( ['type' => 'object'], $schemas['User'] ?? NULL );
		/** @var array{parameters:list<array<string,mixed>>,summary:string,operationId:string} $getOperation */
		$getOperation	= $document['paths']['/users/{userId}']['get'];
		self::assertSame( [
			'name' => 'userId',
			'in' => 'path',
			'required' => TRUE,
			'schema' => ['type' => 'string'],
		], $getOperation['parameters'][0] );
		self::assertSame( 'Get a user', $getOperation['summary'] );
		self::assertSame( 'getUser', $getOperation['operationId'] );
		/** @var array{responses:array<int|string,array<string,mixed>>} $headOperation */
		$headOperation	= $document['paths']['/users/{userId}']['head'];
		self::assertArrayNotHasKey( 'operationId', $headOperation );
		$response	= $headOperation['responses'][200] ?? [];
		self::assertArrayNotHasKey( 'content', $response );
		/** @var array{responses:array<int|string,array<string,mixed>>} $optionsOperation */
		$optionsOperation	= $document['paths']['/users/{userId}']['options'];
		self::assertArrayHasKey( '204', $optionsOperation['responses'] );
	}

	public function testExpandsOptionalTrailingPathSegments(): void
	{
		$route	= new Route( '/archive/(:year)', 'GET' );
		$document	= OpenApiGenerator::generate( [$route], ['title' => 'Archive API', 'version' => '1'] );

		self::assertArrayHasKey( '/archive', $document['paths'] );
		self::assertArrayHasKey( '/archive/{year}', $document['paths'] );
		/** @var array{parameters:list<array{name:string}>} $operation */
		$operation	= $document['paths']['/archive/{year}']['get'];
		self::assertSame( 'year', $operation['parameters'][0]['name'] );
	}

	public function testWildcardMethodsExpandWithoutCli(): void
	{
		$route	= new Route( '/any', '*' );
		$route->supportedMethods	= ['CLI', 'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];
		$document	= OpenApiGenerator::generate( [$route], ['title' => 'Wildcard API', 'version' => '1'] );

		self::assertSame(
			['get', 'head', 'post', 'put', 'patch', 'delete', 'options'],
			array_keys( $document['paths']['/any'] )
		);
	}

	public function testRequiresOpenApiInfoTitleAndVersion(): void
	{
		$this->expectException( InvalidArgumentException::class );
		OpenApiGenerator::generate( [], ['title' => 'Missing version'] );
	}

	public function testRejectsDuplicatePathAndMethodOperations(): void
	{
		$this->expectException( LogicException::class );
		OpenApiGenerator::generate(
			[new Route( '/users/:id', 'GET' ), new Route( '/users/:userId', 'GET' )],
			['title' => 'Users API', 'version' => '1']
		);
	}

	public function testRejectsDuplicateOperationIds(): void
	{
		$this->expectException( LogicException::class );
		OpenApiGenerator::generate(
			[
				(new Route( '/users', 'GET' ))->setMeta( ['openapi' => ['operationId' => 'users']] ),
				(new Route( '/groups', 'GET' ))->setMeta( ['openapi' => ['operationId' => 'users']] ),
			],
			['title' => 'API', 'version' => '1']
		);
	}
}