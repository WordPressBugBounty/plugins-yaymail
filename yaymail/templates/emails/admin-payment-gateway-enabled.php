<?php

/**
 * Template for payment gateway enabled email.
 * @since 4.4.10
 */

use YayMail\Emails\AdminPaymentGatewayEnabled;

defined( 'ABSPATH' ) || exit;

$template = AdminPaymentGatewayEnabled::get_instance()->template;

if ( ! empty( $template ) ) {
    $content = $template->get_content( $args );
    yaymail_kses_post_e( $content );
}
