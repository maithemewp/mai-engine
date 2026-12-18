<?php
/**
 * Mai Engine.
 *
 * @package   BizBudding\MaiEngine
 * @link      https://bizbudding.com
 * @author    BizBudding
 * @copyright Copyright © 2020 BizBudding
 * @license   GPL-2.0-or-later
 */

use Kirki\Util\Helper;

// Prevent direct file access.
defined( 'ABSPATH' ) || die;

add_filter( 'login_body_class', 'mai_login_body_class' );
/**
 * Adds login body class if dark background.
 *
 * @since 2.14.0
 *
 * @param array $classes The existing classes.
 *
 * @return array
 */
function mai_login_body_class( $classes ) {
	$colors = mai_get_colors();

	if ( mai_is_light_color( $colors['header'] ) ) {
		return $classes;
	}

	$classes[] = 'has-dark-background';

	// Add logo invert class.
	if ( mai_get_option( 'logo-invert', false ) ) {
		$classes[] = 'has-logo-invert';
	}

	return $classes;
}

add_action( 'login_head', 'mai_login_css', 99 );
/**
 * Adds inline theme styles.
 *
 * @since 0.1.0
 *
 * @return void
 */
function mai_login_css() {
	if ( class_exists( 'Kirki\Module\CSS' ) ) {
		$css = new \Kirki\Module\CSS();
		$css->print_styles_inline();
	}

	$logo_id           = mai_get_logo_id();
	$header_background = mai_get_color_value( 'header' );
	?>
	<style>
		body.login {
			--system-font-family: -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;
			--body-font-family: var(--system-font-family);
			--heading-font-family: var(--system-font-family);
			color: var(--site-header-color, var(--color-body));
			background: <?php echo $header_background; ?>;
		}
		body.login.has-dark-background {
			color: var(--color-white);
		}
		body.login.has-dark-background a:not(form a),
		body.login.has-dark-background .mai-login-logo a,
		body.login.has-dark-background #nav a,
		body.login.has-dark-background #backtoblog a {
			color: var(--color-white);
		}
		body.login.has-dark-background.has-logo-invert .mai-login-logo {
			--image-filter: brightness(0) invert(1);
		}
		body.login #login {
			margin: 16vh auto 36px !important;
			padding: 1vw 0 0;
		}
		.login .message,
		.login .success,
		.login #login_error {
			color: var(--color-body-on-light, var(--color-body)); /* WP renders these as light notice boxes; force dark text on dark-themed sites, else use --color-body. */
		}
		.login .message a,
		.login .success a,
		.login #login_error a {
			color: var(--color-link);
		}
		body.login.wp-core-ui .button {
			/* WordPress-sized text so buttons fit the 320px login card. Colors, radius and weight still follow the theme. */
			--button-font-size: 13px;
			--button-letter-spacing: normal;
			--button-text-transform: none;
			font-size: 13px;
			font-family: var(--system-font-family);
			letter-spacing: normal;
			text-transform: none;
			/* Every login button, not only ones in p.submit. Core's taller line height assumes no vertical padding. */
			line-height: var(--line-height-sm);
			color: var(--button-color);
			background: var(--button-background, var(--color-primary));
			padding: 10px 16px;
			border: var(--button-border, 0);
			border-radius: var(--button-border-radius, var(--border-radius));
			--button-transform: none;
			--button-transform-hover: none;

		}
		body.login.wp-core-ui .button:hover,
		body.login.wp-core-ui .button:focus-visible {
			color: var(--button-color-hover, var(--button-color));
			background: var(--button-background-hover, var(--color-primary-dark, var(--button-background, var(--color-primary))));
			border: var(--button-border-hover, var(--button-border, 0));
			box-shadow: var(--button-box-shadow-hover, var(--button-box-shadow, none));
		}
		body.login.wp-core-ui .button:not(.button-primary),
		body.login.wp-core-ui .button-secondary {
			--button-color: var(--button-secondary-color);
			--button-color-hover: var(--button-secondary-color-hover, var(--button-secondary-color));
			--button-background: var(--button-secondary-background, var(--color-secondary));
			--button-background-hover: var(--button-secondary-background-hover, var(--color-secondary-dark, var(--color-secondary)));
		}
		<?php
		// Only near-white primaries disappear on the white card. Light but visible colors, such as yellow, keep their own color.
		$near_white = class_exists( 'ariColor' ) && ariColor::newColor( mai_get_color_value( 'primary' ) )->luminance >= 240;

		if ( $near_white ) :
		?>
		/* The primary color is too close to white to show on the white form card, so primary buttons use the card's dark text color instead. */
		body.login.wp-core-ui form .button-primary {
			--button-color: var(--color-white);
			--button-color-hover: var(--color-white);
			--button-background: var(--color-body-on-light, var(--color-body));
			--button-background-hover: var(--color-heading-on-light, var(--color-heading));
		}
		<?php endif; ?>
		body.login form {
			padding: var(--spacing-lg);
			/* The form is a forced-white card. The -on-light tokens keep its text dark on
			   dark-themed sites; on light sites they're unset and fall back to --color-body/heading. */
			color: var(--color-body-on-light, var(--color-body));
			--heading-color: var(--color-heading-on-light, var(--color-heading));
			background: var(--color-white);
			border: var(--border);
			border-radius: var(--border-radius);
			box-shadow: var(--shadow);
		}
		body.login.has-dark-background form {
			border: 0;
		}
		body.login input[type="text"],
		body.login input[type="password"],
		body.login input[type="color"],
		body.login input[type="date"],
		body.login input[type="datetime"],
		body.login input[type="datetime-local"],
		body.login input[type="email"],
		body.login input[type="month"],
		body.login input[type="number"],
		body.login input[type="search"],
		body.login input[type="tel"],
		body.login input[type="time"],
		body.login input[type="url"],
		body.login input[type="week"],
		body.login textarea {
			padding: 16px;
			background: var(--input-background-color, var(--color-white));
		}
		body.login input[type="text"],
		body.login input[type="password"],
		body.login input[type="color"],
		body.login input[type="date"],
		body.login input[type="datetime"],
		body.login input[type="datetime-local"],
		body.login input[type="email"],
		body.login input[type="month"],
		body.login input[type="number"],
		body.login input[type="search"],
		body.login input[type="tel"],
		body.login input[type="time"],
		body.login input[type="url"],
		body.login input[type="week"],
		body.login select,
		body.login textarea {
			line-height: var(--input-line-height, 1);
			font-size: 18px;
			color: var(--input-color, var(--color-body-on-light, var(--color-body)));
			border: var(--input-border, 1px solid rgba(0,0,0,.1));
			border-radius: var(--input-border-radius, var(--border-radius));
		}
		body.login input[type="color"]:focus-visible,
		body.login input[type="date"]:focus-visible,
		body.login input[type="datetime-local"]:focus-visible,
		body.login input[type="datetime"]:focus-visible,
		body.login input[type="email"]:focus-visible,
		body.login input[type="month"]:focus-visible,
		body.login input[type="number"]:focus-visible,
		body.login input[type="password"]:focus-visible,
		body.login input[type="search"]:focus-visible,
		body.login input[type="tel"]:focus-visible,
		body.login input[type="text"]:focus-visible,
		body.login input[type="time"]:focus-visible,
		body.login input[type="url"]:focus-visible,
		body.login input[type="week"]:focus-visible,
		body.login inputinput:not([type]):focus-visible,
		body.login inputoptgroup:focus-visible,
		body.login inputselect:focus-visible,
		body.login inputtextarea:focus-visible {
			border-color: var(--input-border-color-focus, var(--color-link));
			box-shadow: none;
			outline: none;
		}
		body.login.wp-core-ui .button.wp-hide-pw,
		body.login.wp-core-ui .button.wp-hide-pw:hover,
		body.login.wp-core-ui .button.wp-hide-pw:focus-visible,
		body.login.wp-core-ui .button.wp-hide-pw:active {
			--button-color: var(--color-primary);
			--button-color-hover: var(--color-primary-dark);
			--button-background: transparent;
			--button-background-hover: transparent;
			--button-border: 0;
			--button-border-hover: 0;
			--button-box-shadow: none;
			--button-box-shadow-hover: none;
			--button-transform-hover: 0;
			top: 8px;
			padding: 0;
		}
		body.login #login form p.submit {
			max-width: 50%;
		}
		body.login #login form p.forgetmenot {
			float: left;
			display: flex;
			align-items: center;
			margin-top: 18px;
		}
		body.login #login form p.forgetmenot #rememberme,
		body.login #login form p.forgetmenot label {
			margin-block: auto;
		}
		body.login #login form p.forgetmenot label {
			white-space: nowrap;
		}
		body.login #login form p.forgetmenot #rememberme {
			margin-right: 8px;
		}
		body.login #login form p.submit {
			float: right;
		}
		/* Lines the button up with Remember Me. Other screens, such as two-factor codes, keep their buttons level. */
		body.login #login form p.forgetmenot + p.submit {
			margin-top: 8px;
		}
		body.login #login form p.forgetmenot {
			font-size: var(--font-size-sm);
			line-height: var(--line-height-sm);
		}
		body.login #login form p.submit.reset-pass-submit {
			float: none;
			display: flex;
			flex-flow: row wrap;
			justify-content: space-between;
			gap: 6px;
			max-width: 100%;
		}
		body.login #login form p.submit.reset-pass-submit button,
		body.login #login form p.submit.reset-pass-submit input {
			padding: 6px 10px;
		}
		<?php
		$width_px = '100%';
		$logo_id  = mai_get_logo_id();

		if ( $logo_id ) {
			$widths   = mai_get_option( 'logo-width', [] );
			$width_px = isset( $widths['desktop'] ) && ! empty( $widths['desktop'] ) ? mai_get_unit_value( $widths['desktop'] ) : '180px';
		}
		?>
		.login h1,
		.login h1 a {
			background: none !important;
			position: absolute !important;
			clip: rect(0, 0, 0, 0) !important;
			height: 1px !important;
			width: 1px !important;
			padding: 0 !important;
			margin: 0 !important;
			border: 0 !important;
			overflow: hidden !important;
		}
		.login .mai-login-logo {
			text-align: center;
		}
		.login .mai-login-logo a {
			display: block;
			max-width: <?php echo $width_px; ?>;
			margin: auto;
			color: var(--color-heading);
			text-decoration: none;
		}
		.login .mai-login-logo a:hover,
		.login .mai-login-logo a:focus-visible {
			color: var(--color-link);
		}
		.login .mai-login-logo img {
			display: block !important;
			height: auto !important;
			width: 100% !important;
			max-width: 100% !important;
			margin: 0 auto !important;
		}
		.login #login_error,
		.login .message {
			margin-top: 16px !important;
		}
		.login #nav,
		.login #backtoblog {
			text-align: center;
		}
		#language-switcher {
			display: flex;
			align-items: center;
		}
		#language-switcher label {
			display: grid;
			place-items: center;
			margin: 0 var(--spacing-sm) 0 0;
		}
		#language-switcher > select,
		#language-switcher > .button {
			min-height: 40px;
			font-size: 14px;
		}
		#language-switcher > .button {
			padding: 4px 12px;
		}
		@media screen and (max-width: 782px) {
			body.login input[type="radio"],
			body.login input[type="checkbox"] {
				height: 1.5625rem;
				width: 1.5625rem;
			}
		}
	</style>
	<?php
	// Add our own site title or inline logo.
	add_action(
		'login_message',
		function () use ( $logo_id ) {
			// From WP core.
			if ( is_multisite() ) {
				$login_header_url   = network_home_url();
				$login_header_title = get_network()->site_name;
			} else {
				$login_header_url   = __( 'https://wordpress.org/' );
				$login_header_title = __( 'Powered by WordPress' );
			}

			$html = $logo_id ? wp_get_attachment_image( $logo_id, 'medium' ) : get_bloginfo( 'name' );

			printf(
				'<h2 class="mai-login-logo"><a href="%s" title="%s" tabindex="-1">%s</a></h2>',
				esc_url( apply_filters( 'login_headerurl', $login_header_url ) ),
				esc_attr( apply_filters( 'login_headertitle', $login_header_title ) ),
				$html
			);
		}
	);
}

add_filter( 'login_headerurl', 'mai_login_link' );
/**
 * Change login logo url to home url.
 *
 * @since 0.1.0
 *
 * @return string
 */
function mai_login_link() {
	return home_url();
}
