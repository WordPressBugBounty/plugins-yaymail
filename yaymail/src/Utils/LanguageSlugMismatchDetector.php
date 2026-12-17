<?php

namespace YayMail\Utils;

use YayMail\Constants\TemplatesData;
use YayMail\Integrations\TranslationModule;
use YayMail\PostTypes\TemplatePostType;
use YayMail\SupportedPlugins;
use YayMail\YayMailTemplate;

/**
 * Finds email designs that are never sent because of their language code.
 *
 * Each design is sent for one slot: (template name, variant, language). A design
 * can miss its slot in two ways:
 * - Orphan code: saved under a code the current translate plugin does not use,
 *   e.g. `it_IT` from TranslatePress after switching to Polylang `it`, or an English
 *   alias such as `en`, `en_EN`, `en-us` that the default lookup does not read.
 * - Duplicate: several designs share one slot; only the oldest is sent.
 *
 * Groups them by slot so the merchant can pick which layout must live there.
 * Never changes data itself (see LanguageSlugFixApplier).
 */
class LanguageSlugMismatchDetector {

    /** Slot language of the default design (stored as '' / no meta / `en_US`). */
    public const DEFAULT_LANGUAGE = '';

    /** Codes the default lookup already reads, see TemplateModel::query_template(). */
    private const DEFAULT_SLOT_CODES = [ '', 'en_US' ];

    /** Set on unsent designs the merchant kept after choosing another one; no longer an issue. */
    public const REVIEWED_META = '_yaymail_language_reviewed';

    /** @var array|null Per-request memo of detect(). */
    private static $detected = null;

    /**
     * Normalize a language code for comparison: lowercase, `-` => `_`.
     *
     * @param string $code Language code.
     * @return string
     */
    public static function normalize_code( $code ) {
        return str_replace( '-', '_', strtolower( trim( (string) $code ) ) );
    }

    /**
     * Base language of a code: part before the first `_` after normalizing (it_IT => it).
     *
     * @param string $code Language code.
     * @return string
     */
    public static function base_code( $code ) {
        $parts = explode( '_', self::normalize_code( $code ) );
        return $parts[0];
    }

    /**
     * English codes (`en`, `en_US`, `en_EN`, `EN-us`...) belong to the default design
     * unless the translate plugin uses that exact code as its own language (e.g. `en_GB`).
     *
     * @param string $code Language code.
     * @return bool
     */
    public static function is_english_code( $code ) {
        return 'en' === self::base_code( $code );
    }

    /**
     * Group key shared by detector and applier.
     */
    public static function build_group_key( $name, $variant, $target_language ) {
        return $name . '|' . $variant . '|' . $target_language;
    }

    /**
     * Valid (non default) language codes of the current translate integration, keyed by code => name.
     *
     * @return array
     */
    private static function get_valid_languages() {
        $integration = TranslationModule::get_instance()->current_integration;
        if ( empty( $integration ) || empty( $integration->languages ) || ! is_array( $integration->languages ) ) {
            return [];
        }
        $valid = [];
        foreach ( $integration->languages as $language ) {
            $code = isset( $language['code'] ) ? (string) $language['code'] : '';
            // `en` is the default language, stored as '' (TranslationModule::checked_language()).
            if ( '' === $code || 'en' === $code ) {
                continue;
            }
            $valid[ $code ] = isset( $language['name'] ) ? (string) $language['name'] : $code;
        }
        return $valid;
    }

    /**
     * Name shown for the default design slot.
     *
     * @return string
     */
    private static function get_default_language_name() {
        $integration = TranslationModule::get_instance()->current_integration;
        if ( ! empty( $integration ) && is_array( $integration->languages ) ) {
            foreach ( $integration->languages as $language ) {
                if ( isset( $language['code'] ) && 'en' === $language['code'] && ! empty( $language['name'] ) ) {
                    return sprintf(
                        /* translators: %s: language name, e.g. English */
                        __( '%s (default)', 'yaymail' ),
                        $language['name']
                    );
                }
            }
        }
        return __( 'Default language', 'yaymail' );
    }

    /**
     * Valid (non default) language codes of the current translate integration.
     *
     * @return string[]
     */
    public static function get_valid_language_codes() {
        return array_map( 'strval', array_keys( self::get_valid_languages() ) );
    }

    /**
     * Whether a design can be moved to this slot language (the default or a current language).
     *
     * @param string $code Language code.
     * @return bool
     */
    public static function is_valid_target( $code ) {
        return self::DEFAULT_LANGUAGE === $code || in_array( $code, self::get_valid_language_codes(), true );
    }

    /**
     * Map an orphan code to one valid code: exact normalized match first, then English
     * aliases to the default design, then unique same-base match. Null when none or ambiguous.
     *
     * @param string   $orphan_code Orphan language code.
     * @param string[] $valid_codes Valid codes.
     * @return string|null
     */
    public static function map_to_valid_code( $orphan_code, $valid_codes ) {
        $normalized = self::normalize_code( $orphan_code );
        foreach ( $valid_codes as $valid_code ) {
            if ( self::normalize_code( $valid_code ) === $normalized ) {
                return $valid_code;
            }
        }

        // `en_EN` must not land on `en_GB` just because it is the only other English code.
        if ( self::is_english_code( $orphan_code ) ) {
            return self::DEFAULT_LANGUAGE;
        }

        $base      = self::base_code( $orphan_code );
        $same_base = array_values(
            array_filter(
                $valid_codes,
                function( $valid_code ) use ( $base ) {
                    return self::base_code( $valid_code ) === $base;
                }
            )
        );
        return 1 === count( $same_base ) ? $same_base[0] : null;
    }

    /**
     * Slot language a stored code is sent for, or null when it is never sent.
     *
     * @param string   $code        Stored language code ('' when none).
     * @param string[] $valid_codes Valid codes.
     * @return string|null
     */
    private static function get_native_slot( $code, $valid_codes ) {
        if ( in_array( $code, self::DEFAULT_SLOT_CODES, true ) ) {
            return self::DEFAULT_LANGUAGE;
        }
        return in_array( $code, $valid_codes, true ) ? $code : null;
    }

    /**
     * Load all YayMail templates with their language (including the default ones).
     *
     * @return array[] Rows: id, name, language, variant, status, modified. Ordered by ID ASC.
     */
    private static function query_templates() {
        global $wpdb;
        $meta_keys = YayMailTemplate::META_KEYS;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT posts.ID AS id, posts.post_modified AS modified,
                    pm_name.meta_value AS name,
                    COALESCE( pm_lang.meta_value, '' ) AS language,
                    COALESCE( pm_variant.meta_value, '' ) AS variant,
                    COALESCE( pm_status.meta_value, 'inactive' ) AS status,
                    pm_reviewed.meta_value IS NOT NULL AS reviewed
                FROM {$wpdb->posts} AS posts
                JOIN {$wpdb->postmeta} AS pm_name ON ( posts.ID = pm_name.post_id AND pm_name.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} AS pm_lang ON ( posts.ID = pm_lang.post_id AND pm_lang.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} AS pm_variant ON ( posts.ID = pm_variant.post_id AND pm_variant.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} AS pm_status ON ( posts.ID = pm_status.post_id AND pm_status.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} AS pm_reviewed ON ( posts.ID = pm_reviewed.post_id AND pm_reviewed.meta_key = %s )
                WHERE posts.post_type = %s
                    AND posts.post_status IN ( 'publish', 'pending', 'future' )
                ORDER BY posts.ID ASC",
                $meta_keys['name'],
                $meta_keys['language'],
                $meta_keys['variant'],
                $meta_keys['status'],
                self::REVIEWED_META,
                TemplatePostType::POST_TYPE
            ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : [];
    }

    /**
     * Human readable template title.
     */
    /**
     * Template names in the order the Email Templates list shows them (TemplateModel::find_all():
     * WooCommerce emails in registration order, then YayMail-only emails).
     *
     * @return string[]
     */
    private static function get_email_list_order() {
        $names = [];
        if ( function_exists( 'yaymail_is_wc_installed' ) && yaymail_is_wc_installed() ) {
            foreach ( \WC_Emails::instance()->get_emails() as $wc_email ) {
                if ( ! empty( $wc_email->id ) ) {
                    $names[] = (string) $wc_email->id;
                }
            }
        }
        foreach ( yaymail_get_emails() as $yaymail_email ) {
            $names[] = (string) $yaymail_email->get_id();
        }
        return array_values( array_unique( $names ) );
    }

    /**
     * Same order as the Email Templates list, then default design before variants, then the
     * default language before the translate plugin's languages (in its order). Emails missing
     * from the list follow by title; the global header & footer (own tab) comes last.
     *
     * @param array[]  $groups      Detected groups.
     * @param string[] $valid_codes Valid language codes, in the translate plugin's order.
     * @return array[]
     */
    private static function sort_like_email_list( $groups, $valid_codes ) {
        $email_position = array_flip( self::get_email_list_order() );
        $last           = count( $email_position );
        $rank_email     = function( $group ) use ( $email_position, $last ) {
            if ( in_array( $group['name'], TemplatesData::GLOBAL_HEADER_FOOTER_TEMPLATE_IDS, true ) ) {
                return $last + 1;
            }
            return $email_position[ $group['name'] ] ?? $last;
        };
        $language_position = array_flip( $valid_codes );
        $rank_language     = function( $group ) use ( $language_position ) {
            if ( self::DEFAULT_LANGUAGE === $group['target_language'] ) {
                return -1;
            }
            return $language_position[ $group['target_language'] ] ?? count( $language_position );
        };

        usort(
            $groups,
            function( $a, $b ) use ( $rank_email, $rank_language ) {
                return [ $rank_email( $a ), $a['title'], '' !== $a['variant'], $a['variant'], $rank_language( $a ) ]
                    <=> [ $rank_email( $b ), $b['title'], '' !== $b['variant'], $b['variant'], $rank_language( $b ) ];
            }
        );
        return $groups;
    }

    private static function get_template_title( $name ) {
        if ( 'yaymail_global_header_footer' === $name ) {
            return __( 'Global header & footer', 'yaymail' );
        }
        $email = SupportedPlugins::get_instance()->get_yaymail_template_data( $name );
        return ! empty( $email ) ? $email->get_title() : $name;
    }

    private static function format_candidate( $row, $is_target ) {
        return [
            'id'        => (int) $row['id'],
            'language'  => $row['language'],
            'status'    => $row['status'],
            'modified'  => $row['modified'],
            'is_target' => $is_target,
        ];
    }

    /** Meta that decides how an email looks; equal values mean an identical design. */
    private const LOOK_FIELDS = [
        'elements',
        'background_color',
        'text_link_color',
        'content_background_color',
        'content_text_color',
        'title_color',
        'preheader',
        'email_subject',
    ];

    /**
     * Fingerprint of how a design looks, to skip copies identical to the sent design.
     *
     * @param int $id Template post id.
     * @return string
     */
    private static function get_look_hash( $id ) {
        $values = [];
        foreach ( self::LOOK_FIELDS as $field ) {
            $values[ $field ] = get_post_meta( $id, YayMailTemplate::META_KEYS[ $field ], true );
        }
        // Element ids are random per copy, so two untouched copies would never match.
        $values['elements'] = self::strip_element_ids( $values['elements'] );
        return md5( maybe_serialize( $values ) );
    }

    /** @var array Per-request memo of stock element fingerprints, keyed by template name. */
    private static $stock_hashes = [];

    /**
     * Element tree without the random element ids, so two trees can be compared.
     *
     * @param mixed $value Elements (or part of them).
     * @return mixed
     */
    private static function strip_element_ids( $value ) {
        if ( ! is_array( $value ) ) {
            return $value;
        }
        unset( $value['id'] );
        foreach ( $value as $key => $child ) {
            $value[ $key ] = self::strip_element_ids( $child );
        }
        return $value;
    }

    /**
     * Whether a design is YayMail's untouched starting design, e.g. one created just by
     * opening the email list in another language. Such a design is never the merchant's work.
     *
     * @param int    $id   Template post id.
     * @param string $name Template name.
     * @return bool
     */
    private static function is_stock_design( $id, $name ) {
        if ( ! array_key_exists( $name, self::$stock_hashes ) ) {
            $defaults                    = function_exists( 'yaymail_get_default_elements' ) ? yaymail_get_default_elements( $name ) : [];
            self::$stock_hashes[ $name ] = empty( $defaults ) ? null : md5( maybe_serialize( self::strip_element_ids( $defaults ) ) );
        }
        if ( null === self::$stock_hashes[ $name ] ) {
            return false;
        }
        $elements = get_post_meta( $id, YayMailTemplate::META_KEYS['elements'], true );
        return md5( maybe_serialize( self::strip_element_ids( $elements ) ) ) === self::$stock_hashes[ $name ];
    }

    /**
     * The design the merchant most likely wants: their own work over a stock design,
     * then the one edited last.
     *
     * @param array[] $candidates Group candidates.
     * @return int
     */
    private static function get_recommended_id( $candidates ) {
        $best = null;
        foreach ( $candidates as $candidate ) {
            if ( null === $best ) {
                $best = $candidate;
                continue;
            }
            if ( $candidate['is_stock'] !== $best['is_stock'] ) {
                if ( ! $candidate['is_stock'] ) {
                    $best = $candidate;
                }
                continue;
            }
            if ( strcmp( $candidate['modified'], $best['modified'] ) > 0 ) {
                $best = $candidate;
            }
        }
        return null === $best ? 0 : $best['id'];
    }

    /**
     * Detect designs that are never sent because of their language code.
     *
     * @param bool $fresh Skip the per-request memo (after data changed).
     * @return array {integration_title, groups[], unmatched_codes[], unmatched[]}
     */
    public static function detect( $fresh = false ) {
        if ( null !== self::$detected && ! $fresh ) {
            return self::$detected;
        }

        $integration     = TranslationModule::get_instance()->current_integration;
        $valid_languages = self::get_valid_languages();
        $valid_codes     = array_map( 'strval', array_keys( $valid_languages ) );
        $rows            = self::query_templates();

        // Slot of every row, and the design each slot really sends: the oldest native row,
        // same as TemplateModel::query_template().
        $targets   = [];
        $slots     = [];
        $unmatched = [];
        foreach ( $rows as $index => $row ) {
            $native = self::get_native_slot( $row['language'], $valid_codes );
            if ( null !== $native ) {
                $key             = self::build_group_key( $row['name'], $row['variant'], $native );
                $slots[ $index ] = [ $key, $native ];
                if ( ! isset( $targets[ $key ] ) ) {
                    $targets[ $key ] = $index;
                }
                continue;
            }

            $mapped = self::map_to_valid_code( $row['language'], $valid_codes );
            if ( null === $mapped ) {
                $unmatched[ $row['language'] ] = ( $unmatched[ $row['language'] ] ?? 0 ) + 1;
                continue;
            }
            $slots[ $index ] = [ self::build_group_key( $row['name'], $row['variant'], $mapped ), $mapped ];
        }//end foreach

        $groups = [];
        foreach ( $slots as $index => list( $key, $target_language ) ) {
            $is_target = isset( $targets[ $key ] ) && $targets[ $key ] === $index;
            $row       = $rows[ $index ];
            if ( $is_target || ! empty( $row['reviewed'] ) ) {
                continue;
            }
            // A copy that looks exactly like the sent design cannot make the email look wrong.
            if ( isset( $targets[ $key ] ) && self::get_look_hash( (int) $row['id'] ) === self::get_look_hash( (int) $rows[ $targets[ $key ] ]['id'] ) ) {
                continue;
            }
            if ( ! isset( $groups[ $key ] ) ) {
                $groups[ $key ] = [
                    'key'             => $key,
                    'name'            => $row['name'],
                    'title'           => self::get_template_title( $row['name'] ),
                    'variant'         => $row['variant'],
                    'target_language' => $target_language,
                    'language_name'   => self::DEFAULT_LANGUAGE === $target_language
                        ? self::get_default_language_name()
                        : ( $valid_languages[ $target_language ] ?? $target_language ),
                    'candidates'      => isset( $targets[ $key ] ) ? [ self::format_candidate( $rows[ $targets[ $key ] ], true ) ] : [],
                ];
            }
            $groups[ $key ]['candidates'][] = self::format_candidate( $row, false );
        }//end foreach

        foreach ( $groups as &$group ) {
            foreach ( $group['candidates'] as &$candidate ) {
                $candidate['is_stock'] = self::is_stock_design( $candidate['id'], $group['name'] );
            }
            unset( $candidate );
            $group['recommended_id'] = self::get_recommended_id( $group['candidates'] );
        }
        unset( $group );
        $groups = self::sort_like_email_list( array_values( $groups ), $valid_codes );

        ksort( $unmatched );
        self::$detected = [
            'integration_title' => ! empty( $integration ) ? $integration->title : '',
            // Only stores with several languages need to see which language a design is for.
            'has_languages'     => ! empty( $valid_codes ),
            'groups'            => array_values( $groups ),
            'unmatched_codes'   => array_map( 'strval', array_keys( $unmatched ) ),
            'unmatched'         => array_map(
                function( $code, $count ) {
                    return [
                        'code'  => (string) $code,
                        'count' => $count,
                    ];
                },
                array_keys( $unmatched ),
                array_values( $unmatched )
            ),
        ];
        return self::$detected;
    }
}
