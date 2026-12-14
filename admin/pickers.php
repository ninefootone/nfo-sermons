<?php
/**
 * Sermon edit screen pickers. Plain WordPress meta boxes, no ACF needed.
 *
 * - Speakers, Services, Topics: type-ahead "chips". Typing suggests
 *   existing names; Enter adds one, creating it on save if new. Commas are
 *   fine inside names. Speaker order is kept (first = main speaker).
 * - Churches: checkboxes; archived churches are hidden unless already ticked.
 * - Series: checkboxes filtered to the ticked churches (plus all-church
 *   series), labelled "Name — Church". "New series" creates one for the
 *   ticked churches.
 * - Series admin screens: a Churches field (one meta row per church).
 *
 * - Bible books: chips too, but only the 66 books (abbreviations work).
 *
 * The form that places these on the screen is edit-screen.php.
 */

defined( 'ABSPATH' ) || exit;

const NFO_SERMONS_PICKER_NONCE = 'nfo_sermons_pickers';

/**
 * Print the picker nonce once per page, whichever box comes first.
 */
function nfo_sermons_picker_nonce() {
	static $done = false;
	if ( ! $done ) {
		$done = true;
		wp_nonce_field( NFO_SERMONS_PICKER_NONCE, NFO_SERMONS_PICKER_NONCE );
	}
}

/**
 * Taxonomies that use the chips picker.
 */
function nfo_sermons_chip_taxonomies() {
	return array_values( array_filter( array( 'nfo_speaker', 'nfo_service', 'nfo_tags', 'nfo_book' ), 'taxonomy_exists' ) );
}

function nfo_sermons_church_picker_enabled() {
	return taxonomy_exists( 'nfo_church' ) && '1' === nfo_sermons_setting( 'multi_church' );
}

function nfo_sermons_post_term_ids( $post_id, $taxonomy ) {
	$ids = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids', 'orderby' => 'term_order' ) );
	return is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
}

function nfo_sermons_decoded_name( $term ) {
	return html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

function nfo_sermons_chips_box( $post, $box ) {
	$taxonomy = $box['args']['taxonomy'];
	$current  = get_the_terms( $post->ID, $taxonomy );
	$args     = array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'orderby' => 'name' );
	if ( 'nfo_book' === $taxonomy ) {
		// Bible order, for suggestions and for the chips.
		$args    = array( 'taxonomy' => 'nfo_book', 'hide_empty' => false, 'meta_key' => 'nfo_book_number', 'orderby' => 'meta_value_num', 'order' => 'ASC' ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$order   = array_flip( nfo_sermons_books() );
		$current = is_array( $current ) ? $current : array();
		usort( $current, static fn( $a, $b ) => ( $order[ $a->name ] ?? 99 ) <=> ( $order[ $b->name ] ?? 99 ) );
	}
	$all      = get_terms( $args );
	$list_id  = 'nfo-list-' . $taxonomy;

	nfo_sermons_picker_nonce();
	?>
	<div class="nfo-chips" data-name="nfo_terms[<?php echo esc_attr( $taxonomy ); ?>][]" data-sortable="<?php echo 'nfo_speaker' === $taxonomy ? '1' : '0'; ?>">
		<input type="hidden" name="nfo_terms_present[<?php echo esc_attr( $taxonomy ); ?>]" value="1">
		<ul class="nfo-chips-list">
			<?php foreach ( is_array( $current ) ? $current : array() as $term ) : ?>
				<li class="nfo-chip">
					<span class="nfo-chip-name"><?php echo esc_html( nfo_sermons_decoded_name( $term ) ); ?></span>
					<input type="hidden" name="nfo_terms[<?php echo esc_attr( $taxonomy ); ?>][]" value="<?php echo esc_attr( nfo_sermons_decoded_name( $term ) ); ?>">
					<button type="button" class="nfo-chip-up" aria-label="<?php esc_attr_e( 'Move earlier', 'nfo-sermons' ); ?>">↑</button>
					<button type="button" class="nfo-chip-remove" aria-label="<?php esc_attr_e( 'Remove', 'nfo-sermons' ); ?>">×</button>
				</li>
			<?php endforeach; ?>
		</ul>
		<input type="text" class="nfo-chips-input widefat" list="<?php echo esc_attr( $list_id ); ?>" placeholder="<?php esc_attr_e( 'Type a name, then Enter', 'nfo-sermons' ); ?>" autocomplete="off">
		<datalist id="<?php echo esc_attr( $list_id ); ?>">
			<?php foreach ( is_wp_error( $all ) ? array() : $all as $term ) : ?>
				<option value="<?php echo esc_attr( nfo_sermons_decoded_name( $term ) ); ?>"></option>
			<?php endforeach; ?>
		</datalist>
		<?php if ( 'nfo_speaker' === $taxonomy ) : ?>
			<p class="description"><?php esc_html_e( 'The first speaker is the main speaker.', 'nfo-sermons' ); ?></p>
		<?php elseif ( 'nfo_book' === $taxonomy ) : ?>
			<p class="description"><?php esc_html_e( 'Set from the passage when you save. Abbreviations work (Rom, 1 Cor).', 'nfo-sermons' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

function nfo_sermons_church_box( $post ) {
	$ticked = nfo_sermons_post_term_ids( $post->ID, 'nfo_church' );
	nfo_sermons_picker_nonce();
	?>
	<input type="hidden" name="nfo_terms_present[nfo_church]" value="1">
	<ul class="nfo-checklist nfo-church-list">
		<?php foreach ( nfo_sermons_pickable_churches( $ticked ) as $church ) : ?>
			<li><label>
				<input type="checkbox" name="nfo_terms[nfo_church][]" value="<?php echo esc_attr( $church->term_id ); ?>" <?php checked( in_array( (int) $church->term_id, $ticked, true ) ); ?>>
				<?php echo esc_html( nfo_sermons_decoded_name( $church ) ); ?>
				<?php if ( '1' === get_term_meta( $church->term_id, 'nfo_church_archived', true ) ) : ?>
					<em>(<?php esc_html_e( 'archived', 'nfo-sermons' ); ?>)</em>
				<?php endif; ?>
			</label></li>
		<?php endforeach; ?>
	</ul>
	<p class="description"><?php esc_html_e( 'Tick more than one for a joint service.', 'nfo-sermons' ); ?></p>
	<?php
}

function nfo_sermons_series_box( $post ) {
	$ticked = nfo_sermons_post_term_ids( $post->ID, 'series' );
	$series = get_terms( array( 'taxonomy' => 'series', 'hide_empty' => false, 'orderby' => 'name' ) );
	$multi  = nfo_sermons_church_picker_enabled();
	nfo_sermons_picker_nonce();
	?>
	<input type="hidden" name="nfo_terms_present[series]" value="1">
	<?php if ( $multi ) : ?>
		<p class="description nfo-series-hint"><?php esc_html_e( 'Showing series for the ticked churches.', 'nfo-sermons' ); ?> <a href="#" class="nfo-series-show-all"><?php esc_html_e( 'Show all', 'nfo-sermons' ); ?></a></p>
	<?php endif; ?>
	<ul class="nfo-checklist nfo-series-list">
		<?php foreach ( is_wp_error( $series ) ? array() : $series as $term ) : ?>
			<li data-churches="<?php echo esc_attr( implode( ',', nfo_sermons_series_churches( $term->term_id ) ) ); ?>"><label>
				<input type="checkbox" name="nfo_terms[series][]" value="<?php echo esc_attr( $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, $ticked, true ) ); ?>>
				<?php echo esc_html( nfo_sermons_series_label( $term ) ); ?>
			</label></li>
		<?php endforeach; ?>
	</ul>
	<p>
		<label for="nfo-new-series"><?php esc_html_e( 'New series', 'nfo-sermons' ); ?></label>
		<input type="text" id="nfo-new-series" name="nfo_new_series" class="widefat" placeholder="<?php echo esc_attr( $multi ? __( 'Created for the ticked churches', 'nfo-sermons' ) : __( 'Series name', 'nfo-sermons' ) ); ?>">
	</p>
	<?php
}

/* ------------------------------------------------------------------------
 * Saving (priority 5: before the main save logic at 20 reads the terms)
 * --------------------------------------------------------------------- */

function nfo_sermons_save_pickers( $post_id, $post ) {
	if ( NFO_SERMON_POST_TYPE !== $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( ! isset( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) ), NFO_SERMONS_PICKER_NONCE ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$present = isset( $_POST['nfo_terms_present'] ) ? array_map( 'sanitize_key', array_keys( (array) wp_unslash( $_POST['nfo_terms_present'] ) ) ) : array();
	$input   = isset( $_POST['nfo_terms'] ) ? (array) wp_unslash( $_POST['nfo_terms'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised per type below.

	// Churches first: new series are created for them.
	$church_ids = array();
	if ( in_array( 'nfo_church', $present, true ) && nfo_sermons_church_picker_enabled() ) {
		$church_ids = array_values( array_filter( array_map( 'intval', (array) ( $input['nfo_church'] ?? array() ) ) ) );
		wp_set_object_terms( $post_id, $church_ids, 'nfo_church' );
	} elseif ( taxonomy_exists( 'nfo_church' ) ) {
		$church_ids = nfo_sermons_post_term_ids( $post_id, 'nfo_church' );
	}

	// Chips: names, created if new, order kept.
	foreach ( nfo_sermons_chip_taxonomies() as $taxonomy ) {
		if ( ! in_array( $taxonomy, $present, true ) ) {
			continue;
		}
		$ids = array();
		foreach ( (array) ( $input[ $taxonomy ] ?? array() ) as $name ) {
			$name = trim( sanitize_text_field( (string) $name ) );
			if ( '' === $name ) {
				continue;
			}
			if ( 'nfo_book' === $taxonomy ) {
				// Only the 66 books; "Rom" or "1 Cor" are understood.
				foreach ( nfo_sermons_parse_books( $name ) as $book ) {
					$term = get_term_by( 'slug', sanitize_title( $book ), 'nfo_book' );
					if ( $term ) {
						$ids[] = (int) $term->term_id;
					}
				}
				continue;
			}
			$found = get_terms( array( 'taxonomy' => $taxonomy, 'name' => $name, 'hide_empty' => false, 'number' => 1, 'fields' => 'ids' ) );
			if ( $found && ! is_wp_error( $found ) ) {
				$ids[] = (int) $found[0];
			} elseif ( current_user_can( get_taxonomy( $taxonomy )->cap->edit_terms ) ) {
				$new = wp_insert_term( $name, $taxonomy );
				if ( ! is_wp_error( $new ) ) {
					$ids[] = (int) $new['term_id'];
				}
			}
		}
		wp_set_object_terms( $post_id, array_values( array_unique( $ids ) ), $taxonomy );
	}

	// Series.
	if ( in_array( 'series', $present, true ) ) {
		$series_ids = array_values( array_filter( array_map( 'intval', (array) ( $input['series'] ?? array() ) ) ) );
		$new_name   = isset( $_POST['nfo_new_series'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['nfo_new_series'] ) ) ) : '';
		if ( '' !== $new_name && current_user_can( get_taxonomy( 'series' )->cap->edit_terms ) ) {
			$new_id = nfo_sermons_get_or_create_series( $new_name, $church_ids );
			if ( ! is_wp_error( $new_id ) ) {
				$series_ids[] = (int) $new_id;
			}
		}
		wp_set_object_terms( $post_id, array_values( array_unique( $series_ids ) ), 'series' );
	}
}
add_action( 'save_post', 'nfo_sermons_save_pickers', 5, 2 );

/* ------------------------------------------------------------------------
 * Series admin screens: which churches a series belongs to
 * --------------------------------------------------------------------- */

function nfo_sermons_series_church_checkboxes( array $ticked ) {
	nfo_sermons_picker_nonce();
	echo '<input type="hidden" name="nfo_series_churches_present" value="1">';
	foreach ( nfo_sermons_pickable_churches( $ticked ) as $church ) {
		printf(
			'<label style="display:block"><input type="checkbox" name="nfo_series_churches[]" value="%1$d" %2$s> %3$s</label>',
			(int) $church->term_id,
			checked( in_array( (int) $church->term_id, $ticked, true ), true, false ),
			esc_html( nfo_sermons_decoded_name( $church ) )
		);
	}
	echo '<p class="description">' . esc_html__( 'None ticked = all churches.', 'nfo-sermons' ) . '</p>';
}

add_action(
	'series_add_form_fields',
	static function () {
		if ( ! nfo_sermons_church_picker_enabled() ) {
			return;
		}
		echo '<div class="form-field nfo-term-field"><label>' . esc_html__( 'Churches', 'nfo-sermons' ) . '</label>';
		nfo_sermons_series_church_checkboxes( array() );
		echo '</div>';
	}
);

add_action(
	'series_edit_form_fields',
	static function ( $term ) {
		if ( ! nfo_sermons_church_picker_enabled() ) {
			return;
		}
		echo '<tr class="form-field nfo-term-field"><th scope="row">' . esc_html__( 'Churches', 'nfo-sermons' ) . '</th><td>';
		nfo_sermons_series_church_checkboxes( nfo_sermons_series_churches( $term->term_id ) );
		echo '</td></tr>';
	}
);

function nfo_sermons_save_series_churches( $term_id ) {
	if ( empty( $_POST['nfo_series_churches_present'] ) || ! isset( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) ), NFO_SERMONS_PICKER_NONCE ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}
	$ids = isset( $_POST['nfo_series_churches'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['nfo_series_churches'] ) ) : array();
	nfo_sermons_set_series_churches( $term_id, $ids );
}
add_action( 'created_series', 'nfo_sermons_save_series_churches' );
add_action( 'edited_series', 'nfo_sermons_save_series_churches' );

/* ------------------------------------------------------------------------
 * Series admin screens: Bible books (set by hand, e.g. before any talks)
 * --------------------------------------------------------------------- */

function nfo_sermons_series_books_chips( $series_id ) {
	nfo_sermons_picker_nonce();
	$all = get_terms( array( 'taxonomy' => 'nfo_book', 'hide_empty' => false, 'meta_key' => 'nfo_book_number', 'orderby' => 'meta_value_num', 'order' => 'ASC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	?>
	<div class="nfo-chips" data-name="nfo_series_books[]" data-sortable="0">
		<input type="hidden" name="nfo_series_books_present" value="1">
		<ul class="nfo-chips-list">
			<?php foreach ( $series_id ? nfo_sermons_series_books( $series_id ) : array() as $book ) : ?>
				<li class="nfo-chip">
					<span class="nfo-chip-name"><?php echo esc_html( nfo_sermons_decoded_name( $book ) ); ?></span>
					<input type="hidden" name="nfo_series_books[]" value="<?php echo esc_attr( nfo_sermons_decoded_name( $book ) ); ?>">
					<button type="button" class="nfo-chip-up" aria-label="<?php esc_attr_e( 'Move earlier', 'nfo-sermons' ); ?>">↑</button>
					<button type="button" class="nfo-chip-remove" aria-label="<?php esc_attr_e( 'Remove', 'nfo-sermons' ); ?>">×</button>
				</li>
			<?php endforeach; ?>
		</ul>
		<input type="text" class="nfo-chips-input" list="nfo-list-series-books" placeholder="<?php esc_attr_e( 'Type a book, then Enter', 'nfo-sermons' ); ?>" autocomplete="off">
		<datalist id="nfo-list-series-books">
			<?php foreach ( is_wp_error( $all ) ? array() : $all as $term ) : ?>
				<option value="<?php echo esc_attr( nfo_sermons_decoded_name( $term ) ); ?>"></option>
			<?php endforeach; ?>
		</datalist>
		<p class="description"><?php esc_html_e( 'Optional. The books this series covers, e.g. before any talks are added. Shown in Bible order.', 'nfo-sermons' ); ?></p>
	</div>
	<?php
}

add_action(
	'series_add_form_fields',
	static function () {
		if ( ! taxonomy_exists( 'nfo_book' ) ) {
			return;
		}
		echo '<div class="form-field nfo-term-field"><label>' . esc_html__( 'Bible books', 'nfo-sermons' ) . '</label>';
		nfo_sermons_series_books_chips( 0 );
		echo '</div>';
	}
);
add_action(
	'series_edit_form_fields',
	static function ( $term ) {
		if ( ! taxonomy_exists( 'nfo_book' ) ) {
			return;
		}
		echo '<tr class="form-field nfo-term-field"><th scope="row">' . esc_html__( 'Bible books', 'nfo-sermons' ) . '</th><td>';
		nfo_sermons_series_books_chips( $term->term_id );
		echo '</td></tr>';
	}
);

function nfo_sermons_save_series_books( $term_id ) {
	if ( empty( $_POST['nfo_series_books_present'] ) || ! isset( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) ), NFO_SERMONS_PICKER_NONCE ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}
	$ids = array();
	foreach ( isset( $_POST['nfo_series_books'] ) ? (array) wp_unslash( $_POST['nfo_series_books'] ) : array() as $name ) {
		// Only the 66 books; "Rom" or "1 Cor" are understood.
		foreach ( nfo_sermons_parse_books( sanitize_text_field( (string) $name ) ) as $book ) {
			$term = get_term_by( 'slug', sanitize_title( $book ), 'nfo_book' );
			if ( $term ) {
				$ids[] = (int) $term->term_id;
			}
		}
	}
	nfo_sermons_set_series_books( $term_id, $ids );
	nfo_sermons_filter_bump(); // The series list's book dropdown is cached.
}
add_action( 'created_series', 'nfo_sermons_save_series_books' );
add_action( 'edited_series', 'nfo_sermons_save_series_books' );

/* Series admin screens: "Feature on the series list" tick box. */
add_action(
	'series_add_form_fields',
	static function () {
		nfo_sermons_picker_nonce();
		echo '<div class="form-field nfo-term-field"><input type="hidden" name="nfo_series_featured_present" value="1"><label><input type="checkbox" name="nfo_series_featured" value="1"> ' . esc_html__( 'Feature on the series list', 'nfo-sermons' ) . '</label><p class="description">' . esc_html__( 'Shown at the top of the series list. If several are ticked, the one preached most recently.', 'nfo-sermons' ) . '</p></div>';
	}
);
add_action(
	'series_edit_form_fields',
	static function ( $term ) {
		nfo_sermons_picker_nonce();
		echo '<tr class="form-field nfo-term-field"><th scope="row">' . esc_html__( 'Featured', 'nfo-sermons' ) . '</th><td><input type="hidden" name="nfo_series_featured_present" value="1"><label><input type="checkbox" name="nfo_series_featured" value="1" ' . checked( '1', get_term_meta( $term->term_id, 'nfo_series_featured', true ), false ) . '> ' . esc_html__( 'Feature on the series list', 'nfo-sermons' ) . '</label><p class="description">' . esc_html__( 'Shown at the top of the series list. If several are ticked, the one preached most recently.', 'nfo-sermons' ) . '</p></td></tr>';
	}
);

function nfo_sermons_save_series_featured( $term_id ) {
	if ( empty( $_POST['nfo_series_featured_present'] ) || ! isset( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) ), NFO_SERMONS_PICKER_NONCE ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}
	update_term_meta( $term_id, 'nfo_series_featured', empty( $_POST['nfo_series_featured'] ) ? '' : '1' );
}
add_action( 'created_series', 'nfo_sermons_save_series_featured' );
add_action( 'edited_series', 'nfo_sermons_save_series_featured' );

/* ------------------------------------------------------------------------
 * Assets
 * --------------------------------------------------------------------- */

add_action(
	'admin_enqueue_scripts',
	static function () {
		$screen = get_current_screen();
		if ( ! $screen || NFO_SERMON_POST_TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'nfo-sermons-pickers', plugins_url( 'assets/pickers.css', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION );
		wp_enqueue_script( 'nfo-sermons-pickers', plugins_url( 'assets/pickers.js', NFO_SERMONS_FILE ), array( 'media-editor' ), NFO_SERMONS_VERSION, true );
	}
);

// Series term screens: the Bible books chips.
add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || 'series' !== $screen->taxonomy || ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'nfo-sermons-pickers', plugins_url( 'assets/pickers.css', NFO_SERMONS_FILE ), array(), NFO_SERMONS_VERSION );
		wp_enqueue_script( 'nfo-sermons-pickers', plugins_url( 'assets/pickers.js', NFO_SERMONS_FILE ), array( 'jquery' ), NFO_SERMONS_VERSION, true );
		// The "Add New" form is sent by Ajax and then cleared: clear the chips too.
		wp_add_inline_script( 'nfo-sermons-pickers', "jQuery(document).ajaxSuccess(function(e,x,o){if(o&&typeof o.data==='string'&&o.data.indexOf('action=add-tag')!==-1){jQuery('#addtag .nfo-chips-list').empty();}});" );
	}
);
