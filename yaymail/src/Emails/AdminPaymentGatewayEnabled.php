<?php

namespace YayMail\Emails;

use YayMail\Abstracts\BaseEmail;
use YayMail\Elements\ElementsLoader;
use YayMail\Utils\SingletonTrait;

/**
 * AdminPaymentGatewayEnabled Class
 * WC core "Payment gateway enabled" email: tells the admin a payment gateway was just enabled.
 * From WC 10.6 (always registered)
 *
 * The email object is the WC_Payment_Gateway, not a WC_Order, so it is a non-order email.
 *
 * @since 4.4.10
 * @method static AdminPaymentGatewayEnabled get_instance()
 */
class AdminPaymentGatewayEnabled extends BaseEmail {
    use SingletonTrait;

    public $email_types = [ YAYMAIL_NON_ORDER_EMAILS ];

    protected function __construct() {
        $emails = \WC_Emails::instance()->get_emails();
        $email  = $emails['WC_Email_Admin_Payment_Gateway_Enabled'] ?? null;
        if ( ! $email ) {
            return;
        }
        $this->id         = $email->id;
        $this->title      = $email->get_title();
        $this->root_email = $email;
        $this->recipient  = function_exists( 'yaymail_get_email_recipient_zone' ) ? yaymail_get_email_recipient_zone( $email ) : '';

        $this->render_priority = apply_filters( 'yaymail_email_render_priority', $this->render_priority, $this->id );
        add_filter( 'wc_get_template', [ $this, 'get_template_file' ], $this->render_priority ?? 10, 3 );
        $this->maybe_disable_block_email_editor();
    }

    public function get_default_elements() {
        // translators: %s: gateway title.
        $email_title = sprintf( __( 'Payment gateway "%s" enabled', 'woocommerce' ), '[yaymail_payment_gateway_title]' );
        // translators: %s: Username.
        $email_hi = sprintf( esc_html__( 'Howdy %s,', 'woocommerce' ), '[yaymail_payment_gateway_admin_username]' );
        // translators: 1: gateway title, 2: site URL.
        $email_text = sprintf( esc_html__( 'The payment gateway "%1$s" was just enabled on this site: %2$s', 'woocommerce' ), '[yaymail_payment_gateway_title]', '[yaymail_site_url]' );
        $check_text = esc_html__( 'If you did not enable this payment gateway, please log in to your site and consider disabling it here:', 'woocommerce' );
        // translators: %s: admin email address.
        $sent_to_text = sprintf( esc_html__( 'This email has been sent to %s', 'woocommerce' ), '[yaymail_payment_gateway_admin_email]' );

        return ElementsLoader::load_elements(
            [
                [
                    'type' => 'Logo',
                ],
                [
                    'type'       => 'Heading',
                    'attributes' => [
                        'rich_text' => $email_title,
                    ],
                ],
                [
                    'type'       => 'Text',
                    'attributes' => [
                        'rich_text' => '<p><span>' . $email_hi . '<br /><br /></span></p>'
                            . '<p><span>' . $email_text . '<br /><br /></span></p>'
                            . '<p><span>' . $check_text . '</span></p>'
                            . '<p><span>[yaymail_payment_gateway_settings_link]<br /><br /></span></p>'
                            . '<p><span>' . $sent_to_text . '<br /><br /></span></p>'
                            . '<p><span>[yaymail_additional_content]</span></p>',
                    ],
                ],
                [
                    'type' => 'Footer',
                ],
            ]
        );
    }

    public function get_template_path() {
        return yaymail_get_template( 'emails/admin-payment-gateway-enabled.php', '', YAYMAIL_PLUGIN_PATH . 'templates/' );
    }
}
