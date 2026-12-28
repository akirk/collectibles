<?php
/**
 * Create, edit and delete an item.
 *
 * @package Collectibles
 */

namespace Collectibles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wp_app_route;

$coll_route_params  = isset( $wp_app_route['params'] ) && is_array( $wp_app_route['params'] ) ? $wp_app_route['params'] : array();
$coll_collection_id = isset( $coll_route_params['collection_id'] ) ? absint( $coll_route_params['collection_id'] ) : absint( get_query_var( 'collection_id' ) );
$coll_item_id       = isset( $coll_route_params['id'] ) ? absint( $coll_route_params['id'] ) : absint( get_query_var( 'id' ) );
$coll_is_new        = 0 === $coll_item_id;
$coll_collection    = Collection::get( $coll_collection_id );
$coll_item          = $coll_is_new ? null : Item::get( $coll_item_id );
$coll_form_error    = '';

$coll_not_found = ! $coll_collection
	|| ( ! $coll_is_new && ( ! $coll_item || absint( $coll_item->post_parent ) !== $coll_collection_id ) );
$coll_forbidden = ! $coll_not_found && (
	$coll_is_new
		? ! current_user_can( 'edit_post', $coll_collection_id )
		: ! current_user_can( 'edit_post', $coll_item_id )
);

if ( $coll_not_found ) {
	status_header( 404 );
} elseif ( $coll_forbidden ) {
	status_header( 403 );
}

$coll_kind     = $coll_not_found ? Schema::KIND_OTHER : Collection::get_kind( $coll_collection_id );
$coll_currency = $coll_not_found ? 'EUR' : Collection::get_currency( $coll_collection_id );
$coll_fields   = Item::get_fields_for_kind( $coll_kind );
$coll_action   = isset( $_POST['coll_action'] ) ? sanitize_key( wp_unslash( $_POST['coll_action'] ) ) : '';

// Catalogue lookups fill the form in without saving anything.
$coll_form_notice      = '';
$coll_lookup_ref       = '';
$coll_lookup_language  = '';
$coll_prefill          = array();
$coll_catalog_preview  = '';
$coll_catalog_label    = __( 'Catalogue image', 'collectibles' );
$coll_issues           = array();
$coll_issue_id         = 0;
$coll_can_look_up      = $coll_is_new && Numista::supports_kind( $coll_kind );
$coll_can_rebrickable  = $coll_is_new && Rebrickable::supports_kind( $coll_kind );
$coll_can_books        = $coll_is_new && Books::supports_kind( $coll_kind );
$coll_numista_source   = '';
$coll_numista_own      = array();
$coll_numista_private  = array();
$coll_numista_keys     = $coll_item ? Numista::get_imported_keys( $coll_item_id ) : array();
$coll_numista_hashes   = $coll_item ? Numista::get_source_hashes( $coll_item_id ) : array();
$coll_numista_released = $coll_item ? Numista::get_released_keys( $coll_item_id ) : array();
$coll_numista_own      = $coll_numista_released;
$coll_numista_hashes   = is_array( $coll_numista_hashes ) ? $coll_numista_hashes : array();

if ( ! $coll_not_found && ! $coll_forbidden && '' !== $coll_action ) {
	$coll_nonce          = isset( $_POST['coll_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_nonce'] ) ) : '';
	$coll_numista_source = isset( $_POST['coll_numista_source'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_numista_source'] ) ) : '';
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_confirmations() accepts only string field keys.
	$coll_numista_own = Numista::sanitize_confirmations( isset( $_POST['coll_numista_own'] ) ? wp_unslash( $_POST['coll_numista_own'] ) : array() );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_confirmations() accepts only string field keys.
	$coll_numista_private = Numista::sanitize_confirmations( isset( $_POST['coll_numista_private'] ) ? wp_unslash( $_POST['coll_numista_private'] ) : array() );

	if ( 'numista_lookup' === $coll_action && $coll_can_look_up ) {
		$coll_lookup_ref = isset( $_POST['coll_numista_ref'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_numista_ref'] ) ) : '';

		if ( ! wp_verify_nonce( $coll_nonce, 'coll_numista_lookup_' . $coll_collection_id ) ) {
			$coll_form_error = __( 'The lookup could not be run. Reload and try again.', 'collectibles' );
		} else {
			$coll_numista_id = Numista::parse_id( $coll_lookup_ref );
			$coll_type       = Numista::fetch_type( $coll_numista_id );

			if ( is_wp_error( $coll_type ) ) {
				$coll_form_error = $coll_type->get_error_message();
			} else {
				// Signatures and mint letters belong to an issue, not to the
				// type, so a complete fill needs both calls.
				$coll_fetched_issues = Numista::fetch_issues( $coll_numista_id );
				$coll_issues         = is_wp_error( $coll_fetched_issues ) ? array() : $coll_fetched_issues;
				$coll_issue_id       = isset( $_POST['coll_numista_issue'] ) ? absint( wp_unslash( $_POST['coll_numista_issue'] ) ) : 0;
				$coll_issue          = array();

				foreach ( $coll_issues as $coll_candidate ) {
					if ( absint( $coll_candidate['id'] ?? 0 ) === $coll_issue_id ) {
						$coll_issue = $coll_candidate;
					}
				}

				// One issue is no choice at all, so take it.
				if ( empty( $coll_issue ) && 1 === count( $coll_issues ) ) {
					$coll_issue    = reset( $coll_issues );
					$coll_issue_id = absint( $coll_issue['id'] ?? 0 );
				}

				$coll_prefill = Numista::map_type( $coll_type, $coll_kind, $coll_issue );
				// Fresh catalogue values need fresh source decisions.
				$coll_numista_own     = array();
				$coll_numista_private = array();
				$coll_numista_source  = Numista::source_token( $coll_prefill, $coll_kind, $coll_collection_id );
				$coll_form_notice     = empty( $coll_issue ) && count( $coll_issues ) > 1
					? __( 'Filled in from Numista. Pick the issue you are holding to add its year and signatures.', 'collectibles' )
					: __( 'Filled in from Numista. Look it over, then add it to the collection.', 'collectibles' );
			}
		}
	} elseif ( 'rebrickable_lookup' === $coll_action && $coll_can_rebrickable ) {
		$coll_lookup_ref = isset( $_POST['coll_rebrickable_ref'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_rebrickable_ref'] ) ) : '';
		if ( ! wp_verify_nonce( $coll_nonce, 'coll_rebrickable_lookup_' . $coll_collection_id ) ) {
			$coll_form_error = __( 'The lookup could not be run. Reload and try again.', 'collectibles' );
		} else {
			$coll_set = Rebrickable::fetch_set( $coll_lookup_ref );
			if ( is_wp_error( $coll_set ) ) {
				$coll_form_error = $coll_set->get_error_message();
			} else {
				if ( isset( $coll_set['set_img_url'] ) && is_string( $coll_set['set_img_url'] ) && preg_match( '~^https://cdn\.rebrickable\.com/media/sets/[^?#]+\.(?:jpg|jpeg|png|webp)$~i', $coll_set['set_img_url'] ) ) {
					$coll_catalog_preview = $coll_set['set_img_url'];
					$coll_catalog_label   = __( 'Rebrickable catalogue image', 'collectibles' );
				}
				$coll_prefill     = Rebrickable::map_set( $coll_set );
				$coll_form_notice = __( 'Filled in from Rebrickable. Look it over, then add it to the collection.', 'collectibles' );
			}
		}
	} elseif ( 'books_lookup' === $coll_action && $coll_can_books ) {
		$coll_lookup_ref = isset( $_POST['coll_books_ref'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_books_ref'] ) ) : '';
		if ( ! wp_verify_nonce( $coll_nonce, 'coll_books_lookup_' . $coll_collection_id ) ) {
			$coll_form_error = __( 'The lookup could not be run. Reload and try again.', 'collectibles' );
		} else {
			$coll_lookup_language = isset( $_POST['coll_books_language'] ) ? sanitize_key( wp_unslash( $_POST['coll_books_language'] ) ) : '';
			$coll_book            = Books::lookup( $coll_lookup_ref, $coll_lookup_language );
			if ( is_wp_error( $coll_book ) ) {
				$coll_form_error = $coll_book->get_error_message();
			} else {
				$coll_cover_preview = Books::get_cover_url( $coll_lookup_ref );
				if ( is_string( $coll_cover_preview ) ) {
					$coll_catalog_preview = $coll_cover_preview;
					$coll_catalog_label   = __( 'Open Library book cover', 'collectibles' );
				}
				$coll_prefill     = $coll_book;
				$coll_form_notice = __( 'Filled in from Open Library. Check the edition and details, then add it to the collection.', 'collectibles' );
			}
		}
	} elseif ( 'delete_item' === $coll_action && ! $coll_is_new ) {
		if ( ! wp_verify_nonce( $coll_nonce, 'coll_delete_item_' . $coll_item_id ) ) {
			$coll_form_error = __( 'The item could not be removed. Reload and try again.', 'collectibles' );
		} elseif ( ! current_user_can( 'delete_post', $coll_item_id ) ) {
			$coll_form_error = __( 'You do not have permission to remove this item.', 'collectibles' );
		} elseif ( ! wp_delete_post( $coll_item_id, true ) ) {
			$coll_form_error = __( 'The item could not be removed.', 'collectibles' );
		} else {
			wp_safe_redirect( add_query_arg( 'item_deleted', '1', App::get_url( $coll_collection_id ) ) );
			exit;
		}
	} elseif ( in_array( $coll_action, array( 'create_item', 'update_item' ), true ) ) {
		$coll_expected_nonce = $coll_is_new ? 'coll_create_item_' . $coll_collection_id : 'coll_update_item_' . $coll_item_id;
		$coll_name           = isset( $_POST['coll_name'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_name'] ) ) : '';
		$coll_notes_input    = isset( $_POST['coll_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['coll_notes'] ) ) : '';
		$coll_tags_input     = isset( $_POST['coll_tags'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_tags'] ) ) : '';
		$coll_isbn_input     = isset( $_POST['coll_field_isbn'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_field_isbn'] ) ) : '';

		if ( ! wp_verify_nonce( $coll_nonce, $coll_expected_nonce ) ) {
			$coll_form_error = __( 'The item could not be saved. Reload and try again.', 'collectibles' );
		} elseif ( '' !== $coll_numista_source && null === Numista::read_source_token( $coll_numista_source, $coll_collection_id ) ) {
			$coll_form_error = __( 'The Numista source record is invalid. Run the lookup again.', 'collectibles' );
		} elseif ( Books::supports_kind( $coll_kind ) && '' !== trim( $coll_isbn_input ) && '' === Books::normalize_isbn( $coll_isbn_input ) ) {
			$coll_form_error = __( 'Enter a valid ISBN-10 or ISBN-13, or leave ISBN empty for a book without one.', 'collectibles' );
		} elseif ( '' === $coll_name ) {
			$coll_form_error = __( 'The item needs a name.', 'collectibles' );
		} else {
			$coll_postarr = array(
				'post_title'   => $coll_name,
				'post_content' => $coll_notes_input,
			);

			if ( $coll_is_new ) {
				if ( Numista::supports_kind( $coll_kind ) ) {
					// An empty record distinguishes manual entry from an older import.
					$coll_postarr['meta_input']['_coll_numista_sources'] = '' !== $coll_numista_source
						? Numista::read_source_token( $coll_numista_source, $coll_collection_id )
						: array();
				}
				$coll_postarr['post_type']   = Item::POST_TYPE;
				$coll_postarr['post_status'] = 'publish';
				$coll_postarr['post_parent'] = $coll_collection_id;
				$coll_postarr['post_author'] = get_current_user_id();

				$coll_saved_id = wp_insert_post( $coll_postarr, true );
			} else {
				$coll_postarr['ID'] = $coll_item_id;

				$coll_saved_id = wp_update_post( $coll_postarr, true );
			}

			if ( is_wp_error( $coll_saved_id ) ) {
				$coll_form_error = $coll_saved_id->get_error_message();
			} else {
				$coll_saved_id = absint( $coll_saved_id );

				Item::save_values( $coll_saved_id, $coll_kind, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Item::save_values() sanitizes each field by its definition.

				$coll_tag_names = array_values(
					array_filter(
						array_map( 'trim', explode( ',', $coll_tags_input ) )
					)
				);

				wp_set_object_terms( $coll_saved_id, $coll_tag_names, Item::TAXONOMY, false );

				// Remove the photos that were ticked for removal.
				$coll_removals = isset( $_POST['coll_remove_photo'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['coll_remove_photo'] ) ) : array();

				foreach ( $coll_removals as $coll_removal_id ) {
					if ( $coll_removal_id && absint( get_post_field( 'post_parent', $coll_removal_id ) ) === $coll_saved_id ) {
						Item::forget_photo( $coll_saved_id, $coll_removal_id );
						wp_delete_attachment( $coll_removal_id, true );
					}
				}

				$coll_upload_error = '';

				foreach ( array_keys( Item::get_photo_sides() ) as $coll_side_key ) {
					$coll_side_error = Item::handle_side_upload( $coll_saved_id, $coll_side_key );

					if ( '' !== $coll_side_error ) {
						$coll_upload_error = $coll_side_error;
					}
				}

				$coll_other_error = Item::handle_photo_uploads( $coll_saved_id );

				if ( '' !== $coll_other_error ) {
					$coll_upload_error = $coll_other_error;
				}

				// Pick the primary photo, falling back to whatever is left.
				$coll_primary = isset( $_POST['coll_primary_photo'] ) ? absint( wp_unslash( $_POST['coll_primary_photo'] ) ) : 0;
				$coll_photos  = Item::get_photo_ids( $coll_saved_id );

				if ( $coll_primary && in_array( $coll_primary, $coll_photos, true ) ) {
					set_post_thumbnail( $coll_saved_id, $coll_primary );
				} elseif ( ! in_array( absint( get_post_thumbnail_id( $coll_saved_id ) ), $coll_photos, true ) ) {
					if ( empty( $coll_photos ) ) {
						delete_post_thumbnail( $coll_saved_id );
					} else {
						set_post_thumbnail( $coll_saved_id, $coll_photos[0] );
					}
				}

				if ( $coll_is_new && Rebrickable::supports_kind( $coll_kind ) && get_post_meta( $coll_saved_id, 'rebrickable_id', true ) && ! Item::get_photo_ids( $coll_saved_id ) ) {
					$coll_catalog_photo = Rebrickable::import_photo( $coll_saved_id );
					if ( is_wp_error( $coll_catalog_photo ) ) {
						$coll_upload_error = $coll_catalog_photo->get_error_message();
					}
				}

				if ( Books::supports_kind( $coll_kind ) && current_user_can( 'upload_files' ) && '' === $coll_upload_error ) {
					$coll_book_cover = Books::import_photo( $coll_saved_id );
					if ( is_wp_error( $coll_book_cover ) ) {
						$coll_upload_error = $coll_book_cover->get_error_message();
					}
				}

				// Bulk mode uses the same authorized save path, including photo imports.
				if ( $coll_is_new && $coll_can_rebrickable && isset( $_POST['coll_bulk_save'] ) && '1' === $_POST['coll_bulk_save'] ) {
					wp_send_json_success(
						array(
							'url'     => App::get_url( $coll_collection_id . '/item/' . $coll_saved_id ),
							'warning' => $coll_upload_error,
						)
					);
				}

				if ( '' !== $coll_upload_error ) {
					$coll_form_error = $coll_upload_error;
					$coll_item_id    = $coll_saved_id;
					$coll_is_new     = false;
					$coll_item       = Item::get( $coll_item_id );
				} else {
					wp_safe_redirect(
						add_query_arg(
							'saved',
							'1',
							App::get_url( $coll_collection_id . '/item/' . $coll_saved_id )
						)
					);
					exit;
				}
			}
		}
	}
}

$coll_name_value  = $coll_item ? get_the_title( $coll_item ) : '';
$coll_notes_value = $coll_item ? $coll_item->post_content : '';
$coll_tags_value  = $coll_item ? implode( ', ', wp_list_pluck( Item::get_tags( $coll_item_id ), 'name' ) ) : '';
$coll_values      = $coll_item ? Item::get_values( $coll_item_id, $coll_kind ) : array();
$coll_photo_ids   = $coll_item ? Item::get_photo_ids( $coll_item_id ) : array();
$coll_primary_id  = $coll_item ? absint( get_post_thumbnail_id( $coll_item_id ) ) : 0;
$coll_lot_fields  = Item::get_lot_fields( $coll_kind );
$coll_lot_rows    = $coll_item ? Item::get_lots( $coll_item_id ) : array();

if ( '' !== $coll_form_error || in_array( $coll_action, array( 'numista_lookup', 'rebrickable_lookup', 'books_lookup' ), true ) ) {
	// Keep what was typed so a validation error does not throw the form away.
	$coll_name_value  = isset( $_POST['coll_name'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_name'] ) ) : $coll_name_value;
	$coll_notes_value = isset( $_POST['coll_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['coll_notes'] ) ) : $coll_notes_value;
	$coll_tags_value  = isset( $_POST['coll_tags'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_tags'] ) ) : $coll_tags_value;

	foreach ( $coll_fields as $coll_field_def ) {
		$coll_input_name = 'coll_field_' . $coll_field_def['key'];

		if ( isset( $_POST[ $coll_input_name ] ) ) {
			$coll_values[ $coll_field_def['key'] ] = Item::sanitize_field_value(
				$coll_field_def,
				wp_unslash( $_POST[ $coll_input_name ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Item::sanitize_field_value() sanitizes by field definition.
			);
			// Keep invalid custom input visible so the collector can correct it.
			if ( isset( $coll_field_def['sanitize_callback'] ) && '' === $coll_values[ $coll_field_def['key'] ] ) {
				$coll_values[ $coll_field_def['key'] ] = sanitize_text_field( wp_unslash( $_POST[ $coll_input_name ] ) );
			}
		}
	}

	if ( isset( $_POST['coll_lot'] ) && is_array( $_POST['coll_lot'] ) ) {
		$coll_lot_rows = array();

		foreach ( wp_unslash( $_POST['coll_lot'] ) as $coll_posted_lot ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Item::sanitize_field_value() sanitizes by field definition.
			$coll_lot_row = array();

			foreach ( $coll_lot_fields as $coll_lot_field_def ) {
				$coll_lot_row[ $coll_lot_field_def['key'] ] = Item::sanitize_field_value(
					$coll_lot_field_def,
					is_array( $coll_posted_lot ) ? ( $coll_posted_lot[ $coll_lot_field_def['key'] ] ?? '' ) : ''
				);
			}

			$coll_lot_rows[] = $coll_lot_row;
		}
	}
}

// A comparison only prepares a draft; the ordinary form save creates the item.
if ( 'shared_prefill' === $coll_action && $coll_is_new && ! $coll_not_found && ! $coll_forbidden ) {
	$coll_shared_nonce = isset( $_POST['coll_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['coll_nonce'] ) ) : '';

	if ( wp_verify_nonce( $coll_shared_nonce, 'coll_shared_prefill_' . $coll_collection_id ) ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded values are checked and sanitized below.
		$coll_shared_item = isset( $_POST['coll_shared_item'] ) && is_string( $_POST['coll_shared_item'] ) ? json_decode( wp_unslash( $_POST['coll_shared_item'] ), true ) : null;

		if ( is_array( $coll_shared_item ) && isset( $coll_shared_item['title'], $coll_shared_item['fields'] ) && is_string( $coll_shared_item['title'] ) && is_array( $coll_shared_item['fields'] ) ) {
			$coll_name_value = sanitize_text_field( $coll_shared_item['title'] );

			foreach ( $coll_fields as $coll_field_def ) {
				if ( empty( $coll_field_def['public'] ) || ! empty( $coll_field_def['lot'] ) ) {
					continue;
				}

				foreach ( $coll_shared_item['fields'] as $coll_shared_field ) {
					if ( is_array( $coll_shared_field ) && isset( $coll_shared_field['key'], $coll_shared_field['raw'] ) && $coll_field_def['key'] === $coll_shared_field['key'] && is_string( $coll_shared_field['raw'] ) ) {
						$coll_values[ $coll_field_def['key'] ] = Item::sanitize_field_value( $coll_field_def, $coll_shared_field['raw'] );
					}
				}
			}

			if ( $coll_can_rebrickable && '' !== Rebrickable::get_api_key() ) {
				$coll_lookup_ref = Rebrickable::parse_id( (string) ( ! empty( $coll_values['rebrickable_id'] ) ? $coll_values['rebrickable_id'] : ( $coll_values['catalog_number'] ?? '' ) ) );
			} elseif ( $coll_can_books ) {
				$coll_lookup_ref = Books::normalize_isbn( (string) ( $coll_values['isbn'] ?? '' ) );
			} elseif ( $coll_can_look_up && Numista::has_api_key() ) {
				$coll_lookup_id  = Numista::parse_id( (string) ( $coll_values['numista_id'] ?? '' ) );
				$coll_lookup_ref = $coll_lookup_id ? (string) $coll_lookup_id : '';
			}

			$coll_values['status'] = isset( $_POST['coll_shared_status'] ) && Schema::STATUS_WANTED === $_POST['coll_shared_status'] ? Schema::STATUS_WANTED : Schema::STATUS_OWNED;
			$coll_form_notice      = __( 'Review the shared details and save to add this item to your collection.', 'collectibles' );
		}
	}
}

if ( ! empty( $coll_prefill ) ) {
	if ( '' === trim( $coll_name_value ) && '' !== $coll_prefill['title'] ) {
		$coll_name_value = $coll_prefill['title'];
	}

	// The catalogue wins for the facts it knows; anything else stays as typed.
	$coll_values = array_merge( $coll_values, $coll_prefill['values'] );

	if ( '' === trim( $coll_tags_value ) ) {
		$coll_tags_value = $coll_prefill['tags'];
	}

	if ( '' !== $coll_prefill['notes'] && false === strpos( $coll_notes_value, $coll_prefill['notes'] ) ) {
		$coll_notes_value = trim( $coll_notes_value . "\n" . $coll_prefill['notes'] );
	}
}

if ( $coll_is_new && '' !== $coll_numista_source ) {
	$coll_numista_hashes = Numista::read_source_token( $coll_numista_source, $coll_collection_id );
	$coll_numista_keys   = array_keys( $coll_numista_hashes ?? array() );
}

$coll_status_source = array(
	'coll_name'            => $coll_name_value,
	'coll_numista_own'     => $coll_numista_own,
	'coll_numista_private' => $coll_numista_private,
);
foreach ( $coll_values as $coll_status_key => $coll_status_value ) {
	$coll_status_source[ 'coll_field_' . $coll_status_key ] = $coll_status_value;
}
$coll_numista_states = Numista::source_statuses( $coll_kind, $coll_numista_hashes ?? array(), $coll_status_source, $coll_numista_released );

$coll_page_title = $coll_is_new
	? sprintf(
		/* translators: %s: singular item noun, e.g. "Coin" */
		__( 'Add %s', 'collectibles' ),
		Schema::get_item_noun( $coll_kind )
	)
	: __( 'Edit item', 'collectibles' );
$coll_form_url    = $coll_is_new
	? App::get_url( $coll_collection_id . '/item/new' )
	: App::get_url( $coll_collection_id . '/item/' . $coll_item_id . '/edit' );
$coll_cancel_url  = $coll_is_new
	? App::get_url( $coll_collection_id )
	: App::get_url( $coll_collection_id . '/item/' . $coll_item_id );
$coll_shell_class = 'shell shell-narrow';

require __DIR__ . '/_head.php';
?>

		<?php if ( $coll_not_found ) : ?>
			<section class="message">
				<h1><?php echo esc_html__( 'Item not found', 'collectibles' ); ?></h1>
				<p><?php echo esc_html__( 'The requested item is not available.', 'collectibles' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( App::get_url( 'collection' ) ); ?>"><?php echo esc_html__( 'Back to collections', 'collectibles' ); ?></a></p>
			</section>
		<?php elseif ( $coll_forbidden ) : ?>
			<section class="message">
				<h1><?php echo esc_html__( 'Access denied', 'collectibles' ); ?></h1>
				<p><?php echo esc_html__( 'You do not have permission to edit items in this collection.', 'collectibles' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( App::get_url( 'collection' ) ); ?>"><?php echo esc_html__( 'Back to collections', 'collectibles' ); ?></a></p>
			</section>
		<?php else : ?>
			<header class="topbar">
				<div>
					<a class="crumb" href="<?php echo esc_url( App::get_url( $coll_collection_id ) ); ?>">
						<?php echo esc_html( get_the_title( $coll_collection ) ); ?>
					</a>
					<h1><?php echo esc_html( $coll_page_title ); ?></h1>
				</div>
			</header>

			<?php if ( '' !== $coll_form_error ) : ?>
				<div class="notice notice-error"><?php echo esc_html( $coll_form_error ); ?></div>
			<?php endif; ?>

			<?php if ( '' !== $coll_form_notice ) : ?>
				<div class="notice notice-success"><?php echo esc_html( $coll_form_notice ); ?></div>
			<?php endif; ?>

			<?php if ( $coll_can_look_up && Numista::has_api_key() ) : ?>
				<form class="panel panel-lookup" data-coll-numista-lookup method="post" action="<?php echo esc_url( $coll_form_url ); ?>">
					<input type="hidden" name="coll_action" value="numista_lookup">
					<?php wp_nonce_field( 'coll_numista_lookup_' . $coll_collection_id, 'coll_nonce' ); ?>

					<div class="field">
						<label for="coll_numista_ref"><?php echo esc_html__( 'Look up on Numista', 'collectibles' ); ?></label>
						<div class="lookup-row">
							<input
								id="coll_numista_ref"
								name="coll_numista_ref"
								type="text"
								inputmode="url"
								value="<?php echo esc_attr( $coll_lookup_ref ); ?>"
								placeholder="<?php echo esc_attr__( 'Catalogue link, N# reference or number', 'collectibles' ); ?>"
							>
							<button class="button" type="submit"><?php echo esc_html__( 'Fetch', 'collectibles' ); ?></button>
						</div>
						<p class="field-hint">
							<?php
							printf(
								/* translators: 1: lookups left, 2: monthly allowance */
								esc_html__( '%1$d of %2$d lookups left this month.', 'collectibles' ),
								absint( Numista::get_remaining() ),
								absint( Numista::get_monthly_budget() )
							);
							?>
						</p>
					</div>

						<p class="field-hint"><?php echo esc_html__( 'You can use Numista data for your private, personal collection. If you want to share your collection, you cannot publish that data directly. We remember which values came from Numista and keep them private until you update them with your own entries or confirm that you checked them independently.', 'collectibles' ); ?> <a href="https://en.numista.com/api/license.php" target="_blank" rel="noreferrer noopener"><?php echo esc_html__( 'Numista API terms', 'collectibles' ); ?></a></p>

					<?php if ( count( $coll_issues ) > 1 ) : ?>
						<div class="field">
							<label for="coll_numista_issue"><?php echo esc_html__( 'Issue', 'collectibles' ); ?></label>
							<select id="coll_numista_issue" name="coll_numista_issue">
								<option value=""><?php echo esc_html__( '— which one are you holding? —', 'collectibles' ); ?></option>
								<?php foreach ( $coll_issues as $coll_issue_option ) : ?>
									<option
										value="<?php echo esc_attr( absint( $coll_issue_option['id'] ?? 0 ) ); ?>"
										<?php selected( $coll_issue_id, absint( $coll_issue_option['id'] ?? 0 ) ); ?>
									>
										<?php echo esc_html( Numista::describe_issue( $coll_issue_option ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="field-hint"><?php echo esc_html__( 'Picking an issue and fetching again is free — the catalogue entry is already here.', 'collectibles' ); ?></p>
						</div>
					<?php endif; ?>
				</form>
			<?php elseif ( $coll_can_look_up ) : ?>
				<div class="notice">
					<?php echo esc_html__( 'Add your Numista credentials to fill items in from the catalogue.', 'collectibles' ); ?>
					<a href="<?php echo esc_url( App::get_url( 'settings' ) ); ?>"><?php echo esc_html__( 'Settings', 'collectibles' ); ?></a>
				</div>
			<?php endif; ?>

			<?php if ( $coll_can_rebrickable ) : ?>
				<?php require __DIR__ . '/_rebrickable-lookup.php'; ?>
			<?php endif; ?>

			<?php if ( $coll_can_books ) : ?>
				<?php require __DIR__ . '/_books-lookup.php'; ?>
			<?php endif; ?>

			<form class="panel" data-coll-item-form
				data-coll-source-private="<?php echo esc_attr__( 'Private until changed', 'collectibles' ); ?>"
				data-coll-source-confirmed="<?php echo esc_attr__( 'I’ve verified this', 'collectibles' ); ?>"
				method="post" action="<?php echo esc_url( $coll_form_url ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="coll_numista_source" value="<?php echo esc_attr( $coll_numista_source ); ?>">
				<input type="hidden" name="coll_action" value="<?php echo esc_attr( $coll_is_new ? 'create_item' : 'update_item' ); ?>">
				<?php wp_nonce_field( $coll_is_new ? 'coll_create_item_' . $coll_collection_id : 'coll_update_item_' . $coll_item_id, 'coll_nonce' ); ?>

				<?php if ( $coll_is_new ) : ?>
					<div class="form-actions">
						<button class="button button-primary" type="submit"><?php echo esc_html__( 'Add to collection', 'collectibles' ); ?></button>
					</div>
				<?php endif; ?>

				<div class="field">
					<label for="coll_name"><?php echo esc_html__( 'Name', 'collectibles' ); ?></label>
					<input id="coll_name" name="coll_name" type="text" value="<?php echo esc_attr( $coll_name_value ); ?>" required autofocus>
					<?php
					$coll_source_key   = 'title';
					$coll_source_input = 'coll_name';
					require __DIR__ . '/_numista-source.php';
					?>
				</div>

				<?php require __DIR__ . '/_lots.php'; ?>

				<div class="field-grid">
					<?php
					foreach ( $coll_fields as $coll_field ) {
						// Condition, pieces and money are per lot, not per item.
						if ( Item::is_lot_field( $coll_field ) ) {
							continue;
						}

						$coll_field_value    = $coll_values[ $coll_field['key'] ] ?? '';
						$coll_field_currency = $coll_currency;

						require __DIR__ . '/_field-input.php';
					}
					?>
				</div>

				<div class="field">
					<label for="coll_tags"><?php echo esc_html__( 'Tags', 'collectibles' ); ?></label>
					<input id="coll_tags" name="coll_tags" type="text" value="<?php echo esc_attr( $coll_tags_value ); ?>" placeholder="<?php echo esc_attr__( 'Comma separated', 'collectibles' ); ?>">
				</div>

				<div class="field">
					<label for="coll_notes"><?php echo esc_html__( 'Notes', 'collectibles' ); ?></label>
					<textarea id="coll_notes" name="coll_notes" rows="5"><?php echo esc_textarea( $coll_notes_value ); ?></textarea>
				</div>

				<?php if ( current_user_can( 'upload_files' ) ) : ?>
					<div class="photo-sides">
						<?php foreach ( Item::get_photo_sides() as $coll_side_key => $coll_side_label ) : ?>
							<?php $coll_side_id = $coll_item ? Item::get_side_photo_id( $coll_item_id, $coll_side_key ) : 0; ?>
							<div class="field">
								<label for="coll_<?php echo esc_attr( $coll_side_key ); ?>"><?php echo esc_html( $coll_side_label ); ?></label>
								<?php if ( $coll_side_id ) : ?>
									<div class="photo-side-current">
										<?php echo wp_kses_post( wp_get_attachment_image( $coll_side_id, 'thumbnail', false, array( 'alt' => '' ) ) ); ?>
									</div>
								<?php endif; ?>
								<?php if ( ! $coll_side_id && 'photo_front' === $coll_side_key && '' !== $coll_catalog_preview ) : ?>
									<div class="photo-side-current">
										<img src="<?php echo esc_url( $coll_catalog_preview ); ?>" alt="<?php echo esc_attr( $coll_catalog_label ); ?>" referrerpolicy="no-referrer">
									</div>
									<p class="field-hint"><?php echo esc_html__( 'This catalogue image will be imported when you save. Uploading your own photo uses it instead.', 'collectibles' ); ?></p>
								<?php endif; ?>
								<input id="coll_<?php echo esc_attr( $coll_side_key ); ?>" name="coll_<?php echo esc_attr( $coll_side_key ); ?>" type="file" accept="image/*">
								<?php if ( $coll_side_id ) : ?>
									<p class="field-hint"><?php echo esc_html__( 'Choosing a file replaces the photo above.', 'collectibles' ); ?></p>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>

					<div class="field">
						<label for="coll_photos"><?php echo esc_html__( 'Other photos', 'collectibles' ); ?></label>
						<input id="coll_photos" name="coll_photos[]" type="file" accept="image/*" multiple>
						<p class="field-hint"><?php echo esc_html__( 'Details, edge, signature — whatever else helps you recognise the piece.', 'collectibles' ); ?></p>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $coll_photo_ids ) ) : ?>
					<fieldset class="field">
						<legend><?php echo esc_html__( 'Existing photos', 'collectibles' ); ?></legend>
						<div class="photo-manager">
							<?php foreach ( $coll_photo_ids as $coll_photo_id ) : ?>
								<div class="photo-manager-item">
									<?php echo wp_kses_post( wp_get_attachment_image( $coll_photo_id, 'thumbnail', false, array( 'alt' => '' ) ) ); ?>
									<?php $coll_photo_side = Item::get_photo_side_label( $coll_item_id, $coll_photo_id ); ?>
									<?php if ( '' !== $coll_photo_side ) : ?>
										<span class="photo-side-badge"><?php echo esc_html( $coll_photo_side ); ?></span>
									<?php endif; ?>
									<label>
										<input type="radio" name="coll_primary_photo" value="<?php echo esc_attr( $coll_photo_id ); ?>" <?php checked( $coll_primary_id, $coll_photo_id ); ?>>
										<?php echo esc_html__( 'Main', 'collectibles' ); ?>
									</label>
									<label>
										<input type="checkbox" name="coll_remove_photo[]" value="<?php echo esc_attr( $coll_photo_id ); ?>">
										<?php echo esc_html__( 'Remove', 'collectibles' ); ?>
									</label>
								</div>
							<?php endforeach; ?>
						</div>
					</fieldset>
				<?php endif; ?>

				<div class="form-actions">
					<button class="button button-primary" type="submit">
						<?php echo esc_html( $coll_is_new ? __( 'Add to collection', 'collectibles' ) : __( 'Save item', 'collectibles' ) ); ?>
					</button>
					<a class="button button-quiet" href="<?php echo esc_url( $coll_cancel_url ); ?>"><?php echo esc_html__( 'Cancel', 'collectibles' ); ?></a>
				</div>
			</form>

			<?php if ( ! $coll_is_new && current_user_can( 'delete_post', $coll_item_id ) ) : ?>
				<form class="panel panel-danger" method="post" action="<?php echo esc_url( $coll_form_url ); ?>">
					<input type="hidden" name="coll_action" value="delete_item">
					<?php wp_nonce_field( 'coll_delete_item_' . $coll_item_id, 'coll_nonce' ); ?>
					<h2><?php echo esc_html__( 'Delete item', 'collectibles' ); ?></h2>
					<p><?php echo esc_html__( 'This removes the item and its photos.', 'collectibles' ); ?></p>
					<button
						class="button button-danger"
						type="submit"
						data-coll-confirm="<?php echo esc_attr__( 'Delete this item?', 'collectibles' ); ?>"
					>
						<?php echo esc_html__( 'Delete item', 'collectibles' ); ?>
					</button>
				</form>
			<?php endif; ?>
		<?php endif; ?>

<?php
require __DIR__ . '/_foot.php';
