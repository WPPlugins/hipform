<?php
/**
 * Keeps speed-optimization and cookie-consent plugins from breaking the form.
 *
 * Optimizers that delay, combine or minify scripts can stop the loader from running, so the form never appears.
 * They are told to leave it alone, both through the attributes most of them honour and through their own filters.
 *
 * Cookie banners are different: the loader keeps the campaign that brought a visitor (UTM parameters) in the
 * browser's storage, so whether it may run before consent is the site owner's decision. It is only marked as
 * essential when the owner ticks that setting.
 *
 * @package hipform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the owner asked for the loader to be treated as essential by cookie banners.
 *
 * @return bool
 */
function hipaaform_consent_exempt() {
	return (bool) get_option( 'hipaaform_consent_exempt', false );
}

/**
 * Attributes on the loader's script tag.
 *
 * @param string $tag    Script tag.
 * @param string $handle Script handle.
 * @return string
 */
function hipaaform_script_tag( $tag, $handle ) {
	if ( 'hipaaform-embed' !== $handle ) {
		return $tag;
	}
	// LiteSpeed Cache, Autoptimize, WP Rocket and others skip scripts marked like this; Cloudflare Rocket Loader skips data-cfasync="false".
	$attributes = ' data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false"';
	if ( hipaaform_consent_exempt() ) {
		// Cookiebot.
		$attributes .= ' data-cookieconsent="ignore"';
	}
	return preg_replace( '/<script\b/', '<script' . $attributes, $tag, 1 );
}
add_filter( 'script_loader_tag', 'hipaaform_script_tag', 10, 2 );

/**
 * What optimizers should leave alone, as they match it: the loader's address and file name.
 *
 * @return string[]
 */
function hipaaform_loader_patterns() {
	return array( hipaaform_host() . '/embed.js', '/embed.js' );
}

/**
 * Adds the loader to an optimizer's exclusion list.
 *
 * @param mixed $excluded Array of patterns (most optimizers) or a comma-separated string (Autoptimize).
 * @return mixed
 */
function hipaaform_exclude_loader( $excluded ) {
	if ( is_string( $excluded ) ) {
		return trim( $excluded . ', ' . implode( ', ', hipaaform_loader_patterns() ), ', ' );
	}
	return array_merge( (array) $excluded, hipaaform_loader_patterns() );
}

foreach ( array(
	// WP Rocket.
	'rocket_delay_js_exclusions',
	'rocket_exclude_defer_js',
	'rocket_exclude_js',
	'rocket_minify_excluded_external_js',
	// Autoptimize.
	'autoptimize_filter_js_exclude',
	// LiteSpeed Cache.
	'litespeed_optimize_js_excludes',
	'litespeed_optm_js_defer_exc',
	'litespeed_optm_gm_js_exc',
) as $hipaaform_filter ) {
	add_filter( $hipaaform_filter, 'hipaaform_exclude_loader' );
}
unset( $hipaaform_filter );

/**
 * SiteGround Speed Optimizer's exclusion lists hold script handles, not addresses.
 *
 * @param mixed $handles Handles SiteGround leaves alone.
 * @return array
 */
function hipaaform_exclude_handle( $handles ) {
	return array_merge( (array) $handles, array( 'hipaaform-embed' ) );
}
foreach ( array( 'sgo_js_minify_exclude', 'sgo_javascript_combine_exclude', 'sgo_js_async_exclude' ) as $hipaaform_filter ) {
	add_filter( $hipaaform_filter, 'hipaaform_exclude_handle' );
}
unset( $hipaaform_filter );

/**
 * Complianz: allow the loader when the owner marked it essential.
 *
 * @param array $tags Script fragments Complianz never blocks.
 * @return array
 */
function hipaaform_complianz_allow( $tags ) {
	if ( hipaaform_consent_exempt() ) {
		// The loader's full address: a bare "embed.js" would also let any other site's embed.js through.
		$tags[] = hipaaform_host() . '/embed.js';
	}
	return $tags;
}
add_filter( 'cmplz_whitelisted_script_tags', 'hipaaform_complianz_allow' );

/**
 * Plugins that delay or combine scripts, by plugin file: whether this plugin handles them on its own.
 *
 * @return array<string,array{name:string,handled:bool}>
 */
function hipaaform_known_optimizers() {
	return array(
		'wp-rocket/wp-rocket.php'               => array(
			'name'    => 'WP Rocket',
			'handled' => true,
		),
		'autoptimize/autoptimize.php'           => array(
			'name'    => 'Autoptimize',
			'handled' => true,
		),
		'litespeed-cache/litespeed-cache.php'   => array(
			'name'    => 'LiteSpeed Cache',
			'handled' => true,
		),
		'sg-cachepress/sg-cachepress.php'       => array(
			'name'    => 'SiteGround Speed Optimizer',
			'handled' => true,
		),
		'w3-total-cache/w3-total-cache.php'     => array(
			'name'    => 'W3 Total Cache',
			'handled' => false,
		),
		'perfmatters/perfmatters.php'           => array(
			'name'    => 'Perfmatters',
			'handled' => false,
		),
		'flying-scripts/flying-scripts.php'     => array(
			'name'    => 'Flying Scripts',
			'handled' => false,
		),
		'wp-optimize/wp-optimize.php'           => array(
			'name'    => 'WP-Optimize',
			'handled' => false,
		),
		'nitropack/main.php'                    => array(
			'name'    => 'NitroPack',
			'handled' => false,
		),
		'wp-fastest-cache/wpFastestCache.php'   => array(
			'name'    => 'WP Fastest Cache',
			'handled' => false,
		),
		'async-javascript/async-javascript.php' => array(
			'name'    => 'Async JavaScript',
			'handled' => false,
		),
		'debloat/debloat.php'                   => array(
			'name'    => 'Debloat',
			'handled' => false,
		),
	);
}

/**
 * Cookie-consent plugins, by plugin file.
 *
 * @return array<string,string> Plugin file => name.
 */
function hipaaform_known_consent_tools() {
	return array(
		'cookiebot/cookiebot.php'               => 'Cookiebot',
		'complianz-gdpr/complianz-gpdr.php'     => 'Complianz',
		'complianz-gdpr-premium/complianz-gpdr-premium.php' => 'Complianz',
		'cookie-law-info/cookie-law-info.php'   => 'CookieYes',
		'gdpr-cookie-compliance/moove-gdpr.php' => 'GDPR Cookie Compliance',
		'borlabs-cookie/borlabs-cookie.php'     => 'Borlabs Cookie',
		'real-cookie-banner/index.php'          => 'Real Cookie Banner',
		'iubenda-cookie-law-solution/iubenda_cookie_solution.php' => 'iubenda',
		'cookie-notice/cookie-notice.php'       => 'Cookie Notice',
	);
}

/**
 * Names of the active plugins in a list, by plugin file.
 *
 * @param array $known Plugin file => anything.
 * @return array Plugin file => the same value, for active plugins only.
 */
function hipaaform_active_from( $known ) {
	$active = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}
	return array_intersect_key( $known, array_flip( $active ) );
}
