<?php
/**
 * Deleting the plugin removes its settings, and tells hipaaform.ai to forget this site's connection.
 *
 * @package hipform
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove this site's settings and connection.
 */
function hipaaform_uninstall_site() {
	$connection = get_option( 'hipaaform_connection' );
	// The same rule as hipaaform_host(): the wp-config constant, else the stored option, and only a bare https
	// address. The plugin's own files are not loaded during uninstall, so it is repeated here.
	$host  = defined( 'HIPAAFORM_HOST' ) ? HIPAAFORM_HOST : get_option( 'hipaaform_host', 'https://app.hipaaform.ai' );
	$host  = is_string( $host ) ? rtrim( trim( $host ), '/' ) : '';
	$valid = (bool) preg_match( '#^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?$#', $host );
	if ( is_array( $connection ) && ! empty( $connection['token'] ) && $valid ) {
		wp_safe_remote_request(
			$host . '/api/site/v1/connection',
			array(
				'method'      => 'DELETE',
				'timeout'     => 5,
				'redirection' => 0,
				'blocking'    => false,
				'headers'     => array( 'Authorization' => 'Bearer ' . $connection['token'] ),
			)
		);
	}
	foreach ( array( 'hipaaform_host', 'hipaaform_connection', 'hipaaform_consent_exempt' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'hipaaform_forms' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $hipaaform_site ) {
		switch_to_blog( $hipaaform_site );
		hipaaform_uninstall_site();
		restore_current_blog();
	}
} else {
	hipaaform_uninstall_site();
}
delete_site_transient( 'hipaaform_update_info' );
