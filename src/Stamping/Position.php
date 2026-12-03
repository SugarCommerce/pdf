<?php
/**
 * Where on a page a stamp goes.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Stamping;

use SugarCommerce\Pdf\Models\Align;

/**
 * Enum Position
 *
 * The foot or the head of the page, at its left, centre or right -- of
 * the page as it is shown, so a page turned with `/Rotate` has its stamp
 * along the edge a reader sees at the bottom.
 *
 * @since 1.6.0
 */
enum Position: string {

	case BottomLeft   = 'bottom-left';
	case BottomCenter = 'bottom-center';
	case BottomRight  = 'bottom-right';
	case TopLeft      = 'top-left';
	case TopCenter    = 'top-center';
	case TopRight     = 'top-right';

	/**
	 * Whether it is along the top edge.
	 *
	 * @since 1.6.0
	 *
	 * @return bool
	 */
	public function is_top(): bool {
		return in_array( $this, array( self::TopLeft, self::TopCenter, self::TopRight ), true );
	}

	/**
	 * How it lines up along its edge.
	 *
	 * @since 1.6.0
	 *
	 * @return Align
	 */
	public function align(): Align {
		return match ( $this ) {
			self::BottomLeft, self::TopLeft   => Align::Left,
			self::BottomRight, self::TopRight => Align::Right,
			default                           => Align::Center,
		};
	}
}
