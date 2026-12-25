<?php
/**
 * Address labels template.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Templates;

use SugarCommerce\Pdf\Document;
use SugarCommerce\Pdf\Models\Align;
use SugarCommerce\Pdf\Models\Color;
use SugarCommerce\Pdf\Models\Font;
use SugarCommerce\Pdf\Models\Templates\AddressLabel;
use SugarCommerce\Pdf\Models\Templates\LabelSheet;

/**
 * Addresses to stick on parcels, on sheets of labels or one at a time from
 * a label printer.
 *
 * An address is as large as its label allows, and a long one gets smaller
 * and then wraps. It is never cut short: a parcel with half an address
 * does not arrive. The sender's own address goes along the top, small, so
 * that nobody delivers it there.
 *
 * It is printed at its real size. Printing it "to fit" in the print dialog
 * moves every label off its place on the sheet.
 *
 * @since 1.0.0
 */
final readonly class AddressLabels {

	/**
	 * The largest and the smallest an address is set.
	 */
	private const float LARGEST  = 22.0;
	private const float SMALLEST = 5.0;

	/**
	 * How many times larger wrapping has to make an address to be worth it.
	 */
	private const float LARGER = 1.3;

	/**
	 * How much of a label's shorter side is left clear round its edge.
	 */
	private const float CLEAR = 0.09;

	/**
	 * Describe the labels.
	 *
	 * @since 1.0.0
	 *
	 * @param list<AddressLabel> $labels What to print, in order.
	 * @param LabelSheet         $sheet  What on.
	 * @param string             $from   The sender's address on one line, or '' for none.
	 */
	public function __construct(
		public array $labels,
		public LabelSheet $sheet,
		public string $from = '',
	) {}

	/**
	 * Lay them out.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $archival Write it as PDF/A-3b: see {@see Document::archival()}.
	 *
	 * @return Document
	 */
	public function render( bool $archival = false ): Document {
		$pdf = new Document( $this->sheet->page(), margin: 0.0 );

		if ( $archival ) {
			$pdf->archival();
		}

		foreach ( array_values( $this->labels ) as $at => $label ) {
			$place = $at % $this->sheet->count();

			if ( $at > 0 && 0 === $place ) {
				$pdf->page_break();
			}

			$this->draw( $pdf, $label, ...$this->sheet->place( $place ) );
		}

		return $pdf;
	}

	/**
	 * One label.
	 *
	 * @param Document     $pdf   Target.
	 * @param AddressLabel $label What it says.
	 * @param float        $left  Its left edge.
	 * @param float        $top   Its top edge.
	 *
	 * @return void
	 */
	private function draw( Document $pdf, AddressLabel $label, float $left, float $top ): void {
		[ $width, $height ] = $this->sheet->label();

		$clear = max( 8.0, min( $width, $height ) * self::CLEAR );
		$x     = $left + $clear;
		$wide  = $width - 2 * $clear;
		$foot  = $top - $height + $clear;
		$under = $this->head( $pdf, $label->reference, $x, $top - $clear, $wide, $height );

		[ $size, $lines ] = $this->fitted( $pdf, $label->lines, $wide, $under - $foot );

		$step = $size * 1.25;
		$y    = $under - ( $under - $foot - count( $lines ) * $step ) / 2;

		foreach ( $lines as [ $line, $font ] ) {
			$pdf->text_at( $line, $x, $y - $pdf->ascender( $size, $font ), $size, $font, Color::grey( 0 ) );
			$y -= $step;
		}
	}

	/**
	 * Along the top: the sender, and which parcel it is.
	 *
	 * @param Document $pdf       Target.
	 * @param string   $reference Which parcel.
	 * @param float    $x         Left edge.
	 * @param float    $top       Top edge.
	 * @param float    $wide      Room across.
	 * @param float    $height    The whole label's height.
	 *
	 * @return float Where the address may start.
	 */
	private function head( Document $pdf, string $reference, float $x, float $top, float $wide, float $height ): float {
		$size = max( 5.0, min( 8.0, $height * 0.045 ) );
		$grey = Color::grey( 80 );
		$mark = '' !== $reference ? $pdf->width( $reference, $size, Font::HelveticaBold ) + 6 : 0.0;
		$from = '' !== $this->from ? $pdf->lines( $this->from, $wide - $mark, $size ) : array();
		$rows = max( count( $from ), '' !== $reference ? 1 : 0 );

		if ( 0 === $rows ) {
			return $top;
		}

		$y = $top - $pdf->ascender( $size );

		if ( '' !== $reference ) {
			$pdf->text_at( $reference, $x, $y, $size, Font::HelveticaBold, $grey, Align::Right, $wide );
		}

		foreach ( $from as $line ) {
			$pdf->text_at( $line, $x, $y, $size, Font::Helvetica, $grey );
			$y -= $size * 1.2;
		}

		return $top - $rows * $size * 1.2 - $size * 0.6;
	}

	/**
	 * The size an address is set at, and its lines at that size.
	 *
	 * Each line whole, unless wrapping the long ones makes the address
	 * clearly larger, as it does on a tall label. A size that would break
	 * a word in two, a long surname or town, is passed over.
	 *
	 * @param Document     $pdf   Target.
	 * @param list<string> $lines The address.
	 * @param float        $wide  Room across.
	 * @param float        $tall  Room down.
	 *
	 * @return array{0: float, 1: list<array{0: string, 1: Font}>}
	 */
	private function fitted( Document $pdf, array $lines, float $wide, float $tall ): array {
		$lines   = array_values( array_filter( array_map( 'trim', $lines ), static fn( string $line ): bool => '' !== $line ) );
		$wrapped = null;

		for ( $size = self::LARGEST; $size >= self::SMALLEST; $size -= 0.5 ) {
			$set = $this->set( $pdf, $lines, $wide, $size );

			if ( count( $set ) * $size * 1.25 > $tall || $this->breaks_a_word( $pdf, $lines, $wide, $size ) ) {
				continue;
			}

			$wrapped ??= array( $size, $set );

			if ( $size * self::LARGER < $wrapped[0] ) {
				break;
			}

			if ( count( $set ) === count( $lines ) ) {
				return array( $size, $set );
			}
		}

		return $wrapped ?? array( self::SMALLEST, $this->set( $pdf, $lines, $wide, self::SMALLEST ) );
	}

	/**
	 * Whether some word is wider than the label at a size.
	 *
	 * @param Document     $pdf   Target.
	 * @param list<string> $lines The address.
	 * @param float        $wide  Room across.
	 * @param float        $size  Font size.
	 *
	 * @return bool
	 */
	private function breaks_a_word( Document $pdf, array $lines, float $wide, float $size ): bool {
		foreach ( $lines as $at => $line ) {
			foreach ( explode( ' ', $line ) as $word ) {
				if ( $pdf->width( $word, $size, 0 === $at ? Font::HelveticaBold : Font::Helvetica ) > $wide ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * An address broken into the lines that fit, the name's in bold.
	 *
	 * @param Document     $pdf   Target.
	 * @param list<string> $lines The address.
	 * @param float        $wide  Room across.
	 * @param float        $size  Font size.
	 *
	 * @return list<array{0: string, 1: Font}>
	 */
	private function set( Document $pdf, array $lines, float $wide, float $size ): array {
		$set = array();

		foreach ( $lines as $at => $line ) {
			$font = 0 === $at ? Font::HelveticaBold : Font::Helvetica;

			foreach ( $pdf->lines( $line, $wide, $size, $font ) as $part ) {
				$set[] = array( $part, $font );
			}
		}

		return $set;
	}
}
