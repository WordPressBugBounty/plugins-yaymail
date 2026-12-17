<?php

namespace YayMail\Utils;

/**
 * Formats dates printed by date shortcodes, honouring the optional `format` attribute
 * (a PHP/WordPress date format, e.g. [yaymail_order_date format="d/m/Y"]).
 *
 * In placeholder mode (the editor canvas fetch) the text is wrapped in a
 * `data-yaymail-date` marker carrying the local date-time, so the editor can
 * re-format it client side for whatever `format` the merchant typed.
 */
class ShortcodeDateFormat {

    /**
     * The merchant's `format` attribute, or the shortcode's default format.
     *
     * @param array  $shortcode_atts Shortcode attributes.
     * @param string $default_format Format used when no attribute is given.
     */
    public static function get_format( $shortcode_atts, $default_format ) {
        $format = is_array( $shortcode_atts ) && isset( $shortcode_atts['format'] ) && is_string( $shortcode_atts['format'] )
            ? trim( sanitize_text_field( $shortcode_atts['format'] ) )
            : '';

        return '' !== $format ? $format : $default_format;
    }

    /**
     * Render a date for a shortcode.
     *
     * @param int    $local_timestamp Timestamp as date_i18n() expects it (already offset to site time).
     * @param array  $shortcode_atts  Shortcode attributes.
     * @param string $default_format  Format used when no `format` attribute is given.
     * @param bool   $is_placeholder  Editor fetch: wrap in the data-yaymail-date marker.
     */
    public static function render( $local_timestamp, $shortcode_atts, $default_format, $is_placeholder = false ) {
        $text = esc_html( date_i18n( self::get_format( $shortcode_atts, $default_format ), $local_timestamp ) );

        if ( ! $is_placeholder ) {
            return $text;
        }

        return '<span data-yaymail-date="' . esc_attr( gmdate( 'Y-m-d\TH:i:s', $local_timestamp ) ) . '">' . $text . '</span>';
    }

    /**
     * WooCommerce date format with the WordPress fallback the date shortcodes always used.
     */
    public static function get_wc_date_format() {
        return function_exists( 'wc_date_format' ) ? wc_date_format() : get_option( 'date_format' );
    }
}
