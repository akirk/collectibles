<?php
/**
 * Declarative field schema for the different kinds of collections.
 *
 * Everything the app knows about coins, stamps, banknotes and friends lives
 * here: which extra fields a kind has, and which condition scale it is graded
 * on. Templates render forms and detail views straight from these arrays, so
 * supporting a new kind of collectible means adding one entry below.
 *
 * @package Collectibles
 */

namespace Collectibles;

/**
 * Field and grading definitions per collection kind.
 */
class Schema {
	public const KIND_COINS     = 'coins';
	public const KIND_STAMPS    = 'stamps';
	public const KIND_BANKNOTES = 'banknotes';
	public const KIND_CARDS     = 'cards';
	public const KIND_RECORDS   = 'records';
	public const KIND_BOOKS     = 'books';
	public const KIND_COMICS    = 'comics';
	public const KIND_WATCHES   = 'watches';
	public const KIND_BRICKS    = 'bricks';
	public const KIND_OTHER     = 'other';

	public const STATUS_OWNED     = 'owned';
	public const STATUS_WANTED    = 'wanted';
	public const STATUS_ORDERED   = 'ordered';
	public const STATUS_DUPLICATE = 'duplicate';
	public const STATUS_FOR_SALE  = 'for_sale';
	public const STATUS_SOLD      = 'sold';

	/**
	 * All collection kinds, keyed by slug.
	 *
	 * Each kind provides a label, an icon, the extra fields its items carry,
	 * the condition scale those items are graded on, and optionally the wording
	 * for the shared catalog number field.
	 *
	 * @return array<string, array>
	 */
	public static function get_kinds(): array {
		return array(
			self::KIND_COINS     => array(
				'label'   => __( 'Coins', 'collectibles' ),
				'noun'    => __( 'Coin', 'collectibles' ),
				'icon'    => '🪙',
				'thumb'   => '1 / 1',
				'catalog' => array(
					'label'       => __( 'Catalog number', 'collectibles' ),
					'placeholder' => __( 'e.g. KM# 2889', 'collectibles' ),
					'codes'       => array( 'KM' ),
				),
				'fields'  => array(
					array(
						'key'            => 'denomination',
						'numista_exempt' => true,
						'public'         => true,
						'label'          => __( 'Denomination', 'collectibles' ),
						'type'           => 'text',
						'placeholder'    => __( 'e.g. 5 Schilling', 'collectibles' ),
					),
					array(
						'key'         => 'mint',
						'public'      => true,
						'label'       => __( 'Mint', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. Vienna', 'collectibles' ),
					),
					array(
						'key'    => 'mint_mark',
						'public' => true,
						'label'  => __( 'Mint mark', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'         => 'issuer',
						'public'      => true,
						'label'       => __( 'Issued by', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'The bank or authority', 'collectibles' ),
					),
					array(
						'key'         => 'composition',
						'public'      => true,
						'label'       => __( 'Composition', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. .900 silver', 'collectibles' ),
					),
					array(
						'key'    => 'weight_g',
						'public' => true,
						'label'  => __( 'Weight', 'collectibles' ),
						'type'   => 'number',
						'step'   => '0.01',
						'unit'   => __( 'g', 'collectibles' ),
					),
					array(
						'key'    => 'diameter_mm',
						'public' => true,
						'label'  => __( 'Diameter', 'collectibles' ),
						'type'   => 'number',
						'step'   => '0.1',
						'unit'   => __( 'mm', 'collectibles' ),
					),
					self::get_numista_field(),
				),
				'grades'  => array(
					'ms' => __( 'Mint State (MS)', 'collectibles' ),
					'au' => __( 'About Uncirculated (AU)', 'collectibles' ),
					'xf' => __( 'Extremely Fine (XF)', 'collectibles' ),
					'vf' => __( 'Very Fine (VF)', 'collectibles' ),
					'f'  => __( 'Fine (F)', 'collectibles' ),
					'vg' => __( 'Very Good (VG)', 'collectibles' ),
					'g'  => __( 'Good (G)', 'collectibles' ),
					'ag' => __( 'About Good (AG)', 'collectibles' ),
					'p'  => __( 'Poor (P)', 'collectibles' ),
				),
			),
			self::KIND_STAMPS    => array(
				'label'   => __( 'Stamps', 'collectibles' ),
				'noun'    => __( 'Stamp', 'collectibles' ),
				'icon'    => '✉️',
				'thumb'   => '4 / 5',
				'catalog' => array(
					'label'       => __( 'Catalog number', 'collectibles' ),
					'placeholder' => __( 'e.g. Michel 578, Scott 364', 'collectibles' ),
				),
				'fields'  => array(
					array(
						'key'            => 'denomination',
						'numista_exempt' => true,
						'public'         => true,
						'label'          => __( 'Face value', 'collectibles' ),
						'type'           => 'text',
						'placeholder'    => __( 'e.g. 50 Groschen', 'collectibles' ),
					),
					array(
						'key'    => 'color',
						'public' => true,
						'label'  => __( 'Colour', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'         => 'perforation',
						'public'      => true,
						'label'       => __( 'Perforation', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. 12½ × 13', 'collectibles' ),
					),
					array(
						'key'    => 'watermark',
						'public' => true,
						'label'  => __( 'Watermark', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'     => 'gum',
						'public'  => true,
						'label'   => __( 'Gum', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'never_hinged' => __( 'Never hinged', 'collectibles' ),
							'hinged'       => __( 'Hinged', 'collectibles' ),
							'no_gum'       => __( 'No gum', 'collectibles' ),
							'regummed'     => __( 'Regummed', 'collectibles' ),
						),
					),
					array(
						'key'         => 'cancellation',
						'public'      => true,
						'label'       => __( 'Cancellation', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. first day, Vienna 1934', 'collectibles' ),
					),
				),
				'grades'  => array(
					'superb'    => __( 'Superb', 'collectibles' ),
					'xf'        => __( 'Extremely Fine', 'collectibles' ),
					'vf'        => __( 'Very Fine', 'collectibles' ),
					'f'         => __( 'Fine', 'collectibles' ),
					'average'   => __( 'Average', 'collectibles' ),
					'defective' => __( 'Defective', 'collectibles' ),
				),
			),
			self::KIND_BANKNOTES => array(
				'label'   => __( 'Banknotes', 'collectibles' ),
				'noun'    => __( 'Banknote', 'collectibles' ),
				'icon'    => '💵',
				'thumb'   => '2 / 1',
				'catalog' => array(
					'label'       => __( 'Pick number', 'collectibles' ),
					'placeholder' => __( 'e.g. P-129a', 'collectibles' ),
					'codes'       => array( 'P' ),
				),
				'fields'  => array(
					array(
						'key'            => 'denomination',
						'numista_exempt' => true,
						'public'         => true,
						'label'          => __( 'Denomination', 'collectibles' ),
						'type'           => 'text',
					),
					array(
						'key'   => 'serial_number',
						'label' => __( 'Serial number', 'collectibles' ),
						'type'  => 'text',
					),
					array(
						'key'         => 'issuer',
						'public'      => true,
						'label'       => __( 'Issued by', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'The bank or authority', 'collectibles' ),
					),
					array(
						'key'    => 'printer',
						'public' => true,
						'label'  => __( 'Printer', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'    => 'signature',
						'public' => true,
						'label'  => __( 'Signatures', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'    => 'watermark',
						'public' => true,
						'label'  => __( 'Watermark', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'         => 'series',
						'public'      => true,
						'label'       => __( 'Series', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. 1966 Series', 'collectibles' ),
					),
					array(
						'key'         => 'dimensions',
						'public'      => true,
						'label'       => __( 'Dimensions', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. 132 × 65 mm', 'collectibles' ),
					),
					self::get_numista_field(),
				),
				'grades'  => array(
					'unc' => __( 'Uncirculated (UNC)', 'collectibles' ),
					'au'  => __( 'About Uncirculated (AU)', 'collectibles' ),
					'xf'  => __( 'Extremely Fine (XF)', 'collectibles' ),
					'vf'  => __( 'Very Fine (VF)', 'collectibles' ),
					'f'   => __( 'Fine (F)', 'collectibles' ),
					'vg'  => __( 'Very Good (VG)', 'collectibles' ),
					'g'   => __( 'Good (G)', 'collectibles' ),
					'p'   => __( 'Poor (P)', 'collectibles' ),
				),
			),
			self::KIND_CARDS     => array(
				'label'   => __( 'Trading cards', 'collectibles' ),
				'noun'    => __( 'Card', 'collectibles' ),
				'icon'    => '🃏',
				'thumb'   => '5 / 7',
				'catalog' => array(
					'label'       => __( 'Catalog number', 'collectibles' ),
					'placeholder' => __( 'e.g. Beckett 12', 'collectibles' ),
				),
				'fields'  => array(
					array(
						'key'    => 'set_name',
						'public' => true,
						'label'  => __( 'Set', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'    => 'card_number',
						'public' => true,
						'label'  => __( 'Card number', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'         => 'subject',
						'public'      => true,
						'label'       => __( 'Subject', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'Player, character, …', 'collectibles' ),
					),
					array(
						'key'    => 'manufacturer',
						'public' => true,
						'label'  => __( 'Manufacturer', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'         => 'variant',
						'public'      => true,
						'label'       => __( 'Variant', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. holo, refractor', 'collectibles' ),
					),
					array(
						'key'         => 'grader',
						'public'      => true,
						'label'       => __( 'Graded by', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. PSA, BGS', 'collectibles' ),
					),
				),
				'grades'  => array(
					'gem_mint'  => __( 'Gem Mint (10)', 'collectibles' ),
					'mint'      => __( 'Mint (9)', 'collectibles' ),
					'nm_mt'     => __( 'Near Mint–Mint (8)', 'collectibles' ),
					'nm'        => __( 'Near Mint (7)', 'collectibles' ),
					'ex_mt'     => __( 'Excellent–Mint (6)', 'collectibles' ),
					'ex'        => __( 'Excellent (5)', 'collectibles' ),
					'vg_ex'     => __( 'Very Good–Excellent (4)', 'collectibles' ),
					'vg'        => __( 'Very Good (3)', 'collectibles' ),
					'good'      => __( 'Good (2)', 'collectibles' ),
					'poor_fair' => __( 'Poor–Fair (1)', 'collectibles' ),
				),
			),
			self::KIND_RECORDS   => array(
				'label'   => __( 'Records', 'collectibles' ),
				'noun'    => __( 'Record', 'collectibles' ),
				'icon'    => '💿',
				'thumb'   => '1 / 1',
				'catalog' => array(
					'label'       => __( 'Catalog number', 'collectibles' ),
					'placeholder' => __( 'e.g. Blue Note BLP 1577', 'collectibles' ),
				),
				'fields'  => array(
					array(
						'key'    => 'artist',
						'public' => true,
						'label'  => __( 'Artist', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'    => 'label_name',
						'public' => true,
						'label'  => __( 'Label', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'     => 'format',
						'public'  => true,
						'label'   => __( 'Format', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'lp'      => __( '12" LP', 'collectibles' ),
							'ep'      => __( '10" EP', 'collectibles' ),
							'single'  => __( '7" single', 'collectibles' ),
							'shellac' => __( '78 rpm shellac', 'collectibles' ),
							'boxset'  => __( 'Box set', 'collectibles' ),
						),
					),
					array(
						'key'     => 'speed',
						'public'  => true,
						'label'   => __( 'Speed', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'33' => __( '33⅓ rpm', 'collectibles' ),
							'45' => __( '45 rpm', 'collectibles' ),
							'78' => __( '78 rpm', 'collectibles' ),
						),
					),
					array(
						'key'         => 'pressing',
						'public'      => true,
						'label'       => __( 'Pressing', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. first pressing, reissue', 'collectibles' ),
					),
					array(
						'key'     => 'sleeve_condition',
						'public'  => true,
						'label'   => __( 'Sleeve condition', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'm'       => __( 'Mint (M)', 'collectibles' ),
							'nm'      => __( 'Near Mint (NM)', 'collectibles' ),
							'vg_plus' => __( 'Very Good Plus (VG+)', 'collectibles' ),
							'vg'      => __( 'Very Good (VG)', 'collectibles' ),
							'g'       => __( 'Good (G)', 'collectibles' ),
							'f'       => __( 'Fair (F)', 'collectibles' ),
							'p'       => __( 'Poor (P)', 'collectibles' ),
						),
					),
				),
				'grades'  => array(
					'm'       => __( 'Mint (M)', 'collectibles' ),
					'nm'      => __( 'Near Mint (NM)', 'collectibles' ),
					'vg_plus' => __( 'Very Good Plus (VG+)', 'collectibles' ),
					'vg'      => __( 'Very Good (VG)', 'collectibles' ),
					'g'       => __( 'Good (G)', 'collectibles' ),
					'f'       => __( 'Fair (F)', 'collectibles' ),
					'p'       => __( 'Poor (P)', 'collectibles' ),
				),
			),
			self::KIND_BOOKS     => array(
				'label'   => __( 'Books', 'collectibles' ),
				'noun'    => __( 'Book', 'collectibles' ),
				'icon'    => '📚',
				'thumb'   => '3 / 4',
				'catalog' => array(
					'provider'    => 'books',
					'label'       => __( 'Catalog number', 'collectibles' ),
					'placeholder' => __( 'e.g. LCCN, OCLC', 'collectibles' ),
				),
				'fields'  => array(
					array(
						'key'    => 'author',
						'public' => true,
						'label'  => __( 'Author', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'         => 'series',
						'public'      => true,
						'label'       => __( 'Series', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. Discworld', 'collectibles' ),
					),
					array(
						'key'         => 'series_index',
						'public'      => true,
						'label'       => __( 'Number in series', 'collectibles' ),
						'type'        => 'number',
						'step'        => 'any',
						'min'         => '0',
						'placeholder' => __( 'e.g. 1 or 0.5', 'collectibles' ),
					),
					array(
						'key'         => 'language',
						'public'      => true,
						'label'       => __( 'Language', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. English; German', 'collectibles' ),
					),
					array(
						'key'    => 'publisher',
						'public' => true,
						'label'  => __( 'Publisher', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'         => 'edition',
						'public'      => true,
						'label'       => __( 'Edition', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. first edition', 'collectibles' ),
					),
					array(
						'key'               => 'isbn',
						'sanitize_callback' => array( Books::class, 'normalize_isbn' ),
						'link'              => 'https://openlibrary.org/isbn/%s',
						'placeholder'       => __( 'ISBN-10 or ISBN-13, with or without hyphens', 'collectibles' ),
						'public'            => true,
						'label'             => __( 'ISBN', 'collectibles' ),
						'type'              => 'text',
					),
					array(
						'key'     => 'binding',
						'public'  => true,
						'label'   => __( 'Binding', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'hardcover' => __( 'Hardcover', 'collectibles' ),
							'paperback' => __( 'Paperback', 'collectibles' ),
							'leather'   => __( 'Leather', 'collectibles' ),
							'spiral'    => __( 'Spiral', 'collectibles' ),
						),
					),
					array(
						'key'     => 'dust_jacket',
						'public'  => true,
						'label'   => __( 'Dust jacket', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'present'   => __( 'Present', 'collectibles' ),
							'absent'    => __( 'Absent', 'collectibles' ),
							'facsimile' => __( 'Facsimile', 'collectibles' ),
						),
					),
				),
				'grades'  => array(
					'as_new' => __( 'As New', 'collectibles' ),
					'fine'   => __( 'Fine', 'collectibles' ),
					'vg'     => __( 'Very Good', 'collectibles' ),
					'good'   => __( 'Good', 'collectibles' ),
					'fair'   => __( 'Fair', 'collectibles' ),
					'poor'   => __( 'Poor', 'collectibles' ),
				),
			),
			self::KIND_COMICS    => array(
				'label'   => __( 'Comics', 'collectibles' ),
				'noun'    => __( 'Comic', 'collectibles' ),
				'icon'    => '💥',
				'thumb'   => '2 / 3',
				'catalog' => array(
					'label'       => __( 'Catalog number', 'collectibles' ),
					'placeholder' => __( 'e.g. JUL230123, or an ISBN for a collected edition', 'collectibles' ),
				),
				'fields'  => array(
					array(
						'key'         => 'series',
						'public'      => true,
						'label'       => __( 'Series', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. Detective Comics', 'collectibles' ),
					),
					array(
						'key'         => 'issue_number',
						'public'      => true,
						'label'       => __( 'Issue', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. 27', 'collectibles' ),
					),
					array(
						'key'         => 'volume',
						'public'      => true,
						'label'       => __( 'Volume', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. 2', 'collectibles' ),
					),
					array(
						'key'    => 'publisher',
						'public' => true,
						'label'  => __( 'Publisher', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'    => 'writer',
						'public' => true,
						'label'  => __( 'Writer', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'    => 'artist',
						'public' => true,
						'label'  => __( 'Artist', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'     => 'format',
						'public'  => true,
						'label'   => __( 'Format', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'issue'     => __( 'Single issue', 'collectibles' ),
							'annual'    => __( 'Annual or special', 'collectibles' ),
							'paperback' => __( 'Trade paperback', 'collectibles' ),
							'hardcover' => __( 'Hardcover', 'collectibles' ),
							'omnibus'   => __( 'Omnibus', 'collectibles' ),
							'magazine'  => __( 'Magazine', 'collectibles' ),
						),
					),
					array(
						'key'         => 'variant',
						'public'      => true,
						'label'       => __( 'Variant', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. 1:25 incentive cover', 'collectibles' ),
					),
					array(
						'key'         => 'grader',
						'public'      => true,
						'label'       => __( 'Graded by', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. CGC, CBCS', 'collectibles' ),
					),
				),
				'grades'  => array(
					'gm'    => __( 'Gem Mint (10.0)', 'collectibles' ),
					'm'     => __( 'Mint (9.9)', 'collectibles' ),
					'nm_m'  => __( 'Near Mint/Mint (9.8)', 'collectibles' ),
					'nm'    => __( 'Near Mint (9.4)', 'collectibles' ),
					'vf_nm' => __( 'Very Fine/Near Mint (9.0)', 'collectibles' ),
					'vf'    => __( 'Very Fine (8.0)', 'collectibles' ),
					'fn_vf' => __( 'Fine/Very Fine (7.0)', 'collectibles' ),
					'fn'    => __( 'Fine (6.0)', 'collectibles' ),
					'vg_fn' => __( 'Very Good/Fine (5.0)', 'collectibles' ),
					'vg'    => __( 'Very Good (4.0)', 'collectibles' ),
					'gd_vg' => __( 'Good/Very Good (3.0)', 'collectibles' ),
					'gd'    => __( 'Good (2.0)', 'collectibles' ),
					'fr'    => __( 'Fair (1.0)', 'collectibles' ),
					'pr'    => __( 'Poor (0.5)', 'collectibles' ),
				),
			),
			self::KIND_WATCHES   => array(
				'label'   => __( 'Watches', 'collectibles' ),
				'noun'    => __( 'Watch', 'collectibles' ),
				'icon'    => '⌚',
				'thumb'   => '1 / 1',
				'catalog' => array(
					'label'       => __( 'Reference number', 'collectibles' ),
					'placeholder' => __( 'e.g. 145.022-69', 'collectibles' ),
				),
				'fields'  => array(
					array(
						'key'         => 'manufacturer',
						'public'      => true,
						'label'       => __( 'Brand', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. Seiko', 'collectibles' ),
					),
					array(
						'key'         => 'model',
						'public'      => true,
						'label'       => __( 'Model', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. Speedmaster', 'collectibles' ),
					),
					array(
						'key'   => 'serial_number',
						'label' => __( 'Serial number', 'collectibles' ),
						'type'  => 'text',
					),
					array(
						'key'     => 'movement',
						'public'  => true,
						'label'   => __( 'Movement', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'manual'    => __( 'Manual wind', 'collectibles' ),
							'automatic' => __( 'Automatic', 'collectibles' ),
							'quartz'    => __( 'Quartz', 'collectibles' ),
							'tuning'    => __( 'Tuning fork', 'collectibles' ),
							'digital'   => __( 'Digital', 'collectibles' ),
						),
					),
					array(
						'key'         => 'caliber',
						'public'      => true,
						'label'       => __( 'Caliber', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. 321', 'collectibles' ),
					),
					array(
						'key'         => 'material',
						'public'      => true,
						'label'       => __( 'Case material', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. stainless steel', 'collectibles' ),
					),
					array(
						'key'    => 'diameter_mm',
						'public' => true,
						'label'  => __( 'Case diameter', 'collectibles' ),
						'type'   => 'number',
						'step'   => '0.1',
						'unit'   => __( 'mm', 'collectibles' ),
					),
					array(
						'key'         => 'strap',
						'public'      => true,
						'label'       => __( 'Strap or bracelet', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. leather, original bracelet', 'collectibles' ),
					),
					array(
						'key'     => 'box_papers',
						'public'  => true,
						'label'   => __( 'Box and papers', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'full_set'    => __( 'Full set', 'collectibles' ),
							'box_only'    => __( 'Box only', 'collectibles' ),
							'papers_only' => __( 'Papers only', 'collectibles' ),
							'watch_only'  => __( 'Watch only', 'collectibles' ),
						),
					),
					array(
						'key'   => 'last_service',
						'label' => __( 'Last serviced', 'collectibles' ),
						'type'  => 'date',
					),
				),
				'grades'  => array(
					'unworn'    => __( 'Unworn', 'collectibles' ),
					'nos'       => __( 'New old stock (NOS)', 'collectibles' ),
					'mint'      => __( 'Mint', 'collectibles' ),
					'excellent' => __( 'Excellent', 'collectibles' ),
					'vg'        => __( 'Very Good', 'collectibles' ),
					'good'      => __( 'Good', 'collectibles' ),
					'fair'      => __( 'Fair', 'collectibles' ),
					'poor'      => __( 'Poor, for parts', 'collectibles' ),
				),
			),
			self::KIND_BRICKS    => array(
				'origins' => false,
				'label'   => __( 'Brick sets', 'collectibles' ),
				'noun'    => __( 'Set', 'collectibles' ),
				'icon'    => '🧱',
				'thumb'   => '4 / 3',
				'catalog' => array(
					'label'         => __( 'Set number', 'collectibles' ),
					'placeholder'   => __( 'e.g. 10497', 'collectibles' ),
					'provider'      => 'rebrickable',
					'show_on_card'  => true,
					'link_callback' => array( Rebrickable::class, 'get_lego_url' ),
					'extra_links'   => array(
						array(
							'label'    => __( 'Instructions', 'collectibles' ),
							'callback' => array( Rebrickable::class, 'get_instructions_url' ),
						),
					),
				),
				'fields'  => array(
					array(
						'key'         => 'brand',
						'public'      => true,
						'label'       => __( 'Brand', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. LEGO, Cobi, BlueBrixx', 'collectibles' ),
					),
					array(
						'key'    => 'theme',
						'public' => true,
						'label'  => __( 'Theme', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'         => 'part_count',
						'public'      => true,
						'total_label' => __( 'bricks in total', 'collectibles' ),
						'label'       => __( 'Parts per set', 'collectibles' ),
						'type'        => 'number',
						'min'         => '0',
						'step'        => '1',
					),
					array(
						'key'     => 'completeness',
						'public'  => true,
						'label'   => __( 'Completeness', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'complete'   => __( 'Complete', 'collectibles' ),
							'incomplete' => __( 'Missing parts', 'collectibles' ),
							'unknown'    => __( 'Not checked', 'collectibles' ),
						),
					),
					array(
						'key'     => 'box_instructions',
						'public'  => true,
						'label'   => __( 'Box and instructions', 'collectibles' ),
						'type'    => 'select',
						'options' => array(
							'both'         => __( 'Box and instructions', 'collectibles' ),
							'box'          => __( 'Box only', 'collectibles' ),
							'instructions' => __( 'Instructions only', 'collectibles' ),
							'neither'      => __( 'Neither', 'collectibles' ),
						),
					),
					array(
						'key'    => 'rebrickable_id',
						'public' => true,
						'label'  => __( 'Rebrickable set', 'collectibles' ),
						'type'   => 'text',
						'link'   => 'https://rebrickable.com/sets/%s/',
					),
				),
				'grades'  => array(
					'sealed'    => __( 'New, sealed', 'collectibles' ),
					'new_open'  => __( 'New, opened', 'collectibles' ),
					'excellent' => __( 'Used, excellent', 'collectibles' ),
					'good'      => __( 'Used, good', 'collectibles' ),
					'fair'      => __( 'Used, fair', 'collectibles' ),
					'poor'      => __( 'Used, poor', 'collectibles' ),
				),
			),
			self::KIND_OTHER     => array(
				'label'  => __( 'Anything else', 'collectibles' ),
				'noun'   => __( 'Item', 'collectibles' ),
				'icon'   => '📦',
				'thumb'  => '4 / 3',
				'fields' => array(
					array(
						'key'         => 'maker',
						'public'      => true,
						'label'       => __( 'Maker', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'Manufacturer, artist, …', 'collectibles' ),
					),
					array(
						'key'    => 'material',
						'public' => true,
						'label'  => __( 'Material', 'collectibles' ),
						'type'   => 'text',
					),
					array(
						'key'         => 'dimensions',
						'public'      => true,
						'label'       => __( 'Dimensions', 'collectibles' ),
						'type'        => 'text',
						'placeholder' => __( 'e.g. 12 × 8 × 3 cm', 'collectibles' ),
					),
				),
				'grades' => array(
					'mint'      => __( 'Mint', 'collectibles' ),
					'excellent' => __( 'Excellent', 'collectibles' ),
					'good'      => __( 'Good', 'collectibles' ),
					'fair'      => __( 'Fair', 'collectibles' ),
					'poor'      => __( 'Poor', 'collectibles' ),
				),
			),
		);
	}

	/**
	 * The shared definition of the Numista number field.
	 *
	 * Coins and banknotes both carry it, and it is what lets an item link back
	 * to the catalogue entry it was filled in from.
	 *
	 * @return array<string, string>
	 */
	private static function get_numista_field(): array {
		return array(
			'key'            => 'numista_id',
			'public'         => true,
			'numista_exempt' => true,
			'label'          => __( 'Numista number', 'collectibles' ),
			'type'           => 'text',
			'placeholder'    => __( 'e.g. 202650', 'collectibles' ),
			'link'           => 'https://en.numista.com/catalogue/pieces%s.html',
		);
	}

	/**
	 * Whether the given slug is a known collection kind.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function is_kind( string $kind ): bool {
		return array_key_exists( $kind, self::get_kinds() );
	}

	/**
	 * Normalize an arbitrary value into a known kind slug.
	 *
	 * @param mixed $kind Raw value.
	 */
	public static function sanitize_kind( $kind ): string {
		$kind = sanitize_key( (string) $kind );

		return self::is_kind( $kind ) ? $kind : self::KIND_OTHER;
	}

	/**
	 * The definition of a single kind.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function get_kind( string $kind ): array {
		$kinds = self::get_kinds();
		$kind  = self::sanitize_kind( $kind );

		return $kinds[ $kind ];
	}

	/**
	 * Human-readable label for a kind.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function get_kind_label( string $kind ): string {
		return self::get_kind( $kind )['label'];
	}

	/**
	 * Singular noun used for the items of a kind ("Coin", "Stamp", …).
	 *
	 * @param string $kind Kind slug.
	 */
	public static function get_item_noun( string $kind ): string {
		return self::get_kind( $kind )['noun'];
	}

	/**
	 * Emoji icon for a kind.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function get_kind_icon( string $kind ): string {
		return self::get_kind( $kind )['icon'];
	}

	/**
	 * The aspect ratio a kind's thumbnails are boxed in.
	 *
	 * A banknote is twice as wide as it is tall, a trading card is portrait, a
	 * coin is round: giving each kind its own box keeps a grid of one kind tidy
	 * without cropping anything, since the photo is contained, not covered.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function get_thumb_ratio( string $kind ): string {
		return self::get_kind( $kind )['thumb'] ?? '4 / 3';
	}

	/**
	 * Whether origin is a useful fact for items of this kind.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function supports_origins( string $kind ): bool {
		return self::get_kind( $kind )['origins'] ?? true;
	}

	/**
	 * The kind-specific field definitions for a kind.
	 *
	 * @param string $kind Kind slug.
	 * @return array<int, array>
	 */
	public static function get_fields( string $kind ): array {
		return self::get_kind( $kind )['fields'];
	}

	/**
	 * The condition scale for a kind, as slug => label.
	 *
	 * @param string $kind Kind slug.
	 * @return array<string, string>
	 */
	public static function get_grades( string $kind ): array {
		return self::get_kind( $kind )['grades'];
	}

	/**
	 * Label for a stored condition slug, falling back to the raw value when the
	 * collection kind changed after the item was graded.
	 *
	 * @param string $kind  Kind slug.
	 * @param string $grade Stored grade slug.
	 */
	public static function get_grade_label( string $kind, string $grade ): string {
		if ( '' === $grade ) {
			return '';
		}

		$grades = self::get_grades( $kind );

		return $grades[ $grade ] ?? $grade;
	}

	/**
	 * Wording for the shared catalog number field, for one kind.
	 *
	 * Every kind is catalogued somewhere, but not in the same catalogue: world
	 * paper money is identified by its Pick number, coins by KM numbers, stamps
	 * by Michel or Scott. The field stays common to all items so that search and
	 * export keep one key; only its label and placeholder vary by kind. Kinds
	 * without a standard catalogue return an empty array and keep the generic
	 * wording.
	 *
	 * @param string $kind Kind slug.
	 * @return array<string, string>
	 */
	public static function get_catalog_field( string $kind ): array {
		$catalog = self::get_kind( $kind )['catalog'] ?? array();

		// Wording and links belong on the field; provider and codes are for lookups.
		return array_intersect_key(
			$catalog,
			array(
				'label'         => '',
				'placeholder'   => '',
				'link_callback' => '',
				'extra_links'   => '',
			)
		);
	}

	/**
	 * The catalogue codes a kind files its items under, as Numista names them.
	 *
	 * A Numista entry lists a reference for every catalogue that covers the
	 * piece; these are the ones whose number belongs in the catalog number
	 * field rather than in the notes.
	 *
	 * @param string $kind Kind slug.
	 * @return string[]
	 */
	public static function get_catalog_codes( string $kind ): array {
		$catalog = self::get_kind( $kind )['catalog'] ?? array();

		return isset( $catalog['codes'] ) ? array_map( 'strval', (array) $catalog['codes'] ) : array();
	}

	/**
	 * Every kind-specific field key used by any kind, mapped to its definition.
	 *
	 * Items of all kinds share one post type, so meta registration works on the
	 * union of all fields. Where two kinds use the same key (coins and banknotes
	 * both have a denomination) the select options are merged.
	 *
	 * @return array<string, array>
	 */
	public static function get_all_fields(): array {
		$all = array();

		foreach ( self::get_kinds() as $kind ) {
			foreach ( $kind['fields'] as $field ) {
				$key = $field['key'];

				if ( ! isset( $all[ $key ] ) ) {
					$all[ $key ] = $field;
					continue;
				}

				if ( isset( $field['options'] ) ) {
					$all[ $key ]['options'] = array_merge(
						$all[ $key ]['options'] ?? array(),
						$field['options']
					);
				}
			}
		}

		return $all;
	}

	/**
	 * The item statuses, as slug => label.
	 *
	 * @return array<string, string>
	 */
	public static function get_statuses(): array {
		return array(
			self::STATUS_OWNED     => __( 'In the collection', 'collectibles' ),
			self::STATUS_WANTED    => __( 'On the wishlist', 'collectibles' ),
			self::STATUS_ORDERED   => __( 'Ordered', 'collectibles' ),
			self::STATUS_DUPLICATE => __( 'Duplicate', 'collectibles' ),
			self::STATUS_FOR_SALE  => __( 'For sale', 'collectibles' ),
			self::STATUS_SOLD      => __( 'Sold', 'collectibles' ),
		);
	}

	/**
	 * Label for a status slug.
	 *
	 * @param string $status Status slug.
	 */
	public static function get_status_label( string $status ): string {
		$statuses = self::get_statuses();

		return $statuses[ $status ] ?? $statuses[ self::STATUS_OWNED ];
	}

	/**
	 * Statuses that count as physically held, and therefore towards the totals.
	 *
	 * @return string[]
	 */
	public static function get_owned_statuses(): array {
		return array(
			self::STATUS_OWNED,
			self::STATUS_DUPLICATE,
			self::STATUS_FOR_SALE,
		);
	}
}
