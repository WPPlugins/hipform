<?php
/**
 * Checks that explain why a form might not show, for Tools → Site Health and the settings page's "Test connection".
 *
 * @package hipform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One check's result.
 *
 * @param string $test        Identifier.
 * @param string $status      good, recommended or critical.
 * @param string $label       Short result, as a sentence.
 * @param string $description What it means and what to do (HTML, already escaped).
 * @return array
 */
function hipaaform_check_result( $test, $status, $label, $description ) {
	return array(
		'test'        => $test,
		'status'      => $status,
		'label'       => $label,
		'description' => $description,
	);
}

/**
 * Can this server reach hipaaform.ai?
 *
 * @return array
 */
function hipaaform_check_reachable() {
	$response = hipaaform_remote( hipaaform_host() . '/healthz', array( 'timeout' => 8 ) );
	if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
		return hipaaform_check_result( 'hipaaform_reachable', 'good', __( 'hipaaform.ai is reachable', 'hipform' ), '<p>' . esc_html__( 'This server can reach hipaaform.ai.', 'hipform' ) . '</p>' );
	}
	// Fixed wording: the transport's own error text is not repeated back.
	$why = is_wp_error( $response ) ? __( 'no connection could be made', 'hipform' ) : sprintf( 'HTTP %d', (int) wp_remote_retrieve_response_code( $response ) );
	return hipaaform_check_result(
		'hipaaform_reachable',
		'critical',
		__( 'This server cannot reach hipaaform.ai', 'hipform' ),
		'<p>' . sprintf(
			/* translators: 1: address, 2: error */
			esc_html__( 'Asking %1$s failed: %2$s. Visitors’ browsers load forms directly, so forms may still show, but the plugin cannot list your forms. If your host blocks outgoing connections, ask it to allow this address.', 'hipform' ),
			esc_html( hipaaform_host() ),
			esc_html( $why )
		) . '</p>'
	);
}

/**
 * Is the plugin connected, and does the connection still work?
 *
 * @return array
 */
function hipaaform_check_connection() {
	$connection = hipaaform_connection();
	$settings   = '<a href="' . esc_url( hipaaform_settings_url() ) . '">' . esc_html__( 'Settings → hipaaform.ai', 'hipform' ) . '</a>';
	if ( ! $connection ) {
		return hipaaform_check_result(
			'hipaaform_connection',
			'recommended',
			__( 'Connect the hipaaform.ai plugin', 'hipform' ),
			/* translators: %s: link to the settings page */
			'<p>' . sprintf( esc_html__( 'Forms work without it, but once connected you pick forms by name in the editor and see a warning when a form is a draft or may not be shown on this site. Connect under %s. Your agency can connect it for you.', 'hipform' ), $settings ) . '</p>'
		);
	}
	$status = hipaaform_api( 'GET', '/status' );
	if ( is_wp_error( $status ) ) {
		return hipaaform_check_result( 'hipaaform_connection', 'recommended', __( 'The hipaaform.ai connection could not be checked', 'hipform' ), '<p>' . esc_html__( 'hipaaform.ai could not be reached. Try again in a minute.', 'hipform' ) . '</p>' );
	}
	if ( 401 === $status['code'] ) {
		return hipaaform_check_result(
			'hipaaform_connection',
			'critical',
			__( 'The hipaaform.ai connection was removed', 'hipform' ),
			/* translators: %s: link to the settings page */
			'<p>' . sprintf( esc_html__( 'Someone disconnected this site in hipaaform.ai. Forms already on your pages keep working; connect again under %s to pick forms by name.', 'hipform' ), $settings ) . '</p>'
		);
	}
	if ( 403 === $status['code'] ) {
		return hipaaform_check_result( 'hipaaform_connection', 'critical', __( 'The hipaaform.ai workspace is suspended', 'hipform' ), '<p>' . esc_html__( 'Forms are offline. Contact hipaaform.ai support.', 'hipform' ) . '</p>' );
	}
	if ( 200 !== $status['code'] ) {
		/* translators: %d: HTTP status code */
		return hipaaform_check_result( 'hipaaform_connection', 'critical', __( 'hipaaform.ai refused the connection', 'hipform' ), '<p>' . esc_html( sprintf( __( 'hipaaform.ai answered HTTP %d. Try again in a minute.', 'hipform' ), $status['code'] ) ) . '</p>' );
	}
	$workspace = isset( $status['data']['workspace'] ) ? $status['data']['workspace'] : array();
	if ( isset( $workspace['active'] ) && ! $workspace['active'] ) {
		return hipaaform_check_result( 'hipaaform_connection', 'critical', __( 'The hipaaform.ai trial has ended', 'hipform' ), '<p>' . esc_html__( 'Forms are offline until a plan is chosen in hipaaform.ai under Billing.', 'hipform' ) . '</p>' );
	}
	return hipaaform_check_result(
		'hipaaform_connection',
		'good',
		__( 'The hipaaform.ai plugin is connected', 'hipform' ),
		/* translators: %s: workspace name */
		'<p>' . sprintf( esc_html__( 'Connected to the %s workspace.', 'hipform' ), '<strong>' . esc_html( isset( $workspace['name'] ) ? $workspace['name'] : '' ) . '</strong>' ) . '</p>'
	);
}

/**
 * Are the published forms allowed on this site?
 *
 * @return array|null Null when not connected.
 */
function hipaaform_check_allowed() {
	if ( ! hipaaform_connection() ) {
		return null;
	}
	$forms = hipaaform_forms( true );
	if ( is_wp_error( $forms ) ) {
		return null;
	}
	$blocked = array();
	foreach ( $forms as $form ) {
		if ( 'published' === $form['status'] && ! $form['allowed_here'] ) {
			$blocked[] = $form['name'];
		}
	}
	if ( ! $blocked ) {
		return hipaaform_check_result( 'hipaaform_allowed', 'good', __( 'Your published forms may be shown on this site', 'hipform' ), '<p>' . esc_html__( 'None of your published forms is limited to other websites.', 'hipform' ) . '</p>' );
	}
	$host  = wp_parse_url( home_url(), PHP_URL_HOST );
	$https = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
	return hipaaform_check_result(
		'hipaaform_allowed',
		'recommended',
		__( 'Some hipaaform.ai forms will not show on this site', 'hipform' ),
		'<p>' . sprintf(
			/* translators: 1: list of form names, 2: this site's domain */
			esc_html__( 'These forms are limited to other websites: %1$s. In hipaaform.ai, open each form, choose Share → Allowed websites and add %2$s, or leave the list empty to allow any site.', 'hipform' ),
			'<strong>' . esc_html( implode( ', ', $blocked ) ) . '</strong>',
			'<code>' . esc_html( $host ) . '</code>'
		) . '</p>' . ( $https ? '' : '<p>' . esc_html__( 'This site does not use https. A form limited to certain websites only shows on https pages.', 'hipform' ) . '</p>' )
	);
}

/**
 * Speed-optimization plugins that may hold the form's script back.
 *
 * @return array|null Null when none is active.
 */
function hipaaform_check_optimizers() {
	$active = hipaaform_active_from( hipaaform_known_optimizers() );
	if ( ! $active ) {
		return null;
	}
	$manual = array();
	foreach ( $active as $plugin ) {
		if ( ! $plugin['handled'] ) {
			$manual[] = $plugin['name'];
		}
	}
	$names = wp_list_pluck( $active, 'name' );
	if ( ! $manual ) {
		return hipaaform_check_result(
			'hipaaform_optimizers',
			'good',
			__( 'Speed optimization leaves hipaaform.ai forms alone', 'hipform' ),
			/* translators: %s: plugin names */
			'<p>' . sprintf( esc_html__( '%s is told automatically not to delay or combine the form’s script.', 'hipform' ), esc_html( implode( ', ', $names ) ) ) . '</p>'
		);
	}
	return hipaaform_check_result(
		'hipaaform_optimizers',
		'recommended',
		__( 'Exclude the hipaaform.ai script from speed optimization', 'hipform' ),
		'<p>' . sprintf(
			/* translators: 1: plugin names, 2: script address */
			esc_html__( '%1$s may delay or combine scripts, which can stop forms from appearing. In its settings, exclude %2$s from “delay JavaScript”, “combine JavaScript” and “defer JavaScript”, then clear its cache.', 'hipform' ),
			esc_html( implode( ', ', $manual ) ),
			'<code>embed.js</code>'
		) . '</p>'
	);
}

/**
 * Cookie banners that may hold the form's script back until a visitor accepts.
 *
 * @return array|null Null when none is active.
 */
function hipaaform_check_consent() {
	$active = array_unique( array_values( hipaaform_active_from( hipaaform_known_consent_tools() ) ) );
	if ( ! $active ) {
		return null;
	}
	if ( hipaaform_consent_exempt() ) {
		return hipaaform_check_result(
			'hipaaform_consent',
			'good',
			__( 'Cookie banner set up for hipaaform.ai forms', 'hipform' ),
			/* translators: %s: plugin names */
			'<p>' . sprintf( esc_html__( 'The form’s script is marked as essential for %s.', 'hipform' ), esc_html( implode( ', ', $active ) ) ) . '</p>'
		);
	}
	return hipaaform_check_result(
		'hipaaform_consent',
		'recommended',
		__( 'Check that your cookie banner lets forms load', 'hipform' ),
		'<p>' . sprintf(
			/* translators: 1: plugin names, 2: link to settings */
			esc_html__( '%1$s may block the form’s script until a visitor accepts cookies, so the form stays empty. The script keeps the campaign that brought a visitor (UTM parameters) in their browser and sets no cookies. If your policy treats the form as essential, mark it so under %2$s; otherwise allow embed.js in your banner’s settings.', 'hipform' ),
			esc_html( implode( ', ', $active ) ),
			'<a href="' . esc_url( hipaaform_settings_url() ) . '">' . esc_html__( 'Settings → hipaaform.ai', 'hipform' ) . '</a>'
		) . '</p>'
	);
}

/**
 * Every check that applies to this site.
 *
 * @return array[]
 */
function hipaaform_run_checks() {
	return array_values(
		array_filter(
			array(
				hipaaform_check_reachable(),
				hipaaform_check_connection(),
				hipaaform_check_allowed(),
				hipaaform_check_optimizers(),
				hipaaform_check_consent(),
			)
		)
	);
}

/**
 * The same checks in Tools → Site Health.
 *
 * @param array $tests Site Health tests.
 * @return array
 */
function hipaaform_site_health_tests( $tests ) {
	$checks = array(
		'hipaaform_reachable'  => array( __( 'hipaaform.ai is reachable', 'hipform' ), 'hipaaform_check_reachable' ),
		'hipaaform_connection' => array( __( 'hipaaform.ai connection', 'hipform' ), 'hipaaform_check_connection' ),
		'hipaaform_allowed'    => array( __( 'hipaaform.ai forms allowed on this site', 'hipform' ), 'hipaaform_check_allowed' ),
		'hipaaform_optimizers' => array( __( 'hipaaform.ai and speed optimization', 'hipform' ), 'hipaaform_check_optimizers' ),
		'hipaaform_consent'    => array( __( 'hipaaform.ai and cookie banners', 'hipform' ), 'hipaaform_check_consent' ),
	);
	foreach ( $checks as $id => $check ) {
		$tests['direct'][ $id ] = array(
			'label' => $check[0],
			'test'  => function () use ( $check, $id ) {
				$result = call_user_func( $check[1] );
				if ( ! $result ) {
					// Nothing to report (not connected, or no such plugin): a quiet pass.
					$result = hipaaform_check_result( $id, 'good', $check[0], '<p>' . esc_html__( 'Nothing to check on this site.', 'hipform' ) . '</p>' );
				}
				$result['badge'] = array(
					'label' => 'hipaaform.ai',
					'color' => 'good' === $result['status'] ? 'green' : ( 'critical' === $result['status'] ? 'red' : 'orange' ),
				);
				return $result;
			},
		);
	}
	return $tests;
}
add_filter( 'site_status_tests', 'hipaaform_site_health_tests' );
