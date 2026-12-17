<?php

namespace YayMail\Shortcodes;

use YayMail\Utils\SingletonTrait;
use YayMail\Abstracts\BaseShortcode;

/**
 * Shortcodes for WC core "Payment gateway enabled" email (WC 10.6).
 * Values come from the WC template args: gateway_title, gateway_settings_url, username, admin_email.
 *
 * @since 4.4.10
 * @method: static PaymentGatewayEnabledShortcodes get_instance()
 */
class PaymentGatewayEnabledShortcodes extends BaseShortcode {
    use SingletonTrait;

    protected function __construct() {
        $this->available_email_ids = [ 'admin_payment_gateway_enabled' ];
        parent::__construct();
    }

    public function get_shortcodes() {
        $shortcodes   = [];
        $shortcodes[] = [
            'name'        => 'yaymail_payment_gateway_title',
            'description' => __( 'Payment Gateway Title', 'yaymail' ),
            'group'       => 'payment_gateway_enabled',
            'callback'    => [ $this, 'yaymail_payment_gateway_title' ],
        ];
        $shortcodes[] = [
            'name'        => 'yaymail_payment_gateway_settings_url',
            'description' => __( 'Payment Gateway Settings URL', 'yaymail' ),
            'group'       => 'payment_gateway_enabled',
            'callback'    => [ $this, 'yaymail_payment_gateway_settings_url' ],
        ];
        $shortcodes[] = [
            'name'        => 'yaymail_payment_gateway_settings_link',
            'description' => __( 'Payment Gateway Settings Link', 'yaymail' ),
            'group'       => 'payment_gateway_enabled',
            'callback'    => [ $this, 'yaymail_payment_gateway_settings_link' ],
        ];
        $shortcodes[] = [
            'name'        => 'yaymail_payment_gateway_admin_username',
            'description' => __( 'Admin Username', 'yaymail' ),
            'group'       => 'payment_gateway_enabled',
            'callback'    => [ $this, 'yaymail_payment_gateway_admin_username' ],
        ];
        $shortcodes[] = [
            'name'        => 'yaymail_payment_gateway_admin_email',
            'description' => __( 'Admin Email', 'yaymail' ),
            'group'       => 'payment_gateway_enabled',
            'callback'    => [ $this, 'yaymail_payment_gateway_admin_email' ],
        ];
        return $shortcodes;
    }

    public function yaymail_payment_gateway_title( $data ) {
        $render_data = isset( $data['render_data'] ) ? $data['render_data'] : [];
        if ( ! empty( $render_data['gateway_title'] ) ) {
            return esc_html( $render_data['gateway_title'] );
        }
        $gateway = $this->get_sample_gateway();
        return esc_html( $gateway ? $gateway->get_method_title() : __( 'Dummy Gateway', 'woocommerce' ) );
    }

    public function yaymail_payment_gateway_settings_url( $data ) {
        return esc_url( $this->get_settings_url( $data ) );
    }

    public function yaymail_payment_gateway_settings_link( $data ) {
        $url = $this->get_settings_url( $data );
        return '<a href="' . esc_url( $url ) . '">' . esc_url( $url ) . '</a>';
    }

    public function yaymail_payment_gateway_admin_username( $data ) {
        $render_data = isset( $data['render_data'] ) ? $data['render_data'] : [];
        if ( ! empty( $render_data['username'] ) ) {
            return esc_html( $render_data['username'] );
        }
        // Editor preview: same lookup WC does at send time.
        $admin_email = get_option( 'admin_email' );
        $user        = get_user_by( 'email', $admin_email );
        return esc_html( $user ? $user->user_login : $admin_email );
    }

    public function yaymail_payment_gateway_admin_email( $data ) {
        $render_data = isset( $data['render_data'] ) ? $data['render_data'] : [];
        return esc_html( ! empty( $render_data['admin_email'] ) ? $render_data['admin_email'] : get_option( 'admin_email' ) );
    }

    private function get_settings_url( $data ) {
        $render_data = isset( $data['render_data'] ) ? $data['render_data'] : [];
        if ( ! empty( $render_data['gateway_settings_url'] ) ) {
            return $render_data['gateway_settings_url'];
        }
        $gateway = $this->get_sample_gateway();
        return self_admin_url( 'admin.php?page=wc-settings&tab=checkout' . ( $gateway ? '&section=' . $gateway->id : '' ) );
    }

    /**
     * Editor preview has no real gateway: show the first one the store has.
     *
     * @return \WC_Payment_Gateway|null
     */
    private function get_sample_gateway() {
        if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
            return null;
        }
        $gateways = WC()->payment_gateways()->payment_gateways();
        $gateway  = reset( $gateways );
        return $gateway instanceof \WC_Payment_Gateway ? $gateway : null;
    }
}
