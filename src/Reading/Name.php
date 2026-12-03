<?php
/**
 * A name read from a PDF.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

/**
 * Class Name
 *
 * `/Type`, `/Page`: kept as written, `#20` escapes and all, so it is
 * written back exactly as it was read.
 *
 * @since 1.6.0
 */
final readonly class Name {

	/**
	 * A name.
	 *
	 * @since 1.6.0
	 *
	 * @param string $value The name without its slash, as written in the file.
	 */
	public function __construct( public string $value ) {}

	/**
	 * Whether this is a given name.
	 *
	 * @since 1.6.0
	 *
	 * @param string $value A name without its slash.
	 *
	 * @return bool
	 */
	public function is( string $value ): bool {
		return $this->value === $value;
	}
}
