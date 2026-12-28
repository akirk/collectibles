<?php
/**
 * Browse items across the current user's collections.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$coll_all_items = true;
require __DIR__ . '/search.php';
