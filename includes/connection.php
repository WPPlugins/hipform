<?php
/**
 * The connection to a hipaaform.ai workspace.
 *
 * Connecting is optional: forms work with a pasted ID either way. Once connected, the editor and the Elementor widget
 * list the workspace's forms by name and warn about drafts and forms this site may not show.
 *
 * The token stored here can only list forms (names, status, allowed websites). It cannot read submissions or change
 * anything, and it never leaves the server: the editor asks this site's REST API, which asks hipaaform.ai.
 *
 * Whoever approves the connection may be the practice or its agency: the approval page on hipaaform.ai lets an
 * agency's people pick the client workspace.
 *
 * @package hipform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const HIPAAFORM_SETTINGS_PAGE = 'hipaaform';

/**
 * The settings page's address.
 *
 * @param array $args Extra query arguments.
 * @return string
 */
function hipaaform_settings_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => HIPAAFORM_SETTINGS_PAGE ), $args ), admin_url( 'options-general.php' ) );
}

/**
 * The stored connection, or null.
 *
 * @return array|null { token, workspace, site, connected_at }
 */
function hipaaform_connection() {
	$c = get_option( 'hipaaform_connection' );
	return is_array( $c ) && ! empty( $c['token'] ) ? $c : null;
}

/**
 * Call the hipaaform.ai site API.
 *
 * @param string      $method GET or DELETE.
 * @param string      $path   Path under /api/site/v1.
 * @param string|null $token  Token to use instead of the stored one.
 * @return array|WP_Error { code, data }
 */
function hipaaform_api( $method, $path, $token = null ) {
	$connection = hipaaform_connection();
	$token      = $token ? $token : ( $connection ? $connection['token'] : '' );
	if ( ! $token ) {
		return new WP_Error( 'hipaaform_not_connected', __( 'This site is not connected to hipaaform.ai.', 'hipform' ) );
	}
	$response = hipaaform_remote(
		hipaaform_host() . '/api/site/v1' . $path,
		array(
			'method'  => $method,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	return array(
		'code' => (int) wp_remote_retrieve_response_code( $response ),
		'data' => json_decode( wp_remote_retrieve_body( $response ), true ),
	);
}

/**
 * The workspace's forms, cached for five minutes.
 *
 * @param bool $refresh Ask hipaaform.ai again now.
 * @return array|WP_Error List of { id, name, status, allowed_domains, allowed_here }.
 */
function hipaaform_forms( $refresh = false ) {
	if ( ! hipaaform_connection() ) {
		return new WP_Error( 'hipaaform_not_connected', __( 'This site is not connected to hipaaform.ai.', 'hipform' ) );
	}
	$cached = get_transient( 'hipaaform_forms' );
	if ( ! $refresh && is_array( $cached ) ) {
		return $cached;
	}
	$result = hipaaform_api( 'GET', '/forms' );
	if ( is_wp_error( $result ) ) {
		return new WP_Error( 'hipaaform_unreachable', __( 'hipaaform.ai could not be reached. Try again in a minute.', 'hipform' ) );
	}
	if ( 401 === $result['code'] || 403 === $result['code'] ) {
		// The server no longer lets this site list forms: stop showing the old list too.
		delete_transient( 'hipaaform_forms' );
	}
	if ( 401 === $result['code'] ) {
		return new WP_Error( 'hipaaform_revoked', __( 'The connection was removed in hipaaform.ai. Connect again under Settings → hipaaform.ai.', 'hipform' ) );
	}
	if ( 403 === $result['code'] ) {
		return new WP_Error( 'hipaaform_inactive', __( 'This hipaaform.ai workspace is suspended. Contact hipaaform.ai support.', 'hipform' ) );
	}
	if ( 200 !== $result['code'] || ! isset( $result['data']['data'] ) || ! is_array( $result['data']['data'] ) ) {
		// Fixed text: a response body is never shown, whatever server answered.
		return new WP_Error( 'hipaaform_api', __( 'hipaaform.ai did not answer as expected. Try again in a minute.', 'hipform' ) );
	}
	$forms = array();
	foreach ( $result['data']['data'] as $form ) {
		$id = hipaaform_sanitize_id( isset( $form['id'] ) ? $form['id'] : '' );
		if ( ! $id ) {
			continue;
		}
		$forms[] = array(
			'id'              => $id,
			'name'            => sanitize_text_field( isset( $form['name'] ) ? $form['name'] : $id ),
			'status'          => 'published' === ( isset( $form['status'] ) ? $form['status'] : '' ) ? 'published' : 'draft',
			'allowed_domains' => array_map( 'sanitize_text_field', isset( $form['allowed_domains'] ) ? (array) $form['allowed_domains'] : array() ),
			'allowed_here'    => ! empty( $form['allowed_here'] ),
		);
	}
	set_transient( 'hipaaform_forms', $forms, 5 * MINUTE_IN_SECONDS );
	return $forms;
}

/**
 * Base64url without padding (RFC 7636).
 *
 * @param string $bytes Raw bytes.
 * @return string
 */
function hipaaform_base64url( $bytes ) {
	return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE encoding, not obfuscation.
}

/**
 * Where a person goes back to after approving: this settings page.
 *
 * @return string
 */
function hipaaform_return_url() {
	return hipaaform_settings_url();
}

/**
 * "Connect to hipaaform.ai": send the person to the approval page with a fresh state and PKCE challenge.
 */
function hipaaform_start_connect() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to connect this site.', 'hipform' ), 403 );
	}
	check_admin_referer( 'hipaaform_connect' );
	$state    = hipaaform_base64url( random_bytes( 24 ) );
	$verifier = hipaaform_base64url( random_bytes( 48 ) );
	set_transient(
		'hipaaform_connect_' . get_current_user_id(),
		array(
			'state'    => $state,
			'verifier' => $verifier,
		),
		20 * MINUTE_IN_SECONDS
	);
	$url = add_query_arg(
		array(
			'site'      => rawurlencode( home_url( '/' ) ),
			'return'    => rawurlencode( hipaaform_return_url() ),
			'state'     => rawurlencode( $state ),
			'challenge' => rawurlencode( hipaaform_base64url( hash( 'sha256', $verifier, true ) ) ),
		),
		hipaaform_host() . '/connect/wordpress'
	);
	wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- hipaaform.ai is another site by design.
	exit;
}
add_action( 'admin_post_hipaaform_connect', 'hipaaform_start_connect' );

/**
 * Back from hipaaform.ai: trade the one-time code for the connection's token.
 */
function hipaaform_finish_connect() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state parameter is the check here (it was stored for this user before leaving).
	if ( ! isset( $_GET['page'] ) || HIPAAFORM_SETTINGS_PAGE !== $_GET['page'] || ( ! isset( $_GET['hipaaform_code'] ) && ! isset( $_GET['hipaaform_error'] ) ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$key     = 'hipaaform_connect_' . get_current_user_id();
	$pending = get_transient( $key );
	$state   = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
	if ( ! is_array( $pending ) || ! hash_equals( (string) $pending['state'], $state ) ) {
		hipaaform_back( 'connect_expired' );
	}
	delete_transient( $key );
	if ( isset( $_GET['hipaaform_error'] ) ) {
		hipaaform_back( 'connect_cancelled' );
	}
	$code = sanitize_text_field( wp_unslash( $_GET['hipaaform_code'] ) );
	// phpcs:enable
	$response = hipaaform_remote(
		hipaaform_host() . '/api/site/v1/token',
		array(
			'method'  => 'POST',
			'timeout' => 15,
			'headers' => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'code'          => $code,
					'code_verifier' => $pending['verifier'],
				)
			),
		)
	);
	$data     = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || empty( $data['token'] ) || 0 !== strpos( (string) $data['token'], 'hf_site_' ) ) {
		hipaaform_back( 'connect_failed' );
	}
	hipaaform_save_connection( (string) $data['token'], isset( $data['workspace'] ) ? (string) $data['workspace'] : '' );
	hipaaform_back( 'connected' );
}
add_action( 'admin_init', 'hipaaform_finish_connect' );

/**
 * Keep a connection.
 *
 * @param string $token     Site token.
 * @param string $workspace Workspace name.
 */
function hipaaform_save_connection( $token, $workspace ) {
	update_option(
		'hipaaform_connection',
		array(
			'token'        => $token,
			'workspace'    => sanitize_text_field( $workspace ),
			'connected_at' => gmdate( 'c' ),
			'connected_by' => wp_get_current_user()->user_login,
		),
		false
	);
	delete_transient( 'hipaaform_forms' );
}

/**
 * "Connect with a key": for sites whose admin cannot be sent to hipaaform.ai and back.
 */
function hipaaform_connect_with_key() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to connect this site.', 'hipform' ), 403 );
	}
	check_admin_referer( 'hipaaform_connect_key' );
	$token = isset( $_POST['hipaaform_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['hipaaform_key'] ) ) ) : '';
	if ( 0 !== strpos( $token, 'hf_site_' ) ) {
		hipaaform_back( 'key_invalid' );
	}
	$status = hipaaform_api( 'GET', '/status', $token );
	if ( is_wp_error( $status ) || 200 !== $status['code'] ) {
		hipaaform_back( 'key_invalid' );
	}
	hipaaform_save_connection( $token, isset( $status['data']['workspace']['name'] ) ? (string) $status['data']['workspace']['name'] : '' );
	hipaaform_back( 'connected' );
}
add_action( 'admin_post_hipaaform_connect_key', 'hipaaform_connect_with_key' );

/**
 * "Disconnect": remove the connection here and in hipaaform.ai.
 */
function hipaaform_disconnect() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to disconnect this site.', 'hipform' ), 403 );
	}
	check_admin_referer( 'hipaaform_disconnect' );
	if ( hipaaform_connection() ) {
		$result = hipaaform_api( 'DELETE', '/connection' );
		// 204: revoked now. 401: already removed in hipaaform.ai. Anything else: the token may still work there, so keep
		// it here (it is the only way to revoke it from WordPress) and say so.
		if ( is_wp_error( $result ) || ! in_array( $result['code'], array( 200, 204, 401 ), true ) ) {
			hipaaform_back( 'disconnect_failed' );
		}
	}
	hipaaform_forget_connection();
	hipaaform_back( 'disconnected' );
}
add_action( 'admin_post_hipaaform_disconnect', 'hipaaform_disconnect' );

/**
 * Remove the stored connection from this site only.
 */
function hipaaform_forget_connection() {
	delete_option( 'hipaaform_connection' );
	delete_transient( 'hipaaform_forms' );
}

/**
 * "Remove from this site anyway", offered when hipaaform.ai could not be reached to disconnect. The connection then
 * still shows under Connected websites in hipaaform.ai, where the workspace can remove it.
 */
function hipaaform_forget() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to disconnect this site.', 'hipform' ), 403 );
	}
	check_admin_referer( 'hipaaform_forget' );
	hipaaform_forget_connection();
	hipaaform_back( 'forgotten' );
}
add_action( 'admin_post_hipaaform_forget', 'hipaaform_forget' );

/**
 * Back to the settings page with a message.
 *
 * @param string $notice Message key.
 */
function hipaaform_back( $notice ) {
	wp_safe_redirect( hipaaform_settings_url( array( 'hipaaform_notice' => $notice ) ) );
	exit;
}

/**
 * The editor's list of forms: this site's REST API asks hipaaform.ai, so the token stays on the server.
 */
function hipaaform_register_rest() {
	register_rest_route(
		'hipaaform/v1',
		'/forms',
		array(
			'methods'             => 'GET',
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array(
				'refresh' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			),
			'callback'            => function ( WP_REST_Request $request ) {
				$connected = (bool) hipaaform_connection();
				$forms     = $connected ? hipaaform_forms( (bool) $request['refresh'] ) : array();
				return rest_ensure_response(
					array(
						'connected'    => $connected,
						'forms'        => is_wp_error( $forms ) ? array() : $forms,
						'error'        => is_wp_error( $forms ) ? $forms->get_error_message() : '',
						'settings_url' => current_user_can( 'manage_options' ) ? hipaaform_settings_url() : '',
					)
				);
			},
		)
	);
}
add_action( 'rest_api_init', 'hipaaform_register_rest' );
