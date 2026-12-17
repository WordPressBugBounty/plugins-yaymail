<?php

namespace YayMail\Health\Checks;

use YayMail\Health\DefaultDesignsQuery;
use YayMail\Health\HealthCheck;

/**
 * The YayMail design is on, but WooCommerce itself does not send that email.
 */
class DisabledWooEmailCheck extends HealthCheck {

    public function get_id() {
        return 'disabled_woo_emails';
    }

    public function get_title() {
        return __( 'Off in WooCommerce', 'yaymail' );
    }

    public function is_applicable() {
        return function_exists( 'yaymail_is_wc_installed' ) && yaymail_is_wc_installed();
    }

    public function run() {
        $designs = DefaultDesignsQuery::get();
        $items   = [];

        foreach ( \WC_Emails::instance()->get_emails() as $wc_email ) {
            if ( empty( $wc_email->id ) || ! isset( $designs[ $wc_email->id ] ) ) {
                continue;
            }
            // Manual emails (e.g. invoice) are sent on demand, enabled or not.
            if ( 'active' !== $designs[ $wc_email->id ]['status'] || $wc_email->is_manual() || $wc_email->is_enabled() ) {
                continue;
            }
            $items[] = [
                'label'  => $wc_email->get_title(),
                'detail' => __( 'Turned off in WooCommerce settings', 'yaymail' ),
                'link'   => admin_url( 'admin.php?page=wc-settings&tab=email&section=' . strtolower( get_class( $wc_email ) ) ),
            ];
        }

        if ( empty( $items ) ) {
            return $this->good( __( 'Every email with a YayMail design is turned on in WooCommerce.', 'yaymail' ) );
        }

        return $this->result(
            self::STATUS_WARNING,
            __( 'These emails have a YayMail design, but WooCommerce does not send them. Turn them on in WooCommerce if customers should get them.', 'yaymail' ),
            $items
        );
    }
}
