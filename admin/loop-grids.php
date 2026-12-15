<?php
/**
 * Talks → Fix Loop Grids.
 *
 * When Elementor templates are copied to another site one by one, each
 * Loop Grid keeps the loop item ID it had on the old site. On the new site
 * that ID may be missing, belong to another template, or belong to an
 * ordinary Page (which crashes the Elementor editor). The same happens to
 * numbers in [nfo_series_list template="…"].
 *
 * This screen lists every Loop Grid / Loop Carousel (and alternate
 * templates) and every numbered [nfo_series_list] template in the site's
 * Elementor content, shows what each one points at, flags the broken ones
 * and lets you pick the right loop item. Grids get the new ID; shortcodes
 * get the template's slug, so they survive the next copy.
 *
 * It can't tell which loop item was meant: Elementor's export doesn't
 * record the old template's name, so you choose.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Posts whose Elementor data holds a loop widget or a series list shortcode.
 *
 * @return int[]
 */
function nfo_sermons_loop_posts() {
	global $wpdb;
	$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data'
		 WHERE p.post_type <> 'revision'
		   AND p.post_status NOT IN ('trash','auto-draft','inherit')
		   AND ( m.meta_value LIKE '%\"widgetType\":\"loop-%' OR m.meta_value LIKE '%nfo\\_series\\_list%' )
		 ORDER BY p.post_type, p.post_title"
	);
	return array_map( 'intval', $ids );
}

/**
 * Published loop item templates, ID => title.
 *
 * @return array<int,string>
 */
function nfo_sermons_loop_items() {
	$posts = get_posts(
		array(
			'post_type'        => 'elementor_library',
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'meta_key'         => '_elementor_template_type', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'       => 'loop-item', // phpcs:ignore WordPress.DB.SlowDBQuery
			'suppress_filters' => true,
		)
	);
	$items = array();
	foreach ( $posts as $p ) {
		$items[ $p->ID ] = '' !== $p->post_title ? $p->post_title : '#' . $p->ID;
	}
	return $items;
}

/**
 * What a template ID points at.
 *
 * @param string|int $id Stored ID.
 * @return array{ok:bool,text:string}
 */
function nfo_sermons_loop_target( $id ) {
	$id = (int) $id;
	if ( ! $id ) {
		return array( 'ok' => false, 'text' => __( 'No loop item chosen', 'nfo-sermons' ) );
	}
	$post = get_post( $id );
	if ( ! $post || 'trash' === $post->post_status ) {
		/* translators: %d: post ID */
		return array( 'ok' => false, 'text' => sprintf( __( '#%d doesn\'t exist on this site', 'nfo-sermons' ), $id ) );
	}
	$type_obj = get_post_type_object( $post->post_type );
	$label    = $type_obj ? $type_obj->labels->singular_name : $post->post_type;
	if ( 'elementor_library' !== $post->post_type ) {
		/* translators: 1: post ID, 2: post type, 3: title */
		return array( 'ok' => false, 'text' => sprintf( __( '#%1$d is a %2$s: “%3$s”', 'nfo-sermons' ), $id, $label, $post->post_title ) );
	}
	$kind = get_post_meta( $id, '_elementor_template_type', true );
	if ( 'loop-item' !== $kind ) {
		/* translators: 1: post ID, 2: template type, 3: title */
		return array( 'ok' => false, 'text' => sprintf( __( '#%1$d is a %2$s template, not a loop item: “%3$s”', 'nfo-sermons' ), $id, $kind ? $kind : '?', $post->post_title ) );
	}
	/* translators: 1: post ID, 2: title */
	return array( 'ok' => true, 'text' => sprintf( __( '#%1$d “%2$s”', 'nfo-sermons' ), $id, $post->post_title ) );
}

/**
 * Walk Elementor elements, collecting rows.
 *
 * Row: post, el (element id), field, widget (label), current (ID).
 * field = "template_id", "alt:N", or "sc:{setting}:{attr}:{old}".
 *
 * @param array $elements Elementor elements.
 * @param int   $post_id  Post.
 * @param array $rows     Collected rows (by reference).
 */
function nfo_sermons_loop_walk( array $elements, $post_id, array &$rows ) {
	$walk = static function ( array $elements ) use ( &$walk, $post_id, &$rows ) {
	foreach ( $elements as $el ) {
		if ( ! is_array( $el ) ) {
			continue;
		}
		$settings = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
		$eid      = isset( $el['id'] ) ? (string) $el['id'] : '';
		$wtype    = isset( $el['widgetType'] ) ? (string) $el['widgetType'] : '';

		if ( '' !== $eid && 0 === strpos( $wtype, 'loop-' ) ) {
			$rows[] = array(
				'post'    => $post_id,
				'el'      => $eid,
				'field'   => 'template_id',
				'widget'  => $wtype,
				'current' => isset( $settings['template_id'] ) ? (string) $settings['template_id'] : '',
			);
			if ( ! empty( $settings['alternate_templates'] ) && is_array( $settings['alternate_templates'] ) ) {
				foreach ( $settings['alternate_templates'] as $n => $alt ) {
					if ( is_array( $alt ) && isset( $alt['template_id'] ) ) {
						$rows[] = array(
							'post'    => $post_id,
							'el'      => $eid,
							'field'   => 'alt:' . (int) $n,
							/* translators: %s: widget name */
							'widget'  => sprintf( __( '%s (alternate template)', 'nfo-sermons' ), $wtype ),
							'current' => (string) $alt['template_id'],
						);
					}
				}
			}
		}

		if ( '' !== $eid ) {
			foreach ( $settings as $key => $value ) {
				if ( ! is_string( $value ) || false === strpos( $value, 'nfo_series_list' ) ) {
					continue;
				}
				if ( preg_match_all( '/\[nfo_series_list\b[^\]]*/', $value, $codes ) ) {
					foreach ( $codes[0] as $code ) {
						if ( preg_match_all( '/\b(featured_template|template)\s*=\s*["\']?(\d+)/', $code, $m, PREG_SET_ORDER ) ) {
							foreach ( $m as $hit ) {
								$rows[] = array(
									'post'    => $post_id,
									'el'      => $eid,
									'field'   => 'sc:' . $key . ':' . $hit[1] . ':' . $hit[2],
									/* translators: %s: shortcode attribute */
									'widget'  => sprintf( __( '[nfo_series_list %s=…]', 'nfo-sermons' ), $hit[1] ),
									'current' => $hit[2],
								);
							}
						}
					}
				}
			}
		}

		if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
			$walk( $el['elements'] );
		}
	}
	};
	$walk( $elements );
}

/**
 * All rows on the site.
 *
 * @return array[]
 */
function nfo_sermons_loop_rows() {
	$rows = array();
	foreach ( nfo_sermons_loop_posts() as $post_id ) {
		$data = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );
		if ( is_array( $data ) ) {
			nfo_sermons_loop_walk( $data, $post_id, $rows );
		}
	}
	return $rows;
}

/**
 * Set one row's value inside Elementor elements.
 *
 * @param array  $elements Elements (by reference).
 * @param string $eid      Element id.
 * @param string $field    Row field.
 * @param int    $new      New template ID.
 * @return bool Changed.
 */
function nfo_sermons_loop_set( array &$elements, $eid, $field, $new ) {
	$set = static function ( array &$elements ) use ( &$set, $eid, $field, $new ) {
	foreach ( $elements as &$el ) {
		if ( ! is_array( $el ) ) {
			continue;
		}
		if ( isset( $el['id'] ) && (string) $el['id'] === $eid ) {
			if ( ! isset( $el['settings'] ) || ! is_array( $el['settings'] ) ) {
				$el['settings'] = array();
			}
			if ( 'template_id' === $field ) {
				$el['settings']['template_id'] = (string) $new;
				return true;
			}
			if ( 0 === strpos( $field, 'alt:' ) ) {
				$n = (int) substr( $field, 4 );
				if ( isset( $el['settings']['alternate_templates'][ $n ] ) && is_array( $el['settings']['alternate_templates'][ $n ] ) ) {
					$el['settings']['alternate_templates'][ $n ]['template_id'] = (string) $new;
					return true;
				}
				return false;
			}
			if ( 0 === strpos( $field, 'sc:' ) ) {
				// sc:{setting}:{attr}:{old}; the setting key itself has no colons in Elementor.
				$parts = explode( ':', $field );
				$old   = array_pop( $parts );
				$attr  = array_pop( $parts );
				$key   = implode( ':', array_slice( $parts, 1 ) );
				$slug  = get_post_field( 'post_name', $new );
				if ( ! isset( $el['settings'][ $key ] ) || ! is_string( $el['settings'][ $key ] ) || '' === $slug ) {
					return false;
				}
				$pattern = '/(\[nfo_series_list\b[^\]]*?\b' . preg_quote( $attr, '/' ) . '\s*=\s*)(["\']?)' . preg_quote( $old, '/' ) . '\2(?=[\s\]])/';
				$updated = preg_replace( $pattern, '${1}"' . $slug . '"', $el['settings'][ $key ] );
				if ( null !== $updated && $updated !== $el['settings'][ $key ] ) {
					$el['settings'][ $key ] = $updated;
					return true;
				}
				return false;
			}
			return false;
		}
		if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) && $set( $el['elements'] ) ) {
			return true;
		}
	}
	unset( $el );
	return false;
	};
	return $set( $elements );
}

/**
 * Save the choices made on the screen.
 */
function nfo_sermons_loop_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'nfo-sermons' ) );
	}
	check_admin_referer( 'nfo_sermons_loop_fix' );
	$fix   = isset( $_POST['fix'] ) && is_array( $_POST['fix'] ) ? wp_unslash( $_POST['fix'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$items = nfo_sermons_loop_items();
	$done  = 0;

	foreach ( $fix as $post_id => $by_row ) {
		$post_id = (int) $post_id;
		if ( ! $post_id || ! is_array( $by_row ) || ! current_user_can( 'edit_post', $post_id ) ) {
			continue;
		}
		$data = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );
		if ( ! is_array( $data ) ) {
			continue;
		}
		$changed = 0;
		foreach ( $by_row as $row_key => $new ) {
			$new = (int) $new;
			if ( ! $new || ! isset( $items[ $new ] ) ) {
				continue;
			}
			$row_key = (string) $row_key;
			$split   = strpos( $row_key, '|' );
			if ( false === $split ) {
				continue;
			}
			if ( nfo_sermons_loop_set( $data, substr( $row_key, 0, $split ), substr( $row_key, $split + 1 ), $new ) ) {
				$changed++;
			}
		}
		if ( $changed ) {
			update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
			delete_post_meta( $post_id, '_elementor_element_cache' );
			delete_post_meta( $post_id, '_elementor_css' );
			$done += $changed;
		}
	}

	if ( $done && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}

	wp_safe_redirect( add_query_arg( 'nfo_fixed', $done, admin_url( 'edit.php?post_type=' . NFO_SERMON_POST_TYPE . '&page=nfo-sermons-loop-grids' ) ) );
	exit;
}
add_action( 'admin_post_nfo_sermons_loop_fix', 'nfo_sermons_loop_save' );

function nfo_sermons_loop_menu() {
	if ( ! did_action( 'elementor/loaded' ) ) {
		return;
	}
	add_submenu_page(
		'edit.php?post_type=' . NFO_SERMON_POST_TYPE,
		__( 'Fix Loop Grids', 'nfo-sermons' ),
		__( 'Fix Loop Grids', 'nfo-sermons' ),
		'manage_options',
		'nfo-sermons-loop-grids',
		'nfo_sermons_loop_page'
	);
}
add_action( 'admin_menu', 'nfo_sermons_loop_menu', 20 );

function nfo_sermons_loop_page() {
	$rows     = nfo_sermons_loop_rows();
	$items    = nfo_sermons_loop_items();
	$problems = 0;
	foreach ( $rows as $i => $row ) {
		$rows[ $i ]['target'] = nfo_sermons_loop_target( $row['current'] );
		if ( ! $rows[ $i ]['target']['ok'] ) {
			$problems++;
		}
	}
	$fixed = isset( $_GET['nfo_fixed'] ) ? (int) $_GET['nfo_fixed'] : -1; // phpcs:ignore WordPress.Security.NonceVerification

	echo '<div class="wrap"><h1>' . esc_html__( 'Fix Loop Grids', 'nfo-sermons' ) . '</h1>';
	if ( $fixed >= 0 ) {
		/* translators: %d: number of changes */
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d change saved.', '%d changes saved.', $fixed, 'nfo-sermons' ), $fixed ) ) . '</p></div>';
	}
	echo '<p>' . esc_html__( 'Every Loop Grid, Loop Carousel and numbered [nfo_series_list] template in this site\'s Elementor content. After copying templates from another site, the numbers can point at the wrong thing. Pick the right loop item for any row in red, check the names of the green ones, then save.', 'nfo-sermons' ) . '</p>';
	echo '<p>' . esc_html__( 'Shortcodes are changed to use the template\'s slug, so they keep working when copied again.', 'nfo-sermons' ) . '</p>';

	if ( ! $rows ) {
		echo '<p><strong>' . esc_html__( 'No Loop Grids found.', 'nfo-sermons' ) . '</strong></p></div>';
		return;
	}
	if ( ! $items ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This site has no loop item templates yet. Import your loop items first, then come back.', 'nfo-sermons' ) . '</p></div>';
	}
	if ( $problems ) {
		/* translators: %d: number of problems */
		echo '<p style="color:#b32d2e"><strong>' . esc_html( sprintf( _n( '%d needs fixing.', '%d need fixing.', $problems, 'nfo-sermons' ), $problems ) ) . '</strong></p>';
	} else {
		echo '<p style="color:#008a20"><strong>' . esc_html__( 'Every grid points at a loop item. Check the names are the ones you expect.', 'nfo-sermons' ) . '</strong></p>';
	}

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="nfo_sermons_loop_fix">';
	wp_nonce_field( 'nfo_sermons_loop_fix' );
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Used in', 'nfo-sermons' ) . '</th><th>' . esc_html__( 'Widget', 'nfo-sermons' ) . '</th><th>' . esc_html__( 'Points at now', 'nfo-sermons' ) . '</th><th>' . esc_html__( 'Change to', 'nfo-sermons' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $row ) {
		$post   = get_post( $row['post'] );
		$type   = get_post_type_object( $post->post_type );
		$where  = '<a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html( '' !== $post->post_title ? $post->post_title : '#' . $post->ID ) . '</a>';
		$where .= '<br><span class="description">' . esc_html( $type ? $type->labels->singular_name : $post->post_type ) . '</span>';
		$ok     = $row['target']['ok'];
		$name   = 'fix[' . (int) $row['post'] . '][' . $row['el'] . '|' . $row['field'] . ']';

		echo '<tr><td>' . $where . '</td><td><code>' . esc_html( $row['widget'] ) . '</code></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<td style="color:' . ( $ok ? '#008a20' : '#b32d2e' ) . '">' . ( $ok ? '✓ ' : '✗ ' ) . esc_html( $row['target']['text'] ) . '</td>';
		echo '<td><select name="' . esc_attr( $name ) . '"><option value="">' . esc_html( $ok ? __( '(keep)', 'nfo-sermons' ) : __( '(choose a loop item)', 'nfo-sermons' ) ) . '</option>';
		foreach ( $items as $id => $title ) {
			echo '<option value="' . (int) $id . '">' . esc_html( $title . ' (#' . $id . ')' ) . '</option>';
		}
		echo '</select></td></tr>';
	}
	echo '</tbody></table>';
	submit_button( __( 'Save changes', 'nfo-sermons' ) );
	echo '</form></div>';
}

/**
 * A notice on Elementor's Templates list when a grid points at the wrong thing.
 */
function nfo_sermons_loop_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'edit-elementor_library' !== $screen->id || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$problems = 0;
	foreach ( nfo_sermons_loop_rows() as $row ) {
		if ( ! nfo_sermons_loop_target( $row['current'] )['ok'] ) {
			$problems++;
		}
	}
	if ( ! $problems ) {
		return;
	}
	$url = admin_url( 'edit.php?post_type=' . NFO_SERMON_POST_TYPE . '&page=nfo-sermons-loop-grids' );
	/* translators: %d: number of grids */
	$text = sprintf( _n( '%d Loop Grid points at something that isn\'t a loop item on this site.', '%d Loop Grids point at something that isn\'t a loop item on this site.', $problems, 'nfo-sermons' ), $problems );
	echo '<div class="notice notice-warning"><p>' . esc_html( $text ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Fix Loop Grids', 'nfo-sermons' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'nfo_sermons_loop_notice' );
