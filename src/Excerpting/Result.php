<?php
/**
 * What an excerpt came to.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.7.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Excerpting;

/**
 * What an excerpt came to.
 *
 * @since 1.7.0
 */
final readonly class Result {

	/**
	 * An excerpt made.
	 *
	 * @since 1.7.0
	 *
	 * @param int $pages The pages it has.
	 * @param int $total The pages the original has.
	 * @param int $bytes Its size.
	 */
	public function __construct(
		public int $pages,
		public int $total,
		public int $bytes,
	) {}
}
