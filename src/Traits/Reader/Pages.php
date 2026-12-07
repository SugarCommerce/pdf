<?php
/**
 * A PDF's pages.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Traits\Reader;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception's message is for a log or the code that catches it, never printed as HTML.

use SugarCommerce\Pdf\Reading\Dictionary;
use SugarCommerce\Pdf\Reading\Reference;
use SugarCommerce\Pdf\Reading\Unreadable;

/**
 * The page tree walked in order, each page with what it inherits from the
 * nodes above it: `/Resources`, `/MediaBox`, `/CropBox` and `/Rotate`
 * (§7.7.3.4).
 *
 * Part of {@see \SugarCommerce\Pdf\Reading\Reader}: only the class uses it.
 *
 * @since 1.6.0
 */
trait Pages {

	/**
	 * What a page inherits when it does not say.
	 *
	 * @since 1.6.0
	 */
	public const array INHERITED = array( 'Resources', 'MediaBox', 'CropBox', 'Rotate' );

	/**
	 * How deep a page tree may go. Real ones are three or four deep.
	 *
	 * @since 1.6.0
	 */
	public const int MAX_DEPTH = 64;

	/**
	 * The document catalogue.
	 *
	 * @since 1.6.0
	 *
	 * @return Dictionary
	 */
	public function catalogue(): Dictionary {
		$root = $this->resolve( $this->trailer->get( 'Root' ) );

		return $root instanceof Dictionary ? $root : new Dictionary();
	}

	/**
	 * Every page, in order.
	 *
	 * @since 1.6.0
	 *
	 * @return list<array{reference: Reference, page: Dictionary, inherited: array<string, mixed>}>
	 *         Each page's reference, its own dictionary, and what it takes
	 *         from above, with its own values over them.
	 *
	 * @throws Unreadable When the tree is missing, loops, or is too large.
	 */
	public function pages(): array {
		$top = $this->catalogue()->get( 'Pages' );

		if ( ! $top instanceof Reference ) {
			throw new Unreadable( Unreadable::DAMAGED, 'The document catalogue has no page tree.' );
		}

		$pages = array();
		$seen  = array();

		$this->walk( $top, array(), 0, $pages, $seen );

		if ( array() === $pages ) {
			throw new Unreadable( Unreadable::DAMAGED, 'The page tree has no pages.' );
		}

		return $pages;
	}

	/**
	 * One node of the tree, and everything under it.
	 *
	 * @param Reference                                                                                   $node      The node.
	 * @param array<string, mixed>                                                                        $inherited What the nodes above give.
	 * @param int                                                                                         $depth     How deep this is.
	 * @param list<array{reference: Reference, page: Dictionary, inherited: array<string, mixed>}>         $pages     The pages so far.
	 * @param array<int, bool>                                                                            $seen      Nodes already walked.
	 *
	 * @return void
	 *
	 * @throws Unreadable When the tree loops, or is too deep or too large.
	 * @since 1.0.0
	 */
	private function walk( Reference $node, array $inherited, int $depth, array &$pages, array &$seen ): void {
		if ( isset( $seen[ $node->number ] ) ) {
			throw new Unreadable( Unreadable::DAMAGED, 'The page tree passes through object ' . $node->number . ' twice.' );
		}

		if ( $depth > self::MAX_DEPTH ) {
			throw new Unreadable( Unreadable::DAMAGED, 'The page tree is deeper than ' . self::MAX_DEPTH . '.' );
		}

		$seen[ $node->number ] = true;

		$dictionary = $this->object( $node->number );

		if ( ! $dictionary instanceof Dictionary ) {
			throw new Unreadable( Unreadable::DAMAGED, 'Object ' . $node->number . ' in the page tree is not a dictionary.' );
		}

		foreach ( self::INHERITED as $key ) {
			if ( $dictionary->has( $key ) ) {
				$inherited[ $key ] = $dictionary->get( $key );
			}
		}

		$kids = $this->resolve( $dictionary->get( 'Kids' ) );

		// A node says what it is; one that does not is a page unless it
		// has children.
		$is_page = $dictionary->is( 'Type', 'Page' ) || ( ! $dictionary->is( 'Type', 'Pages' ) && ! is_array( $kids ) );

		if ( $is_page ) {
			if ( count( $pages ) >= self::MAX_PAGES ) {
				throw new Unreadable( Unreadable::TOO_LARGE, 'The document has more than ' . self::MAX_PAGES . ' pages.' );
			}

			$pages[] = array(
				'reference' => $node,
				'page'      => $dictionary,
				'inherited' => $inherited,
			);

			if ( 0 === count( $pages ) % 200 ) {
				$this->check_time();
			}

			return;
		}

		foreach ( is_array( $kids ) ? $kids : array() as $kid ) {
			if ( ! $kid instanceof Reference ) {
				throw new Unreadable( Unreadable::DAMAGED, 'A page in the page tree is not an indirect object.' );
			}

			$this->walk( $kid, $inherited, $depth + 1, $pages, $seen );
		}
	}
}
