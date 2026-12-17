<?php

namespace YayMail\Health\Checks;

use YayMail\Health\HealthCheck;
use YayMail\Utils\LanguageSlugMismatchDetector;

/**
 * Designs saved under a language code that is never sent (old translate plugin code,
 * English aliases like `en_EN`) or duplicated in one slot. Fixed in the language review popup.
 */
class LanguageCodeCheck extends HealthCheck {

    public function get_id() {
        return 'language_codes';
    }

    public function get_title() {
        return __( 'May not look as designed', 'yaymail' );
    }

    public function run() {
        $detected = LanguageSlugMismatchDetector::detect();
        $groups   = $detected['groups'];
        if ( empty( $groups ) ) {
            return $this->good( __( 'Customers get the designs you made.', 'yaymail' ) );
        }

        $items = array_map(
            function( $group ) use ( $detected ) {
                $label = $group['title'] . ( '' !== $group['variant'] ? ' (' . $group['variant'] . ')' : '' );
                return [
                    // "English (default)" -> "English": the merchant only needs the language.
                    'label'  => $detected['has_languages'] ? $label . ' · ' . preg_replace( '/\s*\(.*\)$/', '', $group['language_name'] ) : $label,
                    'detail' => __( 'Customers may get a different design than the one you edited', 'yaymail' ),
                ];
            },
            $groups
        );

        return $this->result(
            self::STATUS_WARNING,
            sprintf(
                /* translators: %d: number of emails */
                _n(
                    '%d email may not look the way you designed it. Review it to pick the design customers get.',
                    '%d emails may not look the way you designed them. Review them to pick the design customers get.',
                    count( $groups ),
                    'yaymail'
                ),
                count( $groups )
            ),
            $items,
            'language_review'
        );
    }
}
