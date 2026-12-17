<?php

namespace YayMail\Health;

use YayMail\PostTypes\TemplatePostType;
use YayMail\YayMailTemplate;

/**
 * The default designs (default language, no variant): the ones sent unless a
 * translation or a variant takes over. Oldest per email wins, like TemplateModel.
 */
class DefaultDesignsQuery {

    /**
     * @return array[] Keyed by template name: {id, name, status}.
     */
    public static function get() {
        global $wpdb;
        $meta_keys = YayMailTemplate::META_KEYS;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT posts.ID AS id, pm_name.meta_value AS name,
                    COALESCE( pm_status.meta_value, 'inactive' ) AS status
                FROM {$wpdb->posts} AS posts
                JOIN {$wpdb->postmeta} AS pm_name ON ( posts.ID = pm_name.post_id AND pm_name.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} AS pm_lang ON ( posts.ID = pm_lang.post_id AND pm_lang.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} AS pm_variant ON ( posts.ID = pm_variant.post_id AND pm_variant.meta_key = %s )
                LEFT JOIN {$wpdb->postmeta} AS pm_status ON ( posts.ID = pm_status.post_id AND pm_status.meta_key = %s )
                WHERE posts.post_type = %s
                    AND posts.post_status IN ( 'publish', 'pending', 'future' )
                    AND ( pm_lang.meta_value IS NULL OR pm_lang.meta_value IN ( '', 'en_US' ) )
                    AND ( pm_variant.meta_value IS NULL OR pm_variant.meta_value = '' )
                ORDER BY posts.ID ASC",
                $meta_keys['name'],
                $meta_keys['language'],
                $meta_keys['variant'],
                $meta_keys['status'],
                TemplatePostType::POST_TYPE
            ),
            ARRAY_A
        );

        $designs = [];
        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            if ( isset( $designs[ $row['name'] ] ) ) {
                continue;
            }
            $designs[ $row['name'] ] = [
                'id'     => (int) $row['id'],
                'name'   => $row['name'],
                'status' => $row['status'],
            ];
        }
        return $designs;
    }
}
