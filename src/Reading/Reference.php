<?php
/**
 * A reference to an object elsewhere in a PDF.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

/**
 * Class Reference
 *
 * `12 0 R`: the object numbered 12, generation 0.
 *
 * @since 1.6.0
 */
final readonly class Reference {

	/**
	 * A reference.
	 *
	 * @since 1.6.0
	 *
	 * @param int $number     The object's number.
	 * @param int $generation Its generation.
	 */
	public function __construct( public int $number, public int $generation = 0 ) {}
}
