<?php

namespace YayMail\Utils;

use YayMail\Models\TemplateModel;
use YayMail\YayMailTemplate;

/**
 * Applies the merchant's choices from the language review popup (Email health).
 * For each resolved group the chosen layout ends up in the template that is really
 * sent for that slot (current translate plugin slug, or the default design).
 * Data is copied (not relabeled) so there is always exactly one template per slug.
 * Old-slug templates are deleted only when the merchant opts in.
 */
class LanguageSlugFixApplier {

    /** Meta copied from the chosen template into the current-slug template. */
    private const COPIED_FIELDS = [
        'elements',
        'status',
        'background_color',
        'text_link_color',
        'content_background_color',
        'content_text_color',
        'title_color',
        'attachments',
        'global_header_settings',
        'global_footer_settings',
        'preheader',
    ];

    /**
     * @param array $resolutions Map of group key => chosen template id.
     * @param bool  $delete_old  Delete old-slug templates of resolved groups.
     * @return array {applied, deleted, skipped, unmatched_codes}
     */
    public static function apply( $resolutions, $delete_old ) {
        $detected = LanguageSlugMismatchDetector::detect( true );
        $result   = [
            'applied'         => 0,
            'deleted'         => 0,
            'skipped'         => 0,
            'unmatched_codes' => $detected['unmatched_codes'],
        ];

        foreach ( $detected['groups'] as $group ) {
            $chosen_id = isset( $resolutions[ $group['key'] ] ) ? absint( $resolutions[ $group['key'] ] ) : 0;
            $candidate = self::find_candidate( $group['candidates'], $chosen_id );

            // No merchant choice (or an id outside this group) => leave the group untouched.
            if ( null === $candidate ) {
                ++$result['skipped'];
                continue;
            }

            if ( ! $candidate['is_target'] ) {
                $target_id = self::get_or_create_target_id( $group );
                // Never delete the old layouts if the current-slug template could not be created.
                if ( empty( $target_id ) || empty( get_post( $target_id ) ) ) {
                    ++$result['skipped'];
                    continue;
                }
                self::copy_template_data( $candidate['id'], $target_id );
            }
            ++$result['applied'];

            foreach ( $group['candidates'] as $old ) {
                if ( $old['is_target'] ) {
                    continue;
                }
                if ( $delete_old ) {
                    TemplateModel::delete( $old['id'] );
                    ++$result['deleted'];
                } else {
                    // Kept on purpose: stop reporting it, the merchant already chose.
                    update_post_meta( $old['id'], LanguageSlugMismatchDetector::REVIEWED_META, time() );
                }
            }
        }//end foreach

        // Next health check in this request must see the new data.
        LanguageSlugMismatchDetector::detect( true );
        return $result;
    }

    private static function find_candidate( $candidates, $id ) {
        if ( empty( $id ) ) {
            return null;
        }
        foreach ( $candidates as $candidate ) {
            if ( (int) $candidate['id'] === $id ) {
                return $candidate;
            }
        }
        return null;
    }

    private static function get_or_create_target_id( $group ) {
        foreach ( $group['candidates'] as $candidate ) {
            if ( $candidate['is_target'] ) {
                return (int) $candidate['id'];
            }
        }
        $inserted = TemplateModel::insert(
            [
                'name'     => $group['name'],
                'elements' => [],
                'language' => $group['target_language'],
                'variant'  => $group['variant'],
            ]
        );
        return isset( $inserted['id'] ) ? (int) $inserted['id'] : 0;
    }

    /**
     * Copy raw meta from source to target and save a revision on the target (undo via revisions panel).
     */
    private static function copy_template_data( $source_id, $target_id ) {
        $data = [];
        foreach ( self::COPIED_FIELDS as $field ) {
            $meta_key = YayMailTemplate::META_KEYS[ $field ];
            if ( ! metadata_exists( 'post', $source_id, $meta_key ) ) {
                continue;
            }
            $data[ $field ] = get_post_meta( $source_id, $meta_key, true );
        }
        TemplateModel::update( $target_id, $data, true );

        // TemplateModel::update() does not handle the subject; keep it with its design.
        $subject_key = YayMailTemplate::META_KEYS['email_subject'];
        if ( metadata_exists( 'post', $source_id, $subject_key ) ) {
            update_post_meta( $target_id, $subject_key, get_post_meta( $source_id, $subject_key, true ) );
        }
    }
}
