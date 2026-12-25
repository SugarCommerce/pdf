<?php
/**
 * Packing slips template.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Templates;

use SugarCommerce\Pdf\Document;
use SugarCommerce\Pdf\Models\Align;
use SugarCommerce\Pdf\Models\Font;
use SugarCommerce\Pdf\Models\PageSize;
use SugarCommerce\Pdf\Models\Templates\Branding;
use SugarCommerce\Pdf\Models\Templates\Parcel;
use SugarCommerce\Pdf\Table;

/**
 * What goes in each parcel: one to pack from, and to put in the box.
 *
 * Each parcel starts on a page of its own. There is never a price on one,
 * because the person it is for may not be the one who paid.
 *
 * Every word is the caller's, already in their reader's language. For a
 * delivery note with terms, one to a file, see {@see Invoice} and
 * `DocumentKind::DeliveryNote`.
 *
 * @since 1.0.0
 */
final readonly class PackingSlips {

	/**
	 * How tall the logo is.
	 */
	private const float LOGO = 34.0;

	/**
	 * Describe them.
	 *
	 * @since 1.0.0
	 *
	 * @param Branding     $branding Who sends it: a logo, or the name where there is none, and the address under it.
	 * @param list<Parcel> $parcels  One a page.
	 * @param string       $title    What it is: "Packing slip".
	 * @param string       $to       Over the address: "Ship to".
	 * @param string       $item     Over the things in it: "Item".
	 * @param string       $quantity Over how many: "Quantity".
	 * @param string       $note     Under them: a thank you, how to send something back.
	 * @param PageSize     $size     Paper size.
	 */
	public function __construct(
		public Branding $branding,
		public array $parcels,
		public string $title,
		public string $to,
		public string $item,
		public string $quantity,
		public string $note = '',
		public PageSize $size = PageSize::A4,
	) {}

	/**
	 * Lay them out.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $archival Write it as PDF/A-3b: see {@see Document::archival()}.
	 *
	 * @return Document
	 */
	public function render( bool $archival = false ): Document {
		$pdf = new Document( $this->size, margin: 48, font_size: 10.5, leading: 14.5 );

		if ( $archival ) {
			$pdf->archival();
		}

		$pdf->family( $this->branding->typeface );

		foreach ( array_values( $this->parcels ) as $at => $parcel ) {
			if ( $at > 0 ) {
				$pdf->page_break();
			}

			$this->slip( $pdf, $parcel );
		}

		return $pdf;
	}

	/**
	 * One parcel's.
	 *
	 * @param Document $pdf    Target.
	 * @param Parcel   $parcel What is in it.
	 *
	 * @return void
	 */
	private function slip( Document $pdf, Parcel $parcel ): void {
		$brand = $this->branding;

		$this->masthead( $pdf );

		$top   = $pdf->cursor();
		$left  = $pdf->content_width() * 0.6;
		$lines = array_values( $parcel->to );

		$pdf->block( $this->to, $pdf->left(), $left, 9, Font::Helvetica, $brand->muted() );
		$pdf->gap( 3 );

		foreach ( $lines as $at => $line ) {
			$pdf->block( $line, $pdf->left(), $left, 12, 0 === $at ? Font::HelveticaBold : Font::Helvetica, $brand->ink() );
		}

		$under = $pdf->cursor();

		$this->details( $pdf, $parcel->details, $top, $pdf->left() + $left );
		$pdf->move_to( min( $under, $pdf->cursor() ) );
		$pdf->gap( 24 );

		$table = ( new Table( array( $this->item, $this->quantity ) ) )
			->widths( array( 0.82, 0.18 ) )
			->align( array( Align::Left, Align::Right ) )
			->row_height( 24 )
			->wrap();

		foreach ( $parcel->items as [ $name, $quantity ] ) {
			$table->row( array( $name, (string) $quantity ) );
		}

		$table->draw( $pdf, null, $brand->wash() );

		if ( '' !== trim( $this->note ) ) {
			$pdf->gap( 24 );
			$pdf->block( $this->note, $pdf->left(), $pdf->content_width(), 10, Font::Helvetica, $brand->ink() );
		}
	}

	/**
	 * Who sends it, and what this is.
	 *
	 * @param Document $pdf Target.
	 *
	 * @return void
	 */
	private function masthead( Document $pdf ): void {
		$brand = $this->branding;
		$top   = $pdf->cursor();
		$left  = $pdf->content_width() * 0.6;

		if ( $brand->logo( $pdf, $pdf->left(), $top, self::LOGO, $brand->ink() ) > 0.0 ) {
			$pdf->gap( self::LOGO + 10 );
		} else {
			$pdf->block( $brand->name, $pdf->left(), $left, 16, Font::HelveticaBold, $brand->ink() );
			$pdf->gap( 2 );
		}

		foreach ( $brand->address as $line ) {
			$pdf->block( $line, $pdf->left(), $left, 9, Font::Helvetica, $brand->muted() );
		}

		$under = $pdf->cursor();

		$pdf->move_to( $top );
		$pdf->block( $this->title, $pdf->left() + $left, $pdf->content_width() - $left, 16, Font::Helvetica, $brand->ink(), Align::Right );
		$pdf->move_to( min( $under, $pdf->cursor() ) );
		$pdf->gap( 14 );
		$pdf->line( $pdf->left(), $pdf->cursor(), $pdf->right(), $pdf->cursor(), $brand->hairline() );
		$pdf->gap( 18 );
	}

	/**
	 * The order's number and the rest, on the right beside the address.
	 *
	 * @param Document                                                $pdf     Target.
	 * @param array<string, string>|list<array{0: string, 1: string}> $details A label to each value.
	 * @param float                                                   $top     Where they start.
	 * @param float                                                   $x       Their left edge.
	 *
	 * @return void
	 */
	private function details( Document $pdf, array $details, float $top, float $x ): void {
		$brand = $this->branding;
		$width = $pdf->right() - $x;

		$pdf->move_to( $top );

		foreach ( Rows::pairs( $details ) as [ $label, $value ] ) {
			$pdf->block( $label, $x, $width, 9, Font::Helvetica, $brand->muted(), Align::Right );
			$pdf->block( $value, $x, $width, 11, Font::HelveticaBold, $brand->ink(), Align::Right );
			$pdf->gap( 6 );
		}
	}
}
