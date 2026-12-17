<?php

namespace YayMail\Health;

use YayMail\Health\Checks\DisabledWooEmailCheck;
use YayMail\Health\Checks\LanguageCodeCheck;
use YayMail\Health\Checks\RenderErrorCheck;
use YayMail\Health\Checks\UnknownLanguageCheck;

/**
 * Runs every Email health check. Add-ons can register more through the
 * `yaymail_health_checks` filter (array of HealthCheck instances).
 */
class HealthChecks {

    /**
     * @return HealthCheck[]
     */
    public static function get_checks() {
        $checks = [
            new LanguageCodeCheck(),
            new UnknownLanguageCheck(),
            new DisabledWooEmailCheck(),
            new RenderErrorCheck(),
        ];
        $checks = apply_filters( 'yaymail_health_checks', $checks );

        return array_values(
            array_filter(
                is_array( $checks ) ? $checks : [],
                function( $check ) {
                    return $check instanceof HealthCheck && $check->is_applicable();
                }
            )
        );
    }

    /**
     * @return array {checked_at, issues, checks[]}  issues = checks with status 'warning'.
     */
    public static function run_all() {
        $results = [];
        foreach ( self::get_checks() as $check ) {
            try {
                $result = $check->run();
            } catch ( \Throwable $e ) {
                // A broken check must never break the screen; report it as unknown.
                $result = [
                    'status'  => HealthCheck::STATUS_INFO,
                    'message' => __( 'This check could not run on your site.', 'yaymail' ),
                    'items'   => [],
                ];
                yaymail_get_logger( 'Email health check "' . $check->get_id() . '" failed: ' . $e->getMessage() );
            }
            $results[] = array_merge(
                [
                    'id'     => $check->get_id(),
                    'title'  => $check->get_title(),
                    'items'  => [],
                    'total'  => 0,
                    'action' => '',
                ],
                $result
            );
        }//end foreach

        return [
            'checked_at' => current_time( 'mysql' ),
            'issues'     => count(
                array_filter(
                    $results,
                    function( $result ) {
                        return HealthCheck::STATUS_WARNING === $result['status'];
                    }
                )
            ),
            'checks'     => $results,
        ];
    }
}
