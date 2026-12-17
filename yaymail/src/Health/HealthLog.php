<?php

namespace YayMail\Health;

use YayMail\Models\ExperimentalFeatures;

/**
 * Short list of problems met while rendering real emails, so Email health can show them.
 * Kept in one non-autoloaded option, newest first, capped and pruned by age.
 */
class HealthLog {

    private const OPTION   = 'yaymail_health_render_errors';
    private const MAX_ROWS = 20;

    /** Errors older than this are no longer shown. */
    public const MAX_AGE_DAYS = 30;

    /**
     * @param string $message Plain description, e.g. 'Custom hook "x" failed: ...'.
     * @param string $email   Template name being rendered, when known.
     */
    public static function record( $message, $email = '' ) {
        if ( ! ExperimentalFeatures::is_enabled( 'email_health' ) ) {
            return;
        }
        $rows = self::get_all();
        array_unshift(
            $rows,
            [
                'time'    => time(),
                'message' => (string) $message,
                'email'   => (string) $email,
            ]
        );
        update_option( self::OPTION, array_slice( $rows, 0, self::MAX_ROWS ), false );
    }

    /**
     * @return array[] Rows {time, message, email}, newest first, within MAX_AGE_DAYS.
     */
    public static function get_recent() {
        $since = time() - self::MAX_AGE_DAYS * DAY_IN_SECONDS;
        return array_values(
            array_filter(
                self::get_all(),
                function( $row ) use ( $since ) {
                    return (int) $row['time'] >= $since;
                }
            )
        );
    }

    public static function clear() {
        delete_option( self::OPTION );
    }

    private static function get_all() {
        $rows = get_option( self::OPTION, [] );
        return is_array( $rows ) ? array_values(
            array_filter(
                $rows,
                function( $row ) {
                    return is_array( $row ) && isset( $row['time'], $row['message'] );
                }
            )
        ) : [];
    }
}
