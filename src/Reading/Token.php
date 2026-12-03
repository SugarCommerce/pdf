<?php
/**
 * A number, a boolean or null read from a PDF.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

/**
 * Class Token
 *
 * Kept as written -- `0.5`, `-.25`, `true`, `null` -- and read as a
 * number only when something asks for one.
 *
 * @since 1.6.0
 */
final readonly class Token {

	/**
	 * A token.
	 *
	 * @since 1.6.0
	 *
	 * @param string $raw The token as written.
	 */
	public function __construct( public string $raw ) {}

	/**
	 * Whether it is a number.
	 *
	 * @since 1.6.0
	 *
	 * @return bool
	 */
	public function is_number(): bool {
		return 1 === preg_match( '/^[+-]?(\d+\.?\d*|\.\d+)$/', $this->raw );
	}

	/**
	 * The number it is, or 0 when it is not one.
	 *
	 * @since 1.6.0
	 *
	 * @return float
	 */
	public function number(): float {
		return $this->is_number() ? (float) $this->raw : 0.0;
	}

	/**
	 * The whole number it is, or null when it is not one.
	 *
	 * @since 1.6.0
	 *
	 * @return int|null
	 */
	public function integer(): ?int {
		return 1 === preg_match( '/^[+-]?\d{1,18}$/', $this->raw ) ? (int) $this->raw : null;
	}
}
