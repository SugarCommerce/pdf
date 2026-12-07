<?php
/**
 * The stamp's text: which font, how wide, how written.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Traits\Stamper;

use SugarCommerce\Pdf\Fonts\FontSubset;
use SugarCommerce\Pdf\Models\Font;
use SugarCommerce\Pdf\Models\FontFamily;
use SugarCommerce\Pdf\Stamping\Stamp;
use SugarCommerce\Pdf\Traits\Document\Encoding;

/**
 * Helvetica when Windows-1252 has every character -- nothing embedded,
 * a few hundred bytes added -- and otherwise a subset of the family's
 * regular face (Noto Sans unless told), which has Greek, Cyrillic and
 * every Latin letter. Text that face cannot print either goes back to
 * Helvetica, losing its accents or becoming `?`, as the documents this
 * library writes do.
 *
 * Part of {@see \SugarCommerce\Pdf\Stamping\Stamper}: only the class uses it.
 *
 * @since 1.6.0
 */
trait Lettering {

	use Encoding;

	/**
	 * Characters already transcoded, for Encoding.
	 *
	 * @var array<string, string>
	 */
	private static array $transcoded = array();

	/**
	 * Choose the font and prepare the text.
	 *
	 * @param Stamp $stamp The stamp.
	 *
	 * @return array{font: FontSubset|null, name: string, exact: bool, text: string}
	 *         The subset, or null for Helvetica; the font's name; whether
	 *         the text is exactly as given; the text, as Windows-1252 bytes
	 *         for Helvetica and UTF-8 for a subset.
	 * @since 1.0.0
	 */
	private static function lettering( Stamp $stamp ): array {
		$text  = class_exists( \Normalizer::class ) ? (string) \Normalizer::normalize( $stamp->text, \Normalizer::FORM_C ) : $stamp->text;
		$codes = array_map( static fn( string $character ): int => mb_ord( $character, 'UTF-8' ), mb_str_split( $text, 1, 'UTF-8' ) );
		$plain = array(
			'font' => null,
			'name' => Font::Helvetica->value,
			'exact' => true,
			'text' => self::winansi( $text ),
		);

		if ( array() === array_filter( $codes, static fn( int $code ): bool => ! self::printable( $code ) ) ) {
			return $plain;
		}

		try {
			$face = ( $stamp->family ?? FontFamily::noto_sans() )->regular;
		} catch ( \InvalidArgumentException ) {
			$face = null;
		}

		// A script that has to be shaped or set right to left would come
		// out wrong a letter at a time, whatever the font.
		$shaped = array_filter( $codes, static fn( int $code ): bool => ( $code >= 0x0590 && $code <= 0x08FF ) || ( $code >= 0x0900 && $code <= 0x0DFF ) || ( $code >= 0xFB1D && $code <= 0xFEFE ) );

		if ( null === $face || array() !== $shaped || ! $face->covers( $text ) ) {
			return array( 'exact' => false ) + $plain;
		}

		$subset = new FontSubset( $face );

		// Every glyph the stamp can be drawn with, before the font is
		// written: the line, and the ellipsis a narrow page shortens it to.
		$subset->encode( $text . ( $face->covers( '…' ) ? '…' : '...' ) );

		return array(
			'font'  => $subset,
			'name'  => $subset->base_font(),
			'exact' => true,
			'text'  => $text,
		);
	}

	/**
	 * Whether Helvetica prints a character as itself.
	 *
	 * @param int $code A code point.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function printable( int $code ): bool {
		return ( $code >= 0x20 && $code < 0x7F )
			|| ( $code >= 0xA0 && $code <= 0xFF )
			|| isset( self::WINDOWS_1252[ $code ] );
	}

	/**
	 * How wide text is.
	 *
	 * @param array{font: FontSubset|null, name: string, exact: bool, text: string} $lettering What lettering() chose.
	 * @param string                                                                $text      The text, as lettering() prepared it.
	 * @param float                                                                 $size      The size in points.
	 *
	 * @return float Points.
	 * @since 1.0.0
	 */
	private static function measure( array $lettering, string $text, float $size ): float {
		return null === $lettering['font']
			? Font::Helvetica->width_of( $text, $size )
			: $lettering['font']->font->width_of( $text, $size );
	}

	/**
	 * Text cut to a width, with an ellipsis.
	 *
	 * @param array{font: FontSubset|null, name: string, exact: bool, text: string} $lettering What lettering() chose.
	 * @param string                                                                $text      The text.
	 * @param float                                                                 $width     The width it has.
	 * @param float                                                                 $size      The size in points.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function shorten( array $lettering, string $text, float $width, float $size ): string {
		if ( null === $lettering['font'] ) {
			// Bytes, measured as they are drawn.
			$bytes = '';

			foreach ( str_split( $text ) as $byte ) {
				if ( Font::Helvetica->width_of( $bytes . $byte . '...', $size ) > $width ) {
					break;
				}

				$bytes .= $byte;
			}

			return rtrim( $bytes ) . '...';
		}

		$face     = $lettering['font']->font;
		$ellipsis = $face->covers( '…' ) ? '…' : '...';
		$kept     = '';

		foreach ( mb_str_split( $text, 1, 'UTF-8' ) as $character ) {
			if ( $face->width_of( $kept . $character . $ellipsis, $size ) > $width ) {
				break;
			}

			$kept .= $character;
		}

		return rtrim( $kept ) . $ellipsis;
	}

	/**
	 * Text as the operand of `Tj`.
	 *
	 * @param array{font: FontSubset|null, name: string, exact: bool, text: string} $lettering What lettering() chose.
	 * @param string                                                                $text      The text.
	 *
	 * @return string `(…)` or `<…>`.
	 * @since 1.0.0
	 */
	private static function shown( array $lettering, string $text ): string {
		if ( null === $lettering['font'] ) {
			return '(' . str_replace( array( '\\', '(', ')', "\r" ), array( '\\\\', '\\(', '\\)', '\\r' ), $text ) . ')';
		}

		return '<' . $lettering['font']->encode( $text ) . '>';
	}

	/**
	 * Text as a person reads it, for the result.
	 *
	 * @param array{font: FontSubset|null, name: string, exact: bool, text: string} $lettering What lettering() chose.
	 * @param string                                                                $text      The text.
	 *
	 * @return string UTF-8.
	 * @since 1.0.0
	 */
	private static function readable( array $lettering, string $text ): string {
		return null === $lettering['font'] ? (string) mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' ) : $text;
	}
}
