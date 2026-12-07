<?php
/**
 * What stamping a PDF did.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Stamping;

/**
 * What stamping a PDF did.
 *
 * @since 1.6.0
 */
final readonly class Result {

	/**
	 * What was done.
	 *
	 * @since 1.6.0
	 *
	 * @param int    $pages    How many pages were stamped: every one.
	 * @param int    $bytes    How large the stamped copy is.
	 * @param int    $original How large the original was: the copy's first
	 *                         `$original` bytes are the original's.
	 * @param string $font     The font the line was set in: `Helvetica`, or
	 *                         the embedded subset's name.
	 * @param bool   $exact    Whether every character was printed as
	 *                         given; false when some lost an accent or
	 *                         became `?`.
	 * @param string $text     The line as drawn, shortened if it had to be.
	 */
	public function __construct(
		public int $pages,
		public int $bytes,
		public int $original,
		public string $font,
		public bool $exact,
		public string $text,
	) {}
}
