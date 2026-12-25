<?php
/**
 * Page dimensions.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Models;

/**
 * Dimensions in PDF points, at 72 to the inch.
 *
 * A4 is the default because everywhere except the United States and
 * Canada uses it, and an invoice laid out for Letter prints with a
 * clipped footer on A4 paper.
 *
 * @since 1.0.0
 */
enum PageSize: string {

	/**
	 * ISO A4, 210 × 297 mm. The default.
	 */
	case A4 = 'A4';

	/**
	 * ISO A5, 148 × 210 mm. Suits a short receipt.
	 */
	case A5 = 'A5';

	/**
	 * US Letter, 8.5 × 11 in.
	 */
	case Letter = 'Letter';

	/**
	 * US Legal, 8.5 × 14 in.
	 */
	case Legal = 'Legal';

	/**
	 * A label printer's 4 × 6 in label, the size carriers use.
	 */
	case Label = 'Label';

	/**
	 * Where paper is Letter rather than A4, by ISO country code: North
	 * America, and the countries that followed it.
	 */
	private const array LETTER = array( 'US', 'CA', 'MX', 'PH', 'CL', 'CO', 'CR', 'DO', 'GT', 'NI', 'PA', 'PR', 'SV', 'VE' );

	/**
	 * The paper an office printer is loaded with in a country.
	 *
	 * @since 1.0.0
	 *
	 * @param string $country ISO 3166-1 alpha-2 code.
	 *
	 * @return self Letter or A4.
	 */
	public static function for_country( string $country ): self {
		return in_array( strtoupper( $country ), self::LETTER, true ) ? self::Letter : self::A4;
	}

	/**
	 * Width and height in points, portrait.
	 *
	 * @since 1.0.0
	 *
	 * @return array{0: float, 1: float}
	 */
	public function dimensions(): array {
		return match ( $this ) {
			self::A4     => array( 595.28, 841.89 ),
			self::A5     => array( 419.53, 595.28 ),
			self::Letter => array( 612.0, 792.0 ),
			self::Legal  => array( 612.0, 1008.0 ),
			self::Label  => array( 288.0, 432.0 ),
		};
	}
}
