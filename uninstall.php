<?php
/**
 * Karnem Nest Companion: clean up on uninstall.
 *
 * The world itself stays: it lives in the site styles, like any style
 * picked in Appearance → Editor → Styles.
 *
 * @package Karnem_Nest_Companion
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'karnenco_seasons' );
delete_option( 'karnenco_hemisphere' );
delete_transient( 'karnenco_undo' );
