<?php

namespace YayMail\Health;

use YayMail\Models\ExperimentalFeatures;
use YayMail\Utils\SingletonTrait;

/**
 * After YayMail or WooCommerce is updated, run Email health once and tell the merchant
 * the result in wp-admin: "all good" (shown once) or "N issues" (until fixed or dismissed).
 *
 * @method static UpdateRecheck get_instance()
 */
class UpdateRecheck {
    use SingletonTrait;

    private const VERSIONS_OPTION = 'yaymail_health_versions';
    private const REPORT_OPTION   = 'yaymail_health_update_report';
    private const DISMISS_ARG     = 'yaymail_health_dismiss';

    protected function __construct() {
        if ( ! is_admin() || wp_doing_ajax() || ! ExperimentalFeatures::is_enabled( 'email_health' ) ) {
            return;
        }
        add_action( 'admin_init', [ $this, 'maybe_recheck' ] );
        add_action( 'admin_notices', [ $this, 'render_notice' ] );
    }

    /**
     * Forget the stored versions and report, so Email health starts fresh each time it is switched.
     */
    public static function forget() {
        delete_option( self::VERSIONS_OPTION );
        delete_option( self::REPORT_OPTION );
    }

    private function get_current_versions() {
        return [
            'YayMail'     => defined( 'YAYMAIL_VERSION' ) ? YAYMAIL_VERSION : '',
            'WooCommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
        ];
    }

    public function maybe_recheck() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( isset( $_GET[ self::DISMISS_ARG ] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET[ self::DISMISS_ARG ] ) ), self::DISMISS_ARG ) ) {
            $this->dismiss();
            return;
        }

        $current = $this->get_current_versions();
        $stored  = get_option( self::VERSIONS_OPTION, null );
        if ( $stored === $current ) {
            return;
        }
        update_option( self::VERSIONS_OPTION, $current, false );

        // First run after installing this feature: remember versions, nothing to compare yet.
        if ( ! is_array( $stored ) ) {
            return;
        }

        $changes = [];
        foreach ( $current as $plugin => $version ) {
            $from = $stored[ $plugin ] ?? '';
            if ( '' !== $version && '' !== $from && $from !== $version ) {
                $changes[] = [
                    'plugin' => $plugin,
                    'from'   => $from,
                    'to'     => $version,
                ];
            }
        }
        if ( empty( $changes ) ) {
            return;
        }

        $health = HealthChecks::run_all();
        update_option(
            self::REPORT_OPTION,
            [
                'changes'   => $changes,
                'issues'    => $health['issues'],
                'dismissed' => false,
            ],
            false
        );
    }

    private function dismiss() {
        $report = get_option( self::REPORT_OPTION );
        if ( is_array( $report ) ) {
            $report['dismissed'] = true;
            update_option( self::REPORT_OPTION, $report, false );
        }
    }

    public function render_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $report = get_option( self::REPORT_OPTION );
        if ( ! is_array( $report ) || ! empty( $report['dismissed'] ) || empty( $report['changes'] ) ) {
            return;
        }

        $updated = implode(
            ', ',
            array_map(
                function( $change ) {
                    /* translators: 1: plugin name, 2: version */
                    return sprintf( __( '%1$s %2$s', 'yaymail' ), $change['plugin'], $change['to'] );
                },
                $report['changes']
            )
        );
        $health_url = admin_url( 'admin.php?page=yaymail-settings#/email-templates' );

        if ( 0 === (int) $report['issues'] ) {
            // Good news is shown once.
            $this->dismiss();
            printf(
                '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                esc_html(
                    sprintf(
                        /* translators: %s: updated plugins, e.g. WooCommerce 10.4.0 */
                        __( 'YayMail checked your emails after updating to %s: all your email designs are in place.', 'yaymail' ),
                        $updated
                    )
                )
            );
            return;
        }

        $dismiss_url = wp_nonce_url( add_query_arg( self::DISMISS_ARG, '1' ), self::DISMISS_ARG, self::DISMISS_ARG );
        printf(
            '<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a> <a class="button-link" href="%5$s">%6$s</a></p></div>',
            esc_html__( 'YayMail email health:', 'yaymail' ),
            esc_html(
                sprintf(
                    /* translators: 1: updated plugins, 2: number of issues */
                    _n(
                        'after updating to %1$s, we found %2$d thing that may stop customers from getting your designs.',
                        'after updating to %1$s, we found %2$d things that may stop customers from getting your designs.',
                        (int) $report['issues'],
                        'yaymail'
                    ),
                    $updated,
                    (int) $report['issues']
                )
            ),
            esc_url( $health_url ),
            esc_html__( 'Review email health', 'yaymail' ),
            esc_url( $dismiss_url ),
            esc_html__( 'Dismiss', 'yaymail' )
        );
    }
}
