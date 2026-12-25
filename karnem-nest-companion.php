<?php
/**
 * Plugin Name:       Karnem Nest Companion
 * Plugin URI:        https://wpkaizen.life/themes/karnem-nest/#companion
 * Description:       Choose, preview and undo the two worlds of Karnem Nest (The Long Night and Earth 2026) with one click, from the Dashboard or the toolbar. Plus, if you wish, the four seasons of Karnem Nest on the cover of both worlds. No scripts on the front end, no tracking.
 * Version:           1.0.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Sean Durnin
 * Author URI:        https://wpkaizen.life/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       karnem-nest-companion
 * Domain Path:       /languages
 *
 * @package Karnem_Nest_Companion
 */

defined( 'ABSPATH' ) || exit;

define( 'KARNENCO_VERSION', '1.0.0' );

/**
 * How long "Undo" stays available after a change of world.
 */
define( 'KARNENCO_UNDO_TTL', HOUR_IN_SECONDS );

/*
 * ------------------------------------------------------------------------
 * Worlds
 * ------------------------------------------------------------------------
 */

/**
 * The two worlds. The theme tells them apart by settings.custom.coverEarth:
 * "1" for Earth 2026 (the style variation), "0" for The Long Night (theme.json).
 *
 * @return array[]
 */
function karnenco_worlds() {
	return array(
		'earth' => array(
			'label' => __( 'Earth 2026', 'karnem-nest-companion' ),
			'motto' => __( 'One Stage. A thousand shows.', 'karnem-nest-companion' ),
			'note'  => __( 'Your own venue: a programme, show cards and a box office.', 'karnem-nest-companion' ),
		),
		'night' => array(
			'label' => __( 'The Long Night', 'karnem-nest-companion' ),
			'motto' => __( 'One Circus. A thousand worlds.', 'karnem-nest-companion' ),
			'note'  => __( 'A travelling circus of wonders, where the night lasts longest.', 'karnem-nest-companion' ),
		),
	);
}

/**
 * The world slugs, without translations (safe to use before "init").
 *
 * @return string[]
 */
function karnenco_world_slugs() {
	return array( 'earth', 'night' );
}

/**
 * Label of a world.
 *
 * @param string $slug World slug.
 * @return string
 */
function karnenco_world_label( $slug ) {
	$worlds = karnenco_worlds();

	return isset( $worlds[ $slug ] ) ? $worlds[ $slug ]['label'] : $slug;
}

/**
 * Is Karnem Nest (or a child of it) the active theme?
 *
 * @return bool
 */
function karnenco_theme_is_active() {
	return 'karnem-nest' === get_template();
}

/**
 * May the current user change worlds?
 *
 * @return bool
 */
function karnenco_user_can() {
	return karnenco_theme_is_active() && current_user_can( 'edit_theme_options' );
}

/**
 * World slug from a coverEarth value.
 *
 * @param mixed $cover_earth Value of settings.custom.coverEarth.
 * @return string
 */
function karnenco_world_from_flag( $cover_earth ) {
	return ( '1' === (string) $cover_earth ) ? 'earth' : 'night';
}

/**
 * Slug of the active world (the saved one, or the one being previewed).
 *
 * @return string
 */
function karnenco_current_world() {
	return karnenco_world_from_flag( wp_get_global_settings( array( 'custom', 'coverEarth' ) ) );
}

/**
 * Slug of the saved world, ignoring any preview.
 *
 * @return string
 */
function karnenco_saved_world() {
	$post_id = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
	$config  = $post_id ? json_decode( (string) get_post_field( 'post_content', $post_id ), true ) : array();
	$flag    = isset( $config['settings']['custom']['coverEarth'] ) ? $config['settings']['custom']['coverEarth'] : '0';

	return karnenco_world_from_flag( $flag );
}

/**
 * Theme data (settings + styles) for a world.
 *
 * The Long Night is the theme.json itself, so it returns empty arrays.
 * Earth 2026 is read from the theme's style variation.
 *
 * @param string $slug World slug.
 * @return array|null Array with 'settings' and 'styles', or null if not found.
 */
function karnenco_world_data( $slug ) {
	if ( 'night' === $slug ) {
		return array(
			'settings' => array(),
			'styles'   => array(),
		);
	}

	foreach ( WP_Theme_JSON_Resolver::get_style_variations() as $variation ) {
		if ( isset( $variation['settings']['custom']['coverEarth'] ) && 'earth' === karnenco_world_from_flag( $variation['settings']['custom']['coverEarth'] ) ) {
			return array(
				'settings' => isset( $variation['settings'] ) ? $variation['settings'] : array(),
				'styles'   => isset( $variation['styles'] ) ? $variation['styles'] : array(),
			);
		}
	}

	// Fallback: read the variation file directly.
	$file = get_theme_file_path( 'styles/earth-2026.json' );
	if ( is_readable( $file ) ) {
		$json = wp_json_file_decode( $file, array( 'associative' => true ) );
		if ( is_array( $json ) ) {
			return array(
				'settings' => isset( $json['settings'] ) ? $json['settings'] : array(),
				'styles'   => isset( $json['styles'] ) ? $json['styles'] : array(),
			);
		}
	}

	return null;
}

/**
 * User global styles config (as saved by the Site Editor) for a world.
 *
 * @param string $slug World slug.
 * @return array|null
 */
function karnenco_world_config( $slug ) {
	$data = karnenco_world_data( $slug );

	if ( null === $data ) {
		return null;
	}

	$config = array(
		'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
		'isGlobalStylesUserThemeJSON' => true,
	);

	if ( $data['settings'] ) {
		$config['settings'] = $data['settings'];
	}
	if ( $data['styles'] ) {
		$config['styles'] = $data['styles'];
	}

	return $config;
}

/**
 * The cover picture of a world, from the plugin (for the Dashboard cards).
 *
 * @param string $slug World slug.
 * @return string
 */
function karnenco_world_picture( $slug ) {
	$own    = karnenco_own_season( $slug );
	$season = karnenco_seasons_enabled() ? karnenco_current_season() : $own;
	$file   = ( $season === $own ) ? 'world-' . $slug . '-600.webp' : 'world-' . $slug . '-' . $season . '-600.webp';

	return plugins_url( 'assets/images/' . $file, __FILE__ );
}

/*
 * ------------------------------------------------------------------------
 * Apply and undo
 * ------------------------------------------------------------------------
 */

/**
 * Write a raw config into the user global styles post.
 *
 * @param string $content JSON content.
 * @return bool
 */
function karnenco_write_user_styles( $content ) {
	$post_id = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();

	if ( ! $post_id ) {
		return false;
	}

	$result = wp_update_post(
		array(
			'ID'           => $post_id,
			'post_content' => wp_slash( $content ),
		),
		true
	);

	if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
		wp_clean_theme_json_cache();
	}

	return ! is_wp_error( $result );
}

/**
 * Move the site to a world: the same thing the Site Editor does when a style
 * is picked. A copy of the previous styles is kept for one hour, for "Undo".
 *
 * @param string $slug World slug.
 * @return bool
 */
function karnenco_apply_world( $slug ) {
	$config  = karnenco_world_config( $slug );
	$post_id = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();

	if ( null === $config || ! $post_id ) {
		return false;
	}

	// Already there (a double click, or a second tab): change nothing, and keep the Undo copy.
	if ( karnenco_saved_world() === $slug ) {
		return true;
	}

	set_transient(
		'karnenco_undo',
		array(
			'content' => (string) get_post_field( 'post_content', $post_id ),
			'from'    => karnenco_saved_world(),
			'to'      => $slug,
			'theme'   => get_stylesheet(),
		),
		KARNENCO_UNDO_TTL
	);

	return karnenco_write_user_styles( wp_json_encode( $config ) );
}

/**
 * Undo the last change of world.
 *
 * @return string|false Slug of the world restored, or false.
 */
function karnenco_undo_world() {
	$undo = get_transient( 'karnenco_undo' );

	if ( ! is_array( $undo ) || ! isset( $undo['content'] ) ) {
		return false;
	}

	// The copy belongs to the theme it was taken from: never write it into another one.
	if ( isset( $undo['theme'] ) && get_stylesheet() !== $undo['theme'] ) {
		return false;
	}

	if ( ! karnenco_write_user_styles( $undo['content'] ) ) {
		return false; // Keep the copy: the next click can try again.
	}

	delete_transient( 'karnenco_undo' );

	return $undo['from'];
}

/**
 * Where to go after a click: back to the page it came from, if it is on this site.
 *
 * @return string
 */
function karnenco_return_url() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked by the caller.
	$return = isset( $_REQUEST['karnenco_return'] ) ? esc_url_raw( wp_unslash( $_REQUEST['karnenco_return'] ) ) : '';

	if ( $return ) {
		return remove_query_arg( array( 'karnenco_preview', 'karnenco-world' ), wp_validate_redirect( $return, admin_url( 'index.php' ) ) );
	}

	return admin_url( 'index.php' );
}

/**
 * Redirect after a change. The state (for the notice) is added only on admin
 * pages: on the site the address stays clean.
 *
 * @param string $state applied, undone or error.
 */
function karnenco_redirect_back( $state ) {
	$target = karnenco_return_url();

	// An error is always told on the Dashboard, where the notice lives.
	if ( 'error' === $state && 0 !== strpos( $target, admin_url() ) ) {
		$target = admin_url( 'index.php' );
	}

	if ( 0 === strpos( $target, admin_url() ) ) {
		$target = add_query_arg( 'karnenco-world', $state, $target );
	}

	wp_safe_redirect( $target );
	exit;
}

/**
 * Handle a click on "Move to …".
 */
function karnenco_handle_apply() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to change the world.', 'karnem-nest-companion' ), 403 );
	}

	check_admin_referer( 'karnenco_apply_world' );

	$slug  = isset( $_REQUEST['karnenco_world'] ) ? sanitize_key( wp_unslash( $_REQUEST['karnenco_world'] ) ) : '';
	$state = ( karnenco_theme_is_active() && in_array( $slug, karnenco_world_slugs(), true ) && karnenco_apply_world( $slug ) ) ? 'applied' : 'error';

	karnenco_redirect_back( $state );
}
add_action( 'admin_post_karnenco_apply_world', 'karnenco_handle_apply' );

/**
 * Handle a click on "Undo".
 */
function karnenco_handle_undo() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to change the world.', 'karnem-nest-companion' ), 403 );
	}

	check_admin_referer( 'karnenco_undo_world' );

	$state = ( karnenco_theme_is_active() && false !== karnenco_undo_world() ) ? 'undone' : 'error';

	karnenco_redirect_back( $state );
}
add_action( 'admin_post_karnenco_undo_world', 'karnenco_handle_undo' );

/**
 * URL that moves the site to a world.
 *
 * @param string $slug   World slug.
 * @param array  $return_args Extra query args telling where to go back.
 * @return string
 */
function karnenco_apply_url( $slug, $return_args = array() ) {
	return wp_nonce_url(
		add_query_arg(
			array_merge(
				array(
					'action'         => 'karnenco_apply_world',
					'karnenco_world' => $slug,
				),
				$return_args
			),
			admin_url( 'admin-post.php' )
		),
		'karnenco_apply_world'
	);
}

/**
 * URL that undoes the last change.
 *
 * @param array $return_args Extra query args telling where to go back.
 * @return string
 */
function karnenco_undo_url( $return_args = array() ) {
	return wp_nonce_url(
		add_query_arg( array_merge( array( 'action' => 'karnenco_undo_world' ), $return_args ), admin_url( 'admin-post.php' ) ),
		'karnenco_undo_world'
	);
}

/**
 * URL that shows the site in a world, without saving anything.
 *
 * @param string $slug World slug.
 * @param string $url  Page to preview (default: home).
 * @return string
 */
function karnenco_preview_url( $slug, $url = '' ) {
	return add_query_arg( 'karnenco_preview', $slug, $url ? $url : home_url( '/' ) );
}

/*
 * ------------------------------------------------------------------------
 * Preview: the site in the other world, only for the admin, nothing saved
 * ------------------------------------------------------------------------
 */

/**
 * World being previewed on this request, or an empty string.
 *
 * @return string
 */
function karnenco_preview_world() {
	static $world = null;

	if ( null !== $world ) {
		return $world;
	}

	$world = '';

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview, nothing is saved.
	$slug = isset( $_GET['karnenco_preview'] ) ? sanitize_key( wp_unslash( $_GET['karnenco_preview'] ) ) : '';

	if ( $slug && ! is_admin() && in_array( $slug, karnenco_world_slugs(), true ) && karnenco_user_can() ) {
		$world = $slug;
	}

	return $world;
}

/**
 * Swap the user styles for the previewed world.
 *
 * @param WP_Theme_JSON_Data $theme_json User theme.json data.
 * @return WP_Theme_JSON_Data
 */
function karnenco_preview_user_styles( $theme_json ) {
	$slug = karnenco_preview_world();

	if ( ! $slug ) {
		return $theme_json;
	}

	$config = karnenco_world_config( $slug );

	return $config ? new WP_Theme_JSON_Data( $config, 'custom' ) : $theme_json;
}
add_filter( 'wp_theme_json_data_user', 'karnenco_preview_user_styles' );

/**
 * Keep the preview while browsing: internal links carry it along.
 * Only for the admin who asked for it, and only on the front end.
 *
 * @param string $url Link.
 * @return string
 */
function karnenco_preview_keep_in_links( $url ) {
	$slug = karnenco_preview_world();

	return ( $slug && 0 === strpos( $url, home_url() ) ) ? add_query_arg( 'karnenco_preview', $slug, $url ) : $url;
}
foreach ( array( 'post_link', 'page_link', 'post_type_link', 'term_link' ) as $karnenco_filter ) {
	add_filter( $karnenco_filter, 'karnenco_preview_keep_in_links' );
}
unset( $karnenco_filter );

/**
 * Carry the preview through the theatre doors that are written in the
 * content: the ticket on the cover and the name of the theatre in the
 * footer (and on the 404). Their links are saved with the page, so the
 * link filters above never see them.
 *
 * @param string $content Block HTML.
 * @return string
 */
function karnenco_preview_in_doors( $content ) {
	$world  = karnenco_preview_world();
	$season = karnenco_preview_season();

	if ( ( ! $world && ! $season ) || ( false === strpos( $content, 'kn-cover__ticket' ) && false === strpos( $content, 'kn-invite--back' ) ) ) {
		return $content;
	}

	$args = array_filter(
		array(
			'karnenco_preview' => $world,
			'karnenco_season'  => $season,
		)
	);

	return (string) preg_replace_callback(
		'/href="([^"]*)"/',
		static function ( $matches ) use ( $args ) {
			$url      = html_entity_decode( $matches[1], ENT_QUOTES );
			$internal = ( 0 === strpos( $url, home_url() ) ) || ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) );

			return $internal ? 'href="' . esc_url( add_query_arg( $args, $url ) ) . '"' : $matches[0];
		},
		$content
	);
}
add_filter( 'render_block_core/paragraph', 'karnenco_preview_in_doors', 20 );

/*
 * ------------------------------------------------------------------------
 * Toolbar: change, preview and undo while looking at the site
 * ------------------------------------------------------------------------
 */

/**
 * URL of the page being viewed.
 *
 * @return string
 */
function karnenco_current_page_url() {
	// The scheme and host of the site, the path of this request (encoded characters kept).
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
	$home = wp_parse_url( home_url() );
	$url  = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/' . ltrim( $uri, '/' );

	return remove_query_arg( array( 'karnenco_preview', 'karnenco_season', 'karnenco-world' ), $url );
}

/**
 * Add the "World" menu to the toolbar.
 *
 * @param WP_Admin_Bar $bar Toolbar.
 */
function karnenco_admin_bar( $bar ) {
	if ( ! karnenco_user_can() ) {
		return;
	}

	$preview = karnenco_preview_world();
	$saved   = karnenco_saved_world();
	$page    = is_admin() ? admin_url( 'index.php' ) : karnenco_current_page_url();
	$return  = is_admin() ? array() : array( 'karnenco_return' => rawurlencode( $page ) );

	$season_preview = karnenco_preview_season();
	$shown_world    = $preview ? $preview : $saved;

	if ( $preview || $season_preview ) {
		$shown = karnenco_world_label( $shown_world );
		if ( $season_preview ) {
			$shown .= ' · ' . karnenco_season_name( $shown_world, $season_preview );
		}
		/* translators: %s: world name, and the season when one is previewed. */
		$title = sprintf( __( 'Previewing: %s', 'karnem-nest-companion' ), $shown );
	} else {
		/* translators: %s: world name. */
		$title = sprintf( __( 'World: %s', 'karnem-nest-companion' ), karnenco_world_label( $saved ) );
	}

	$bar->add_node(
		array(
			'id'    => 'karnenco-world',
			'title' => '<span class="ab-icon dashicons dashicons-tickets-alt" aria-hidden="true"></span><span class="ab-label">' . esc_html( $title ) . '</span>',
			'href'  => admin_url( 'index.php#karnenco_worlds' ),
			'meta'  => array( 'class' => ( $preview || $season_preview ) ? 'karnenco-is-preview' : '' ),
		)
	);

	if ( $preview && $preview !== $saved ) {
		$bar->add_node(
			array(
				'parent' => 'karnenco-world',
				'id'     => 'karnenco-world-apply-preview',
				/* translators: %s: world name. */
				'title'  => esc_html( sprintf( __( 'Move to %s', 'karnem-nest-companion' ), karnenco_world_label( $preview ) ) ),
				'href'   => karnenco_apply_url( $preview, $return ),
			)
		);
	}
	if ( $preview || $season_preview ) {
		$bar->add_node(
			array(
				'parent' => 'karnenco-world',
				'id'     => 'karnenco-world-exit-preview',
				'title'  => esc_html__( 'Exit preview', 'karnem-nest-companion' ),
				'href'   => $page,
			)
		);
	}

	// Move with one click.
	$bar->add_group(
		array(
			'parent' => 'karnenco-world',
			'id'     => 'karnenco-world-apply',
		)
	);

	foreach ( karnenco_worlds() as $slug => $world ) {
		if ( $slug === $preview && $preview !== $saved ) {
			continue; // Already offered above as "Move to …".
		}
		$is_saved = ( $slug === $saved );
		$bar->add_node(
			array(
				'parent' => 'karnenco-world-apply',
				'id'     => 'karnenco-world-' . $slug,
				'title'  => ( $is_saved ? '&#10003; ' : '' ) . esc_html( $world['label'] ),
				'href'   => $is_saved ? false : karnenco_apply_url( $slug, $return ),
			)
		);
	}

	// Preview without saving, and Undo.
	$bar->add_group(
		array(
			'parent' => 'karnenco-world',
			'id'     => 'karnenco-world-preview',
			'meta'   => array( 'class' => 'ab-sub-secondary' ),
		)
	);

	foreach ( karnenco_worlds() as $slug => $world ) {
		if ( $slug === $saved || $slug === $preview ) {
			continue;
		}
		$bar->add_node(
			array(
				'parent' => 'karnenco-world-preview',
				'id'     => 'karnenco-world-preview-' . $slug,
				/* translators: %s: world or season name. */
				'title'  => esc_html( sprintf( __( 'Preview %s', 'karnem-nest-companion' ), $world['label'] ) ),
				'href'   => karnenco_preview_url( $slug, is_admin() ? '' : $page ),
			)
		);
	}

	$undo = get_transient( 'karnenco_undo' );
	if ( is_array( $undo ) && isset( $undo['from'] ) && ( ! isset( $undo['theme'] ) || get_stylesheet() === $undo['theme'] ) ) {
		$bar->add_node(
			array(
				'parent' => 'karnenco-world-preview',
				'id'     => 'karnenco-world-undo',
				/* translators: %s: world name. */
				'title'  => esc_html( sprintf( __( '↶ Undo (back to %s)', 'karnem-nest-companion' ), karnenco_world_label( $undo['from'] ) ) ),
				'href'   => karnenco_undo_url( $return ),
			)
		);
	}

	// The seasons of the world on show, only on the site: in the Dashboard
	// the cards on Settings → General already show them.
	if ( is_admin() ) {
		return;
	}

	$bar->add_group(
		array(
			'parent' => 'karnenco-world',
			'id'     => 'karnenco-world-seasons',
			'meta'   => array( 'class' => 'ab-sub-secondary' ),
		)
	);

	// The seasons dress only the cover: every season link opens the home
	// page, and the ticket carries the preview inside the theatre.
	$home = home_url( '/' );
	$base = $preview ? karnenco_preview_url( $preview, $home ) : $home;

	// Round the year from the season on show: after autumn comes winter.
	// The season on the cover right now: the one previewed, the one of the
	// calendar when the seasons are on, otherwise the theme's own cover.
	$on_show = karnenco_preview_season();
	if ( ! $on_show ) {
		$on_show = karnenco_seasons_enabled() ? karnenco_season_of() : karnenco_own_season( $shown_world );
	}

	$year  = array( 'spring', 'summer', 'autumn', 'winter' );
	$today = (int) array_search( $on_show, $year, true );
	$next  = array_merge( array_slice( $year, $today + 1 ), array_slice( $year, 0, $today ) );

	foreach ( $next as $season ) {
		$bar->add_node(
			array(
				'parent' => 'karnenco-world-seasons',
				'id'     => 'karnenco-world-season-' . $season,
				/* translators: %s: world or season name. */
				'title'  => esc_html( sprintf( __( 'Preview %s', 'karnem-nest-companion' ), karnenco_season_name( $shown_world, $season ) ) ),
				'href'   => add_query_arg( 'karnenco_season', $season, $base ),
			)
		);
	}
}
add_action( 'admin_bar_menu', 'karnenco_admin_bar', 80 );

/**
 * The ticket icon, and a touch of brass on the toolbar while previewing.
 */
function karnenco_admin_bar_style() {
	if ( ! karnenco_user_can() || ! is_admin_bar_showing() ) {
		return;
	}

	wp_add_inline_style(
		'admin-bar',
		'#wpadminbar #wp-admin-bar-karnenco-world .ab-icon:before{content:"\f524";top:2px}
		#wpadminbar #wp-admin-bar-karnenco-world.karnenco-is-preview>.ab-item{background:#8A6424;color:#fff}
		#wpadminbar #wp-admin-bar-karnenco-world.karnenco-is-preview>.ab-item .ab-icon:before{color:#fff}'
	);
}
add_action( 'wp_enqueue_scripts', 'karnenco_admin_bar_style' );
add_action( 'admin_enqueue_scripts', 'karnenco_admin_bar_style' );

/*
 * ------------------------------------------------------------------------
 * Notices with "Undo"
 * ------------------------------------------------------------------------
 */

/**
 * Show the result of a change, with "Undo", on the Dashboard.
 */
function karnenco_admin_notices() {
	$screen = get_current_screen();

	if ( ! $screen || 'dashboard' !== $screen->id || ! karnenco_user_can() ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice after redirect.
	$state = isset( $_GET['karnenco-world'] ) ? sanitize_key( wp_unslash( $_GET['karnenco-world'] ) ) : '';

	if ( ! $state ) {
		return;
	}

	if ( 'applied' === $state ) {
		$undo = get_transient( 'karnenco_undo' );
		printf(
			'<div class="notice notice-success is-dismissible"><p>%1$s <a href="%2$s">%3$s</a>%4$s</p></div>',
			/* translators: %s: world name. */
			esc_html( sprintf( __( 'Your site now lives in %s.', 'karnem-nest-companion' ), karnenco_world_label( karnenco_saved_world() ) ) ),
			esc_url( home_url( '/' ) ),
			esc_html__( 'View the site →', 'karnem-nest-companion' ),
			is_array( $undo ) ? ' · <a href="' . esc_url( karnenco_undo_url() ) . '">' . esc_html__( '↶ Undo', 'karnem-nest-companion' ) . '</a>' : ''
		);
	} elseif ( 'undone' === $state ) {
		printf(
			'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
			/* translators: %s: world name. */
			esc_html( sprintf( __( 'Undone: your site is back in %s, with your own style changes.', 'karnem-nest-companion' ), karnenco_world_label( karnenco_saved_world() ) ) )
		);
	} else {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The world could not be changed. Please try again.', 'karnem-nest-companion' ) . '</p></div>';
	}
}
add_action( 'admin_notices', 'karnenco_admin_notices' );

/*
 * ------------------------------------------------------------------------
 * Dashboard widget
 * ------------------------------------------------------------------------
 */

/**
 * Register the Dashboard widget.
 */
function karnenco_dashboard_setup() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	wp_add_dashboard_widget(
		'karnenco_worlds',
		__( 'Karnem Nest · Worlds', 'karnem-nest-companion' ),
		'karnenco_render_widget'
	);
}
add_action( 'wp_dashboard_setup', 'karnenco_dashboard_setup' );

/**
 * Widget content.
 */
function karnenco_render_widget() {
	if ( ! karnenco_theme_is_active() ) {
		echo '<p>' . esc_html__( 'Activate the Karnem Nest theme to choose its world here.', 'karnem-nest-companion' ) . '</p>';
		return;
	}

	$current = karnenco_saved_world();

	echo '<p class="karnenco-intro">' . esc_html__( 'One theme. Two worlds. One soul. Pick the world your site lives in: the stage, the cover and the box office change together.', 'karnem-nest-companion' ) . '</p>';
	echo '<ul class="karnenco-worlds">';

	foreach ( karnenco_worlds() as $slug => $world ) {
		$is_current = ( $slug === $current );

		echo '<li class="karnenco-world' . ( $is_current ? ' is-current' : '' ) . '">';
		printf( '<img src="%1$s" alt="" loading="lazy" width="600" height="338">', esc_url( karnenco_world_picture( $slug ) ) );
		echo '<div class="karnenco-world__body">';
		echo '<h3>' . esc_html( $world['label'] );
		if ( $is_current ) {
			echo ' <span class="karnenco-check" role="img" aria-label="' . esc_attr__( 'Active world', 'karnem-nest-companion' ) . '">&#10003;</span>';
		}
		echo '</h3>';
		echo '<p class="karnenco-motto">' . esc_html( $world['motto'] ) . '</p>';
		echo '<p>' . esc_html( $world['note'] ) . '</p>';

		if ( $is_current ) {
			echo '<span class="karnenco-current">' . esc_html__( 'Active', 'karnem-nest-companion' ) . '</span>';
		} else {
			printf(
				'<a class="button" href="%1$s">%2$s</a>',
				esc_url( karnenco_apply_url( $slug ) ),
				/* translators: %s: world name. */
				esc_html( sprintf( __( 'Move to %s', 'karnem-nest-companion' ), $world['label'] ) )
			);
			printf(
				'<a class="karnenco-preview" href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>',
				esc_url( karnenco_preview_url( $slug ) ),
				esc_html__( 'Preview ↗', 'karnem-nest-companion' ),
				esc_html__( '(opens in a new tab)', 'karnem-nest-companion' )
			);
		}

		echo '</div></li>';
	}

	echo '</ul>';
	echo '<p class="karnenco-foot">' . esc_html__( 'Moving to another world replaces any custom changes made in Appearance → Editor → Styles. Changed your mind? "Undo" brings them back for one hour.', 'karnem-nest-companion' ) . '</p>';
}

/**
 * Widget styles, only on the Dashboard.
 *
 * @param string $hook Current admin page.
 */
function karnenco_admin_styles( $hook ) {
	if ( 'index.php' !== $hook ) {
		return;
	}

	wp_register_style( 'karnenco-dashboard', false, array(), KARNENCO_VERSION );
	wp_enqueue_style( 'karnenco-dashboard' );
	wp_add_inline_style(
		'karnenco-dashboard',
		'#karnenco_worlds .inside{margin:0;padding:12px}
		.karnenco-intro,.karnenco-foot{margin:0 0 12px;color:#4A4038}
		.karnenco-foot{margin:12px 0 0;font-size:12px}
		.karnenco-worlds{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px;margin:0}
		.karnenco-world{margin:0;background:#F6F1E6;border:1px solid rgba(138,100,36,.45);border-radius:10px;overflow:hidden;display:flex;flex-direction:column}
		.karnenco-world.is-current{border:2px solid #8A6424;box-shadow:0 0 0 3px rgba(138,100,36,.18)}
		.karnenco-world img{display:block;width:100%;height:auto;aspect-ratio:16/9;object-fit:cover}
		.karnenco-world__body{padding:10px 12px 12px;display:flex;flex-direction:column;gap:6px;flex:1}
		.karnenco-world h3{margin:0;font-size:14px;color:#1E2427}
		.karnenco-world p{margin:0;font-size:12px;color:#4A4038}
		.karnenco-world p:last-of-type{flex:1}
		.karnenco-motto{font-style:italic;color:#6B4E1C!important}
		.karnenco-check{display:inline-grid;place-items:center;width:18px;height:18px;margin-left:4px;border-radius:50%;background:#2F7A6E;color:#fff;font-size:11px;vertical-align:1px}
		.karnenco-world .button{width:100%;justify-content:center;text-align:center}
		.karnenco-preview{display:block;text-align:center;font-size:12px;text-decoration:none}
		.karnenco-current{display:block;text-align:center;font-size:12px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#8A6424;padding:4px 0}'
	);
}
add_action( 'admin_enqueue_scripts', 'karnenco_admin_styles' );

/**
 * The season cards and their larger frame, only on Settings → General.
 * A few lines of script, only on this admin page: nothing on the site.
 *
 * @param string $hook Current admin page.
 */
function karnenco_settings_styles( $hook ) {
	if ( 'options-general.php' !== $hook ) {
		return;
	}

	wp_register_style( 'karnenco-settings', false, array(), KARNENCO_VERSION );
	wp_enqueue_style( 'karnenco-settings' );
	wp_add_inline_style(
		'karnenco-settings',
		'.karnenco-row-title{margin:14px 0 6px!important;font-weight:600}
		.karnenco-cards{display:flex;flex-wrap:wrap;gap:12px;margin:0 0 6px}
		.karnenco-card{margin:0;width:160px}
		.karnenco-card a{display:block;text-decoration:none;color:#1E2427;background:#F6F1E6;border:1px solid rgba(138,100,36,.45);border-radius:8px;overflow:hidden;cursor:zoom-in}
		.karnenco-card a:hover,.karnenco-card a:focus{border-color:#8A6424;box-shadow:0 0 0 2px rgba(138,100,36,.25)}
		.karnenco-card img{display:block;width:100%;height:auto;aspect-ratio:16/9;object-fit:cover}
		.karnenco-card__name{display:block;padding:6px 8px;font-size:12px;line-height:1.3}
		.karnenco-card.is-today a{border:2px solid #8A6424;box-shadow:0 0 0 3px rgba(138,100,36,.18)}
		.karnenco-card.is-today .karnenco-card__name{font-weight:600;color:#6B4E1C}
		.karnenco-lightbox{border:0;padding:0;background:transparent;max-width:min(92vw,1100px);overflow:visible}
		.karnenco-lightbox::backdrop{background:rgba(20,18,16,.72)}
		.karnenco-lightbox figure{margin:0;background:#F6F1E6;border:2px solid #8A6424;border-radius:10px;padding:10px;box-shadow:0 18px 50px rgba(0,0,0,.45)}
		.karnenco-lightbox img{display:block;width:100%;height:auto;max-height:78vh;object-fit:contain;border-radius:6px}
		.karnenco-lightbox figcaption{padding:8px 4px 2px;text-align:center;font-style:italic;color:#6B4E1C}
		.karnenco-lightbox__close{position:absolute;top:-14px;right:-14px;width:32px;height:32px;border-radius:50%;border:2px solid #8A6424;background:#F6F1E6;color:#1E2427;font-size:0;cursor:pointer}
		.karnenco-lightbox__close::before{content:"\2715";font-size:15px;line-height:28px}
		.karnenco-lightbox__close:focus{outline:2px solid #2F7A6E;outline-offset:2px}
		@media (prefers-reduced-motion:no-preference){.karnenco-lightbox[open] figure{animation:karnenco-grow .28s ease-out}}
		@keyframes karnenco-grow{from{transform:scale(.6);opacity:0}to{transform:none;opacity:1}}'
	);

	wp_register_script( 'karnenco-settings', false, array(), KARNENCO_VERSION, true );
	wp_enqueue_script( 'karnenco-settings' );
	wp_add_inline_script(
		'karnenco-settings',
		'document.addEventListener("click",function(e){var a=e.target.closest(".karnenco-zoom");var d=document.querySelector(".karnenco-lightbox");if(!a||!d||!d.showModal){return;}e.preventDefault();d.querySelector("img").src=a.href;d.querySelector("figcaption").textContent=a.dataset.caption||"";d.showModal();d.querySelector(".karnenco-lightbox__close").focus();});document.addEventListener("click",function(e){var d=document.querySelector(".karnenco-lightbox");if(d&&d.open&&(e.target===d||e.target.closest(".karnenco-lightbox__close"))){d.close();}});'
	);
}
add_action( 'admin_enqueue_scripts', 'karnenco_settings_styles' );

/*
 * ------------------------------------------------------------------------
 * The four seasons of Karnem Nest (both worlds, opt-in)
 * ------------------------------------------------------------------------
 */

/**
 * The seasons, in the order of the year in the north.
 *
 * @return string[] Slug => label.
 */
function karnenco_seasons() {
	return array(
		'winter' => __( 'Winter', 'karnem-nest-companion' ),
		'spring' => __( 'Spring', 'karnem-nest-companion' ),
		'summer' => __( 'Summer', 'karnem-nest-companion' ),
		'autumn' => __( 'Autumn', 'karnem-nest-companion' ),
	);
}

/**
 * The poetic titles of the seasons: the names of the
 * seasons in The Long Night. On Earth 2026 they keep their plain names.
 *
 * @return string[] Slug => title.
 */
function karnenco_season_titles() {
	return array(
		'winter' => __( 'The Warmth Within', 'karnem-nest-companion' ),
		'spring' => __( 'The Wisteria Awakens', 'karnem-nest-companion' ),
		'summer' => __( 'The Golden Reflections', 'karnem-nest-companion' ),
		'autumn' => __( 'The Long Evening', 'karnem-nest-companion' ),
	);
}

/**
 * The name of a season in a world: its poetic title in The Long Night,
 * its plain name on Earth 2026.
 *
 * @param string $world  World slug.
 * @param string $season Season slug.
 * @return string
 */
function karnenco_season_name( $world, $season ) {
	$names = ( 'night' === $world ) ? karnenco_season_titles() : karnenco_seasons();

	return isset( $names[ $season ] ) ? $names[ $season ] : '';
}

/**
 * The season painted on the theme's own cover of a world:
 * winter for The Long Night, autumn for Earth 2026.
 *
 * @param string $world World slug.
 * @return string Season slug.
 */
function karnenco_own_season( $world ) {
	return ( 'earth' === $world ) ? 'autumn' : 'winter';
}

/**
 * The full cover of a world in a season: the theme's own picture in the
 * world's own season, the Companion's picture in the others.
 *
 * @param string $world  World slug.
 * @param string $season Season slug.
 * @return string
 */
function karnenco_cover_url( $world, $season ) {
	$stem = ( 'earth' === $world ) ? 'cover-earth-2026' : 'cover-aelthryn';

	if ( karnenco_own_season( $world ) === $season ) {
		return get_theme_file_uri( 'assets/images/' . $stem . '.webp' );
	}

	return plugins_url( 'assets/images/' . $stem . '-' . $season . '.webp', __FILE__ );
}

/**
 * Are the seasons switched on? Off by default.
 *
 * @return bool
 */
function karnenco_seasons_enabled() {
	return (bool) get_option( 'karnenco_seasons', false );
}

/**
 * The hemisphere chosen by the user: north (default) or south.
 *
 * @return string
 */
function karnenco_hemisphere() {
	return ( 'south' === get_option( 'karnenco_hemisphere', 'north' ) ) ? 'south' : 'north';
}

/**
 * Season of a day, by equinoxes and solstices (20 March, 21 June,
 * 22 September, 21 December), in the site's time zone.
 *
 * @param int|null $timestamp Unix time, or null for now.
 * @return string Season slug.
 */
function karnenco_season_of( $timestamp = null ) {
	$day = (int) wp_date( 'nd', $timestamp ); // Month and day as one number: 21 December is 1221.

	if ( $day >= 1221 || $day < 320 ) {
		$season = 'winter';
	} elseif ( $day < 621 ) {
		$season = 'spring';
	} elseif ( $day < 922 ) {
		$season = 'summer';
	} else {
		$season = 'autumn';
	}

	if ( 'south' === karnenco_hemisphere() ) {
		$opposite = array(
			'winter' => 'summer',
			'spring' => 'autumn',
			'summer' => 'winter',
			'autumn' => 'spring',
		);
		$season   = $opposite[ $season ];
	}

	return $season;
}

/**
 * Season being previewed by the admin on this request, or an empty string.
 *
 * @return string
 */
function karnenco_preview_season() {
	static $season = null;

	if ( null !== $season ) {
		return $season;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview, nothing is saved.
	$slug   = isset( $_GET['karnenco_season'] ) ? sanitize_key( wp_unslash( $_GET['karnenco_season'] ) ) : '';
	$season = ( $slug && ! is_admin() && array_key_exists( $slug, karnenco_seasons() ) && karnenco_user_can() ) ? $slug : '';

	return $season;
}

/**
 * The season the theatre wears today (or the one being previewed).
 *
 * @return string
 */
function karnenco_current_season() {
	$preview = karnenco_preview_season();

	return $preview ? $preview : karnenco_season_of();
}

/**
 * Dress the cover in its season. The theme's own covers are autumn on
 * Earth 2026 and winter in The Long Night, so nothing is added then; in
 * the other seasons one small rule swaps the picture of the world.
 * The four seasons of Aelthryn share one landscape: the camera of the
 * journey lands on the tent at 69.7% / 46%, as in the theme (0.5.35+).
 */
function karnenco_season_cover() {
	if ( ! karnenco_theme_is_active() ) {
		return;
	}

	if ( ! karnenco_seasons_enabled() && ! karnenco_preview_season() ) {
		return;
	}

	$world  = karnenco_current_world();
	$season = karnenco_current_season();

	if ( karnenco_own_season( $world ) === $season ) {
		return;
	}

	if ( 'earth' === $world ) {
		$url  = plugins_url( 'assets/images/cover-earth-2026-' . $season . '.webp', __FILE__ );
		$rule = '.kn-cover-page::before{background-image:url("' . esc_url( $url ) . '")}';
	} else {
		$url  = plugins_url( 'assets/images/cover-aelthryn-' . $season . '.webp', __FILE__ );
		$rule = '.kn-cover::before{background-image:url("' . esc_url( $url ) . '");background-position:69.7% 46%;transform-origin:69.7% 46%}';
	}

	wp_add_inline_style( 'karnem-nest-style', $rule );
}
add_action( 'wp_enqueue_scripts', 'karnenco_season_cover', 20 );

/**
 * Keep the season preview while browsing, like the world preview.
 *
 * @param string $url Link.
 * @return string
 */
function karnenco_preview_season_keep_in_links( $url ) {
	$slug = karnenco_preview_season();

	return ( $slug && 0 === strpos( $url, home_url() ) ) ? add_query_arg( 'karnenco_season', $slug, $url ) : $url;
}
foreach ( array( 'post_link', 'page_link', 'post_type_link', 'term_link' ) as $karnenco_filter ) {
	add_filter( $karnenco_filter, 'karnenco_preview_season_keep_in_links' );
}
unset( $karnenco_filter );

/**
 * Register the two settings, on Settings → General.
 */
function karnenco_register_season_settings() {
	// Only with Karnem Nest active: with another theme the fields are disabled,
	// and a registered option missing from the form would be saved as empty.
	if ( karnenco_theme_is_active() ) {
		karnenco_register_season_options();
	}

	add_settings_field(
		'karnenco_seasons',
		__( 'Seasons of the theatre', 'karnem-nest-companion' ),
		'karnenco_render_season_settings',
		'general',
		'default',
		array( 'label_for' => 'karnenco_seasons' )
	);
}
add_action( 'admin_init', 'karnenco_register_season_settings' );

/**
 * The two options of the seasons.
 */
function karnenco_register_season_options() {
	register_setting(
		'general',
		'karnenco_seasons',
		array(
			'type'              => 'boolean',
			'default'           => false,
			'sanitize_callback' => 'rest_sanitize_boolean',
			'show_in_rest'      => false,
		)
	);

	register_setting(
		'general',
		'karnenco_hemisphere',
		array(
			'type'              => 'string',
			'default'           => 'north',
			'sanitize_callback' => 'karnenco_sanitize_hemisphere',
			'show_in_rest'      => false,
		)
	);
}

/**
 * Keep the hemisphere to one of the two values.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function karnenco_sanitize_hemisphere( $value ) {
	return ( 'south' === $value ) ? 'south' : 'north';
}

/**
 * The checkbox, the hemisphere and the previews of the seasons in both worlds.
 */
function karnenco_render_season_settings() {
	$active = karnenco_theme_is_active();
	$titles = karnenco_season_titles();

	echo '<fieldset id="karnenco_seasons_field">';
	printf(
		'<label for="karnenco_seasons"><input type="checkbox" id="karnenco_seasons" name="karnenco_seasons" value="1" %1$s %2$s> %3$s</label>',
		checked( karnenco_seasons_enabled(), true, false ),
		disabled( $active, false, false ),
		esc_html__( 'Dress the cover in the season of the year', 'karnem-nest-companion' )
	);

	echo '<p class="description">' . esc_html__( 'In both worlds the cover changes by itself at every equinox and solstice. In The Long Night the seasons have their own names: The Wisteria Awakens, The Golden Reflections, The Long Evening, The Warmth Within. On Earth 2026 they are simply spring, summer, autumn and winter. Off by default: the cover stays the one of the theme, winter in The Long Night and autumn on Earth 2026.', 'karnem-nest-companion' ) . '</p>';

	echo '<p><label for="karnenco_hemisphere">' . esc_html__( 'Hemisphere of your theatre:', 'karnem-nest-companion' ) . '</label> ';
	echo '<select id="karnenco_hemisphere" name="karnenco_hemisphere"' . disabled( $active, false, false ) . '>';
	printf( '<option value="north" %1$s>%2$s</option>', selected( karnenco_hemisphere(), 'north', false ), esc_html__( 'Boreal (northern) hemisphere', 'karnem-nest-companion' ) );
	printf( '<option value="south" %1$s>%2$s</option>', selected( karnenco_hemisphere(), 'south', false ), esc_html__( 'Austral (southern) hemisphere', 'karnem-nest-companion' ) );
	echo '</select></p>';

	if ( $active ) {
		$today = karnenco_season_of();

		if ( 'night' === karnenco_saved_world() ) {
			/* translators: 1: season name, 2: name of the season in The Long Night. */
			$today_text = sprintf( __( 'Today: %1$s, %2$s.', 'karnem-nest-companion' ), karnenco_seasons()[ $today ], $titles[ $today ] );
		} else {
			/* translators: %s: season name. */
			$today_text = sprintf( __( 'Today: %s.', 'karnem-nest-companion' ), karnenco_seasons()[ $today ] );
		}
		echo '<p>' . esc_html( $today_text ) . '</p>';

		$rows = array(
			'night' => __( 'The Long Night', 'karnem-nest-companion' ),
			'earth' => __( 'Earth 2026', 'karnem-nest-companion' ),
		);

		foreach ( $rows as $world => $intro ) {
			echo '<p class="karnenco-row-title">' . esc_html( $intro ) . '</p>';
			echo '<ul class="karnenco-cards">';
			foreach ( karnenco_seasons() as $slug => $label ) {
				$name = ( 'night' === $world ) ? $titles[ $slug ] : $label;
				$hint = ( 'night' === $world ) ? $label . ', ' : '';

				printf(
					'<li class="karnenco-card%1$s"><a class="karnenco-zoom" href="%2$s" data-caption="%3$s"><img src="%4$s" alt="" width="240" height="135" loading="lazy"><span class="karnenco-card__name">%5$s</span><span class="screen-reader-text"> (%6$s%7$s) %8$s</span></a></li>',
					( $slug === $today ) ? ' is-today' : '',
					esc_url( karnenco_cover_url( $world, $slug ) ),
					esc_attr( $name . ' · ' . $intro ),
					esc_url( plugins_url( 'assets/images/thumb-' . $world . '-' . $slug . '.webp', __FILE__ ) ),
					esc_html( $name ),
					esc_html( $hint ),
					esc_html( $intro ),
					esc_html__( 'opens a larger picture', 'karnem-nest-companion' )
				);
			}
			echo '</ul>';
		}

		echo '<p class="description">' . esc_html__( 'Click a card to see the cover larger. To see your whole site in the other world, use World in the toolbar.', 'karnem-nest-companion' ) . '</p>';

		printf(
			'<dialog class="karnenco-lightbox" aria-label="%1$s"><figure><img alt=""><figcaption></figcaption></figure><button type="button" class="karnenco-lightbox__close">%2$s</button></dialog>',
			esc_attr__( 'Season cover', 'karnem-nest-companion' ),
			esc_html__( 'Close', 'karnem-nest-companion' )
		);
	} else {
		echo '<p class="description">' . esc_html__( 'Available when Karnem Nest is the active theme.', 'karnem-nest-companion' ) . '</p>';
	}

	echo '</fieldset>';
}

/*
 * ------------------------------------------------------------------------
 * Plugins screen: a "Worlds" link next to "Deactivate"
 * ------------------------------------------------------------------------
 */

/**
 * Add the "Worlds" action link.
 *
 * @param string[] $links Action links.
 * @return string[]
 */
function karnenco_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php#karnenco_seasons_field' ) ) . '">' . esc_html__( 'Seasons', 'karnem-nest-companion' ) . '</a>' );
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'index.php#karnenco_worlds' ) ) . '">' . esc_html__( 'Worlds', 'karnem-nest-companion' ) . '</a>' );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'karnenco_action_links' );
