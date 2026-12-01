<?php

use Ilabs\BM_Woocommerce\Features;

defined( 'ABSPATH' ) || exit;

/**
 * @var string $vas_content
 * @var string $title
 * @var string $subtitle
 */



?>

<?php if ( ! empty( $title ) ) : ?>
	<?php
	blue_media()->locate_template( 'settings_section_header.php',
		[
			'title'    => $title,
			'subtitle' => $subtitle,
		] );
	?>
<?php endif; ?>


<div class="autopay-vas">
	<?php if ( ! empty( $vas_content ) ) : ?>
		<?php
		// Allow-list, never a denylist: this HTML comes from an external host, so a
		// compromised or MITM'd upstream must not be able to land an event attribute
		// (onerror=, onload=, ...) in an authenticated admin page. Mirrors the banner
		// path in settings_banner.php.
		echo wp_kses_post( $vas_content );
		?>
	<?php else : ?>
		<h4>
        <?php
        esc_html_e( 'Oops, something went wrong!',
				'platnosci-online-blue-media' )
		?>
                </h4>
		<p>
        <?php
        esc_html_e( "The list of services for Merchant couldn't be loaded. This may be a temporary problem. Try again in a while. If it still doesn't work,",
				'platnosci-online-blue-media' )
		?>
                <a target="_blank"
										href="https://developers.autopay.pl/kontakt?mtm_campaign=woocommerce_developers_formularz&mtm_source=woocommerce_backoffice&mtm_medium=hiperlink_load_error">
                                        <?php
                                        esc_html_e( 'let us know.',
											'platnosci-online-blue-media' )
										?>
                    </a></p>
	<?php endif ?>
</div>
