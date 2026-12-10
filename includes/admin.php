<?php
/**
 * Settings → hipaaform.ai
 *
 * @package hipform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Menu entry.
 */
function hipaaform_admin_menu() {
	add_options_page( 'hipaaform.ai', 'hipaaform.ai', 'manage_options', HIPAAFORM_SETTINGS_PAGE, 'hipaaform_settings_page' );
}
add_action( 'admin_menu', 'hipaaform_admin_menu' );

/**
 * Scripts for the settings page.
 *
 * @param string $hook_suffix Current admin screen hook suffix.
 */
function hipaaform_admin_enqueue_scripts( $hook_suffix ) {
	if ( 'settings_page_' . HIPAAFORM_SETTINGS_PAGE !== $hook_suffix ) {
		return;
	}
	wp_enqueue_script(
		'hipaaform-admin',
		plugins_url( 'assets/admin.js', HIPAAFORM_FILE ),
		array(),
		HIPAAFORM_VERSION,
		true
	);
}
add_action( 'admin_enqueue_scripts', 'hipaaform_admin_enqueue_scripts' );

/**
 * Stored settings.
 */
function hipaaform_register_settings() {
	register_setting(
		'hipaaform',
		'hipaaform_host',
		array(
			'type'              => 'string',
			'default'           => HIPAAFORM_DEFAULT_HOST,
			'sanitize_callback' => function ( $value ) {
				// The address is a script source and the target of server-side requests. Only someone who may already add
				// unfiltered script changes it (not a multisite subsite administrator); everyone else keeps what is stored.
				if ( hipaaform_host_locked() ) {
					return get_option( 'hipaaform_host', HIPAAFORM_DEFAULT_HOST );
				}
				$clean = hipaaform_clean_host( $value );
				$clean = $clean ? $clean : HIPAAFORM_DEFAULT_HOST;
				if ( hipaaform_host() !== $clean ) {
					// The stored token belongs to the old address: revoke it there and forget it, so it is never sent to the new one.
					if ( hipaaform_connection() ) {
						hipaaform_api( 'DELETE', '/connection' );
					}
					hipaaform_forget_connection();
				}
				return $clean;
			},
		)
	);
	register_setting(
		'hipaaform',
		'hipaaform_consent_exempt',
		array(
			'type'              => 'boolean',
			'default'           => false,
			'sanitize_callback' => function ( $value ) {
				return (bool) $value;
			},
		)
	);
}
add_action( 'admin_init', 'hipaaform_register_settings' );

/**
 * "Settings" next to the plugin in the plugin list.
 *
 * @param array $links Action links.
 * @return array
 */
function hipaaform_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( hipaaform_settings_url() ) . '">' . esc_html__( 'Settings', 'hipform' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( HIPAAFORM_FILE ), 'hipaaform_action_links' );

/**
 * Message after an action, by key.
 *
 * @param string $key Notice key.
 * @return array|null [ type, text ]
 */
function hipaaform_notice_text( $key ) {
	$notices = array(
		'connected'         => array( 'success', __( 'Connected. Your forms can now be chosen by name in the editor.', 'hipform' ) ),
		'disconnected'      => array( 'success', __( 'Disconnected. Forms already on your pages keep working.', 'hipform' ) ),
		'connect_cancelled' => array( 'warning', __( 'Connection cancelled. Nothing was changed.', 'hipform' ) ),
		'connect_expired'   => array( 'error', __( 'That connection request expired or came from another browser. Select Connect again.', 'hipform' ) ),
		'connect_failed'    => array( 'error', __( 'hipaaform.ai did not accept the connection. Select Connect again, or connect with a key.', 'hipform' ) ),
		'key_invalid'       => array( 'error', __( 'That connection key was not accepted. Make a new one under Connected websites in hipaaform.ai.', 'hipform' ) ),
		'disconnect_failed' => array( 'error', __( 'hipaaform.ai could not be reached, so the connection is still active there. Try again in a minute, remove it under Connected websites in hipaaform.ai, or remove it from this site anyway below.', 'hipform' ) ),
		'forgotten'         => array( 'warning', __( 'Removed from this site. It still shows under Connected websites in hipaaform.ai until someone there disconnects it.', 'hipform' ) ),
	);
	return isset( $notices[ $key ] ) ? $notices[ $key ] : null;
}

/**
 * A form for an admin-post action.
 *
 * @param string $action  Action name (also the nonce action).
 * @param string $label   Button text.
 * @param string $classes Button classes.
 * @param string $confirm Optional confirmation question.
 */
function hipaaform_action_button( $action, $label, $classes = 'button', $confirm = '' ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin:0"<?php echo $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>>
		<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
		<?php wp_nonce_field( $action ); ?>
		<button class="<?php echo esc_attr( $classes ); ?>"><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
}

/**
 * The settings page.
 */
function hipaaform_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$connection = hipaaform_connection();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display options.
	$notice = isset( $_GET['hipaaform_notice'] ) ? hipaaform_notice_text( sanitize_key( $_GET['hipaaform_notice'] ) ) : null;
	$failed = isset( $_GET['hipaaform_notice'] ) && 'disconnect_failed' === $_GET['hipaaform_notice'];
	// phpcs:enable
	$refresh = isset( $_GET['hipaaform_refresh'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'hipaaform_refresh' );
	$testing = isset( $_GET['hipaaform_test'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'hipaaform_test' );
	$forms   = $connection ? hipaaform_forms( $refresh ) : array();
	$host    = wp_parse_url( home_url(), PHP_URL_HOST );
	?>
	<div class="wrap">
		<h1>hipaaform.ai</h1>
		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
		<?php endif; ?>
		<p style="max-width:720px"><?php echo wp_kses_post( __( 'Forms are built in your hipaaform.ai panel. This plugin places them on your site: submissions go straight to hipaaform.ai over an encrypted connection and are <strong>never stored in WordPress</strong>.', 'hipform' ) ); ?></p>

		<h2><?php esc_html_e( 'Connection', 'hipform' ); ?></h2>
		<?php if ( $connection ) : ?>
			<p>
				<?php
				printf(
					/* translators: %s: workspace name */
					esc_html__( 'Connected to the %s workspace. The plugin can list its forms; it cannot see submissions.', 'hipform' ),
					'<strong>' . esc_html( $connection['workspace'] ) . '</strong>'
				);
				?>
			</p>
			<div style="display:flex;gap:8px;align-items:center;margin:0 0 16px">
				<a class="button" href="<?php echo esc_url( wp_nonce_url( hipaaform_settings_url( array( 'hipaaform_refresh' => 1 ) ), 'hipaaform_refresh' ) ); ?>"><?php esc_html_e( 'Refresh forms', 'hipform' ); ?></a>
				<?php hipaaform_action_button( 'hipaaform_disconnect', __( 'Disconnect', 'hipform' ), 'button button-link-delete', __( 'Disconnect this site from hipaaform.ai? Forms already on your pages keep working.', 'hipform' ) ); ?>
				<?php
				if ( $failed ) {
					hipaaform_action_button( 'hipaaform_forget', __( 'Remove from this site anyway', 'hipform' ), 'button', __( 'Remove the connection from this site only? It stays active in hipaaform.ai until someone disconnects it under Connected websites.', 'hipform' ) );
				}
				?>
			</div>
			<?php if ( is_wp_error( $forms ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $forms->get_error_message() ); ?></p></div>
			<?php elseif ( ! $forms ) : ?>
				<p><?php esc_html_e( 'This workspace has no forms yet. Build one in hipaaform.ai, then refresh.', 'hipform' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:900px">
					<thead><tr><th><?php esc_html_e( 'Form', 'hipform' ); ?></th><th><?php esc_html_e( 'Status', 'hipform' ); ?></th><th><?php esc_html_e( 'On this site', 'hipform' ); ?></th><th><?php esc_html_e( 'Shortcode', 'hipform' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $forms as $form ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $form['name'] ); ?></strong></td>
							<td><?php echo 'published' === $form['status'] ? esc_html__( 'Published', 'hipform' ) : '<span style="color:#996800">' . esc_html__( 'Draft — not visible to visitors', 'hipform' ) . '</span>'; ?></td>
							<td>
								<?php
								if ( $form['allowed_here'] ) {
									esc_html_e( 'Allowed', 'hipform' );
								} else {
									echo '<span style="color:#b32d2e">' . esc_html(
										sprintf(
											/* translators: 1: this site's domain, 2: allowed domains */
											__( 'Blocked: add %1$s under Share → Allowed websites (now: %2$s)', 'hipform' ),
											$host,
											implode( ', ', $form['allowed_domains'] )
										)
									) . '</span>';
								}
								?>
							</td>
							<td><code>[hipaaform id="<?php echo esc_html( $form['id'] ); ?>"]</code></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		<?php else : ?>
			<p style="max-width:720px"><?php esc_html_e( 'Connect to choose forms by name in the editor and in Elementor, and to be warned when a form is a draft or may not be shown on this site. You — or your agency — sign in to hipaaform.ai and approve; the plugin can then list your forms, never submissions.', 'hipform' ); ?></p>
			<div style="margin:0 0 16px"><?php hipaaform_action_button( 'hipaaform_connect', __( 'Connect to hipaaform.ai', 'hipform' ), 'button button-primary' ); ?></div>
			<details style="max-width:720px">
				<summary style="cursor:pointer"><?php esc_html_e( 'Connect with a key', 'hipform' ); ?></summary>
				<p><?php esc_html_e( 'If the Connect button cannot bring you back here, make a connection key in hipaaform.ai under Connected websites (linked from any form’s Share tab) and paste it here.', 'hipform' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="hipaaform_connect_key">
					<?php wp_nonce_field( 'hipaaform_connect_key' ); ?>
					<input type="password" name="hipaaform_key" class="regular-text code" placeholder="hf_site_…" autocomplete="off" required>
					<button class="button"><?php esc_html_e( 'Connect', 'hipform' ); ?></button>
				</form>
			</details>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Check this site', 'hipform' ); ?></h2>
		<p style="max-width:720px"><?php esc_html_e( 'Looks for what most often stops a form from showing: the connection, forms limited to other websites, speed-optimization plugins and cookie banners. The same checks appear under Tools → Site Health.', 'hipform' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( wp_nonce_url( hipaaform_settings_url( array( 'hipaaform_test' => 1 ) ), 'hipaaform_test' ) ); ?>"><?php esc_html_e( 'Test connection', 'hipform' ); ?></a></p>
		<?php if ( $testing ) : ?>
			<ul style="max-width:820px">
				<?php
				foreach ( hipaaform_run_checks() as $check ) :
					$icon = array(
						'good'        => array( 'yes-alt', '#00a32a' ),
						'recommended' => array( 'warning', '#dba617' ),
						'critical'    => array( 'dismiss', '#d63638' ),
					)[ $check['status'] ];
					?>
					<li style="display:flex;gap:10px;align-items:flex-start;margin-bottom:10px">
						<span class="dashicons dashicons-<?php echo esc_attr( $icon[0] ); ?>" style="color:<?php echo esc_attr( $icon[1] ); ?>;margin-top:2px"></span>
						<div><strong><?php echo esc_html( $check['label'] ); ?></strong><?php echo wp_kses_post( $check['description'] ); ?></div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Add a form to a page', 'hipform' ); ?></h2>
		<ul style="max-width:720px;list-style:disc;padding-left:20px">
			<li><?php echo wp_kses_post( __( '<strong>Block editor:</strong> add the <strong>HIPAA Form</strong> block and choose the form.', 'hipform' ) ); ?></li>
			<li><?php echo wp_kses_post( __( '<strong>Elementor:</strong> drag the <strong>HIPAA Form</strong> widget onto the page. <strong>WPBakery:</strong> add the <strong>HIPAA Form</strong> element.', 'hipform' ) ); ?></li>
			<li><?php echo wp_kses_post( __( '<strong>Anywhere else</strong> (Divi, widgets, classic editor): paste the shortcode, for example <code>[hipaaform id="your-form-id"]</code>, in a Shortcode block or text module.', 'hipform' ) ); ?></li>
		</ul>
		<p style="max-width:720px"><a href="<?php echo esc_url( hipaaform_host() . '/help/wordpress' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'WordPress guide', 'hipform' ); ?></a></p>

		<h2><?php esc_html_e( 'Settings', 'hipform' ); ?></h2>
		<form method="post" action="options.php">
			<?php settings_fields( 'hipaaform' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Cookie banners', 'hipform' ); ?></th>
					<td>
						<label><input type="checkbox" name="hipaaform_consent_exempt" value="1" <?php checked( hipaaform_consent_exempt() ); ?>> <?php esc_html_e( 'Treat the form’s script as essential', 'hipform' ); ?></label>
						<p class="description" style="max-width:640px"><?php esc_html_e( 'Lets the form load before a visitor answers your cookie banner (Cookiebot and Complianz are set up automatically; for others, allow embed.js in the banner’s settings). The script sets no cookies; it keeps the campaign that brought the visitor (UTM parameters) in their browser so the practice can see which ads work. Whether that needs consent is your decision under your privacy policy.', 'hipform' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="hipaaform_host"><?php esc_html_e( 'hipaaform.ai address', 'hipform' ); ?></label></th>
					<td>
						<?php if ( hipaaform_host_locked() ) : ?>
							<code><?php echo esc_html( hipaaform_host() ); ?></code>
							<p class="description">
								<?php
								echo esc_html(
									defined( 'HIPAAFORM_HOST' )
										? __( 'Set by HIPAAFORM_HOST in wp-config.php.', 'hipform' )
										: __( 'Forms load their script from this address, so only an administrator who may add scripts to the site (on a multisite network, a network administrator) can change it.', 'hipform' )
								);
								?>
							</p>
						<?php else : ?>
							<input name="hipaaform_host" id="hipaaform_host" type="url" class="regular-text code" value="<?php echo esc_attr( hipaaform_host() ); ?>">
							<p class="description"><?php esc_html_e( 'Only change this if hipaaform.ai support asks you to. Changing it disconnects this site.', 'hipform' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Conversion tracking', 'hipform' ); ?></h2>
		<p style="max-width:720px"><?php echo wp_kses_post( __( 'UTM parameters and ad-click IDs on the page are captured with each submission automatically. When a form is submitted, the page receives a <code>hipaaform:submit</code> event and a <code>hipaaform_submit</code> dataLayer event (for Google Tag Manager). Neither contains any answers.', 'hipform' ) ); ?></p>
	</div>
	<?php
}
