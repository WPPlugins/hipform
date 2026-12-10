<?php
/**
 * The form on the page: shared by the shortcode, the block and the page-builder widgets.
 *
 * @package hipform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The hipaaform.ai address that serves the forms. The plugin loads script from it and sends its server-side
 * requests to it, so it is not an ordinary setting:
 *
 * - A HIPAAFORM_HOST constant in wp-config.php wins. It is set by whoever controls the server, and may be
 *   http://localhost for development.
 * - Otherwise the stored option, which only users allowed to add unfiltered script can change (see
 *   hipaaform_host_locked()). It must be https.
 * - Otherwise the address this copy was downloaded from.
 *
 * @return string
 */
function hipaaform_host() {
	$host = defined( 'HIPAAFORM_HOST' )
		? hipaaform_clean_host( HIPAAFORM_HOST, true )
		: hipaaform_clean_host( get_option( 'hipaaform_host', HIPAAFORM_DEFAULT_HOST ) );
	return $host ? $host : HIPAAFORM_DEFAULT_HOST;
}

/**
 * Whether the current user may not change the address: it is pinned in wp-config.php, or the user may not add
 * unfiltered script (on multisite, everyone but super admins; with DISALLOW_UNFILTERED_HTML, everyone).
 * Changing it would let them choose the script every page with a form loads.
 *
 * @return bool
 */
function hipaaform_host_locked() {
	return defined( 'HIPAAFORM_HOST' ) || ! current_user_can( 'unfiltered_html' );
}

/**
 * An address the forms may come from: https with a host (and optional port) and nothing else. Plain http to
 * localhost or 127.0.0.1 is accepted only when $allow_local is true, which only the wp-config constant gets.
 *
 * @param mixed $value       Address as entered.
 * @param bool  $allow_local Accept http://localhost for development.
 * @return string The address without a trailing slash, or '' when it is not usable.
 */
function hipaaform_clean_host( $value, $allow_local = false ) {
	$value = untrailingslashit( trim( (string) $value ) );
	if ( false !== strpbrk( $value, "@#?\\ \t\r\n" ) ) {
		return ''; // No credentials, fragment, query, backslash or whitespace.
	}
	$parts = wp_parse_url( $value );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || ! empty( $parts['path'] ) ) {
		return '';
	}
	$scheme = strtolower( $parts['scheme'] );
	$local  = in_array( strtolower( $parts['host'] ), array( 'localhost', '127.0.0.1' ), true );
	if ( 'https' !== $scheme && ! ( $allow_local && 'http' === $scheme && $local ) ) {
		return '';
	}
	return esc_url_raw( $value, array( 'https', 'http' ) );
}

/**
 * A server-side request to the hipaaform.ai address. Uses WordPress's safe HTTP API, which refuses loopback,
 * private and link-local destinations and unusual ports, and never follows redirects (the bearer token would go
 * with them). The development exception for an http://localhost address set in wp-config.php is the only
 * destination allowed past those checks.
 *
 * @param string $url  Full URL under hipaaform_host().
 * @param array  $args wp_safe_remote_request arguments.
 * @return array|WP_Error
 */
function hipaaform_remote( $url, $args = array() ) {
	$args  = array_merge( array( 'timeout' => 10 ), $args, array( 'redirection' => 0 ) );
	$local = defined( 'HIPAAFORM_HOST' ) ? wp_parse_url( hipaaform_clean_host( HIPAAFORM_HOST, true ) ) : null;
	$dev   = is_array( $local ) && ! empty( $local['scheme'] ) && ! empty( $local['host'] ) && 'http' === $local['scheme'] && 0 === strpos( $url, hipaaform_host() . '/' );
	if ( $dev ) {
		$allow_host = function ( $external, $host ) use ( $local ) {
			return $host === $local['host'] ? true : $external;
		};
		$allow_port = function ( $ports ) use ( $local ) {
			$ports[] = isset( $local['port'] ) ? (int) $local['port'] : 80;
			return $ports;
		};
		add_filter( 'http_request_host_is_external', $allow_host, 10, 2 );
		add_filter( 'http_allowed_safe_ports', $allow_port );
	}
	$response = wp_safe_remote_request( $url, $args );
	if ( $dev ) {
		remove_filter( 'http_request_host_is_external', $allow_host, 10 );
		remove_filter( 'http_allowed_safe_ports', $allow_port );
	}
	return $response;
}

/**
 * Accepts a bare form ID or a full form link and returns the ID.
 *
 * @param mixed $value ID or link.
 * @return string
 */
function hipaaform_sanitize_id( $value ) {
	$value = trim( (string) $value );
	if ( preg_match( '#/f/([a-z0-9]{6,32})#', $value, $m ) ) {
		$value = $m[1];
	}
	return preg_match( '/^[a-z0-9]{6,32}$/', $value ) ? $value : '';
}

/**
 * The height kept free for a form until it has loaded, so the page does not jump.
 *
 * @return int Pixels.
 */
function hipaaform_reserved_height() {
	return max( 0, (int) apply_filters( 'hipaaform_reserved_height', 360 ) );
}

/**
 * Markup for one form.
 *
 * @param array|string $atts    `id` (form ID or link) and `title` (accessible name of the frame).
 * @param string       $wrapper Extra attributes for the outer element (block support classes).
 * @return string
 */
function hipaaform_render( $atts, $wrapper = '' ) {
	$atts = shortcode_atts(
		array(
			'id'    => '',
			'title' => __( 'Secure form', 'hipform' ),
		),
		$atts,
		'hipaaform'
	);
	$id   = hipaaform_sanitize_id( $atts['id'] );

	if ( '' === $id ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return sprintf(
			'<p style="padding:12px 14px;border:1px dashed #B54708;border-radius:8px;color:#7A2E0E"><strong>hipaaform.ai:</strong> %s</p>',
			sprintf(
				/* translators: %s: example shortcode */
				esc_html__( 'Choose a form. Add the HIPAA Form block, or use a shortcode such as %s from the Share tab of your form in hipaaform.ai. Only people who can edit this site see this message.', 'hipform' ),
				'<code>[hipaaform id="abc123xyz789"]</code>'
			)
		);
	}

	hipaaform_enqueue_loader();

	// $wrapper comes only from get_block_wrapper_attributes(), whose values WordPress has already escaped. Anything that
	// is not a plain list of non-event name="value" attributes is ignored, so nothing else can ever add markup to the page.
	if ( ! is_string( $wrapper ) || ! preg_match( '/^\s*(?!on)[a-z][a-z0-9_:-]*="[^"<>]*"(?:\s+(?!on)[a-z][a-z0-9_:-]*="[^"<>]*")*\s*$/i', $wrapper ) ) {
		$wrapper = 'class="hipaaform"';
	}

	$height = hipaaform_reserved_height();
	return sprintf(
		'<div %1$s><div class="hipaaform-embed" data-hipaaform="%2$s" data-title="%3$s"%4$s></div><noscript><a href="%5$s">%6$s</a></noscript></div>',
		$wrapper,
		esc_attr( $id ),
		esc_attr( $atts['title'] ),
		$height ? ' style="min-height:' . $height . 'px"' : '',
		esc_url( hipaaform_host() . '/f/' . $id ),
		esc_html__( 'Open the secure form', 'hipform' )
	);
}
/**
 * The [hipaaform] shortcode. WordPress passes an enclosing shortcode's content as the second argument; it is author
 * text, never trusted markup, so it is not passed on as the wrapper's attributes (that would let anyone who can write a
 * post put script attributes on the page). Only the block passes $wrapper, from get_block_wrapper_attributes().
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function hipaaform_shortcode( $atts ) {
	return hipaaform_render( $atts );
}
add_shortcode( 'hipaaform', 'hipaaform_shortcode' );

/**
 * The loader script, once per page, without holding up the page.
 */
function hipaaform_enqueue_loader() {
	wp_enqueue_script(
		'hipaaform-embed',
		hipaaform_host() . '/embed.js',
		array(),
		null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- served by hipaaform.ai, which keeps it current.
		array(
			'in_footer' => true,
			'strategy'  => 'async',
		)
	);
}
