<?php
/**
 * Pure ISBN checksum checks: php tests/isbn.php
 *
 * Also run by the WordPress CI job; no WordPress or network access is needed.
 *
 * @package Collectibles
 */

use Collectibles\Books;

require_once dirname( __DIR__ ) . '/src/class-catalog.php';
require_once dirname( __DIR__ ) . '/src/class-books.php';

$coll_valid = array(
	'ISBN-13: 978-0-306-40615-7' => '9780306406157',
	'0 8044 2957 x'              => '080442957X',
	'0306406152'                 => '0306406152',
);
foreach ( $coll_valid as $coll_input => $coll_expected ) {
	if ( Books::normalize_isbn( $coll_input ) !== $coll_expected ) {
		throw new RuntimeException( 'Valid ISBN formatting or check digit was rejected.' );
	}
}
foreach ( array( '', '9780306406158', '0306406153', '9780306406157junk', '123', '9770306406158', 'https://example.org/9780306406157' ) as $coll_input ) {
	if ( '' !== Books::normalize_isbn( $coll_input ) ) {
		throw new RuntimeException( 'Malformed ISBN or invalid check digit was accepted.' );
	}
}
echo "ISBN checks passed.\n";
