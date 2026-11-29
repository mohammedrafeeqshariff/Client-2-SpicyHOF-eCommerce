<?php

namespace Twnt4All\Vendor\BackgroundProcessing\Classes;

/**
 * Abstract Async_Request class.
 *
 * @abstract
 */
abstract class Async_Request
{

    /**
     * Prefix
     *
     * (default value: 'wp')
     *
     * @var string
     * @access protected
     */
    protected $prefix = 'wp';

    /**
     * Action
     *
     * (default value: 'async_request')
     *
     * @var string
     * @access protected
     */
    protected $action = 'async_request';

    /**
     * Identifier
     *
     * @var mixed
     * @access protected
     */
    protected $identifier;

    /**
     * Data
     *
     * (default value: array())
     *
     * @var array
     * @access protected
     */
    protected $data = array();

    /**
     * Initiate new async request
     */
    public function __construct()
    {
        $this->identifier = $this->prefix . '_' . $this->action;

        add_action( 'wp_ajax_' . $this->identifier, array( $this, 'maybe_handle' ) );
        add_action( 'wp_ajax_nopriv_' . $this->identifier, array( $this, 'maybe_handle' ) );
    }

    /**
     * Set data used during the request
     *
     * @param array $data Data.
     *
     * @return $this
     */
    public function data( $data )
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Dispatch the async request
     *
     * @return array|\WP_Error
     */
    public function dispatch()
    {
        $url  = add_query_arg( $this->get_query_args(), $this->get_query_url() );
        $args = $this->get_post_args();

        return wp_remote_post( esc_url_raw( $url ), $args );
    }

    /**
     * Get query args
     *
     * @return array
     */
    protected function get_query_args()
    {
        if ( property_exists( $this, 'query_args' ) ) {
            return $this->query_args;
        }

        return array(
            'action' => $this->identifier,
            'nonce'  => wp_create_nonce( $this->identifier ),
        );
    }

    /**
     * Get query URL
     *
     * @return string
     */
    protected function get_query_url()
    {
        if ( property_exists( $this, 'query_url' ) ) {
            return $this->query_url;
        }

        return admin_url( 'admin-ajax.php' );
    }

    /**
     * Get post args
     *
     * @return array
     */
    protected function get_post_args()
    {
        if ( property_exists( $this, 'post_args' ) ) {
            return $this->post_args;
        }

        return array(
            'timeout'   => 0.01,
            'blocking'  => false,
            'body'      => $this->data,
            // SECURITY: never forward $_COOKIE to the loopback request as-is —
            // it can contain WordPress auth cookies (logged_in_*, wordpress_*,
            // wordpress_sec_*, wordpress_logged_in_*) which would let a
            // compromised intermediary hijack the session. We filter them out
            // before shipping so only innocuous cookies (locale, cart, etc.)
            // travel with the loopback POST.
            'cookies'   => $this->safe_cookies(),
            'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
        );
    }

    /**
     * Returns a copy of $_COOKIE with WordPress authentication cookies stripped
     * out so a background loopback request cannot carry a valid session.
     *
     * @return array<string,string>
     */
    protected function safe_cookies()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter of the cookie jar for a self-loopback ; nonce is verified downstream in maybe_handle().
        $cookies = isset( $_COOKIE ) && is_array( $_COOKIE ) ? $_COOKIE : array();
        $filtered = array();
        foreach ( $cookies as $name => $value ) {
            $lname = strtolower( (string) $name );
            if ( strpos( $lname, 'wordpress' ) === 0
                || strpos( $lname, 'wp-' ) === 0
                || strpos( $lname, 'wp_' ) === 0
                || strpos( $lname, 'logged_in' ) !== false
                || strpos( $lname, 'sec_' ) !== false
                || strpos( $lname, 'auth' ) !== false ) {
                continue;
            }
            $filtered[ (string) $name ] = is_scalar( $value ) ? (string) $value : '';
        }
        return $filtered;
    }

    /**
     * Maybe handle
     *
     * Check for correct nonce and pass to handler.
     */
    public function maybe_handle()
    {
        // Don't lock up other requests while processing
        session_write_close();

        check_ajax_referer( $this->identifier, 'nonce' );

        $this->handle();

        wp_die();
    }

    /**
     * Handle
     *
     * Override this method to perform any actions required
     * during the async request.
     */
    abstract protected function handle();

}