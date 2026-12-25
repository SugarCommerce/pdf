<?php
/**
 * Address labels and packing slips: on the sheet, whole, and priceless.
 *
 * @package SugarCommerce\Pdf
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Tests\Templates;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Pdf\Models\PageSize;
use SugarCommerce\Pdf\Models\Templates\AddressLabel;
use SugarCommerce\Pdf\Models\Templates\LabelSheet;
use SugarCommerce\Pdf\Templates\AddressLabels;
use SugarCommerce\Pdf\Tests\Support\Fixtures;

final class ShippingTest extends TestCase {

	/** @return array<string, array{0: LabelSheet}> */
	public static function sheets(): array {
		$sheets = array();

		foreach ( LabelSheet::cases() as $sheet ) {
			$sheets[ $sheet->value ] = array( $sheet );
		}

		return $sheets;
	}

	/**
	 * Every label is on the paper, and no two overlap.
	 */
	#[DataProvider( 'sheets' )]
	public function test_the_labels_fit_their_sheet( LabelSheet $sheet ): void {
		[ $page_width, $page_height ] = $sheet->page()->dimensions();
		[ $width, $height, $gap ]     = $sheet->label();
		[ $across ]                   = $sheet->grid();

		foreach ( range( 0, $sheet->count() - 1 ) as $place ) {
			[ $left, $top ] = $sheet->place( $place );

			$this->assertGreaterThanOrEqual( -0.01, $left );
			$this->assertLessThanOrEqual( $page_width + 0.01, $left + $width );
			$this->assertLessThanOrEqual( $page_height + 0.01, $top );
			$this->assertGreaterThanOrEqual( -0.01, $top - $height );

			if ( $place % $across > 0 ) {
				$this->assertEqualsWithDelta( $gap, $left - $sheet->place( $place - 1 )[0] - $width, 0.01 );
			}
		}
	}

	/**
	 * The makers' own figures: the first label of the two parcel sheets.
	 */
	public function test_the_first_label_is_where_the_maker_puts_it(): void {
		$mm = 72 / 25.4;

		[ $left, $top ] = LabelSheet::L7165->place( 0 );

		$this->assertEqualsWithDelta( 4.65 * $mm, $left, 0.1 );
		$this->assertEqualsWithDelta( 841.89 - 13.1 * $mm, $top, 0.1 );
		$this->assertEqualsWithDelta( array( 0.15625 * 72, 792 - 36 ), LabelSheet::Avery5163->place( 0 ), 0.1 );
	}

	/**
	 * Each word of the longest address is printed, on the smallest label
	 * and the largest, inside its own label.
	 */
	#[DataProvider( 'sheets' )]
	public function test_a_long_address_is_never_cut( LabelSheet $sheet ): void {
		$long  = array( 'Maximiliana Alexandra Wolfeschlegelsteinhausen', 'c/o The Very Long Named Old Pottery Works and Gallery', 'Unit 14b, Upper Industrial Estate Road North', 'LLANFAIRPWLLGWYNGYLL', 'Isle of Anglesey', 'LL61 5UJ', 'UNITED KINGDOM' );
		$pdf   = ( new AddressLabels( array( new AddressLabel( $long, '#1043' ) ), $sheet, 'From: Northwind Audio, 12 Example Street, Dublin 2, Ireland' ) )->render();
		$drawn = implode( ' ', $pdf->drawn_text() );

		$this->assertStringContainsString( implode( ' ', $long ), $drawn );
		$this->assertStringNotContainsString( '...', $drawn );
		$this->assertSame( 1, $pdf->page_count() );
	}

	public function test_a_full_sheet_goes_on_to_another(): void {
		$label = new AddressLabel( array( 'Ada Lovelace', '4 Marine Parade' ) );

		$this->assertSame( 1, ( new AddressLabels( array_fill( 0, 8, $label ), LabelSheet::L7165 ) )->render()->page_count() );
		$this->assertSame( 2, ( new AddressLabels( array_fill( 0, 9, $label ), LabelSheet::L7165 ) )->render()->page_count() );
		$this->assertSame( 3, ( new AddressLabels( array_fill( 0, 3, $label ), LabelSheet::Printer ) )->render()->page_count() );
	}

	public function test_the_sender_is_left_off_when_there_is_none(): void {
		$drawn = ( new AddressLabels( array( new AddressLabel( array( 'Ada Lovelace', '4 Marine Parade' ) ) ), LabelSheet::L7165 ) )->render()->drawn_text();

		$this->assertSame( array( 'Ada Lovelace', '4 Marine Parade' ), $drawn );
	}

	public function test_each_parcel_starts_a_page(): void {
		$pdf   = Fixtures::packing_slips()->render();
		$drawn = $pdf->drawn_text();

		$this->assertSame( 2, $pdf->page_count() );

		foreach ( array( 'Packing slip', 'Ship to', 'Ada Lovelace', 'Logo T-shirt, large', '#1042', 'Grace Hopper', 'Vinyl record 2', 'Thank you for your order.' ) as $words ) {
			$this->assertContains( $words, $drawn );
		}
	}

	public function test_a_parcel_of_many_things_runs_on(): void {
		$pdf   = Fixtures::packing_slips( 60 )->render();
		$drawn = $pdf->drawn_text();

		$this->assertGreaterThan( 2, $pdf->page_count() );
		$this->assertContains( 'Vinyl record 60', $drawn );
		$this->assertGreaterThan( 2, count( array_keys( $drawn, 'Item', true ) ), 'The headings come again.' );
	}

	public function test_paper_is_the_countrys(): void {
		$this->assertSame( PageSize::Letter, PageSize::for_country( 'us' ) );
		$this->assertSame( PageSize::A4, PageSize::for_country( 'GB' ) );
		$this->assertSame( PageSize::A4, PageSize::for_country( '' ) );
	}
}
