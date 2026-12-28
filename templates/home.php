<?php
/**
 * Open the current user's preferred landing view.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require __DIR__ . ( 'items' === App::get_default_view() ? '/items.php' : '/index.php' );
