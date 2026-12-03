<?php
/**
 * What to stamp on every page, and how.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Stamping;

use SugarCommerce\Pdf\Models\Color;
use SugarCommerce\Pdf\Models\FontFamily;

/**
 * Class Stamp
 *
 * One line of text -- "Licensed to Pat Buyer · pat@example.com · Order
 * #1234" -- and where and how it is drawn. Out-of-range sizes are brought
 * into range rather than refused: a stamp is added to a file somebody has
 * already paid for.
 *
 * @since 1.6.0
 */
final readonly class Stamp {

	/**
	 * The smallest size the text is drawn at, in points, however long it is.
	 *
	 * @since 1.6.0
	 */
	public const float MIN_SIZE = 4.0;

	/**
	 * The line, one line: breaks and control characters become spaces.
	 *
	 * @since 1.6.0
	 *
	 * @var string
	 */
	public string $text;

	/**
	 * The size in points.
	 *
	 * @since 1.6.0
	 *
	 * @var float
	 */
	public float $size;

	/**
	 * How far from the edges, in points.
	 *
	 * @since 1.6.0
	 *
	 * @var float
	 */
	public float $margin;

	/**
	 * How opaque, 0.05 to 1.
	 *
	 * @since 1.6.0
	 *
	 * @var float
	 */
	public float $opacity;

	/**
	 * A stamp.
	 *
	 * @since 1.6.0
	 *
	 * @param string          $text     The line, UTF-8.
	 * @param Position        $position Where on the page.
	 * @param float           $size     The size in points, 4 to 72.
	 * @param float           $margin   From the edges, in points, 0 to 144.
	 * @param Color|null      $color    The colour; a mid grey when null.
	 * @param float           $opacity  0.05 to 1.
	 * @param FontFamily|null $family   The face for text Helvetica cannot
	 *                                  print -- Greek, Cyrillic, Polish;
	 *                                  the bundled Noto Sans when null.
	 *                                  Text it cannot print either loses
	 *                                  its accents, or becomes `?`.
	 * @param string          $subject  Written as the document's
	 *                                  `/Subject` when it has no XMP
	 *                                  metadata to disagree with; nothing
	 *                                  when empty.
	 */
	public function __construct(
		string $text,
		public Position $position = Position::BottomCenter,
		float $size = 8.0,
		float $margin = 18.0,
		public ?Color $color = null,
		float $opacity = 0.8,
		public ?FontFamily $family = null,
		public string $subject = '',
	) {
		$text = mb_check_encoding( $text, 'UTF-8' ) ? $text : (string) mb_convert_encoding( $text, 'UTF-8', 'ISO-8859-1' );

		$this->text    = trim( (string) preg_replace( '/[\p{Cc}\p{Zl}\p{Zp}\s]+/u', ' ', $text ) );
		$this->size    = max( self::MIN_SIZE, min( 72.0, is_finite( $size ) ? $size : 8.0 ) );
		$this->margin  = max( 0.0, min( 144.0, is_finite( $margin ) ? $margin : 18.0 ) );
		$this->opacity = max( 0.05, min( 1.0, is_finite( $opacity ) ? $opacity : 0.8 ) );
	}

	/**
	 * The colour it is drawn in.
	 *
	 * @since 1.6.0
	 *
	 * @return Color
	 */
	public function colour(): Color {
		return $this->color ?? Color::grey( 110 );
	}
}
