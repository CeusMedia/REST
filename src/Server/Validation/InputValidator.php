<?php
declare(strict_types=1);

/**
 *	...
 *
 *	Copyright (c) 2007-2023 Christian Würker (ceusmedia.de)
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
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
namespace CeusMedia\REST\Server\Validation;

use InvalidArgumentException;
use LogicException;

/**
 *	Validates input fields against a small set of common, declarative rules.
 *	@phpstan-type InputType 'string'|'integer'|'number'|'boolean'|'array'|'email'
 */
class InputValidator
{
	protected const array RULES	= ['required', 'type', 'min', 'max', 'values'];
	protected const array TYPES	= ['string', 'integer', 'number', 'boolean', 'array', 'email'];

	/**
	 *	Validates decoded user input. Input values are heterogeneous by design and narrowed by each field's rules.
	 *	@param	array<string,mixed>					$input
	 *	@param	array<string,array<string,mixed>>	$rules
	 *	@return	array<string,list<string>>
	 *	@throws	InvalidArgumentException	If the rule configuration is invalid.
	 */
	public static function validate( array $input, array $rules ): array
	{
		$errors	= [];
		foreach( $rules as $field => $fieldRules ){
			self::validateRuleConfiguration( $field, $fieldRules );
			/** @var array{required?:bool,type?:'string'|'integer'|'number'|'boolean'|'array'|'email',min?:int|float,max?:int|float,values?:list<scalar>} $fieldRules */
			$present	= array_key_exists( $field, $input );
			$value		= $input[$field] ?? NULL;
			if( TRUE === ( $fieldRules['required'] ?? FALSE )
				&& ( !$present || NULL === $value
					|| ( is_string( $value ) && '' === trim( $value ) )
					|| ( is_array( $value ) && [] === $value ) ) ){
				$errors[$field][]	= 'This field is required.';
				continue;
			}
			if( !$present || NULL === $value )
				continue;

			$type	= $fieldRules['type'] ?? NULL;
			if( is_string( $type ) && !self::matchesType( $value, $type ) ){
				$errors[$field][]	= self::getTypeErrorMessage( $type );
				continue;
			}
			if( isset( $fieldRules['values'] ) && !in_array( $value, $fieldRules['values'], TRUE ) )
				$errors[$field][]	= 'Must be one of the allowed values.';

			if( array_key_exists( 'min', $fieldRules ) || array_key_exists( 'max', $fieldRules ) ){
				$measure	= self::getMeasure( $value );
				if( array_key_exists( 'min', $fieldRules ) && $measure < $fieldRules['min'] )
					$errors[$field][]	= 'Must be at least '.$fieldRules['min'].'.';
				if( array_key_exists( 'max', $fieldRules ) && $measure > $fieldRules['max'] )
					$errors[$field][]	= 'Must be at most '.$fieldRules['max'].'.';
			}
		}
		/** @var array<string,list<string>> $errors */
		return $errors;
	}

	/**
	 *	@param	string				$field
	 *	@param	array<string,mixed>	$fieldRules
	 *	@return	void
	 *	@throws	InvalidArgumentException
	 */
	protected static function validateRuleConfiguration( string $field, array $fieldRules ): void
	{
		if( '' === trim( $field ) )
			throw new InvalidArgumentException( 'Validation field names must not be empty' );
		foreach( array_keys( $fieldRules ) as $rule )
			if( !in_array( $rule, self::RULES, TRUE ) )
				throw new InvalidArgumentException( 'Unknown validation rule "'.$rule.'" for field "'.$field.'"' );

		if( array_key_exists( 'required', $fieldRules ) && !is_bool( $fieldRules['required'] ) )
			throw new InvalidArgumentException( 'Validation rule "required" must be a boolean' );
		$type	= $fieldRules['type'] ?? NULL;
		if( array_key_exists( 'type', $fieldRules )
			&& ( !is_string( $type ) || !in_array( $type, self::TYPES, TRUE ) ) )
			throw new InvalidArgumentException( 'Unknown validation type for field "'.$field.'"' );

		foreach( ['min', 'max'] as $limit )
			if( array_key_exists( $limit, $fieldRules ) ){
				$value	= $fieldRules[$limit];
				if( !is_int( $value ) && !is_float( $value ) )
					throw new InvalidArgumentException( 'Validation rule "'.$limit.'" must be numeric' );
				if( is_float( $value ) && !is_finite( $value ) )
					throw new InvalidArgumentException( 'Validation rule "'.$limit.'" must be finite' );
			}

		if( array_key_exists( 'values', $fieldRules ) ){
			$values	= $fieldRules['values'];
			if( !is_array( $values ) || !array_is_list( $values ) )
				throw new InvalidArgumentException( 'Validation rule "values" must be a list' );
			foreach( $values as $value )
				if( !is_scalar( $value ) )
					throw new InvalidArgumentException( 'Allowed validation values must be scalar' );
		}

		if( array_key_exists( 'min', $fieldRules ) && array_key_exists( 'max', $fieldRules ) ){
			/** @var int|float $min */
			$min	= $fieldRules['min'];
			/** @var int|float $max */
			$max	= $fieldRules['max'];
			if( $min > $max )
				throw new InvalidArgumentException( 'Validation rule "min" cannot exceed "max"' );
		}

		if( array_key_exists( 'min', $fieldRules ) || array_key_exists( 'max', $fieldRules ) ){
			if( !in_array( $type, ['string', 'integer', 'number', 'array', 'email'], TRUE ) )
				throw new InvalidArgumentException( 'Validation rules "min" and "max" require a measurable type' );
			if( in_array( $type, ['string', 'array', 'email'], TRUE ) )
				foreach( ['min', 'max'] as $limit )
					if( array_key_exists( $limit, $fieldRules )
						&& ( !is_int( $fieldRules[$limit] ) || $fieldRules[$limit] < 0 ) )
						throw new InvalidArgumentException( 'Length validation limits must be non-negative integers' );
		}
	}

	/**
	 *	@param	InputType	$type
	 */
	protected static function matchesType( mixed $value, string $type ): bool
	{
		return match( $type ){
			'string' => is_string( $value ),
			'integer' => is_int( $value ),
			'number' => is_int( $value ) || is_float( $value ),
			'boolean' => is_bool( $value ),
			'array' => is_array( $value ),
			'email' => is_string( $value ) && FALSE !== filter_var( $value, FILTER_VALIDATE_EMAIL ),
		};
	}

	/**
	 *	@param	InputType	$type
	 */
	protected static function getTypeErrorMessage( string $type ): string
	{
		return match( $type ){
			'string' => 'Must be a string.',
			'integer' => 'Must be an integer.',
			'number' => 'Must be a number.',
			'boolean' => 'Must be a boolean.',
			'array' => 'Must be an array.',
			'email' => 'Must be a valid email address.',
		};
	}

	protected static function getMeasure( mixed $value ): int|float
	{
		if( is_string( $value ) )
			return self::getStringLength( $value );
		if( is_int( $value ) || is_float( $value ) )
			return $value;
		if( is_array( $value ) )
			return count( $value );
		throw new LogicException( 'Validation limits require a string, number, or array value' );
	}

	protected static function getStringLength( string $value ): int
	{
		$length	= preg_match_all( '/./us', $value );
		return FALSE === $length ? strlen( $value ) : $length;
	}
}