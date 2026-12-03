<?php
/**
 * A string read from a PDF.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

/**
 * Class Text
 *
 * `(Hello)` or `<48656C6C6F>`, kept as the bytes the file wrote it in,
 * brackets and escapes included. Nothing here needs to know what a string
 * says, only to carry it across unchanged.
 *
 * @since 1.6.0
 */
final readonly class Text {

	/**
	 * A string.
	 *
	 * @since 1.6.0
	 *
	 * @param string $raw The string as written, with its brackets.
	 */
	public function __construct( public string $raw ) {}
}
