<?php

namespace YayMail\Health\Checks;

use YayMail\Health\HealthCheck;
use YayMail\Health\HealthLog;

/**
 * Problems met while rendering real emails (e.g. a broken custom hook blanked a Hook element).
 */
class RenderErrorCheck extends HealthCheck {

    public function get_id() {
        return 'render_errors';
    }

    public function get_title() {
        return __( 'Sending errors', 'yaymail' );
    }

    public function run() {
        $rows = HealthLog::get_recent();
        if ( empty( $rows ) ) {
            return $this->good(
                sprintf(
                    /* translators: %d: number of days */
                    __( 'No errors while sending emails in the last %d days.', 'yaymail' ),
                    HealthLog::MAX_AGE_DAYS
                )
            );
        }

        $items = array_map(
            function( $row ) {
                return [
                    'label'  => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $row['time'] ),
                    'detail' => $row['message'],
                ];
            },
            $rows
        );

        return $this->result(
            self::STATUS_WARNING,
            __( 'Some emails were sent with a part left out because of an error. The email still went out.', 'yaymail' ),
            $items,
            'clear_render_errors'
        );
    }
}
