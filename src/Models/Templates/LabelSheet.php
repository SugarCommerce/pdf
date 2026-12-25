<?php
/**
 * Sheets of labels.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Models\Templates;

use SugarCommerce\Pdf\Models\PageSize;

/**
 * How the labels sit on what they are printed on: how many across and
 * down, how large each is, and the gap between two.
 *
 * The margins are not given, because every sheet sold has its labels in
 * the middle of the paper. The value is the code the makers sell the sheet
 * by, which other brands print on their packets too.
 *
 * @since 1.0.0
 */
enum LabelSheet: string {

	/**
	 * One 4 × 6 in label at a time, from a label printer.
	 */
	case Printer = '4x6';

	/**
	 * 8 to an A4 sheet, 99.1 × 67.7 mm. The usual one for parcels.
	 */
	case L7165 = 'L7165';

	/**
	 * 14 to an A4 sheet, 99.1 × 38.1 mm.
	 */
	case L7163 = 'L7163';

	/**
	 * 21 to an A4 sheet, 63.5 × 38.1 mm.
	 */
	case L7160 = 'L7160';

	/**
	 * 10 to a Letter sheet, 4 × 2 in. The usual one for parcels.
	 */
	case Avery5163 = 'avery-5163';

	/**
	 * 30 to a Letter sheet, 2 5/8 × 1 in.
	 */
	case Avery5160 = 'avery-5160';

	/**
	 * Points in a millimetre, and in an inch.
	 */
	private const float MM = 72 / 25.4;
	private const float IN = 72.0;

	/**
	 * What it is printed on.
	 *
	 * @since 1.0.0
	 *
	 * @return PageSize
	 */
	public function page(): PageSize {
		return match ( $this ) {
			self::Printer                        => PageSize::Label,
			self::L7165, self::L7163, self::L7160 => PageSize::A4,
			self::Avery5163, self::Avery5160      => PageSize::Letter,
		};
	}

	/**
	 * How many labels across and down.
	 *
	 * @since 1.0.0
	 *
	 * @return array{0: int, 1: int}
	 */
	public function grid(): array {
		return match ( $this ) {
			self::Printer   => array( 1, 1 ),
			self::L7165     => array( 2, 4 ),
			self::L7163     => array( 2, 7 ),
			self::L7160     => array( 3, 7 ),
			self::Avery5163 => array( 2, 5 ),
			self::Avery5160 => array( 3, 10 ),
		};
	}

	/**
	 * How many labels a sheet has.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public function count(): int {
		return (int) array_product( $this->grid() );
	}

	/**
	 * How large one label is, in points: its width, its height, and the
	 * gap between two side by side. None has a gap between rows.
	 *
	 * @since 1.0.0
	 *
	 * @return array{0: float, 1: float, 2: float}
	 */
	public function label(): array {
		return match ( $this ) {
			self::Printer   => array( 4 * self::IN, 6 * self::IN, 0.0 ),
			self::L7165     => array( 99.1 * self::MM, 67.7 * self::MM, 2.5 * self::MM ),
			self::L7163     => array( 99.1 * self::MM, 38.1 * self::MM, 2.5 * self::MM ),
			self::L7160     => array( 63.5 * self::MM, 38.1 * self::MM, 2.54 * self::MM ),
			self::Avery5163 => array( 4 * self::IN, 2 * self::IN, 0.1875 * self::IN ),
			self::Avery5160 => array( 2.625 * self::IN, self::IN, 0.125 * self::IN ),
		};
	}

	/**
	 * Where a label is on its sheet.
	 *
	 * @since 1.0.0
	 *
	 * @param int $place Which, from 0, along each row and then down.
	 *
	 * @return array{0: float, 1: float} Its left edge, and its top measured up from the foot of the page.
	 */
	public function place( int $place ): array {
		[ $across, $down ]          = $this->grid();
		[ $width, $height, $gap ]   = $this->label();
		[ $page_width, $page_height ] = $this->page()->dimensions();

		$left = ( $page_width - $across * $width - ( $across - 1 ) * $gap ) / 2;
		$top  = $page_height - ( $page_height - $down * $height ) / 2;

		return array( $left + ( $place % $across ) * ( $width + $gap ), $top - intdiv( $place, $across ) * $height );
	}
}
