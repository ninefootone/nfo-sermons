<?php
/**
 * The sermon edit screen: one form under the title, top to bottom, with no
 * ACF and no sidebar boxes for sermon data.
 *
 *   Churches (if multi-church) · Date · Time · Service · Speakers ·
 *   Passages · Bible books · Description · Audio · Video · Downloads ·
 *   Transcript · Series · Topics · Sermon artwork
 *
 * Fields save to the plugin's own meta keys (fields.php) at save_post
 * priority 5, before the main save logic (save.php, priority 20) works out
 * the post date, books and sort keys from them.
 */

defined( 'ABSPATH' ) || exit;

/* ------------------------------------------------------------------------
 * Boxes WordPress would otherwise show
 * --------------------------------------------------------------------- */

function nfo_sermons_edit_screen_boxes() {
	$taxonomies = array( 'series', 'nfo_church', 'nfo_book', 'nfo_speaker', 'nfo_service', 'nfo_tags' );
	foreach ( $taxonomies as $taxonomy ) {
		remove_meta_box( $taxonomy . 'div', NFO_SERMON_POST_TYPE, 'side' );
	}
	remove_meta_box( 'postcustom', NFO_SERMON_POST_TYPE, 'normal' );
	remove_meta_box( 'postexcerpt', NFO_SERMON_POST_TYPE, 'normal' );
	remove_meta_box( 'postimagediv', NFO_SERMON_POST_TYPE, 'side' );
}
add_action( 'add_meta_boxes_' . NFO_SERMON_POST_TYPE, 'nfo_sermons_edit_screen_boxes', 99 );

/* ------------------------------------------------------------------------
 * Small building blocks
 * --------------------------------------------------------------------- */

/**
 * One labelled row of the form.
 */
function nfo_sermons_form_row( $label, callable $field, $for = '' ) {
	echo '<div class="nfo-row"><div class="nfo-row-label">';
	if ( $for ) {
		echo '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>';
	} else {
		echo esc_html( $label );
	}
	echo '</div><div class="nfo-row-field">';
	$field();
	echo '</div></div>';
}

function nfo_sermons_field_name( $meta_key ) {
	return 'nfo_fields[' . $meta_key . ']';
}

function nfo_sermons_field_id( $meta_key ) {
	return 'nfo-' . str_replace( '_', '-', $meta_key );
}

function nfo_sermons_text_input( $post, $meta_key, $type = 'text', array $attrs = array() ) {
	$value = (string) get_post_meta( $post->ID, $meta_key, true );
	if ( 'date' === $type && preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $m ) ) {
		$value = "{$m[1]}-{$m[2]}-{$m[3]}"; // The browser's date box wants Y-m-d.
	}
	$html = '';
	foreach ( $attrs as $name => $attr ) {
		$html .= ' ' . $name . '="' . esc_attr( $attr ) . '"';
	}
	printf(
		'<input type="%1$s" name="%2$s" id="%3$s" value="%4$s" class="%5$s"%6$s>',
		esc_attr( $type ),
		esc_attr( nfo_sermons_field_name( $meta_key ) ),
		esc_attr( nfo_sermons_field_id( $meta_key ) ),
		esc_attr( $value ),
		in_array( $type, array( 'date', 'time' ), true ) ? '' : 'widefat',
		$html // Escaped above.
	);
}

/**
 * A "Choose file" button backed by the media library.
 *
 * @param string $name  Form field name.
 * @param int    $id    Current attachment ID (0 for none).
 * @param string $kind  audio | image | '' (any file).
 * @param string $empty Value sent when the file is removed.
 */
function nfo_sermons_media_input( $name, $id, $kind = '', $empty = '' ) {
	$id   = (int) $id;
	$url  = $id ? wp_get_attachment_url( $id ) : '';
	$file = $id ? get_attached_file( $id ) : '';
	$text = $file ? wp_basename( $file ) : '';
	$img  = ( 'image' === $kind && $id ) ? wp_get_attachment_image_url( $id, 'medium' ) : '';
	?>
	<div class="nfo-media" data-kind="<?php echo esc_attr( $kind ); ?>" data-empty="<?php echo esc_attr( $empty ); ?>">
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $id ? (string) $id : $empty ); ?>">
		<?php if ( 'image' === $kind ) : ?>
			<img class="nfo-media-preview" src="<?php echo esc_url( (string) $img ); ?>" alt="" <?php echo $img ? '' : 'hidden'; ?>>
		<?php endif; ?>
		<a class="nfo-media-name" href="<?php echo esc_url( (string) $url ); ?>" target="_blank" rel="noopener" <?php echo $url ? '' : 'hidden'; ?>><?php echo esc_html( $text ); ?></a>
		<button type="button" class="button nfo-media-choose"><?php echo $id ? esc_html__( 'Replace', 'nfo-sermons' ) : esc_html__( 'Choose file', 'nfo-sermons' ); ?></button>
		<button type="button" class="button-link nfo-media-remove" <?php echo $id ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'nfo-sermons' ); ?></button>
	</div>
	<?php
}

/**
 * A file button, with "Use a URL instead" for the rare file that lives
 * elsewhere. The URL box only shows when ticked, or when a URL is saved and
 * no file is; once a file is chosen the tick box goes away.
 */
function nfo_sermons_file_or_url( $post, $id_key, $url_key, $kind ) {
	$id      = (int) get_post_meta( $post->ID, $id_key, true );
	$url     = (string) get_post_meta( $post->ID, $url_key, true );
	$use_url = ! $id && '' !== $url;
	?>
	<div class="nfo-file-or-url">
		<div class="nfo-fou-file" <?php echo $use_url ? 'hidden' : ''; ?>>
			<?php nfo_sermons_media_input( nfo_sermons_field_name( $id_key ), $id, $kind ); ?>
		</div>
		<div class="nfo-fou-url" <?php echo $use_url ? '' : 'hidden'; ?>>
			<?php nfo_sermons_text_input( $post, $url_key, 'url', array( 'placeholder' => 'https://', 'aria-label' => __( 'URL', 'nfo-sermons' ) ) ); ?>
		</div>
		<label class="nfo-fou-toggle" <?php echo $id ? 'hidden' : ''; ?>>
			<input type="checkbox" class="nfo-fou-check" <?php checked( $use_url ); ?>>
			<?php esc_html_e( 'Use a URL instead', 'nfo-sermons' ); ?>
		</label>
	</div>
	<?php
}

/**
 * Has a slot (audio 2-4, download 1-4) got anything in it?
 */
function nfo_sermons_slot_filled( $post, $prefix ) {
	foreach ( array( 'id', 'url', 'label' ) as $part ) {
		if ( '' !== (string) get_post_meta( $post->ID, "{$prefix}_{$part}", true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Label, file and URL for one extra audio or download slot.
 */
function nfo_sermons_slot( $post, $prefix, $kind, $label_placeholder, $shown ) {
	?>
	<div class="nfo-slot" <?php echo $shown ? '' : 'hidden'; ?>>
		<p>
			<label for="<?php echo esc_attr( nfo_sermons_field_id( "{$prefix}_label" ) ); ?>"><?php esc_html_e( 'Label', 'nfo-sermons' ); ?></label>
			<?php nfo_sermons_text_input( $post, "{$prefix}_label", 'text', $label_placeholder ? array( 'placeholder' => $label_placeholder ) : array() ); ?>
		</p>
		<?php nfo_sermons_file_or_url( $post, "{$prefix}_id", "{$prefix}_url", $kind ); ?>
	</div>
	<?php
}

/**
 * Slots 2..N or 1..N with an "Add another" button. A slot shows if it has
 * anything in it, or if it is the first one; the button reveals the next.
 */
function nfo_sermons_slots( $post, array $prefixes, $kind, callable $placeholder, $always_first, $add_label ) {
	$last = -1;
	foreach ( $prefixes as $n => $prefix ) {
		if ( nfo_sermons_slot_filled( $post, $prefix ) ) {
			$last = $n;
		}
	}
	echo '<div class="nfo-slots">';
	foreach ( $prefixes as $n => $prefix ) {
		$shown = $n <= $last || ( $always_first && 0 === $n );
		nfo_sermons_slot( $post, $prefix, $kind, $placeholder( $n ), $shown );
	}
	echo '<button type="button" class="button nfo-slot-add">' . esc_html( $add_label ) . '</button>';
	echo '</div>';
}

/* ------------------------------------------------------------------------
 * The form
 * --------------------------------------------------------------------- */

function nfo_sermons_edit_form( $post ) {
	if ( NFO_SERMON_POST_TYPE !== $post->post_type ) {
		return;
	}
	nfo_sermons_picker_nonce();
	$chips = static function ( $taxonomy ) use ( $post ) {
		if ( taxonomy_exists( $taxonomy ) ) {
			nfo_sermons_form_row( get_taxonomy( $taxonomy )->labels->name, static fn() => nfo_sermons_chips_box( $post, array( 'args' => array( 'taxonomy' => $taxonomy ) ) ) );
		}
	};

	echo '<div id="nfo-sermon-form" class="nfo-sermon-form">';
	echo '<input type="hidden" name="nfo_fields_present" value="1">';

	// 1. Church.
	if ( nfo_sermons_church_picker_enabled() ) {
		nfo_sermons_form_row( __( 'Church', 'nfo-sermons' ), static fn() => nfo_sermons_church_box( $post ) );
	}

	// 2-3. Date and time.
	nfo_sermons_form_row(
		__( 'Date', 'nfo-sermons' ),
		static function () use ( $post ) {
			nfo_sermons_text_input( $post, 'nfo_sermon_date', 'date', array( 'required' => 'required' ) );
		},
		nfo_sermons_field_id( 'nfo_sermon_date' )
	);
	nfo_sermons_form_row(
		__( 'Time', 'nfo-sermons' ),
		static function () use ( $post ) {
			nfo_sermons_text_input( $post, 'nfo_sermon_time', 'time' );
			echo '<p class="description">' . esc_html__( 'Optional. Leave blank to use the service\'s usual time.', 'nfo-sermons' ) . '</p>';
		},
		nfo_sermons_field_id( 'nfo_sermon_time' )
	);

	// 4-5. Service and speakers.
	$chips( 'nfo_service' );
	$chips( 'nfo_speaker' );

	// 6. Passages.
	nfo_sermons_form_row(
		__( 'Bible passage', 'nfo-sermons' ),
		static function () use ( $post ) {
			echo '<div class="nfo-pair"><div>';
			nfo_sermons_text_input( $post, 'nfo_sermon_passage', 'text', array( 'placeholder' => 'Romans 8:18-25', 'aria-label' => __( 'Bible passage', 'nfo-sermons' ) ) );
			echo '</div><div>';
			nfo_sermons_text_input( $post, 'nfo_sermon_passage_alt', 'text', array( 'placeholder' => __( 'Second passage (optional)', 'nfo-sermons' ), 'aria-label' => __( 'Second passage', 'nfo-sermons' ) ) );
			echo '</div></div>';
		}
	);

	// 7. Bible books.
	$chips( 'nfo_book' );

	// Description (the post excerpt; WordPress saves it).
	nfo_sermons_form_row(
		__( 'Description', 'nfo-sermons' ),
		static function () use ( $post ) {
			printf( '<textarea name="excerpt" id="excerpt" rows="3" class="widefat">%s</textarea>', esc_textarea( $post->post_excerpt ) );
			echo '<p class="description">' . esc_html__( 'Optional.', 'nfo-sermons' ) . '</p>';
		},
		'excerpt'
	);

	// 8. Audio.
	nfo_sermons_form_row(
		__( 'Audio', 'nfo-sermons' ),
		static function () use ( $post ) {
			if ( '1' === nfo_sermons_setting( 'show_audio_url' ) ) {
				nfo_sermons_file_or_url( $post, 'nfo_sermon_audio_id', 'nfo_sermon_audiourl', 'audio' );
			} else {
				nfo_sermons_media_input( nfo_sermons_field_name( 'nfo_sermon_audio_id' ), (int) get_post_meta( $post->ID, 'nfo_sermon_audio_id', true ), 'audio' );
			}
			nfo_sermons_slots(
				$post,
				array( 'nfo_sermon_audio_2', 'nfo_sermon_audio_3', 'nfo_sermon_audio_4' ),
				'audio',
				static fn() => __( 'e.g. Q&A', 'nfo-sermons' ),
				false,
				__( 'Add another audio file', 'nfo-sermons' )
			);
			$excluded = '1' === get_post_meta( $post->ID, 'nfo_sermon_exclude_podcast', true );
			echo '<p><input type="hidden" name="' . esc_attr( nfo_sermons_field_name( 'nfo_sermon_exclude_podcast' ) ) . '" value="0">';
			echo '<label><input type="checkbox" name="' . esc_attr( nfo_sermons_field_name( 'nfo_sermon_exclude_podcast' ) ) . '" value="1" ' . checked( $excluded, true, false ) . '> ' . esc_html__( 'Leave out of the podcast', 'nfo-sermons' ) . '</label></p>';
		}
	);

	// 9. Video.
	nfo_sermons_form_row(
		__( 'Video URL', 'nfo-sermons' ),
		static function () use ( $post ) {
			nfo_sermons_text_input( $post, 'nfo_sermon_videourl', 'url', array( 'placeholder' => 'https://www.youtube.com/watch?v=…' ) );
		},
		nfo_sermons_field_id( 'nfo_sermon_videourl' )
	);

	// 10. Downloads.
	nfo_sermons_form_row(
		__( 'Downloads', 'nfo-sermons' ),
		static function () use ( $post ) {
			nfo_sermons_slots(
				$post,
				array( 'nfo_sermon_download_1', 'nfo_sermon_download_2', 'nfo_sermon_download_3', 'nfo_sermon_download_4' ),
				'',
				static fn( $n ) => nfo_sermons_setting( 'download_' . ( $n + 1 ) . '_label' ),
				true,
				__( 'Add another download', 'nfo-sermons' )
			);
		}
	);

	// 10b. Transcript (.vtt or .txt).
	nfo_sermons_form_row(
		__( 'Transcript', 'nfo-sermons' ),
		static function () use ( $post ) {
			nfo_sermons_file_or_url( $post, 'nfo_sermon_transcript_id', 'nfo_sermon_transcript_url', 'text' );
			$words = nfo_sermons_transcript_word_count( $post->ID );
			if ( $words ) {
				/* translators: %s: number of words */
				$note = sprintf( _n( 'Optional. A .vtt file (timed) or .txt. Text found: %s word.', 'Optional. A .vtt file (timed) or .txt. Text found: %s words.', $words, 'nfo-sermons' ), number_format_i18n( $words ) );
			} else {
				$note = __( 'Optional. A .vtt file (timed) or .txt.', 'nfo-sermons' );
			}
			echo '<p class="description">' . esc_html( $note ) . '</p>';
		}
	);

	// 11-12. Series and topics.
	nfo_sermons_form_row( __( 'Series', 'nfo-sermons' ), static fn() => nfo_sermons_series_box( $post ) );
	$chips( 'nfo_tags' );

	// 13. Artwork (the featured image).
	if ( post_type_supports( NFO_SERMON_POST_TYPE, 'thumbnail' ) ) {
		nfo_sermons_form_row(
			__( 'Sermon artwork', 'nfo-sermons' ),
			static function () use ( $post ) {
				nfo_sermons_media_input( 'nfo_artwork_id', (int) get_post_thumbnail_id( $post ), 'image', '0' );
			}
		);
	}

	echo '</div>';
}
add_action( 'edit_form_after_title', 'nfo_sermons_edit_form' );

/* ------------------------------------------------------------------------
 * Saving (priority 5, like the pickers)
 * --------------------------------------------------------------------- */

function nfo_sermons_save_edit_form( $post_id, $post ) {
	if ( NFO_SERMON_POST_TYPE !== $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( empty( $_POST['nfo_fields_present'] ) || ! isset( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ NFO_SERMONS_PICKER_NONCE ] ) ), NFO_SERMONS_PICKER_NONCE ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$input = isset( $_POST['nfo_fields'] ) ? (array) wp_unslash( $_POST['nfo_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised per type below.

	// Only fields that were on the form (e.g. the audio URL can be hidden
	// in settings; its stored value is then left alone).
	foreach ( nfo_sermons_post_fields() as $key => $field ) {
		if ( ! empty( $field['auto'] ) || ! array_key_exists( $key, $input ) ) {
			continue;
		}
		nfo_sermons_update_field( $post_id, $key, nfo_sermons_sanitize_value( $input[ $key ], $field['type'] ) );
	}

	// Artwork.
	if ( isset( $_POST['nfo_artwork_id'] ) ) {
		$artwork = absint( $_POST['nfo_artwork_id'] );
		if ( $artwork ) {
			set_post_thumbnail( $post_id, $artwork );
		} else {
			delete_post_thumbnail( $post_id );
		}
	}
}
add_action( 'save_post', 'nfo_sermons_save_edit_form', 5, 2 );
