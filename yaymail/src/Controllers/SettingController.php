<?php

namespace YayMail\Controllers;

use YayMail\Abstracts\BaseController;
use YayMail\Health\HealthLog;
use YayMail\Health\UpdateRecheck;
use YayMail\Models\ExperimentalFeatures;
use YayMail\Models\SettingModel;
use YayMail\Utils\SingletonTrait;

/**
 * Settings Controller
 * * @method static SettingController get_instance()
 */
class SettingController extends BaseController {
    use SingletonTrait;

    private $model = null;

    protected function __construct() {
        $this->model = SettingModel::get_instance();
        $this->init_hooks();
    }

    protected function init_hooks() {
        register_rest_route(
            YAYMAIL_REST_NAMESPACE,
            '/settings',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_settings' ],
                    'permission_callback' => [ $this, 'permission_callback' ],
                ],
                [
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'exec_update_settings' ],
                    'permission_callback' => [ $this, 'permission_callback' ],
                ],
            ]
        );

        register_rest_route(
            YAYMAIL_REST_NAMESPACE,
            '/settings/experimental',
            [
                [
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'exec_update_experimental_feature' ],
                    'permission_callback' => [ $this, 'permission_callback' ],
                    'args'                => [
                        'feature' => [
                            'type'              => 'string',
                            'required'          => true,
                            'validate_callback' => [ ExperimentalFeatures::class, 'is_known' ],
                        ],
                        'enabled' => [
                            'type'     => 'boolean',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
    }

    public function exec_get_settings( \WP_REST_Request $request ) {
        return $this->exec( [ $this, 'get_settings' ], $request );
    }

    public function get_settings() {
        $settings = $this->model::find_all();
        return $settings;
    }

    public function exec_update_settings( \WP_REST_Request $request ) {
        return $this->exec( [ $this, 'update_settings' ], $request );
    }

    public function update_settings( \WP_REST_Request $request ) {
        $data                   = json_decode( $request->get_param( 'data' ), true );
        $settings               = is_array( $data ) ? array_map( 'sanitize_text_field', wp_unslash( $data ) ) : [];
        $settings['custom_css'] = wp_strip_all_tags( isset( $data['custom_css'] ) ? $data['custom_css'] : '' );
        $this->model::update( $settings );
        return [
            'success' => true,
            'data'    => $settings,
        ];
    }

    public function exec_update_experimental_feature( \WP_REST_Request $request ) {
        return $this->exec( [ $this, 'update_experimental_feature' ], $request );
    }

    public function update_experimental_feature( \WP_REST_Request $request ) {
        $feature = $request->get_param( 'feature' );
        $enabled = (bool) $request->get_param( 'enabled' );
        ExperimentalFeatures::update( $feature, $enabled );
        if ( 'email_health' === $feature ) {
            UpdateRecheck::forget();
            HealthLog::clear();
        }
        return ExperimentalFeatures::get_all();
    }
}
