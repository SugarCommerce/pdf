<?php
/**
 * A dictionary read from a PDF.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

/**
 * Class Dictionary
 *
 * `<< /Type /Page /Parent 3 0 R >>`, its keys in the order they were
 * written. Changing one makes a new dictionary: a page read once is
 * written back with an entry or two different, and the one read stays as
 * it was.
 *
 * @since 1.6.0
 */
final readonly class Dictionary {

	/**
	 * A dictionary.
	 *
	 * @since 1.6.0
	 *
	 * @param array<string, mixed> $entries Name (without its slash) => value:
	 *                                      a Name, Reference, Text, Token,
	 *                                      Dictionary or list of them.
	 */
	public function __construct( public array $entries = array() ) {}

	/**
	 * An entry, unresolved.
	 *
	 * @since 1.6.0
	 *
	 * @param string $key A name without its slash.
	 *
	 * @return mixed Null when it is not there.
	 */
	public function get( string $key ): mixed {
		return $this->entries[ $key ] ?? null;
	}

	/**
	 * Whether there is an entry.
	 *
	 * @since 1.6.0
	 *
	 * @param string $key A name without its slash.
	 *
	 * @return bool
	 */
	public function has( string $key ): bool {
		return isset( $this->entries[ $key ] );
	}

	/**
	 * Whether an entry is a given name: `/Type /Page`.
	 *
	 * @since 1.6.0
	 *
	 * @param string $key   A name without its slash.
	 * @param string $value The name it should be.
	 *
	 * @return bool
	 */
	public function is( string $key, string $value ): bool {
		$entry = $this->get( $key );

		return $entry instanceof Name && $entry->is( $value );
	}

	/**
	 * An entry as a whole number.
	 *
	 * @since 1.6.0
	 *
	 * @param string $key A name without its slash.
	 *
	 * @return int|null Null when it is missing or not a whole number.
	 */
	public function integer( string $key ): ?int {
		$entry = $this->get( $key );

		return $entry instanceof Token ? $entry->integer() : null;
	}

	/**
	 * The same dictionary with an entry set.
	 *
	 * @since 1.6.0
	 *
	 * @param string $key   A name without its slash.
	 * @param mixed  $value The value.
	 *
	 * @return self
	 */
	public function with( string $key, mixed $value ): self {
		$entries         = $this->entries;
		$entries[ $key ] = $value;

		return new self( $entries );
	}

	/**
	 * The same dictionary without an entry.
	 *
	 * @since 1.6.0
	 *
	 * @param string $key A name without its slash.
	 *
	 * @return self
	 */
	public function without( string $key ): self {
		$entries = $this->entries;
		unset( $entries[ $key ] );

		return new self( $entries );
	}
}
