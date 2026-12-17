<?php

namespace YayMail\Health;

/**
 * One Email health check: a read-only question about why a design might not reach customers.
 *
 * run() returns:
 * - status:  'good' | 'info' | 'warning'
 * - message: one plain sentence for the merchant
 * - items:   affected things, each { label, detail?, link? }
 * - action:  optional key the admin app knows how to fix (e.g. 'language_review')
 */
abstract class HealthCheck {

    public const STATUS_GOOD    = 'good';
    public const STATUS_INFO    = 'info';
    public const STATUS_WARNING = 'warning';

    /** Items sent to the browser per check; the message still counts all of them. */
    protected const MAX_ITEMS = 20;

    abstract public function get_id();

    abstract public function get_title();

    /**
     * @return array {status, message, items[], action?}
     */
    abstract public function run();

    /**
     * Whether the check applies to this site (e.g. WooCommerce checks on the WP platform).
     */
    public function is_applicable() {
        return true;
    }

    protected function good( $message ) {
        return [
            'status'  => self::STATUS_GOOD,
            'message' => $message,
            'items'   => [],
        ];
    }

    protected function result( $status, $message, $items, $action = '' ) {
        return [
            'status'  => $status,
            'message' => $message,
            'items'   => array_slice( array_values( $items ), 0, self::MAX_ITEMS ),
            'total'   => count( $items ),
            'action'  => $action,
        ];
    }
}
