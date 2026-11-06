<?php
// Remove all plugin data when the plugin is deleted from the Plugins screen.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'pcar_settings' );
delete_option( 'pcar_partners' );
