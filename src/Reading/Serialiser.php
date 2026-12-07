<?php
/**
 * Writing read values back.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception's message is for a log or the code that catches it, never printed as HTML.

/**
 * A value as PDF syntax: what was read comes out as it went in, so a
 * page written back with one entry changed differs from the original in
 * that entry and nowhere else.
 *
 * @since 1.6.0
 */
final class Serialiser {

	/**
	 * A value as PDF syntax.
	 *
	 * @since 1.6.0
	 *
	 * @param mixed $value A Name, Reference, Text, Token, Dictionary, list,
	 *                     or a PHP int, float, bool or null.
	 *
	 * @return string
	 *
	 * @throws \InvalidArgumentException For anything else -- a Stream
	 *                                   cannot be written inside another object.
	 */
	public static function write( mixed $value ): string {
		return match ( true ) {
			$value instanceof Name       => '/' . $value->value,
			$value instanceof Reference  => $value->number . ' ' . $value->generation . ' R',
			$value instanceof Text       => $value->raw,
			$value instanceof Token      => $value->raw,
			$value instanceof Dictionary => self::dictionary( $value ),
			is_array( $value )           => '[' . implode( ' ', array_map( self::write( ... ), $value ) ) . ']',
			is_int( $value )             => (string) $value,
			is_float( $value )           => self::number( $value ),
			is_bool( $value )            => $value ? 'true' : 'false',
			null === $value              => 'null',
			default                      => throw new \InvalidArgumentException( 'Cannot write a ' . get_debug_type( $value ) . ' into a PDF object.' ),
		};
	}

	/**
	 * A number in the fewest digits, never in exponent form.
	 *
	 * @since 1.6.0
	 *
	 * @param float $value The number.
	 *
	 * @return string
	 */
	public static function number( float $value ): string {
		if ( ! is_finite( $value ) ) {
			return '0';
		}

		$text = rtrim( rtrim( sprintf( '%.4F', $value ), '0' ), '.' );

		return '-0' === $text || '' === $text ? '0' : $text;
	}

	/**
	 * A dictionary.
	 *
	 * @param Dictionary $dictionary The dictionary.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function dictionary( Dictionary $dictionary ): string {
		$out = '<<';

		foreach ( $dictionary->entries as $key => $value ) {
			$out .= '/' . $key . ' ' . self::write( $value ) . ' ';
		}

		return rtrim( $out ) . '>>';
	}
}
