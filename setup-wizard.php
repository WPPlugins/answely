<?php
/**
 * Setup assistant (Settings → Answely → Setup assistant).
 *
 * Five steps: welcome, site key and connection check, where and when Answely
 * loads (privacy), optional content sync, first test question. Every step is
 * saved through admin-ajax.php with the same validation as the settings page,
 * so the assistant can be left at any point and opened again later.
 *
 * @package Answely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Address of the setup assistant.
 *
 * @return string
 */
function answely_setup_url() {
	return admin_url( 'options-general.php?page=answely-setup' );
}

/**
 * Registers the assistant as a page under Settings without its own menu entry.
 */
function answely_setup_menu() {
	add_options_page( __( 'Answely setup', 'answely' ), __( 'Answely setup', 'answely' ), 'manage_options', 'answely-setup', 'answely_wizard_page' );
}
add_action( 'admin_menu', 'answely_setup_menu' );

/**
 * Removes the menu entry of the assistant again; Settings → Answely stays highlighted.
 */
function answely_setup_menu_hide() {
	remove_submenu_page( 'options-general.php', 'answely-setup' );
}
add_action( 'admin_head', 'answely_setup_menu_hide' );

/**
 * Highlights Settings → Answely while the assistant is open.
 *
 * @param string|null $file Submenu file.
 * @return string|null
 */
function answely_setup_submenu_file( $file ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen && 'settings_page_answely-setup' === $screen->id ? 'answely' : $file;
}
add_filter( 'submenu_file', 'answely_setup_submenu_file' );

/**
 * After a single activation without a site key, opens the assistant once for
 * the administrator who activated the plugin (not on bulk or network
 * activation, not for AJAX, cron or WP-CLI).
 */
function answely_setup_redirect() {
	$user = get_transient( 'answely_setup_redirect' );
	if ( false === $user || wp_doing_ajax() || wp_doing_cron() || is_network_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	delete_transient( 'answely_setup_redirect' );
	if ( (int) $user !== get_current_user_id() || ! current_user_can( 'manage_options' ) || filter_has_var( INPUT_GET, 'activate-multi' ) || '' !== answely_einstellungen()['key'] ) {
		return;
	}
	wp_safe_redirect( answely_setup_url() );
	exit;
}
add_action( 'admin_init', 'answely_setup_redirect' );

/**
 * Notice on the dashboard and the plugin list while no site key is saved.
 * Disappears by itself once the site is connected; "Dismiss" hides it for the user.
 */
function answely_setup_notice() {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( 'manage_options' )
		|| '' !== answely_einstellungen()['key'] || get_user_meta( get_current_user_id(), 'answely_setup_notice_off', true ) ) {
		return;
	}
	$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=answely_setup_notice_off' ), 'answely_setup_notice_off' );
	echo '<div class="notice notice-info answely-setup-notice"><p><strong>' . esc_html__( 'Answely is almost ready.', 'answely' ) . '</strong> '
		. esc_html__( 'Connect your site in a few minutes to show AI answers with sources above your search results.', 'answely' ) . '</p>'
		. '<p><a class="button button-primary" href="' . esc_url( answely_setup_url() ) . '">' . esc_html__( 'Start the setup assistant', 'answely' ) . '</a> '
		. '<a class="button-link" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'answely' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'answely_setup_notice' );

/**
 * Hides the setup notice for the current user (admin-post.php?action=answely_setup_notice_off).
 */
function answely_setup_notice_off() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'answely' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'answely_setup_notice_off' );
	update_user_meta( get_current_user_id(), 'answely_setup_notice_off', 1 );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
	exit;
}
add_action( 'admin_post_answely_setup_notice_off', 'answely_setup_notice_off' );

/**
 * Card on the Connection tab while no site key is saved.
 */
function answely_setup_hero() {
	echo '<div class="answely-card answely-hero"><span class="answely-hero__icon dashicons dashicons-format-chat" aria-hidden="true"></span><div class="answely-hero__body">';
	echo '<h2>' . esc_html__( 'Set up Answely', 'answely' ) . '</h2>';
	echo '<p>' . esc_html__( 'The setup assistant connects your site in a few minutes: site key, where Answely loads, privacy and an optional content sync. You can change everything here later.', 'answely' ) . '</p>';
	echo '<p class="answely-actions"><a class="button button-primary button-hero" href="' . esc_url( answely_setup_url() ) . '">' . esc_html__( 'Start the setup assistant', 'answely' ) . '</a> <a href="#answely-key">' . esc_html__( 'or enter the site key below', 'answely' ) . '</a></p>';
	echo '</div></div>';
}

/**
 * Consent tools active on this site, from the folder names of active plugins.
 *
 * @return string[] Product names.
 */
function answely_detect_consent_tools() {
	$known  = array(
		'complianz-gdpr'              => 'Complianz',
		'complianz-gdpr-premium'      => 'Complianz',
		'cookie-law-info'             => 'CookieYes',
		'cookiebot'                   => 'Cookiebot',
		'borlabs-cookie'              => 'Borlabs Cookie',
		'real-cookie-banner'          => 'Real Cookie Banner',
		'real-cookie-banner-pro'      => 'Real Cookie Banner',
		'gdpr-cookie-compliance'      => 'GDPR Cookie Compliance',
		'cookie-notice'               => 'Cookie Notice & Compliance',
		'iubenda-cookie-law-solution' => 'iubenda',
		'uk-cookie-consent'           => 'Termly',
	);
	$active = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}
	$found = array();
	foreach ( $active as $file ) {
		$dir = is_string( $file ) ? strtok( $file, '/' ) : '';
		if ( is_string( $dir ) && isset( $known[ $dir ] ) ) {
			$found[] = $known[ $dir ];
		}
	}
	return array_values( array_unique( $found ) );
}

/**
 * Is a multilingual plugin active (Polylang, WPML, TranslatePress)?
 *
 * @return bool
 */
function answely_is_multilingual() {
	return defined( 'POLYLANG_VERSION' ) || defined( 'ICL_SITEPRESS_VERSION' ) || class_exists( 'TRP_Translate_Press' );
}

/**
 * Example questions for the last step.
 *
 * @return string[]
 */
function answely_wizard_examples() {
	if ( function_exists( 'wc_get_orders' ) ) {
		return array( __( 'How long does shipping take?', 'answely' ), __( 'Can I return an item?', 'answely' ), __( 'Which payment methods can I use?', 'answely' ) );
	}
	/* translators: %s: name of the website */
	$offer = sprintf( __( 'What does %s offer?', 'answely' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	return array( $offer, __( 'How can I get in touch?', 'answely' ) );
}

/**
 * Footer of a step: back link, optional extra and the main button.
 *
 * @param int    $step    Step number.
 * @param string $primary Label of the main button ('' = none).
 * @param string $extra   Optional HTML before the main button (links and buttons).
 * @param string $action  data-answely-wz value of the main button.
 */
function answely_wizard_foot( $step, $primary, $extra = '', $action = 'next' ) {
	echo '<div class="answely-wz__foot">';
	if ( $step > 1 ) {
		echo '<button type="button" class="button-link answely-wz__back" data-answely-wz="back"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>' . esc_html__( 'Back', 'answely' ) . '</button>';
	} else {
		echo '<a class="answely-wz__back" href="' . esc_url( admin_url( 'options-general.php?page=answely' ) ) . '">' . esc_html__( 'Not now', 'answely' ) . '</a>';
	}
	echo '<span class="answely-wz__foot-right">' . wp_kses_post( $extra );
	if ( '' !== $primary ) {
		echo '<button type="button" class="button button-primary button-hero" data-answely-wz="' . esc_attr( $action ) . '">' . esc_html( $primary ) . '<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>';
	}
	echo '</span></div>';
}

/**
 * The setup assistant.
 */
function answely_wizard_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$e        = answely_einstellungen();
	$service  = answely_service();
	$status   = get_option( 'answely_status', array() );
	$state    = is_array( $status ) && isset( $status['key'], $status['state'] ) && $status['key'] === $e['key'] ? $status['state'] : '';
	$host     = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$sync     = answely_sync_lies();
	$types    = answely_sync_types( $sync );
	$tools    = answely_detect_consent_tools();
	$wpc      = function_exists( 'wp_has_consent' );
	$steps    = array(
		1 => __( 'Welcome', 'answely' ),
		2 => __( 'Connect', 'answely' ),
		3 => __( 'Display & privacy', 'answely' ),
		4 => __( 'Content sync', 'answely' ),
		5 => __( 'Try it', 'answely' ),
	);
	$consent  = is_array( $status ) && ! empty( $status['consent'] ) && isset( $status['key'] ) && $status['key'] === $e['key'];
	$settings = admin_url( 'options-general.php?page=answely' );

	echo '<div class="wrap answely-wrap answely-wz-wrap">';
	echo '<h1 class="answely-wz__title"><span class="answely-wz__mark dashicons dashicons-format-chat" aria-hidden="true"></span>' . esc_html__( 'Answely setup', 'answely' ) . '</h1>';
	echo '<hr class="wp-header-end">';
	echo '<noscript><div class="notice notice-warning inline"><p>' . esc_html__( 'The setup assistant needs JavaScript.', 'answely' ) . ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Open the settings page instead', 'answely' ) . '</a></p></div></noscript>';

	echo '<div class="answely-wz" data-answely-wizard data-state="' . esc_attr( $state ) . '" data-key="' . esc_attr( $e['key'] ) . '" data-consent="' . ( $consent ? '1' : '0' ) . '" data-home="' . esc_url( home_url( '/' ) ) . '" hidden>';

	echo '<ol class="answely-wz__nav">';
	foreach ( $steps as $n => $label ) {
		echo '<li data-answely-nav="' . esc_attr( (string) $n ) . '"><button type="button" class="answely-wz__dot" data-answely-wz="go" data-step="' . esc_attr( (string) $n ) . '" disabled><span class="answely-wz__num" aria-hidden="true">' . esc_html( (string) $n ) . '</span><span class="answely-wz__label">' . esc_html( $label ) . '</span></button></li>';
	}
	echo '</ol>';
	echo '<div class="answely-wz__card">';

	// 1. Welcome.
	echo '<section class="answely-wz__step" data-answely-step="1" aria-labelledby="answely-wz-h1">';
	echo '<div class="answely-wz__hero"><div class="answely-wz__intro">';
	echo '<h2 id="answely-wz-h1" tabindex="-1">' . esc_html__( 'Answers for your site search in a few minutes', 'answely' ) . '</h2>';
	echo '<p class="answely-wz__lead">' . esc_html__( 'Answely shows a short answer with links to your own pages above your search results. This assistant connects your site and sets up where and when Answely loads.', 'answely' ) . '</p>';
	echo '<ul class="answely-wz__needs">';
	echo '<li><span class="dashicons dashicons-admin-users" aria-hidden="true"></span>' . esc_html__( 'An Answely account – the free plan is enough to start.', 'answely' ) . '</li>';
	/* translators: %s: domain of this site */
	echo '<li><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>' . esc_html( sprintf( __( 'A website for %s in your account, with the domain verified.', 'answely' ), $host ) ) . '</li>';
	echo '<li><span class="dashicons dashicons-clock" aria-hidden="true"></span>' . esc_html__( 'About three minutes. Every step can be changed later.', 'answely' ) . '</li>';
	echo '</ul></div>';
	echo '<div class="answely-wz__demo" aria-hidden="true"><div class="answely-wz__demo-search"><span class="dashicons dashicons-search"></span><span class="answely-wz__demo-q">' . esc_html__( 'How long does delivery take?', 'answely' ) . '</span></div>';
	echo '<div class="answely-wz__demo-answer"><span class="answely-wz__demo-tag">' . esc_html__( 'Answer', 'answely' ) . '</span><p>' . esc_html__( 'Orders placed before 2 pm leave the warehouse the same day; delivery takes 1–3 working days.', 'answely' ) . '<sup>1</sup></p>';
	echo '<span class="answely-wz__demo-src"><span class="dashicons dashicons-media-document"></span>' . esc_html__( 'Shipping and delivery', 'answely' ) . '</span></div>';
	echo '<div class="answely-wz__demo-results"><span></span><span></span><span></span></div></div>';
	echo '</div>';
	$extra = '<a class="button button-hero answely-wz__ext" href="' . esc_url( $service['app'] . '/register' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Create a free account', 'answely' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'answely' ) . '</span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>';
	answely_wizard_foot( 1, __( 'Start', 'answely' ), $extra );
	echo '</section>';

	// 2. Connect.
	echo '<section class="answely-wz__step" data-answely-step="2" aria-labelledby="answely-wz-h2">';
	echo '<h2 id="answely-wz-h2" tabindex="-1">' . esc_html__( 'Connect your website', 'answely' ) . '</h2>';
	echo '<p class="answely-wz__lead">' . esc_html__( 'Copy the site key from your Answely account and paste it here. You can also paste the whole embed code; the key is taken from it.', 'answely' ) . '</p>';
	echo '<label class="answely-wz__label-strong" for="answely-wz-key">' . esc_html__( 'Site key', 'answely' ) . '</label>';
	echo '<div class="answely-inline"><input type="text" id="answely-wz-key" class="regular-text code answely-wz__key" value="' . esc_attr( $e['key'] ) . '" maxlength="2000" autocomplete="off" spellcheck="false" data-answely-key aria-describedby="answely-wz-key-hint">';
	echo '<button type="button" class="button button-primary" data-answely-wz="key" aria-controls="answely-wz-key-out"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span>' . esc_html__( 'Connect and check', 'answely' ) . '</button></div>';
	echo '<p class="answely-key-hint" id="answely-wz-key-hint" aria-live="polite" hidden></p>';
	echo '<div id="answely-wz-key-out" class="answely-result" role="status" hidden></div>';
	echo '<details class="answely-wz__where"><summary>' . esc_html__( 'Where do I find the site key?', 'answely' ) . '</summary><ol>';
	echo '<li>' . esc_html__( 'Sign in to your Answely account.', 'answely' ) . '</li>';
	/* translators: %s: domain of this site */
	echo '<li>' . esc_html( sprintf( __( 'Open Websites and choose the website for %s. If it is missing, add it and verify the domain.', 'answely' ), $host ) ) . '</li>';
	echo '<li>' . esc_html__( 'Open the tab Embed and copy the site key (or the embed code).', 'answely' ) . '</li>';
	echo '</ol><p><a class="button" href="' . esc_url( $service['app'] . '/login' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open Answely account', 'answely' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'answely' ) . '</span><span class="dashicons dashicons-external" aria-hidden="true"></span></a></p></details>';
	answely_wizard_foot( 2, __( 'Continue', 'answely' ) );
	echo '</section>';

	// 3. Display & privacy.
	echo '<section class="answely-wz__step" data-answely-step="3" aria-labelledby="answely-wz-h3">';
	echo '<h2 id="answely-wz-h3" tabindex="-1">' . esc_html__( 'Where and when Answely loads', 'answely' ) . '</h2>';
	echo '<fieldset class="answely-wz__choices"><legend class="screen-reader-text">' . esc_html__( 'Load Answely', 'answely' ) . '</legend>';
	$choices = array(
		'everywhere' => array( 'admin-site', __( 'On every page', 'answely' ), __( 'Answers appear while visitors type in any search field.', 'answely' ), __( 'Recommended', 'answely' ) ),
		'search'     => array( 'search', __( 'Only where it is needed', 'answely' ), __( 'On search results and on pages with the Answely answer field.', 'answely' ), '' ),
	);
	foreach ( $choices as $value => $c ) {
		echo '<label class="answely-wz__choice"><input type="radio" name="answely-wz-load" value="' . esc_attr( $value ) . '"' . checked( $value, $e['load'], false ) . '>';
		echo '<span class="answely-wz__choice-body"><span class="dashicons dashicons-' . esc_attr( $c[0] ) . '" aria-hidden="true"></span><strong>' . esc_html( $c[1] ) . '</strong>';
		if ( '' !== $c[3] ) {
			echo '<span class="answely-wz__tag">' . esc_html( $c[3] ) . '</span>';
		}
		echo '<span class="answely-wz__choice-text">' . esc_html( $c[2] ) . '</span></span></label>';
	}
	echo '</fieldset>';

	echo '<h3>' . esc_html__( 'Privacy', 'answely' ) . '</h3>';
	echo '<p class="answely-wz__detected"><span class="dashicons dashicons-shield" aria-hidden="true"></span>';
	if ( $tools || $wpc ) {
		$names = $tools;
		if ( $wpc ) {
			$names[] = 'WP Consent API';
		}
		/* translators: %s: list of plugin names */
		echo esc_html( sprintf( __( 'Detected on this site: %s', 'answely' ), implode( ', ', $names ) ) );
	} else {
		echo esc_html__( 'No consent tool detected on this site.', 'answely' );
	}
	echo '</p>';
	echo '<label class="answely-wz__switch"><input type="checkbox" id="answely-wz-wait"' . checked( $e['zustimmung'], true, false ) . '><span class="answely-wz__switch-ui" aria-hidden="true"></span><span><strong>' . esc_html__( 'Wait for visitor consent', 'answely' ) . '</strong><span class="answely-wz__switch-text">' . esc_html__( 'Before consent the script fetches neither its configuration nor any answer. Recommended if you ask visitors for consent to external services.', 'answely' ) . '</span></span></label>';
	echo '<p class="answely-wz__consent-note" hidden><span class="dashicons dashicons-info" aria-hidden="true"></span>' . esc_html__( 'Your Answely account requires consent before answers, so this is switched on.', 'answely' ) . '</p>';
	if ( $wpc ) {
		echo '<div class="answely-wz__row"><label class="answely-wz__switch"><input type="checkbox" id="answely-wz-wpc"' . checked( $e['wp_consent'], true, false ) . '><span class="answely-wz__switch-ui" aria-hidden="true"></span><span><strong>' . esc_html__( 'Take consent from the WP Consent API', 'answely' ) . '</strong><span class="answely-wz__switch-text">' . esc_html__( 'Your consent tool passes the decision of the visitor to Answely.', 'answely' ) . '</span></span></label>';
		echo '<label class="answely-wz__inline-label" for="answely-wz-category">' . esc_html__( 'Consent category', 'answely' ) . '</label><select id="answely-wz-category">';
		foreach ( answely_consent_categories() as $code => $label ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $code, $e['consent_category'], false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></div>';
	} elseif ( $tools ) {
		echo '<p class="answely-wz__hint"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>' . esc_html__( 'Many consent tools pass their decision through the free WP Consent API plugin. Install it, or connect your tool with the code shown under Settings → Answely → Display & privacy.', 'answely' ) . ' <a href="' . esc_url( admin_url( 'plugin-install.php?s=wp-consent-api&tab=search&type=term' ) ) . '">' . esc_html__( 'Find the WP Consent API plugin', 'answely' ) . '</a></p>';
	}

	echo '<h3><label for="answely-wz-locale">' . esc_html__( 'Answer language', 'answely' ) . '</label></h3>';
	echo '<select id="answely-wz-locale">';
	foreach ( answely_languages() as $code => $label ) {
		echo '<option value="' . esc_attr( $code ) . '"' . selected( $code, $e['locale'], false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
	echo '<p class="description">' . esc_html(
		answely_is_multilingual()
			? __( 'A multilingual plugin is active: keep "Automatic", so that every page is answered in its own language.', 'answely' )
			: __( 'Automatic follows the language of each page. Answely answers in the language of the question where it can.', 'answely' )
	) . '</p>';
	echo '<div id="answely-wz-display-out" class="answely-result" role="status" hidden></div>';
	answely_wizard_foot( 3, __( 'Save and continue', 'answely' ), '', 'display' );
	echo '</section>';

	// 4. Content sync.
	echo '<section class="answely-wz__step" data-answely-step="4" aria-labelledby="answely-wz-h4">';
	echo '<h2 id="answely-wz-h4" tabindex="-1">' . esc_html__( 'Keep the index up to date', 'answely' ) . ' <span class="answely-wz__optional">' . esc_html__( 'optional', 'answely' ) . '</span></h2>';
	echo '<p class="answely-wz__lead">' . esc_html__( 'Answely finds your public pages by itself. With content sync, this site also sends new, changed and removed content right away, including content the crawler cannot read. Requires the Pro plan or higher.', 'answely' ) . '</p>';
	echo '<label class="answely-wz__switch"><input type="checkbox" id="answely-wz-sync"' . checked( ! empty( $sync['an'] ), true, false ) . ' aria-controls="answely-wz-sync-fields"><span class="answely-wz__switch-ui" aria-hidden="true"></span><span><strong>' . esc_html__( 'Send public content to Answely', 'answely' ) . '</strong><span class="answely-wz__switch-text">' . esc_html__( 'Only published, public content: no drafts, no private or password-protected content, nothing marked as noindex.', 'answely' ) . '</span></span></label>';
	echo '<div class="answely-wz__sync-fields" id="answely-wz-sync-fields">';
	echo '<fieldset class="answely-wz__types"><legend>' . esc_html__( 'Content types', 'answely' ) . '</legend>';
	foreach ( answely_sync_available_types() as $name => $label ) {
		echo '<label class="answely-wz__pill"><input type="checkbox" name="answely-wz-types" value="' . esc_attr( $name ) . '"' . checked( in_array( $name, $types, true ), true, false ) . '><span>' . esc_html( $label ) . '</span></label>';
	}
	echo '</fieldset>';
	if ( answely_sync_token_constant() ) {
		echo '<p class="description">' . esc_html__( 'Push token: set in wp-config.php (ANSWELY_PUSH_TOKEN).', 'answely' ) . '</p>';
	} else {
		$saved = answely_sync_token();
		echo '<label class="answely-wz__label-strong" for="answely-wz-token">' . esc_html__( 'Push token', 'answely' ) . '</label>';
		echo '<input type="password" id="answely-wz-token" class="regular-text code" autocomplete="new-password" spellcheck="false" placeholder="' . esc_attr( $saved ? __( 'Saved – enter a new token to replace it', 'answely' ) : '' ) . '">';
		echo '<p class="description">' . esc_html__( 'Create the token in your Answely account under Website → Index; Answely shows it only once. It is stored in the WordPress database and never shown again.', 'answely' ) . '</p>';
	}
	echo '</div>';
	echo '<div id="answely-wz-sync-out" class="answely-result" role="status" hidden></div>';
	$skip = '<button type="button" class="button button-hero" data-answely-wz="skip">' . esc_html__( 'Skip', 'answely' ) . '</button>';
	answely_wizard_foot( 4, __( 'Save and continue', 'answely' ), $skip, 'sync' );
	echo '</section>';

	// 5. Try it.
	echo '<section class="answely-wz__step" data-answely-step="5" aria-labelledby="answely-wz-h5">';
	echo '<h2 id="answely-wz-h5" tabindex="-1">' . esc_html__( 'Ask your first question', 'answely' ) . '</h2>';
	echo '<p class="answely-wz__lead">' . esc_html__( 'Ask the way a visitor would. The answer comes from the pages Answely has indexed for your domain; a generated answer counts towards your monthly quota.', 'answely' ) . '</p>';
	echo '<div class="answely-inline"><label class="screen-reader-text" for="answely-test-q">' . esc_html__( 'Test question', 'answely' ) . '</label>';
	echo '<input type="text" id="answely-test-q" class="regular-text" maxlength="300" placeholder="' . esc_attr__( 'For example: How long does shipping take?', 'answely' ) . '">';
	echo '<button type="button" class="button button-primary" data-answely-action="test" aria-controls="answely-test-out"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span>' . esc_html__( 'Ask', 'answely' ) . '</button></div>';
	echo '<div class="answely-recent answely-wz__examples"><span class="answely-recent__label">' . esc_html__( 'Examples:', 'answely' ) . '</span>';
	foreach ( answely_wizard_examples() as $q ) {
		echo '<button type="button" class="answely-chip" data-answely-example="' . esc_attr( $q ) . '">' . esc_html( $q ) . '</button>';
	}
	echo '</div>';
	echo '<div id="answely-recent" class="answely-recent" hidden><span class="answely-recent__label">' . esc_html__( 'Asked on this page:', 'answely' ) . '</span></div>';
	echo '<div id="answely-test-out" class="answely-result" role="status" aria-live="polite" hidden></div>';

	echo '<h3>' . esc_html__( 'Next steps', 'answely' ) . '</h3><div class="answely-wz__next">';
	echo '<div class="answely-wz__tile"><span class="dashicons dashicons-search" aria-hidden="true"></span><strong>' . esc_html__( 'See it on your site', 'answely' ) . '</strong><span>' . esc_html__( 'Opens your search results page with the last question.', 'answely' ) . '</span>';
	$examples = answely_wizard_examples();
	echo '<a class="button" data-answely-live href="' . esc_url( add_query_arg( 's', rawurlencode( $examples[0] ), home_url( '/' ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open search results', 'answely' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'answely' ) . '</span><span class="dashicons dashicons-external" aria-hidden="true"></span></a></div>';
	echo '<div class="answely-wz__tile"><span class="dashicons dashicons-welcome-add-page" aria-hidden="true"></span><strong>' . esc_html__( 'Add an answer field', 'answely' ) . '</strong><span>' . esc_html__( 'Creates a draft page with the Answely answer field, ready to edit and publish.', 'answely' ) . '</span>';
	echo '<button type="button" class="button" data-answely-wz="page" aria-controls="answely-wz-page-out">' . esc_html__( 'Create draft page', 'answely' ) . '</button><div id="answely-wz-page-out" class="answely-result" role="status" hidden></div></div>';
	echo '<div class="answely-wz__tile"><span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span><strong>' . esc_html__( 'Design the box', 'answely' ) . '</strong><span>' . esc_html__( 'Colors, texts and position are set in your Answely account, with a preview.', 'answely' ) . '</span>';
	echo '<a class="button" href="' . esc_url( $service['app'] . '/login' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open Answely account', 'answely' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'answely' ) . '</span><span class="dashicons dashicons-external" aria-hidden="true"></span></a></div>';
	echo '</div>';
	echo '<div id="answely-wz-done-out" class="answely-result" role="status" hidden></div>';
	answely_wizard_foot( 5, __( 'Finish setup', 'answely' ), '', 'done' );
	echo '</section>';

	echo '</div></div></div>';
}

/**
 * Languages offered for answers.
 *
 * @return array<string,string>
 */
function answely_languages() {
	return array(
		''   => __( 'Automatic (language of the page)', 'answely' ),
		'de' => 'Deutsch (de)',
		'en' => 'English (en)',
		'es' => 'Español (es)',
		'fr' => 'Français (fr)',
		'it' => 'Italiano (it)',
		'nl' => 'Nederlands (nl)',
		'pl' => 'Polski (pl)',
		'ru' => 'Русский (ru)',
		'uk' => 'Українська (uk)',
	);
}

/**
 * Texts of the setup assistant for setup-wizard.js.
 *
 * @param string $hook Current admin page.
 */
function answely_wizard_assets( $hook ) {
	if ( 'settings_page_answely-setup' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'answely-wizard', plugins_url( 'setup-wizard.js', __FILE__ ), array( 'answely-admin' ), ANSWELY_VERSION, true );
	wp_add_inline_script(
		'answely-wizard',
		'window.answelyWizard = ' . wp_json_encode(
			array(
				'needKey'   => __( 'Enter the site key first.', 'answely' ),
				'connected' => __( 'Connected – continue with the next step.', 'answely' ),
				'saved'     => __( 'Saved.', 'answely' ),
				/* translators: %d: number of the step */
				'stepOf'    => __( 'Step %d of 5', 'answely' ),
				'openEdit'  => __( 'Open in the editor', 'answely' ),
			)
		) . ';',
		'before'
	);
}
add_action( 'admin_enqueue_scripts', 'answely_wizard_assets', 20 );

/**
 * AJAX: save the site key from the assistant and check the connection.
 */
function answely_ajax_wizard_key() {
	check_ajax_referer( 'answely_admin', 'nonce' );
	answely_ajax_guard();
	// admin.js already takes the key out of a pasted embed code; here only the key or an attribute/URL form arrives.
	$raw = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
	$key = answely_key_from_input( $raw );
	if ( '' === $key ) {
		wp_send_json_success(
			array(
				'level'   => 'bad',
				'message' => '' === trim( $raw ) ? __( 'Enter the site key first.', 'answely' ) : __( 'This does not look like a site key. It has 8 to 64 letters, digits, hyphens or underscores. Copy it from the "Embed" tab of your website in your Answely account.', 'answely' ),
				'details' => array(),
			)
		);
	}
	update_option(
		ANSWELY_OPTION,
		array(
			'_tab' => 'connection',
			'key'  => $key,
		)
	);
	delete_transient( 'answely_autocheck_' . get_current_user_id() );
	$out            = answely_check_connection();
	$status         = get_option( 'answely_status', array() );
	$state          = is_array( $status ) && isset( $status['state'] ) ? (string) $status['state'] : '';
	$out['key']     = $key;
	$out['state']   = $state;
	$out['go']      = in_array( $state, array( 'ok', 'inactive' ), true );
	$out['consent'] = is_array( $status ) && ! empty( $status['consent'] );
	wp_send_json_success( $out );
}
add_action( 'wp_ajax_answely_wizard_key', 'answely_ajax_wizard_key' );

/**
 * AJAX: save where and when Answely loads.
 */
function answely_ajax_wizard_display() {
	check_ajax_referer( 'answely_admin', 'nonce' );
	answely_ajax_guard();
	$e        = answely_einstellungen();
	$load     = isset( $_POST['load'] ) && is_string( $_POST['load'] ) ? sanitize_key( wp_unslash( $_POST['load'] ) ) : '';
	$locale   = isset( $_POST['locale'] ) && is_string( $_POST['locale'] ) ? sanitize_key( wp_unslash( $_POST['locale'] ) ) : '';
	$category = isset( $_POST['category'] ) && is_string( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : '';
	update_option(
		ANSWELY_OPTION,
		array(
			'_tab'             => 'display',
			'load'             => $load,
			'locale'           => $locale,
			'zustimmung'       => isset( $_POST['wait'] ) && '1' === $_POST['wait'],
			'wp_consent'       => isset( $_POST['wpc'] ) ? '1' === $_POST['wpc'] : $e['wp_consent'],
			'consent_category' => '' !== $category ? $category : $e['consent_category'],
		)
	);
	wp_send_json_success(
		array(
			'level'   => 'ok',
			'message' => __( 'Saved.', 'answely' ),
			'details' => array(),
		)
	);
}
add_action( 'wp_ajax_answely_wizard_display', 'answely_ajax_wizard_display' );

/**
 * AJAX: switch the content sync on or off; with a token, check it at once.
 */
function answely_ajax_wizard_sync() {
	check_ajax_referer( 'answely_admin', 'nonce' );
	answely_ajax_guard();
	$on    = isset( $_POST['an'] ) && '1' === $_POST['an'];
	$types = isset( $_POST['types'] ) && is_string( $_POST['types'] ) ? array_filter( array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['types'] ) ) ) ) ) : array();
	$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

	if ( $on && ! $types ) {
		wp_send_json_success(
			array(
				'level'   => 'bad',
				'message' => __( 'Choose at least one content type.', 'answely' ),
				'details' => array(),
			)
		);
	}
	$s     = answely_sync_lies();
	$error = answely_sync_store(
		array(
			'an'    => $on,
			'types' => $on ? $types : answely_sync_types( $s ),
			'token' => $token,
		)
	);
	if ( 'token_format' === $error ) {
		wp_send_json_success(
			array(
				'level'   => 'bad',
				'message' => __( 'The push token has an invalid format and was not saved.', 'answely' ),
				'details' => array(),
			)
		);
	}
	if ( ! $on ) {
		wp_send_json_success(
			array(
				'level'   => 'ok',
				'message' => __( 'Content sync is off. Answely indexes your public pages by itself.', 'answely' ),
				'details' => array(),
				'go'      => true,
			)
		);
	}
	if ( ! answely_sync_token() ) {
		wp_send_json_success(
			array(
				'level'   => 'warn',
				'message' => __( 'Settings saved. Synchronization starts as soon as a push token is set.', 'answely' ),
				'details' => array(),
			)
		);
	}
	$out = answely_sync_index_status();
	if ( 'ok' === $out['level'] ) {
		$out['message'] = __( 'Content sync is on. Content is being sent in the background.', 'answely' );
		$out['go']      = true;
	}
	wp_send_json_success( $out );
}
add_action( 'wp_ajax_answely_wizard_sync', 'answely_ajax_wizard_sync' );

/**
 * AJAX: create (once) a draft page with the answer field.
 */
function answely_ajax_wizard_page() {
	check_ajax_referer( 'answely_admin', 'nonce' );
	answely_ajax_guard();
	if ( ! current_user_can( 'edit_pages' ) ) {
		wp_send_json_success(
			array(
				'level'   => 'bad',
				'message' => __( 'You are not allowed to do this.', 'answely' ),
				'details' => array(),
			)
		);
	}
	$setup = get_option( 'answely_setup', array() );
	$setup = is_array( $setup ) ? $setup : array();
	$id    = isset( $setup['page'] ) ? (int) $setup['page'] : 0;
	$page  = $id ? get_post( $id ) : null;
	if ( ! $page || 'page' !== $page->post_type || 'trash' === $page->post_status ) {
		$content = '<!-- wp:paragraph --><p>' . esc_html__( 'Ask a question about our website. The answer links to the pages it is based on.', 'answely' ) . '</p><!-- /wp:paragraph -->'
			. "\n\n" . '<!-- wp:answely/ask /-->';
		$id      = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => __( 'Ask a question', 'answely' ),
				'post_content' => $content,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_send_json_success(
				array(
					'level'   => 'bad',
					'message' => __( 'The page could not be created.', 'answely' ),
					'details' => array(),
				)
			);
		}
		$setup['page'] = (int) $id;
		update_option( 'answely_setup', $setup, false );
		$message = __( 'Draft page created.', 'answely' );
	} else {
		$message = __( 'The draft page already exists.', 'answely' );
	}
	wp_send_json_success(
		array(
			'level'   => 'ok',
			'message' => $message,
			'details' => array(),
			'edit'    => (string) get_edit_post_link( (int) $id, 'raw' ),
		)
	);
}
add_action( 'wp_ajax_answely_wizard_page', 'answely_ajax_wizard_page' );

/**
 * AJAX: finish the assistant.
 */
function answely_ajax_wizard_done() {
	check_ajax_referer( 'answely_admin', 'nonce' );
	answely_ajax_guard();
	$setup         = get_option( 'answely_setup', array() );
	$setup         = is_array( $setup ) ? $setup : array();
	$setup['done'] = time();
	update_option( 'answely_setup', $setup, false );
	$e = answely_einstellungen();
	answely_flash( '' !== $e['key'] ? 'success' : 'warning', '' !== $e['key'] ? __( 'Answely is set up. Everything can be changed on this page.', 'answely' ) : __( 'Setup finished without a site key. Answely starts as soon as a site key is saved.', 'answely' ) );
	wp_send_json_success(
		array(
			'level'    => 'ok',
			'message'  => __( 'Saved.', 'answely' ),
			'details'  => array(),
			'redirect' => admin_url( 'options-general.php?page=answely#connection' ),
		)
	);
}
add_action( 'wp_ajax_answely_wizard_done', 'answely_ajax_wizard_done' );
