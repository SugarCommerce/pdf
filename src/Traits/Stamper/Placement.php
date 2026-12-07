<?php
/**
 * Where on each page the stamp goes, and what the page is given to draw it.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Traits\Stamper;

use SugarCommerce\Pdf\Fonts\FontSubset;
use SugarCommerce\Pdf\Models\Align;
use SugarCommerce\Pdf\Reading\Dictionary;
use SugarCommerce\Pdf\Reading\Reader;
use SugarCommerce\Pdf\Reading\Reference;
use SugarCommerce\Pdf\Reading\Stream;
use SugarCommerce\Pdf\Reading\Token;
use SugarCommerce\Pdf\Stamping\Stamp;

/**
 * The page as it is shown -- its CropBox inside its MediaBox, turned by
 * its `/Rotate` -- is the frame the stamp is placed in, and one matrix
 * takes that frame back to the page's own coordinates. A page's resources,
 * its own or inherited, are copied onto it with a font and a transparency
 * added under names nothing on the page already uses.
 *
 * Part of {@see \SugarCommerce\Pdf\Stamping\Stamper}: only the class uses it.
 *
 * @since 1.6.0
 */
trait Placement {

	/**
	 * US Letter, for a page with no MediaBox anywhere above it.
	 *
	 * @since 1.6.0
	 */
	private const array DEFAULT_BOX = array( 0.0, 0.0, 612.0, 792.0 );

	/**
	 * A page's box and turn.
	 *
	 * @param Reader               $reader    The file.
	 * @param array<string, mixed> $inherited The page's own and inherited
	 *                                        MediaBox, CropBox and Rotate.
	 *
	 * @return array{box: list<float>, rotate: int} The visible box as
	 *         x0, y0, x1, y1, and the turn: 0, 90, 180 or 270.
	 * @since 1.0.0
	 */
	private static function geometry( Reader $reader, array $inherited ): array {
		$media = self::rectangle( $reader, $inherited['MediaBox'] ?? null ) ?? self::DEFAULT_BOX;
		$crop  = self::rectangle( $reader, $inherited['CropBox'] ?? null ) ?? $media;

		// The CropBox is clipped to the MediaBox (§14.11.2).
		$box = array( max( $media[0], $crop[0] ), max( $media[1], $crop[1] ), min( $media[2], $crop[2] ), min( $media[3], $crop[3] ) );

		if ( $box[2] - $box[0] < 1 || $box[3] - $box[1] < 1 ) {
			$box = $media;
		}

		$rotate = $reader->resolve( $inherited['Rotate'] ?? null );
		$rotate = $rotate instanceof Token ? (int) round( $rotate->number() ) : 0;
		$rotate = ( ( $rotate % 360 ) + 360 ) % 360;

		return array(
			'box'    => $box,
			'rotate' => 0 === $rotate % 90 ? $rotate : 0,
		);
	}

	/**
	 * A rectangle, its corners in order.
	 *
	 * @param Reader $reader The file.
	 * @param mixed  $value  `[x0 y0 x1 y1]`, perhaps a reference.
	 *
	 * @return list<float>|null Null when it is not a rectangle.
	 * @since 1.0.0
	 */
	private static function rectangle( Reader $reader, mixed $value ): ?array {
		$value = $reader->resolve( $value );

		if ( ! is_array( $value ) || 4 !== count( $value ) ) {
			return null;
		}

		$numbers = array();

		foreach ( $value as $corner ) {
			$corner = $reader->resolve( $corner );

			if ( ! $corner instanceof Token || ! $corner->is_number() ) {
				return null;
			}

			$numbers[] = $corner->number();
		}

		[ $x0, $y0, $x1, $y1 ] = $numbers;

		return array( min( $x0, $x1 ), min( $y0, $y1 ), max( $x0, $x1 ), max( $y0, $y1 ) );
	}

	/**
	 * The matrix from the shown page to the page's own space, and the
	 * shown page's width and height.
	 *
	 * Turned clockwise by `/Rotate`, a point at (u, v) on the page as it
	 * is shown is, for 90: (x1 - v, y0 + u); for 180: (x1 - u, y1 - v);
	 * for 270: (x0 + v, y1 - u).
	 *
	 * @param list<float> $box    The visible box.
	 * @param int         $rotate The turn.
	 *
	 * @return array{0: list<float>, 1: float, 2: float}
	 * @since 1.0.0
	 */
	private static function frame( array $box, int $rotate ): array {
		[ $x0, $y0, $x1, $y1 ] = $box;

		$width  = $x1 - $x0;
		$height = $y1 - $y0;

		return match ( $rotate ) {
			90      => array( array( 0.0, 1.0, -1.0, 0.0, $x1, $y0 ), $height, $width ),
			180     => array( array( -1.0, 0.0, 0.0, -1.0, $x1, $y1 ), $width, $height ),
			270     => array( array( 0.0, -1.0, 1.0, 0.0, $x0, $y1 ), $height, $width ),
			default => array( array( 1.0, 0.0, 0.0, 1.0, $x0, $y0 ), $width, $height ),
		};
	}

	/**
	 * The stamp's drawing for one shape of page.
	 *
	 * Closes the save made before the page's own drawing, then draws in a
	 * state of its own.
	 *
	 * @param array{font: FontSubset|null, name: string, exact: bool, text: string} $lettering What lettering() chose.
	 * @param Stamp                                                                 $stamp     The stamp.
	 * @param array{box: list<float>, rotate: int}                                  $geometry  The page's box and turn.
	 * @param string                                                                $font_name The font's name in the page's resources.
	 * @param string                                                                $gs_name   The transparency's.
	 *
	 * @return array{0: string, 1: string} The content stream, and the text as drawn.
	 * @since 1.0.0
	 */
	private static function drawing( array $lettering, Stamp $stamp, array $geometry, string $font_name, string $gs_name ): array {
		[ $matrix, $width, $height ] = self::frame( $geometry['box'], $geometry['rotate'] );

		$margin = min( $stamp->margin, $width / 4, $height / 4 );
		$room   = max( 1.0, $width - 2 * $margin );
		$size   = $stamp->size;
		$text   = $lettering['text'];
		$wide   = self::measure( $lettering, $text, $size );

		// Smaller before shorter: the whole name at 6pt is worth more than
		// half of it at 8.
		if ( $wide > $room ) {
			$size = max( Stamp::MIN_SIZE, $size * $room / $wide );
			$wide = self::measure( $lettering, $text, $size );
		}

		if ( $wide > $room ) {
			$text = self::shorten( $lettering, $text, $room, $size );
			$wide = self::measure( $lettering, $text, $size );
		}

		$x = match ( $stamp->position->align() ) {
			Align::Left   => $margin,
			Align::Right  => $width - $margin - $wide,
			Align::Center => ( $width - $wide ) / 2,
		};

		// The baseline: the margin above the bottom edge, or the cap
		// height below the top one.
		$y = $stamp->position->is_top() ? $height - $margin - $size * 0.72 : $margin + $size * 0.22;

		$content = "\nQ\nq\n"
			. implode( ' ', array_map( self::figure( ... ), $matrix ) ) . " cm\n"
			. '/' . $gs_name . " gs\n"
			. "BT\n"
			. '/' . $font_name . ' ' . self::figure( $size ) . " Tf\n"
			. $stamp->colour()->operands() . " rg\n"
			. self::figure( $x ) . ' ' . self::figure( $y ) . " Td\n"
			. self::shown( $lettering, $text ) . " Tj\n"
			. "ET\nQ\n";

		return array( $content, self::readable( $lettering, $text ) );
	}

	/**
	 * A page's resources, with its fonts and graphics states read out.
	 *
	 * @param Reader $reader The file.
	 * @param mixed  $value  `/Resources`, the page's own or inherited.
	 *
	 * @return array{base: Dictionary, Font: Dictionary, ExtGState: Dictionary}
	 * @since 1.0.0
	 */
	private static function resources( Reader $reader, mixed $value ): array {
		$base  = $reader->resolve( $value );
		$base  = $base instanceof Dictionary ? $base : new Dictionary();
		$fonts = $reader->resolve( $base->get( 'Font' ) );
		$state = $reader->resolve( $base->get( 'ExtGState' ) );

		return array(
			'base'      => $base,
			'Font'      => $fonts instanceof Dictionary ? $fonts : new Dictionary(),
			'ExtGState' => $state instanceof Dictionary ? $state : new Dictionary(),
		);
	}

	/**
	 * A name nothing in a resource dictionary already uses.
	 *
	 * @param Dictionary $dictionary The page's fonts, or its graphics states.
	 * @param string     $name       The name wanted.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function free_name( Dictionary $dictionary, string $name ): string {
		$free = $name;

		for ( $number = 1; $dictionary->has( $free ); $number++ ) {
			$free = $name . $number;
		}

		return $free;
	}

	/**
	 * A page's resources with the stamp's added: written onto the page, so
	 * a dictionary shared with other pages is left as it was.
	 *
	 * @param array{base: Dictionary, Font: Dictionary, ExtGState: Dictionary} $resources What the page has.
	 * @param string                                                          $font_name The font's name.
	 * @param Reference                                                       $font      The font.
	 * @param string                                                          $gs_name   The transparency's name.
	 * @param Reference                                                       $state     The transparency.
	 *
	 * @return Dictionary
	 * @since 1.0.0
	 */
	private static function merged( array $resources, string $font_name, Reference $font, string $gs_name, Reference $state ): Dictionary {
		return $resources['base']
			->with( 'Font', $resources['Font']->with( $font_name, $font ) )
			->with( 'ExtGState', $resources['ExtGState']->with( $gs_name, $state ) );
	}

	/**
	 * A page's content streams, as a list of references.
	 *
	 * @param Reader $reader   The file.
	 * @param mixed  $contents `/Contents`: a stream, an array of them, a
	 *                         reference to an array, or nothing.
	 *
	 * @return list<mixed>
	 * @since 1.0.0
	 */
	private static function contents( Reader $reader, mixed $contents ): array {
		if ( $contents instanceof Reference ) {
			$target = $reader->object( $contents->number );

			if ( $target instanceof Stream ) {
				return array( $contents );
			}

			$contents = $target;
		}

		if ( ! is_array( $contents ) ) {
			return array();
		}

		return array_values( array_filter( $contents, static fn( $item ): bool => $item instanceof Reference ) );
	}
}
