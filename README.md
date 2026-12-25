# PDF

Invoices, credit notes, quotes, receipts, statements and certificates as PDF files, written
directly by PHP with nothing to install: no binary, no HTML engine. Three small
SugarCommerce packages come with it: `sugarcommerce/money` does the arithmetic
in whole pence and cents, `sugarcommerce/qr` makes the payment codes, and
`sugarcommerce/display` reads a hex colour.

## What it does

A store has to hand people documents: an invoice to file, a receipt for a
sale, a statement of account. The usual answers are shelling out to
`wkhtmltopdf`, pulling in Dompdf and its dependency tree, or paying an API to
render a document that never needed to leave the server.

This writes the PDF itself. It covers what a business document needs — text
that flows across pages, tables, rules, your logo, the VAT wording an EU
invoice is invalid without — and it fills in invoice, receipt and statement
templates from plain values. Inside WordPress it speaks the site's language
and sends the download; outside it, it still works.

## Features

* Fill in an invoice, a receipt or a statement and get a finished document, with the seller's name, address, VAT and company numbers on it
* Issue credit notes, debit notes, quotes, proformas, delivery notes and the rest of the twelve kinds from the same template
* Work the figures out from whole minor units — lines, discounts, VAT per rate, the total — so the page always adds up
* Put a SEPA payment code, or any link, on the invoice as a QR code someone can scan
* Print reverse-charge, intra-community, export and small-business invoices with the wording the law asks for, in English and the customer's language
* Ask an invoice what it is missing before you issue it — and ask the drawn page whether it actually got printed
* Long descriptions, notes and payment terms wrap; tables run on over pages with their header; totals never split from their total
* Give somebody a certificate for a course they finished, with their name the largest thing on it
* Print address labels on the sheets shops sell, or one at a time from a label printer, with a long address made smaller rather than cut
* Print packing slips, a parcel to a page, with no prices on them
* Lay out your own document: paragraphs that break across pages, tables whose header repeats on every page, footers
* Put your logo on every document as a PNG or JPEG — transparency kept, turned the right way up, embedded once however many pages it is on — or as an SVG path, sharp at any zoom and a few hundred bytes
* Know when a picture did not make it: a damaged, oversized or unsupported file is refused with the reason, never left out unsaid
* Write the templates in the site's language, or through your plugin's own translations
* Send a PDF to the browser with a safe file name and headers no cache will keep
* Put a customer's name anywhere without it breaking out of the document
* Print names and addresses in Polish, Czech, Turkish, Greek, Ukrainian or any other European alphabet — the bundled Noto Sans draws what Helvetica cannot, and only the letters used are embedded
* Set every document in your brand's typeface from its `.ttf` files, with copy and search working on the page
* Send a Factur-X / ZUGFeRD e-invoice — a PDF/A-3b a person reads, carrying the EN 16931 XML a buyer's system books — from the same figures as the page, refused rather than written when a validator would reject it
* Write any document as PDF/A-3b for archiving, with files attached to it
* Stamp a line — who a copy was sold to — on every page of a PDF somebody else made, by an incremental update that leaves every original byte where it was, and refuse an encrypted or damaged file rather than hand over a broken one

## Installation

```bash
composer require sugarcommerce/pdf
```

## Quick start

An order's invoice, sent to the person who asked for it:

```php
use SugarCommerce\Pdf\Download;
use SugarCommerce\Pdf\Models\Templates\{Branding, LineItem, Party};
use SugarCommerce\Pdf\Templates\{Invoice, Translations};

$invoice = new Invoice(
	branding: new Branding( 'Northwind Audio', 'Sample packs and presets' ),
	number: 'INV-2026-0042',
	from: new Party( 'Northwind Audio Ltd', [ '12 Example Street', 'Dublin 2', 'Ireland' ], tax_id: 'IE1234567X' ),
	to: new Party( 'Ada Lovelace', [ '4 Marine Parade', 'Brighton BN2 1TL' ], email: 'ada@example.com' ),
	items: [
		new LineItem( 'Drum Kit Vol. 2 — studio licence', '€149.00' ),
		new LineItem( 'Vintage Keys', '€178.00', quantity: '2', unit_price: '€89.00' ),
	],
	totals: [ 'Subtotal' => '€327.00', 'VAT at 23%' => '€75.21' ],
	total: [ 'Total paid' => '€402.21' ],
	details: [ 'Issued' => '18 November 2026', 'Paid by' => 'Card ending 4242' ],
	supply_date: '18 November 2026',
	translator: Translations::wordpress( 'my-plugin' ),
);

Download::send( $invoice->render()->render(), 'Invoice INV-2026-0042' );
exit;
```

Amounts are strings you have already formatted, so the document shows exactly
what the order screen did. `$invoice->save( $path )` writes a file instead.
`Receipt` (A5, for a completed sale) and `Statement` (a ledger with a running
balance, over as many pages as it takes) take the same parts.

Every label and value block also takes a list of pairs —
`[ [ 'Discount', '-€1.00' ], [ 'Discount', '-€2.00' ] ]` — which is what a loop
builds, and the only way to write the same label twice.

## Certificates

One landscape page that says somebody did something. Every word on it is
yours, because what a certificate says is different for every use:

```php
use SugarCommerce\Pdf\Templates\Certificate;

$certificate = new Certificate(
	branding:  new Branding( 'Northwind Audio', logo_image: __DIR__ . '/logo.png' ), // the name, where there is no logo
	heading:   'Certificate of completion',
	name:      'Ada Lovelace',
	statement: 'has completed',
	title:     'Mixing from scratch',
	details:   [ 'Date finished' => '18 November 2026', 'Given by' => 'Northwind Audio' ], // up to three, along the foot
);

Download::send( $certificate->render()->render( $certificate->metadata() ), 'Certificate' );
```

A long name or title gets smaller, then goes on to a second line. It is never
cut short.

## Address labels and packing slips

Addresses on a sheet of labels, or on 4 × 6 in labels one at a time:

```php
use SugarCommerce\Pdf\Models\Templates\{AddressLabel, LabelSheet};
use SugarCommerce\Pdf\Templates\AddressLabels;

$labels = new AddressLabels(
	labels: [
		new AddressLabel( [ 'Ada Lovelace', '4 Marine Parade', 'BRIGHTON', 'BN2 1TL' ], '#1042' ), // the order, small in a corner
	],
	sheet:  LabelSheet::L7165,                                      // 8 to an A4 sheet
	from:   'From: Northwind Audio, 12 Example Street, Dublin 2',   // '' for none
);

Download::send( $labels->render()->render(), 'Labels' );
```

| `LabelSheet` | Labels |
|---|---|
| `Printer` | one 4 × 6 in label at a time |
| `L7165`, `L7163`, `L7160` | 8, 14 or 21 to an A4 sheet |
| `Avery5163`, `Avery5160` | 10 or 30 to a Letter sheet |

An address is set as large as its label allows; a long one gets smaller, then
wraps. Print at 100%: "fit to page" moves every label off its place. This is an
address and nothing more -- postage and its barcode come from a carrier.

What goes in each parcel, one to a page and never with a price:

```php
use SugarCommerce\Pdf\Models\PageSize;
use SugarCommerce\Pdf\Models\Templates\{Branding, Parcel};
use SugarCommerce\Pdf\Templates\PackingSlips;

$slips = new PackingSlips(
	branding: new Branding( 'Northwind Audio', address: [ '12 Example Street', 'Dublin 2' ] ),
	parcels:  [
		new Parcel( [ 'Ada Lovelace', '4 Marine Parade' ], [ [ 'Logo T-shirt, large', 2 ] ], [ 'Order' => '#1042' ] ),
	],
	title:    'Packing slip',
	to:       'Ship to',
	item:     'Item',
	quantity: 'Quantity',
	note:     'Thank you for your order.',
	size:     PageSize::for_country( 'IE' ), // Letter in North America, A4 elsewhere
);
```

## The seller

`from` is printed under **FROM**, beside **BILLED TO** and the details: the
legal name, the address, the email, `VAT …` and `Company no. …`. Those are
mandatory particulars (Article 226 of the VAT Directive), and the wordmark at
the top is a trading name, often not the legal one.

```php
new Party(
	'Northwind Audio Ltd',
	[ '12 Example Street', 'Dublin 2', 'Ireland' ],
	email: 'accounts@northwind.example',
	tax_id: 'IE1234567X',
	registration: '654321', // printed as "Company no. 654321"
);
```

A `from` with no address of its own takes `Branding::$address`, so an address
set once on the branding is on every document. `Receipt` and `Statement` take a
`from:` too and print it under the wordmark.

The wordmark and the document's title share the top line. When a long name and
a long title would meet, both step down in size together, so the title stays the
larger (`Branding::masthead_sizes()`).

## Figures from minor units

Amounts on the page are strings, so the document shows what your order screen
showed. When the figures have not been worked out yet, `Totals` does it in
integers and formats every amount from the same numbers:

```php
use SugarCommerce\Pdf\Models\Templates\{Discount, Totals, TotalsLine};

$totals = new Totals(
	lines: [
		new TotalsLine( 'Drum Kit Vol. 2', 14900 ),                  // €149.00
		new TotalsLine( 'Vintage Keys', 8900, 2, note: 'Two seats' ),
		new TotalsLine( 'Printed workbook', 2500, rate: 0 ),         // its own rate
	],
	currency: 'EUR',
	rate: 23,
	discounts: [ Discount::percent( 'Discount (SPRING10)', 10 ), Discount::fixed( 'Voucher', 500 ) ],
);

new Invoice(
	// …
	items:     $totals->items(),
	totals:    $totals->rows(),       // Subtotal, each discount, VAT at each rate
	total:     $totals->total(),      // [ [ 'Total due', '€…' ] ]
	vat_lines: $totals->vat_lines(),
);

$totals->subtotal(); $totals->discount(); $totals->net(); $totals->tax(); $totals->gross(); // ints
$totals->by_rate(); // [ '23' => [ 'net' => …, 'tax' => … ], '0' => … ]
```

The rules are the ones a tax authority expects, each pinned by a test: VAT is
taken per rate on the total, not per line (they differ by a cent on some
invoices); half a cent rounds away from zero; discounts come off before tax, a
percentage being of the subtotal, and never take the total below nothing; with
mixed rates a discount is shared across them in proportion, largest remainder
first, so the shares add up to the cent. The exponent is the currency's — `¥`
has none, `KWD` three. `locale: 'de'` writes `1.234,56 €` through ext-intl; the
default `€1,234.56` is the same bytes on every server. An amount too large to
hold exactly throws rather than rounding, and so does a rate outside 0–100 or a
currency `sugarcommerce/money` does not know. `rows( Language::German )` gives
`Zwischensumme` and `MwSt. 19%`.

## Credit notes, quotes and the other kinds

```php
use SugarCommerce\Pdf\Models\Templates\DocumentKind;

new Invoice(
	// …
	kind:      DocumentKind::CreditNote,
	reference: 'INV-2026-0042',                            // printed as "Original invoice"
	total:     $totals->total( DocumentKind::CreditNote->total_label() ), // "Total credited"
);
```

| Kind | Title | Notes |
|---|---|---|
| `Invoice` | INVOICE | |
| `CreditNote` | CREDIT NOTE | needs a `reference`; "This credit note reverses the invoice referenced above…" |
| `DebitNote` | DEBIT NOTE | needs a `reference` |
| `Quote` | QUOTE | not a tax document; notes headed TERMS |
| `Proforma` | PROFORMA | says it is not a VAT invoice |
| `Receipt` | RECEIPT | "Paid in full." |
| `Reminder` | REMINDER | |
| `Remittance` | REMITTANCE ADVICE | addressed PAID TO |
| `SelfBilling` | SELF-BILLED INVOICE | the words "Self-billing" on its face; the supplier's VAT number required |
| `DeliveryNote` | DELIVERY NOTE | no prices, no totals; addressed DELIVER TO |
| `PurchaseOrder` | PURCHASE ORDER | addressed SUPPLIER |
| `OrderConfirmation` | ORDER CONFIRMATION | |

Each kind knows its `title()`, `total_label()`, `recipient_heading()`,
`notes_heading()`, `reference_label()` and `standing_note()`, all translated,
and whether it `shows_money()` or `is_tax_document()`. `compliance_warnings()`
asks nothing of a quote or a delivery note, and asks a credit note for the
invoice it reverses. The kind titles and headings are in all eleven languages;
the standing notes are English unless your translator has them (their keys are
`credit_note_note`, `proforma_note` and so on).

## Payment codes

```php
use SugarCommerce\Pdf\Models\Templates\PaymentCode;

new Invoice(
	// …
	notes:        'Pay by SEPA transfer, quoting INV-2026-0043.',
	payment_code: PaymentCode::epc( 'Northwind Audio Ltd', 'IE29 AIBK 9311 5212 3456 78', $totals->gross(), reference: 'INV-2026-0043' ),
);

new PaymentCode( 'https://example.com/verify/INV-2026-0043', 'Scan to verify' ); // any payload
```

The code is drawn beside the payment notes as vector squares, 92 points across,
with its caption under it ("Scan to pay", translated). `epc()` writes the
EPC069-12 payload a European banking app scans for a SEPA credit transfer, and
returns null rather than a code the app would reject: an amount that is not
0.01–999,999,999.99 euro (it takes cents), a name over 70 characters, a
reference over 140, something that is not an IBAN or a BIC. A newline in a field
cannot shift the fields after it. `Document::qr()` draws a code anywhere.

## VAT

```php
use SugarCommerce\Pdf\Models\Templates\{VatLine, VatTreatment};
use SugarCommerce\Pdf\Templates\Language;

new Invoice(
	// …
	vat: VatTreatment::ReverseCharge,
	vat_lines: [ new VatLine( rate: '0%', net: '€1,240.00', vat: '€0.00' ) ],
	supply_date: '1 August 2026',
	wording: Language::French, // or leave it to the document's language
);

$invoice->compliance_warnings();           // what the data is missing
$invoice->compliance_warnings_verifying(); // …and what the drawn page is missing
```

`Standard` prints nothing extra; `ReverseCharge` the Article 196 wording and
both VAT numbers; `IntraCommunitySupply` the Article 138 exemption; `Export`,
`SmallBusiness` (§19 UStG) and `Exempt` their notices. Beside the English, the
wording in German, French, Italian, Spanish or Dutch, citing that country's own
statute (`§ 13b UStG`, `article 283-2 du CGI`…): `wording:` picks one, a
document in one of those languages gets its own automatically, and
`german_notes: true` still means German. `VatTreatment::notes( Language )` and
`wording( Language )` give the lines. The wording wraps inside its box however
long it is.

The per-rate breakdown is printed where it adds something: with more than one
rate, or with a zero rating it evidences. At a single standard rate it would
repeat the totals, so it is left out.

`compliance_warnings()` checks what §14 UStG and Article 226 ask for — the
seller's name, address and VAT number, the customer's address, both VAT numbers
on a reverse charge, a number, a date of supply. `compliance_warnings_verifying()`
then asks the rendered page, as a reader would extract it, for the seller's
name, address lines and VAT number, the number, the date of supply, the total,
the customer's VAT number where it is required, the credit note's reference, the
VAT wording and the kind's standing note. A check of the data passes a template
that stopped drawing the seller; this one does not, and it reports a name no
font in reach could print as written (`東京` comes out as `??`).

## Languages

English, German, French, Spanish, Italian, Dutch, Portuguese, Swedish, Danish,
Norwegian and Finnish are built in:

```php
use SugarCommerce\Pdf\Templates\Language;

Language::site();               // the site's language, from determine_locale(); English outside WordPress
Language::from_locale( 'de_AT' );
Translations::wordpress( 'my-plugin' );                   // your translations first, then the site's language
Translations::wordpress( 'my-plugin', Language::German ); // your translations first, then German
```

`Translations::wordpress()` looks each English phrase up with `__()` in your
text domain, and a phrase your translation files do not cover falls through
to the built-in language — so a German site gets German invoices with no
translation work. `new Translations( $callable )` wraps any other translator.

The built-in wording is in these eleven, kept in `data/phrases.php`. Customer
names, addresses, items and your own wording can be in any European alphabet:
see [Fonts](#fonts).

## Fonts

A document is set in the PDF base fonts — Helvetica, Helvetica-Bold,
Helvetica-Oblique, Courier — which every reader has, so nothing is embedded
and an invoice in English, German or French is about 4 KB. Their metrics are
carried, so columns of figures right-align to the point.

Those fonts know Windows-1252 and nothing else. A word they cannot print as
written is drawn in **Noto Sans**, which comes with the library and covers
Latin with every European accent, Greek and Cyrillic. Only the glyphs used are
embedded — a page with one Ukrainian address grows by about 5 KB — and the
text still copies, searches and reads aloud as the letters it is. Nothing to
set up:

```php
$invoice = new Invoice( to: new Party( 'Ярослав Ковальчук', [ 'вул. Хрещатик, 22', 'Київ 01001' ] ), /* … */ );
```

A word is drawn in one face, never half in each. Text is put in composed form
first (`e` + a combining acute is `é`), and `Café £5 €5 “Zoë”` stays in
Helvetica, transcoded a character at a time without iconv so it comes out the
same on every server.

**Your brand's typeface.** Give the branding a family and every document is set
in it, headings in its bold:

```php
use SugarCommerce\Pdf\Models\FontFamily;

$brand = new Branding( 'Northwind Audio', typeface: FontFamily::files(
	__DIR__ . '/fonts/Inter-Regular.ttf',
	__DIR__ . '/fonts/Inter-Bold.ttf',
	__DIR__ . '/fonts/Inter-Italic.ttf',   // optional; italic falls back to the regular
) );

$brand = new Branding( 'Northwind Audio', typeface: FontFamily::noto_sans() ); // the bundled one, everywhere
```

A word the family lacks a glyph for falls back to the base font, then to Noto
Sans. On a `Document` of your own, `family( $family )` does the same, and
`fallback( $family )` chooses the fallback — a Noto CJK face for Japanese
names, say — or `fallback( null )` to embed nothing and print what
Windows-1252 lacks as its nearest letter (`Łódź` → `Lódz`) or `?`.
`substitutions()` lists every run that did not print as written. Layout code
asks for a role (`Font::Helvetica`, `Font::HelveticaBold`,
`Font::HelveticaOblique`, `Font::Courier`) and measures through the document —
`width()`, `fit()`, `lines()`, `ascender()`, `cap_height()`,
`baseline_in_band()` — so it is right in whichever face draws.

**What a font must be.** A static TrueType `.ttf`, read in PHP: `cmap` formats
4 and 12, `hmtx`, `glyf`/`loca` with composite glyphs (an `é` built from `e`
and an acute brings both), and the vertical metrics from `head`, `hhea`, `OS/2`
and `post`. It is embedded as a CIDFontType2 subset under Identity-H with a
`/W` widths array and a ToUnicode map, deflated, with a `ABCDEF+` subset tag.
Refused with a reason: PostScript-outline `.otf`, `.ttc` collections, WOFF,
variable fonts (a subset would print every weight as the default — use the
static instances), and fonts whose licence bits forbid embedding or subsetting.
No kerning or ligatures, as in the Swift writer this ports.

**Right-to-left and shaped scripts are out of scope.** Arabic, Hebrew, Syriac,
Thaana, N'Ko, the Indic scripts, Myanmar and Khmer need a shaping engine to
reorder and join letters; drawn a code point at a time they would come out
wrong in a way a reader who does not know the script could not tell. They are
printed as `?` and reported by `substitutions()` — even with a font that has
the glyphs. CJK and emoji are not refused: a fallback face that has them draws
them.

**The bundled font.** `fonts/NotoSans-Regular.ttf` and `NotoSans-Bold.ttf` are
Noto Sans 2.015 (the unhinted static build) with the shaping and kerning tables
and glyph names removed by `bin/trim-font` — 290 KB each, outlines untouched,
read only when a word needs them. Noto Sans is under the SIL Open Font License
1.1 (`fonts/OFL.txt`), with no Reserved Font Name. The OFL is a free licence
that lets the font be bundled and distributed with software under any licence,
GPL included — the font stays under the OFL as a separate work in the same
package, the way WordPress's own default themes ship OFL fonts — and it places
no condition on documents that embed it.

## Logos and pictures

Give the branding a PNG or JPEG and every invoice, receipt and statement
carries it at the top left, with the wordmark beside it:

```php
$brand = new Branding( 'Northwind Audio', logo_image: __DIR__ . '/assets/logo.png' );
```

The logo is as tall as the masthead's band — 34 points on an invoice, 30 on a
statement, 26 on a receipt — and as wide as its proportions make it, up to
four times the band; a wider one is drawn shorter, centred in the band, rather
than run into the title. A file that cannot be read falls back to `logo_path`,
the SVG path, when there is one. `logo_image` also takes an `Image` already
read, for a logo used on thousands of documents in one request.

On a document of your own:

```php
use SugarCommerce\Pdf\{Document, Image};
use SugarCommerce\Pdf\Models\{Align, Fit};

$pdf  = new Document();
$logo = Image::file( __DIR__ . '/assets/logo.png' ); // read and checked once

$pdf->image( $logo, $pdf->left(), $pdf->height() - 90, 120, 40 );                       // whole, in proportion, centred in the box
$pdf->image( $logo, $pdf->left(), 700, 120, 40, Fit::Contain, Align::Left );           // ...against the box's left edge
$pdf->image( __DIR__ . '/team.jpg', 300, 500, 200, 200, Fit::Cover );                  // covering the box, cut off at its edges
$pdf->image( __DIR__ . '/signature.png', 56, 120, 160, 50, Fit::Fill );                 // stretched to the box exactly

[ $width, $height ] = $logo->fitted( 120, 40 ); // the size Fit::Contain will draw, to lay out around it
$logo->width;  $logo->height;  $logo->aspect_ratio();
```

The box is given by its bottom-left corner, as everything on a PDF page is.
The same picture drawn again — on every page, from a footer, or read from the
same file twice — is embedded once.

**What it reads.** JPEG is passed through as it is, because a PDF reader
decodes JPEG itself: baseline and progressive, greyscale, colour and CMYK
(Photoshop's inverted CMYK is turned back with a `/Decode` array). An EXIF
orientation turns the picture the way a photo viewer would, so a photo taken
on its side is not printed on its side. EXIF, the camera's thumbnail, ICC
profiles and comments are left out of the file — where a photograph was taken
has no business on an invoice — and anything after the end of the image goes
too.

PNG is read in PHP. An opaque greyscale, colour or palette PNG of up to eight
bits goes in as its own compressed rows, which a PDF reads with the PNG
predictor — no decoding, only a check that the data is whole. Transparency
(an alpha channel, or a `tRNS` colour or palette entries), sixteen-bit samples
and interlacing are decoded: alpha becomes a soft mask, sixteen bits come down
to eight, and a palette stays a palette. GD and Imagick are not used: neither
is on every host, so the PHP decoder would be needed anyway, and with two
paths the one the tests prove would not be the one every server runs — GD
also rounds alpha to seven bits and turns palettes into true colour, and its
output depends on the libpng and zlib it was built with.

SVG files are not read. A logo drawn as paths goes in as its path data, the
`d` of each `<path>`, through `logo_path` or `svg_path()` — which is what the
Swift writer this ports does too.

**What it refuses.** Every refusal says why and what to do, so nothing goes
missing unsaid: a damaged or cut-short file (a failed checksum, image data
that ends early, a row filter PNG does not have), GIF, WebP, HEIC, TIFF and
BMP by name, JPEGs no reader decodes (lossless, arithmetic-coded,
hierarchical, twelve-bit), and anything too large — over 32 MB
(`Image::MAX_BYTES`), over 50 megapixels (`Image::MAX_PIXELS`), or, for a PNG
that has to be decoded, over 4 megapixels (`Image::MAX_DECODED_PIXELS`, about
half a second and 60 MB to decode). A deflate bomb is stopped as soon as it
passes the size the image can be, without inflating the rest. `Image::file()`
and `new Image( $bytes, 'logo.png' )` throw an `InvalidArgumentException`;
`image()` given a path records the reason instead and returns `false`, as does
a box with no size. A picture placed partly off the page is drawn and
reported, since the reader cuts it off. Ask the document:

```php
$pdf = $invoice->render();

foreach ( $pdf->image_warnings() as $warning ) { // footers included
	error_log( $warning ); // "logo.png is cut short: its image data ends before its last row."
}
```

`load_image( $path )` reads a picture the same way — an `Image`, or null and a
warning — for laying out around it before drawing.

## E-invoices: Factur-X and ZUGFeRD

Germany's B2B e-invoicing mandate is phasing in and France's follows; both
want an invoice a system can read without looking at the picture. Factur-X —
ZUGFeRD 2 in Germany, the same specification — is one PDF/A-3 file carrying
the invoice as Cross Industry Invoice XML: the page for the person, the XML
for the ledger. Make the invoice from a `Totals`, as usual, and give the same
`Totals` to a `FacturX` with the dates the XML states:

```php
use SugarCommerce\Pdf\Models\Templates\{FacturX, FacturXProfile, Party, Totals, TotalsLine};
use SugarCommerce\Pdf\Templates\Invoice;

$totals  = new Totals( [ new TotalsLine( 'Drum Kit Vol. 2 — studio licence', 14900 ) ], 'EUR', 23 );
$invoice = new Invoice(
	branding: $brand,
	number:   'INV-2026-0060',
	from:     new Party( 'Northwind Audio Ltd', [ '12 Example Street', 'Dublin 2' ], tax_id: 'IE1234567X', country: 'IE' ),
	to:       new Party( 'Klangwerk GmbH', [ 'Torstraße 109', '10119 Berlin' ], tax_id: 'DE811907980', country: 'DE' ),
	items:    $totals->items(),
	totals:   $totals->rows(),
	total:    $totals->total(),
);

$details = new FacturX(
	$totals,
	issued:  new DateTimeImmutable( '2026-11-18' ),
	profile: FacturXProfile::En16931,                   // the default
	due:     new DateTimeImmutable( '2026-12-18' ),      // or payment_terms: 'Within 30 days'
);

$problems = $invoice->factur_x_problems( $details );   // [] when it can be sent; each names its EN 16931 rule
$invoice->factur_x( $details )->save( 'INV-2026-0060.pdf', $invoice->metadata() );
$xml = $invoice->factur_x_xml( $details );             // the XML alone, for a portal that wants only that
```

`factur_x()` renders the invoice as PDF/A-3b and attaches `factur-x.xml`, with
the Factur-X extension schema in the XMP packet. It throws a
`FacturXException` listing every problem at once — rather than writing a file
the buyer's validator rejects days later — when the document is not an invoice
(a quote, a delivery note), when a particular the standard requires is missing
(the seller's VAT number and country, the buyer's country, the buyer's VAT
number under reverse charge, the delivery date and country of an
intra-community supply, a due date or terms when something is payable), when
the currency has three decimals (EN 16931 allows two), when VAT is charged
under a treatment that charges none, when the page's total or its lines are
not the ones the figures make, and when the page could not print a name as
written.

**Profiles.** The four a `Totals` can fill — the Swift `swift-invoice-pdf`
this ports writes the first two:

| Profile | Carries | Attached as |
|---|---|---|
| `Minimum` | header, parties, totals | `Data` |
| `BasicWl` | the same, with the VAT breakdown, discounts, payment terms and the buyer's address | `Data` |
| `Basic` | every line as well | `Alternative` |
| `En16931` | every line: what the German and French B2B mandates mean by an e-invoice | `Alternative` |

**From the same figures.** Each line's price, quantity, rate and note; one VAT
breakdown per rate, with the reason and VATEX code for reverse charge (`AE`),
intra-community supply (`K`), export (`G`) and exempt or small-business (`E`)
and `Z` for a standard-rated invoice's zero rate; each discount as an
allowance per rate, the same shares `Totals` took off; a credit note's
original invoice; a self-billed invoice's parties the right way round; dates
in the issuer's own time zone. `Party::$country` — a two-letter code, not
printed — is the one new field: the standard requires it, and reading it out
of an address guesses.

**Validated.** CI runs the UN/CEFACT CII D16B schema and the Factur-X
Schematron of each profile over 180 documents — every profile, VAT treatment
and kind — and veraPDF over every e-invoice. `bin/validators` fetches them
into `.validator/` (gitignored; pinned versions, nothing committed), and
`bin/validate-facturx.py` runs the schema and Schematron on any XML.

## PDF/A-3b

Any document can be written for archiving:

```php
use SugarCommerce\Pdf\Document;
use SugarCommerce\Pdf\Models\{Attachment, Relationship};

$pdf = ( new Document() )->archival(); // before drawing anything
$pdf->attach( new Attachment( 'order.json', $json, 'application/json', 'The order', Relationship::Source ) );

$invoice->render( archival: true ); // the templates take it too
```

An archival document embeds every font: the base-14 fonts cannot be, so text
is set in the document's family, or the bundled Noto Sans when it has none —
monospaced text too — and what no font in reach can print is a `?` in that
family, listed by `substitutions()`, never the `.notdef` glyph. It carries an
XMP packet that declares PDF/A-3 part B and agrees with the information
dictionary field for field and to the second, an sRGB output intent, a file
identifier made from the content, a `%PDF-1.7` header, and each attached file
as an associated file with its relationship. A CMYK JPEG cannot be drawn under
an sRGB output intent: `image()` refuses it and says so in
`image_warnings()` — save it as RGB. The text a reader extracts is the same
as from the ordinary document; Noto Sans is wider than Helvetica, so lines can
break in other places.

The sRGB profile is `sRGB-v2-micro.icc` from Clinton Ingram's
[Compact-ICC-Profiles](https://github.com/saucecontrol/Compact-ICC-Profiles):
456 bytes, released under CC0 1.0 (`icc/LICENSE.txt`), so it carries no
condition at all.

## A document of your own

```php
use SugarCommerce\Pdf\{Document, Table};
use SugarCommerce\Pdf\Models\{Align, Color, PageSize};

$pdf = new Document( PageSize::A4, margin: 48.0 );

$pdf->language( 'en-GB' )   // /Lang, for screen readers and validators
	->keep_clear( 16 );     // a band above the bottom margin for the footer

$pdf->heading( 'Sales by product' )
	->text( 'November 2026', color: Color::grey( 120 ) )
	->rule();

( new Table( [ 'Product', 'Sold', 'Revenue' ] ) )
	->widths( [ 0.6, 0.15, 0.25 ] )
	->align( [ 1 => Align::Right, 2 => Align::Right ] )
	->striped()
	->wrap()                                       // long cells wrap instead of ending in ...
	->row( [ 'Drum Kit Vol. 2', '41', '£6,109.00' ], 'Studio and agency licences' ) // a note under the first cell
	->rows( $rows )
	->draw( $pdf ); // the header repeats on every page the table reaches

$pdf->block( $terms, $pdf->left(), $pdf->content_width(), 8.5 ); // wrapped, and onto the next page if need be
$pdf->qr( 'https://example.com', $pdf->right() - 90, 60, 90 );

$pdf->on_each_page( fn ( Document $pdf, int $page ) => $pdf->text_at( "Page {$page}", $pdf->right() - 40, 30, 8.0 ) );

$bytes = $pdf->render( [ 'Title' => 'Sales by product' ] );
```

`cell()`, `banded()` and `text_at()` place one line in a box, a band or at a
point; `block()` wraps text to a column and starts a new page when it reaches the
bottom, and `block_height()`, `lines()`, `width()` and `fit()` measure first.
`columns()`, `gap()`, `page_break()`, `break_if_needed()` and `page_room()` move
the flow. A wrapped table row grows to its tallest cell and is never split
across two pages unless it is taller than a page, when it continues line by line
under the repeated header. `svg_path()` draws the `d` of an SVG `<path>` — a
logo — and draws nothing for a value that is not one; `image()` draws a PNG or
JPEG (see [Logos and pictures](#logos-and-pictures)). `drawn_text()` lists every
run of text drawn, footers included, as a reader will extract it. Pass
`'CreationDate' => $timestamp` and the same document renders to the same bytes,
for a snapshot test; `Invoice::save( $path, [ 'CreationDate' => … ] )` passes it
through.

## Stamping an existing PDF

A buyer's copy of an ebook with "Licensed to Pat Buyer · pat@example.com ·
Order #1234" along the foot of every page:

```php
use SugarCommerce\Pdf\Stamping\{Position, Refused, Stamp, Stamper};
use SugarCommerce\Pdf\Models\Color;

try {
	$result = Stamper::stamp(
		$original,                       // a file on this server; never changed
		$copy,                           // written, or replaced
		new Stamp(
			'Licensed to Pat Buyer · pat@example.com · Order #1234',
			position: Position::BottomCenter, // or BottomLeft, BottomRight, TopLeft, TopCenter, TopRight
			size: 8,                          // points; made smaller to fit, then cut short with …
			margin: 18,                       // from the edges of the page as shown
			color: Color::hex( '#6e6e6e' ),
			opacity: 0.8,
			subject: 'Licensed to Pat Buyer', // the document's /Subject, unless it has XMP
		),
		microtime( true ) + 10,           // give up after ten seconds; 0 for never
	);

	$result->pages; $result->font; $result->exact; // 212, 'Helvetica', true
} catch ( Refused $refused ) {
	$refused->reason; // encrypted, damaged, unsupported, too_large, too_slow, not_pdf, unwritable
	// Nothing is left at $copy: hand over the original, or nothing.
}
```

The copy is the original byte for byte, then an incremental update (ISO 32000
§7.5.6): each page written again with one more content stream and a font and
a transparency added to its resources under names it does not already use,
and a cross-reference section for those objects alone — a table after a
table, a stream after a stream. Nothing of the original is rewritten,
recompressed or even decoded, so a 90 MB file with three hundred pages is
stamped in hundredths of a second with a few megabytes of memory: the copy
is a stream copy, and the stamp's drawing is shared by every page of the
same size. The original's drawing is wrapped in `q`/`Q`, so whatever state
it leaves behind is put back before the stamp.

It reads what real files are made of: classic cross-reference tables,
the cross-reference and object streams of PDF 1.5 (with their PNG
predictors), hybrids, files already updated many times — free entries and
all — linearised files, page trees of any depth whose pages inherit their
resources, boxes and turn, and `/Contents` as one stream, an array, a
reference to an array, or nothing. The stamp goes along the edge of the page
as it is shown — inside the CropBox, whatever the `/Rotate` — and, after
writing, the copy is read back and every page checked for it. A table whose
offsets are a few bytes out, a `startxref` that misses, junk after `%%EOF`:
read as viewers read them.

The line is set in Helvetica when Windows-1252 has every character, which
embeds nothing. Greek, Cyrillic, Polish and the rest of Europe are set in a
subset of Noto Sans (or `family:`, a `FontFamily` of your own — a CJK face
for Chinese names). What neither can print loses its accents or becomes `?`,
and `$result->exact` says so.

**Refused**, with nothing written: an encrypted file (any password, RC4 or
AES — an update in the clear would not be read); a file with no PDF header,
no `startxref`, or a cross-reference section that is not there; a page tree
that loops or has no pages; a cross-reference or object stream encoded with
anything but Flate or ASCIIHex, or inflating past 64 MB; more than 100,000
pages, or half a million values in one object; and the deadline passing. `Stamper::check( $path )` asks the same
questions without writing anything.

## The first pages of an existing PDF

A preview of a book, a course or a score -- its first five pages as a small
PDF of their own, which never holds the rest:

```php
use SugarCommerce\Pdf\Excerpting\{Excerpt, Refused};

try {
	$made = Excerpt::first( $book, $preview, 5, microtime( true ) + 10 );

	$made->pages; $made->total; $made->bytes; // 5, 212, 184320
} catch ( Refused $refused ) {
	$refused->reason; // encrypted, damaged, unsupported, too_large, too_slow, not_pdf, unwritable
	// Nothing is left at $preview.
}
```

Unlike a stamp, this is a new file written from nothing: a catalogue, a page
tree and the pages taken, and only the objects those pages reach -- their
drawing, fonts, pictures and forms, copied byte for byte, never decoded.
What a page points at elsewhere is not followed: its links and notes
(`/Annots`), the outline, the structure tree, the other pages. A reference
that would reach another page, the page tree or the catalogue is written as
null, so nothing of the rest can come across inside something a page does
use. Each page keeps what it inherited (resources, boxes, turn) written on
itself. The excerpt is read back before it is handed over; a book with fewer
pages than asked for gives all it has.

## Downloads

`Download::send( $bytes, $filename, $inline )` calls `nocache_headers()` when
WordPress is there, sends the headers and the bytes, and leaves the `exit` to
you; it sends nothing once output has started. `Download::headers()` gives the
same headers as an array, for a REST response or a framework. The file name
is usually an order number and a customer's name, and it goes into a header:
line breaks, quotes and path separators are taken out, `filename` is plain
ASCII (`Müller` becomes `Muller`), the name as written travels in
`filename*`, and it always ends `.pdf`.

## Tests

```bash
composer test                  # PHPUnit, with smalot/pdfparser reading every page back
UPDATE_GOLDEN=1 composer test  # after a deliberate change: rewrite the golden files, then read the diff
```

`tests/golden/` holds seventeen documents — an invoice, a reverse charge with a
SEPA code, a credit note, a proforma, a delivery note, mixed rates, a
three-page invoice, a French intra-community supply, a receipt, a statement,
an invoice in Cyrillic, Greek and Polish, one set in Noto Sans, an invoice
with a transparent PNG logo, a receipt with a JPEG one and a certificate — as PDFs
and as `pdftotext -layout` reads them. They double as a gallery. A PDF is
compared with every stream inflated, so every object, operator and font byte
counts but two zlib builds deflating alike does not. With poppler and qpdf
installed (`brew install poppler qpdf`; CI installs `poppler-utils` and
`qpdf`) the suite also runs `qpdf --check` on each, checks with `pdffonts`
that every font is a base font or an embedded subset, and reads the Cyrillic,
Greek, Polish, `€` and `£` back through both poppler and smalot, and lists
every picture with `pdfimages -list`; without the tools those tests are
skipped, except in CI, where they fail.

The image readers are tested against PNGs the suite builds to order — every
colour type at every bit depth, each row filter, interlaced and not, palette
and colour-key transparency — whose pixels are compared three ways: with what
was built, with what poppler's `pdfimages` decodes from the finished PDF, and
(where GD is installed) with what libpng reads from the file. Each EXIF
orientation is rendered by `pdftoppm` and checked against the specification's
own description of it; so is a CMYK JPEG's colour. Damaged, truncated,
oversized and hostile files — a deflate bomb among them — are each refused with
their reason. The decoder, the placement and the embedding were mutation-checked:
every change that alters a result fails the suite.

The stamper is tested against a corpus of every shape it reads — this
library's golden documents, a file from macOS's Quartz, files qpdf made over
(object streams, linearised, turned), and files built by hand in
`tests/Support/Corpus.php` (a hybrid, two incremental updates, inherited
resources and turns, every shape of `/Contents`, an off-origin CropBox,
offsets a few bytes out, a deep page tree). Each copy has to start with its
original's bytes, read back with every page, show the stamp and every word
the page had, and pass `qpdf --check` wherever the original did; poppler's
word boxes place the stamp on portrait, landscape and turned pages.
Encrypted (RC4 and AES-256, `tests/stamping/`), truncated and damaged files
are refused with nothing left behind. Its rules were mutation-checked.

The TrueType reader and subsetter are tested against fonts the suite builds to
order — format 4 and 12 maps, short and long `loca`, composites of composites
with every transform size, damaged and hostile files — and against the bundled
Noto Sans.

PDF/A and Factur-X are marked by the reference validators. `bin/validators`
fetches veraPDF and the CII schema and Factur-X Schematron (CI does this before
the tests); veraPDF then passes every golden document, made archival, and four
golden e-invoices — one per profile, kept as PDF, XML and text — as PDF/A-3b,
and the schema and Schematron pass the XML of every profile, VAT treatment and
kind. Each archival fixture also has to read back as the same text as the
ordinary one, with only embedded subsets in `pdffonts`. Every rule on its own —
the XMP fields, the output intent, the attachment's relationship, each refusal,
each figure — has a test that names it, and those were mutation-checked.

```bash
bin/validators            # veraPDF (needs java) and the XML validators (needs python3, xmllint)
composer test             # then runs them too
```

## What it does not do

* No GIF, WebP, HEIC or TIFF, and no SVG files — PNG and JPEG, plus SVG path data (see [Logos and pictures](#logos-and-pictures))
* No right-to-left or shaped scripts — Arabic, Hebrew, the Indic scripts — and no kerning or ligatures (see [Fonts](#fonts)); mPDF does those
* No Factur-X Extended or XRechnung profiles, and no PDF/A levels but 3b — no tagged PDF, so not PDF/A-3a or PDF/UA
* No HTML or CSS
* No forms, encryption or signatures, and no reading of existing PDFs beyond what stamping needs — so no turning someone else's PDF into an e-invoice, and no stamping an encrypted one
* A stamped copy of a signed PDF still opens, but its signature no longer covers the whole file, and a viewer says so

For those, use a full library. This one is for documents you generate.

## Layout

* `src/Document.php` (with `src/Traits/Document/`), `Table.php`, `Image.php` and
  `Download.php`: drawing a document and sending it.
* `src/Fonts/`, `src/Images/`, `src/Output/`, `src/Support/`: reading TrueType,
  JPEG, PNG and SVG, writing the file and its PDF/A-3 parts.
* `src/Templates/`: the built-in invoice, receipt, statement and certificate, the Factur-X
  writer and the wording (`Language`, `Translations`, `Translator`).
* `src/Reading/` (with `src/Traits/Reader/`): reading an existing PDF — the
  object syntax, cross-reference sections, object streams and the page tree.
  `src/Stamping/` (with `src/Traits/Stamper/`): the stamp, where it goes, and
  the incremental update. `src/Excerpting/`: the first pages as a file of
  their own.
* `src/Models/`: data shapes. At the top the drawing vocabulary (`Align`, `Fit`,
  `Color`, `Font`, `FontFamily`, `PageSize`, `Orientation`, `Attachment`,
  `Relationship`); in `Models/Templates/` what a template is given (`Party`,
  `LineItem`, `Totals` and its lines, `Discount`, `Branding`, `PaymentCode`,
  `FacturX`, `DocumentKind`, `VatTreatment`, `FacturXProfile`).

## Security

* Text cannot break out of its PDF string: `(`, `)` and `\` are escaped, control characters dropped, and metadata that is not ASCII goes in as UTF-16 hex
* A number that is not finite or is out of the format's range never reaches the content stream, and SVG path data that is prose draws nothing
* A language tag is written only when it is a well-formed tag
* A logo or a font is read only from a path on this server: no URL or stream wrapper (`ftp://`, `phar://`) is followed, and the file is measured before it is read (32 MB for a picture, 64 MB for a font)
* A damaged or hostile PNG, JPEG or TrueType file is refused with its reason, never read past its end or looped over; a deflate bomb is stopped without inflating it, and a picture over 50 megapixels (4 decoded in PHP) is refused
* The e-invoice XML and the XMP packet are escaped, and never carry a character XML forbids, U+FFFE and U+FFFF included
* A payment code's fields are single lines and its IBAN and BIC are checked, so no value can add a line to the payment instructions
* A download's file name loses line breaks, quotes and path separators, and an attachment's name loses its folders
* Very long unbroken text wraps and truncates in linear time
* A PDF being stamped is read in pieces from a path on this server (no stream wrapper), never whole; nesting is bounded, a page tree that loops or lists a page twice is refused, streams inflate a piece at a time to a limit, and the copy is checked before it is returned

## Requirements

* PHP 8.3 or later, with `iconv`, `mbstring` and `zlib` (`intl`, when present, composes accents before printing, takes them off letters Windows-1252 lacks when there is no fallback font, and serves `Totals`' `locale`)
* `sugarcommerce/money`, `sugarcommerce/qr` and `sugarcommerce/display`
* WordPress 7.2 or later — optional: without it the language is English and downloads skip `nocache_headers()`

## License

GPL-2.0-or-later
