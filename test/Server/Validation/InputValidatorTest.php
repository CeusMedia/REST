<?php
declare(strict_types=1);

use CeusMedia\REST\Server\Validation\InputValidator;
use PHPUnit\Framework\TestCase;

class InputValidatorTest extends TestCase
{
	public function testAcceptsValidInput(): void
	{
		self::assertSame( [], InputValidator::validate(
			['name' => 'Alice', 'email' => 'alice@example.test', 'age' => 28, 'roles' => ['reader']],
			[
				'name' => ['required' => TRUE, 'type' => 'string', 'min' => 2, 'max' => 80],
				'email' => ['required' => TRUE, 'type' => 'email'],
				'age' => ['type' => 'integer', 'min' => 18, 'max' => 120],
				'roles' => ['type' => 'array', 'min' => 1],
			]
		) );
	}

	public function testReturnsConsistentFieldErrors(): void
	{
		$errors = InputValidator::validate(
			['name' => ' ', 'email' => 'not-an-email', 'age' => 17, 'role' => 'guest'],
			[
				'name' => ['required' => TRUE, 'type' => 'string'],
				'email' => ['type' => 'email'],
				'age' => ['type' => 'integer', 'min' => 18],
				'role' => ['values' => ['admin', 'member']],
			]
		);

		self::assertSame( [
			'name' => ['This field is required.'],
			'email' => ['Must be a valid email address.'],
			'age' => ['Must be at least 18.'],
			'role' => ['Must be one of the allowed values.'],
		], $errors );
	}

	public function testOptionalMissingAndNullFieldsAreAccepted(): void
	{
		self::assertSame( [], InputValidator::validate( ['nickname' => NULL], ['name' => ['type' => 'string'], 'nickname' => ['type' => 'string']] ) );
	}

	public function testRequiredRejectsNullWhitespaceAndEmptyArrays(): void
	{
		self::assertSame( [
			'name' => ['This field is required.'],
			'options' => ['This field is required.'],
		], InputValidator::validate(
			['name' => NULL, 'options' => []],
			[
				'name' => ['required' => TRUE, 'type' => 'string'],
				'options' => ['required' => TRUE, 'type' => 'array'],
			]
		) );
	}

	public function testStringLimitsCountUnicodeCharacters(): void
	{
		self::assertSame( [], InputValidator::validate( ['label' => 'é猫'], ['label' => ['type' => 'string', 'min' => 2, 'max' => 2]] ) );
	}

	public function testRequiredRejectsNullAndWhitespace(): void
	{
		self::assertSame(
			['name' => ['This field is required.']],
			InputValidator::validate( ['name' => " \t"], ['name' => ['required' => TRUE, 'type' => 'string']] )
		);
	}

	public function testRejectsUnknownRuleConfiguration(): void
	{
		$this->expectException( InvalidArgumentException::class );
		InputValidator::validate( [], ['name' => ['format' => 'slug']] );
	}

	public function testRejectsNullValidationType(): void
	{
		$this->expectException( InvalidArgumentException::class );
		InputValidator::validate( [], ['name' => ['type' => NULL]] );
	}

	public function testAllowedValuesUseStrictComparison(): void
	{
		self::assertSame(
			['id' => ['Must be one of the allowed values.']],
			InputValidator::validate( ['id' => '1'], ['id' => ['values' => [1]]] )
		);
	}
}