<?php

namespace YayMail\Health\Checks;

use YayMail\Health\HealthCheck;
use YayMail\Utils\LanguageSlugMismatchDetector;

/**
 * Designs saved for a language the current translate plugin does not have
 * (and that cannot be matched to one). They are kept, but never sent.
 */
class UnknownLanguageCheck extends HealthCheck {

    public function get_id() {
        return 'unknown_languages';
    }

    public function get_title() {
        return __( 'Unknown language', 'yaymail' );
    }

    public function run() {
        $detected  = LanguageSlugMismatchDetector::detect();
        $unmatched = $detected['unmatched'];
        if ( empty( $unmatched ) ) {
            return $this->good( __( 'No designs are saved for unknown languages.', 'yaymail' ) );
        }

        $items = array_map(
            function( $row ) {
                return [
                    'label'  => $row['code'],
                    /* translators: %d: number of designs */
                    'detail' => sprintf( _n( '%d design', '%d designs', $row['count'], 'yaymail' ), $row['count'] ),
                ];
            },
            $unmatched
        );

        $message = '' !== $detected['integration_title']
            ? sprintf(
                /* translators: %s: translate plugin name, e.g. Polylang */
                __( 'These designs are kept but never sent, because %s has no matching language. Add the language there to use them again.', 'yaymail' ),
                $detected['integration_title']
            )
            : __( 'These designs are kept but never sent, because no translation plugin is active.', 'yaymail' );

        return $this->result( self::STATUS_INFO, $message, $items );
    }
}
