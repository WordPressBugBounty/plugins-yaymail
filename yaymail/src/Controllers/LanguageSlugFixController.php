<?php

namespace YayMail\Controllers;

use YayMail\Abstracts\BaseController;
use YayMail\Constants\TemplatesData;
use YayMail\PostTypes\TemplatePostType;
use YayMail\Utils\LanguageSlugFixApplier;
use YayMail\Utils\LanguageSlugFixPreviewRenderer;
use YayMail\Utils\LanguageSlugMismatchDetector;
use YayMail\Utils\Localize;
use YayMail\Utils\SingletonTrait;

/**
 * REST endpoints of the Email health language review: preview and fix designs that are
 * never sent because of their language code (see LanguageSlugMismatchDetector).
 *
 * @method static LanguageSlugFixController get_instance()
 */
class LanguageSlugFixController extends BaseController {
    use SingletonTrait;

    protected function __construct() {
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            YAYMAIL_REST_NAMESPACE,
            '/language-slugs/mismatches',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_mismatches' ],
                    'permission_callback' => [ $this, 'permission_callback' ],
                ],
            ]
        );

        register_rest_route(
            YAYMAIL_REST_NAMESPACE,
            '/language-slugs/preview/(?P<template_id>\\d+)',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_preview' ],
                    'permission_callback' => [ $this, 'permission_callback' ],
                ],
            ]
        );

        register_rest_route(
            YAYMAIL_REST_NAMESPACE,
            '/language-slugs/fix',
            [
                [
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'exec_fix' ],
                    'permission_callback' => [ $this, 'permission_callback' ],
                    'args'                => [
                        'resolutions' => [
                            'type'     => 'object',
                            'required' => true,
                        ],
                        'delete_old'           => [
                            'type'    => 'boolean',
                            'default' => false,
                        ],
                        'global_header_footer' => [
                            'type'    => 'string',
                            'enum'    => TemplatesData::GLOBAL_HEADER_FOOTER_TEMPLATE_IDS,
                            'default' => 'yaymail_global_header_footer',
                        ],
                    ],
                ],
            ]
        );
    }

    public function exec_get_mismatches( \WP_REST_Request $request ) {
        return $this->exec( [ $this, 'get_mismatches' ], $request );
    }

    public function get_mismatches() {
        return LanguageSlugMismatchDetector::detect();
    }

    public function exec_preview( \WP_REST_Request $request ) {
        return $this->exec( [ $this, 'preview' ], $request );
    }

    /**
     * Render a candidate template under the target language.
     * Cheap on purpose (no full mismatch scan): only YayMail template posts and
     * languages of the current translate plugin are accepted.
     */
    public function preview( \WP_REST_Request $request ) {
        $template_id     = absint( $request->get_param( 'template_id' ) );
        $target_language = sanitize_text_field( (string) $request->get_param( 'target_language' ) );
        $post            = get_post( $template_id );

        if ( empty( $post ) || TemplatePostType::POST_TYPE !== $post->post_type
            || ! LanguageSlugMismatchDetector::is_valid_target( $target_language ) ) {
            return [
                'success' => false,
                'message' => __( 'Template not found', 'yaymail' ),
            ];
        }

        return [
            'success' => true,
            'html'    => LanguageSlugFixPreviewRenderer::render( $template_id, $target_language ),
        ];
    }

    public function exec_fix( \WP_REST_Request $request ) {
        return $this->exec( [ $this, 'fix' ], $request );
    }

    public function fix( \WP_REST_Request $request ) {
        $raw_resolutions = $request->get_param( 'resolutions' );
        $resolutions     = [];
        if ( is_array( $raw_resolutions ) ) {
            foreach ( $raw_resolutions as $group_key => $template_id ) {
                $resolutions[ sanitize_text_field( (string) $group_key ) ] = absint( $template_id );
            }
        }
        $delete_old = rest_sanitize_boolean( $request->get_param( 'delete_old' ) );

        $result = array_merge(
            [ 'success' => true ],
            LanguageSlugFixApplier::apply( $resolutions, $delete_old )
        );

        // The admin app keeps the global header/footer it got on page load; send the new one
        // so emails opened afterwards show the chosen design without a reload.
        $ghf_name = sanitize_text_field( (string) $request->get_param( 'global_header_footer' ) );
        if ( in_array( $ghf_name, TemplatesData::GLOBAL_HEADER_FOOTER_TEMPLATE_IDS, true ) && self::has_group_of( $resolutions, $ghf_name ) ) {
            $result['global_headers_footers'] = Localize::get_global_headers_footers( $ghf_name );
        }

        return $result;
    }

    /**
     * Whether a resolution targets a group of this template (group key: name|variant|language).
     */
    private static function has_group_of( $resolutions, $template_name ) {
        foreach ( array_keys( $resolutions ) as $group_key ) {
            if ( 0 === strpos( $group_key, $template_name . '|' ) ) {
                return true;
            }
        }
        return false;
    }
}
