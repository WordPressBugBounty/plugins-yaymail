<?php

namespace YayMail\Models;

/**
 * Features merchants opt into from Settings → Experimental. One site-wide option, off by default.
 */
class ExperimentalFeatures {

    const OPTION_NAME = 'yaymail_experimental_features';

    const DEFAULTS = [
        'email_health' => false,
    ];

    /**
     * @return bool[] Every known feature and whether it is on.
     */
    public static function get_all() {
        $stored   = get_option( self::OPTION_NAME, [] );
        $stored   = is_array( $stored ) ? $stored : [];
        $features = [];
        foreach ( self::DEFAULTS as $key => $default ) {
            $features[ $key ] = isset( $stored[ $key ] ) ? (bool) $stored[ $key ] : $default;
        }
        return $features;
    }

    public static function is_enabled( $key ) {
        $features = self::get_all();
        return ! empty( $features[ $key ] );
    }

    public static function is_known( $key ) {
        return is_string( $key ) && array_key_exists( $key, self::DEFAULTS );
    }

    /**
     * @return bool False when the feature is unknown.
     */
    public static function update( $key, $enabled ) {
        if ( ! self::is_known( $key ) ) {
            return false;
        }
        $features         = self::get_all();
        $features[ $key ] = (bool) $enabled;
        update_option( self::OPTION_NAME, $features, false );
        return true;
    }
}
