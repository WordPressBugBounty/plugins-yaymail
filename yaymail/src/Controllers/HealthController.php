<?php

namespace YayMail\Controllers;

use YayMail\Abstracts\BaseController;
use YayMail\Health\HealthChecks;
use YayMail\Health\HealthLog;
use YayMail\Models\ExperimentalFeatures;
use YayMail\Utils\SingletonTrait;

/**
 * REST endpoints of the Email health panel.
 *
 * @method static HealthController get_instance()
 */
class HealthController extends BaseController {
    use SingletonTrait;

    protected function __construct() {
        register_rest_route(
            YAYMAIL_REST_NAMESPACE,
            '/health',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => [ $this, 'exec_get_health' ],
                    'permission_callback' => [ $this, 'permission_callback' ],
                ],
            ]
        );

        register_rest_route(
            YAYMAIL_REST_NAMESPACE,
            '/health/render-errors/clear',
            [
                [
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => [ $this, 'exec_clear_render_errors' ],
                    'permission_callback' => [ $this, 'permission_callback' ],
                ],
            ]
        );
    }

    public function exec_get_health( \WP_REST_Request $request ) {
        return $this->exec( [ $this, 'get_health' ], $request );
    }

    public function get_health() {
        if ( ! ExperimentalFeatures::is_enabled( 'email_health' ) ) {
            return [
                'checks' => [],
                'issues' => 0,
            ];
        }
        return HealthChecks::run_all();
    }

    public function exec_clear_render_errors( \WP_REST_Request $request ) {
        return $this->exec( [ $this, 'clear_render_errors' ], $request );
    }

    public function clear_render_errors() {
        HealthLog::clear();
        return [ 'success' => true ];
    }
}
