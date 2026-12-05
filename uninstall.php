<?php
/**
 * Uninstall: remove the rules and settings only if the owner ticked
 * "Delete all rules and settings when the plugin is deleted".
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$codiffy_dpd_settings = get_option( 'codiffy_dpd_settings' );
if ( is_array( $codiffy_dpd_settings ) && isset( $codiffy_dpd_settings['delete_data'] ) && 'yes' === $codiffy_dpd_settings['delete_data'] ) {
	delete_option( 'codiffy_dpd_settings' );
	delete_option( 'codiffy_dpd_rules' );
}
