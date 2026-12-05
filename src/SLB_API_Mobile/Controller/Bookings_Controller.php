<?php
// phpcs:ignoreFile WordPress.DB.PreparedSQL.NotPrepared

namespace SLB_API_Mobile\Controller;

use SLN_Enum_BookingOrigin;
use WP_REST_Server;
use WP_Error;
use SLN_Plugin;
use WP_Query;
use WP_User;
use SLN_Enum_BookingStatus;
use SLN_Wrapper_Booking_Builder;
use SLN_Metabox_Helper;
use SLN_Enum_CheckoutFields;
use SLN_Wrapper_Booking;
use SLN_Wrapper_Customer;
use SLN_Helper_RateLimiter;
use SLN_Helper_RecaptchaVerifier;
use SLN_Helper_Multilingual;

class Bookings_Controller extends REST_Controller
{
    const POST_TYPE = SLN_Plugin::POST_TYPE_BOOKING;

    /**
     * PWA Upcoming chips go up to 1 week. Anything larger is treated as a dump
     * of the whole future book (CVE-2026-17020).
     */
    const UPCOMING_HOURS_MAX = 168;

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'bookings';
    protected $booking_id;
    protected $customer_id;
    protected $request;

    /**
     * Assistant conflicts found by the last create/update, returned with the 409.
     *
     * @var string[]
     */
    protected $conflicts = array();

    /**
     * Availability rules broken by the last create/update, returned with the 409.
     *
     * @var array[]
     */
    protected $violations = array();

    /**
     * "Customer · weekday date · from → to · assistants" of the refused booking.
     *
     * @var string
     */
    protected $conflict_summary = '';

    public function register_routes() {

        register_rest_route( $this->namespace, '/' . $this->rest_base, array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_items' ),
                'permission_callback' => array( $this, 'get_items_permissions_check' ),
                'args'		      => apply_filters('sln_api_bookings_register_routes_get_items_args', array(
                    'search' => array(
                        'description' => __( 'Search string.', 'salon-booking-system' ),
                        'type'        => 'string',
                        'default'     => '',
                    ),
                    'services' => array(
                        'description' => __( 'Services ids.', 'salon-booking-system' ),
                        'type'        => 'array',
                        'items'       => array(
                            'type' => 'integer',
                        ),
                    ),
                    'customers' => array(
                        'description' => __( 'Customers ids.', 'salon-booking-system' ),
                        'type'        => 'array',
                        'items'       => array(
                            'type' => 'integer',
                        ),
                    ),
                    'shop' => array(
                        'description' => __( 'Shop id.', 'salon-booking-system' ),
                        'type'        => 'integer',
                    ),
                    'start_date' => array(
                        'description'       => __('Start date.', 'salon-booking-system'),
                        'type'              => 'string',
                        'format'            => 'YYYY-MM-DD',
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
                    ),
                    'end_date' => array(
                        'description'       => __('End date.', 'salon-booking-system'),
                        'type'              => 'string',
                        'format'            => 'YYYY-MM-DD',
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
                    ),
                    'statuses' => array(
			'description'       => __('Booking statuses.', 'salon-booking-system'),
			'type'              => 'array',
			'items'		    => array(
			    'type' => 'string',
			    'enum' => array(
				SLN_Enum_BookingStatus::PENDING_PAYMENT,
				SLN_Enum_BookingStatus::PENDING,
				SLN_Enum_BookingStatus::ERROR,
				SLN_Enum_BookingStatus::PAID,
				SLN_Enum_BookingStatus::PAY_LATER,
				SLN_Enum_BookingStatus::CANCELED,
				SLN_Enum_BookingStatus::CONFIRMED,
			    ),
			),
			'default' => array(
			    SLN_Enum_BookingStatus::PAID,
			    SLN_Enum_BookingStatus::PAY_LATER,
			    SLN_Enum_BookingStatus::CONFIRMED,
			    SLN_Enum_BookingStatus::PENDING,
			),
                    ),
                    'order'      => array(
                        'description' => __('Order.', 'salon-booking-system'),
                        'type'        => 'string',
                        'enum'        => array('asc', 'desc'),
                        'default'     => 'asc',
                    ),
                    'orderby'      => array(
                        'description' => __('Order by.', 'salon-booking-system'),
                        'type'        => 'string',
                        'enum'        => array('id', 'date_time'),
                        'default'     => 'id',
                    ),
                    'per_page'      => array(
                        'description' => __('Per page.', 'salon-booking-system'),
                        'type'        => 'integer',
                        'default'     => 10,
                    ),
                    'page'      => array(
                        'description' => __('Page.', 'salon-booking-system'),
                        'type'        => 'integer',
                        'default'     => 1,
                    ),
                    'offset'      => array(
                        'description' => __('Offset.', 'salon-booking-system'),
                        'type'        => 'integer',
                    ),
                )),
            ),
            array(
                'methods'   => WP_REST_Server::CREATABLE,
                'callback'  => array( $this, 'create_item' ),
		'permission_callback' => array( $this, 'create_item_permissions_check' ),
                'args'	    => $this->get_endpoint_args_for_item_schema( WP_REST_Server::CREATABLE ),
            ),
            'schema' => array( $this, 'get_public_item_schema' ),
        ) );

        register_rest_route( $this->namespace, '/' . $this->rest_base . '/upcoming', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_upcoming_items' ),
                'permission_callback' => array( $this, 'get_items_permissions_check' ),
                'args' => apply_filters('sln_api_bookings_register_routes_get_upcoming_items_args', array(
                    'hours' => array(
                        'description'       => __('Hours.', 'salon-booking-system'),
                        'type'              => 'integer',
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
			'required'          => true,
                        'minimum'           => 1,
                        'maximum'           => self::UPCOMING_HOURS_MAX,
                    ),
		    'statuses' => array(
			'description'       => __('Booking statuses.', 'salon-booking-system'),
			'type'              => 'array',
			'items'		    => array(
			    'type' => 'string',
			    'enum' => array(
				SLN_Enum_BookingStatus::PENDING_PAYMENT,
				SLN_Enum_BookingStatus::PENDING,
				SLN_Enum_BookingStatus::ERROR,
				SLN_Enum_BookingStatus::PAID,
				SLN_Enum_BookingStatus::PAY_LATER,
				SLN_Enum_BookingStatus::CANCELED,
				SLN_Enum_BookingStatus::CONFIRMED,
			    ),
			),
			'default' => array(
			    SLN_Enum_BookingStatus::PAID,
			    SLN_Enum_BookingStatus::PAY_LATER,
			    SLN_Enum_BookingStatus::CONFIRMED,
			    SLN_Enum_BookingStatus::PENDING,
			),
                    ),
                )),
            ),
            'schema' => array( $this, 'get_public_item_schema' ),
        ) );

        register_rest_route( $this->namespace, '/' . $this->rest_base . '/stats', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_stats' ),
                'permission_callback' => array( $this, 'get_items_permissions_check' ),
                'args' => apply_filters('sln_api_bookings_register_routes_get_stats_args', array(
                    'start_date' => array(
                        'description'       => __('Start date.', 'salon-booking-system'),
                        'type'              => 'string',
                        'format'            => 'YYYY-MM-DD',
                        'required'          => true,
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
                        'default'           => current_time('Y-01-01'),
                    ),
                    'end_date' => array(
                        'description'       => __('End date.', 'salon-booking-system'),
                        'type'              => 'string',
                        'format'            => 'YYYY-MM-DD',
                        'required'          => true,
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
                        'default'           => current_time('Y-12-31'),
                    ),
                    'group_by' => array(
                        'description' => __( 'Group by.', 'salon-booking-system' ),
                        'type'        => 'string',
                        'enum'        => array('day', 'month', 'year'),
                        'required'    => true,
                        'default'     => 'month',
                    ),
                )),
            ),
        ) );

        register_rest_route( $this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)', array(
            'args' => array(
                'id' => array(
                    'description' => __( 'Unique identifier for the resource.', 'salon-booking-system' ),
                    'type'        => 'integer',
                    'required'    => true,
                ),
            ),
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_item' ),
                'permission_callback' => array( $this, 'get_item_permissions_check' ),
                'args'                => array(
                    'context' => $this->get_context_param( array( 'default' => 'view' ) ),
                ),
            ),
            array(
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => array( $this, 'update_item' ),
                'permission_callback' => array( $this, 'get_item_permissions_check' ),
                'args'                => $this->get_endpoint_args_for_item_schema( WP_REST_Server::EDITABLE ),
            ),
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( $this, 'delete_item' ),
                'permission_callback' => array( $this, 'delete_item_permissions_check' ),
            ),
            'schema' => array( $this, 'get_public_item_schema' ),
        ) );

        register_rest_route( $this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)/pay-remaining-amount', array(
            'args' => array(
                'id' => array(
                    'description' => __( 'Unique identifier for the resource.', 'salon-booking-system' ),
                    'type'        => 'integer',
                    'required'    => true,
                ),
            ),
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'pay_remaining_amount' ),
                'permission_callback' => array( $this, 'get_item_permissions_check' ),
            ),
        ) );

        register_rest_route( $this->namespace, '/' . $this->rest_base . '/no-show', array(
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'toggle_no_show' ),
                'permission_callback' => array( $this, 'update_item_permissions_check' ),
                'args'                => array(
                    'bookingId' => array(
                        'description' => __( 'Booking ID.', 'salon-booking-system' ),
                        'type'        => 'integer',
                        'required'    => true,
                    ),
                    'noShow' => array(
                        'description' => __( 'No-show status (0 or 1).', 'salon-booking-system' ),
                        'type'        => 'integer',
                        'required'    => true,
                    ),
                ),
            ),
        ) );
    }

    /**
     * Collection routes on the mobile API are a staff surface. The inherited
     * check only requires post-type `read`, which a Subscriber has — the same
     * gap that left /bookings/upcoming open on the public API (CVE-2026-17020).
     */
    public function get_items_permissions_check( $request )
    {
        if ( ! $this->current_user_can_list_bookings() ) {
            return new WP_Error( 'salon_rest_cannot_view', __( 'Sorry, you cannot list resources.', 'salon-booking-system' ), array( 'status' => rest_authorization_required_code() ) );
        }

        return true;
    }

    /**
     * Per-id reads on the mobile API are also staff-only. A customer viewing
     * their own booking uses the public API + ownership check, not this controller.
     */
    public function get_item_permissions_check( $request )
    {
        if ( ! $this->current_user_can_list_bookings() ) {
            return new WP_Error( 'salon_rest_cannot_view', __( 'Sorry, you cannot view resource.', 'salon-booking-system' ), array( 'status' => rest_authorization_required_code() ) );
        }

        return true;
    }

    protected function current_user_can_list_bookings()
    {
        if ( current_user_can('manage_options') || current_user_can('manage_salon') ) {
            return true;
        }

        $user = wp_get_current_user();
        if ( ! $user || ! $user->ID ) {
            return false;
        }

        return in_array('shop_manager', (array) $user->roles, true)
            || in_array('sln_shop_manager', (array) $user->roles, true);
    }

    protected function sanitize_upcoming_hours( $hours )
    {
        $hours = (int) $hours;
        if ( $hours < 1 ) {
            return 1;
        }
        if ( $hours > self::UPCOMING_HOURS_MAX ) {
            return self::UPCOMING_HOURS_MAX;
        }
        return $hours;
    }

    /**
     * Object-level authorization for a single booking (mirrors the public API).
     */
    protected function current_user_can_access_booking($booking, $allowOwner = true)
    {
        if (current_user_can('manage_options') || current_user_can('manage_salon') || $this->current_user_can_list_bookings()) {
            if (!($booking instanceof SLN_Wrapper_Booking)) {
                try {
                    $booking = new SLN_Wrapper_Booking(intval($booking));
                } catch (\Exception $e) {
                    return false;
                }
            }
            if (!$booking || !$booking->getId()) {
                return false;
            }

            $currentUserId    = get_current_user_id();
            $currentUserRoles = (array) wp_get_current_user()->roles;

            if (in_array(SLN_Plugin::USER_ROLE_STAFF, $currentUserRoles, true) || in_array(SLN_Plugin::USER_ROLE_WORKER, $currentUserRoles, true)) {
                $plugin        = SLN_Plugin::getInstance();
                $assistantsIDs = array();
                $attendants    = $plugin->getRepository(SLN_Plugin::POST_TYPE_ATTENDANT)->getAll();
                foreach ($attendants as $attendant) {
                    if ($attendant->getMeta('staff_member_id') == $currentUserId && $attendant->getIsStaffMemberAssignedToBookingsOnly()) {
                        $assistantsIDs[] = $attendant->getId();
                    }
                }
                if (empty($assistantsIDs)) {
                    return true;
                }
                return (bool) array_intersect($assistantsIDs, $booking->getAttendantsIds());
            }

            return true;
        }

        if (!($booking instanceof SLN_Wrapper_Booking)) {
            try {
                $booking = new SLN_Wrapper_Booking(intval($booking));
            } catch (\Exception $e) {
                return false;
            }
        }
        if (!$booking || !$booking->getId()) {
            return false;
        }

        return $allowOwner && get_current_user_id() > 0 && intval($booking->getUserId()) === intval(get_current_user_id());
    }

    public function get_stats( $request )
    {
        global $wpdb;

        $formats = array(
            'day'   => '%e',
            'month' => '%c',
            'year'  => '%Y',
        );

        $periods = array(
            'day'   => array(
                'interval' => '1D',
                'format'   => 'j',
            ),
            'month'   => array(
                'interval' => '1M',
                'format'   => 'n',
            ),
            'year'   => array(
                'interval' => '1Y',
                'format'   => 'Y',
            ),
        );

        $p = $periods[$request->get_param('group_by')];

        $datePeriod = new \DatePeriod(
            new \DateTime($request->get_param('start_date')),
            new \DateInterval('P'.$p['interval']),
            (new \DateTime($request->get_param('end_date')))->modify('+1 day')
        );

        $stats = array();

        foreach ($datePeriod as $date) {
            $stats[$date->format($p['format'])] = array(
                'unit_type'      => $request->get_param('group_by'),
                'unit_value'     => $date->format($p['format']),
                'bookings_count' => 0,
            );
        }

        $format = $formats[$request->get_param('group_by')];

	$sql_joins = "INNER JOIN {$wpdb->prefix}postmeta pm ON p.id = pm.post_id
		    AND pm.meta_key = '_sln_booking_date'
		    AND DATE(pm.meta_value) >= '".(new \SLN_DateTime($request->get_param('start_date')))->format('Y-m-d')."'
		    AND DATE(pm.meta_value) <= '".(new \SLN_DateTime($request->get_param('end_date')))->format('Y-m-d')."'";


	$sql_joins = apply_filters('sln_api_bookings_get_stats_sql_joins', $sql_joins, $request);

        $results = $wpdb->get_results("
            SELECT
                COUNT(DISTINCT p.ID) as bookings_count,
                DATE_FORMAT(pm.meta_value, '".$format."') as unit_value
            FROM {$wpdb->prefix}posts p
            {$sql_joins}
            WHERE
                p.post_type = '".self::POST_TYPE."'
	    AND
		p.post_status <> 'trash'
            GROUP BY
                DATE_FORMAT(pm.meta_value, '".$format."')",
            OBJECT
        );

        foreach ($results as $result) {
            $stats[$result->unit_value] = array(
                'unit_type'      => $request->get_param('group_by'),
                'unit_value'     => $result->unit_value,
                'bookings_count' => (int)$result->bookings_count,
            );
        }

        return $this->success_response(array('items' => array_values($stats)));
    }

    public function get_items( $request )
    {
        if( ! $this->current_user_can_list_bookings() ){
            return rest_ensure_response( array(
                'status' => '403',
                ) );
        }
        $prepared_args          = array();
        $prepared_args['order'] = $request->get_param('order');
        $prepared_args['order'] = isset($prepared_args['order']) && in_array(strtolower($prepared_args['order']), array('asc', 'desc')) ? $prepared_args['order'] : 'asc';

        $prepared_args['posts_per_page'] = $request->get_param('per_page');

        $request['orderby'] = $request->get_param('orderby');
        $request['page']    = $request->get_param('page');

        if ( ! empty( $request['offset'] ) ) {
            $prepared_args['offset'] = $request['offset'];
        } else {
            $prepared_args['offset'] = ( $request['page'] - 1 ) * $prepared_args['posts_per_page'];
        }

        $orderby_possibles = array(
            'id'        => array('orderby' => 'ID'),
            'date_time' => array(
		'meta_query' => array(
		    'booking_date' => array(
			'key'	  => '_sln_booking_date',
			'type'    => 'DATE',
			'compare' => 'EXISTS',
		    ),
		    'booking_time' => array(
			'key'	  => '_sln_booking_time',
			'type'    => 'TIME',
			'compare' => 'EXISTS',
		    ),
		),
		'orderby' => 'booking_date booking_time',
            ),
        );

        $prepared_args = array_merge($prepared_args, $orderby_possibles[ $request['orderby'] ]);
        $prepared_args['post_type']   = self::POST_TYPE;
        $prepared_args['post_status'] = $request->get_param('statuses');

        if ($request->get_param('start_date')) {

            if ( ! isset( $prepared_args['meta_query'] ) ) {
                $prepared_args['meta_query'] = array();
            }

	    $_start_date = $request->get_param('start_date');

	    $_meta = array();

            $_meta[] = array(
                'key'     => '_sln_booking_date',
                'value'   => $_start_date,
                'compare' => '>=',
                'type'    => 'DATE',
            );

	    $prepared_args['meta_query'][] = $_meta;
        }

        if ($request->get_param('end_date')) {

            if ( ! isset( $prepared_args['meta_query'] ) ) {
                $prepared_args['meta_query'] = array();
            }

	    $_end_date = $request->get_param('end_date');

	    $_meta = array();

            $_meta[] = array(
                'key'     => '_sln_booking_date',
                'value'   => $_end_date,
                'compare' => '<=',
                'type'    => 'DATE',
            );

	    $prepared_args['meta_query'][] = $_meta;
        }

        if ($request->get_param('customers')) {
            $prepared_args['author__in'] = $request->get_param('customers');
        }

        if ($request->get_param('shop')) {
            if ( ! isset( $prepared_args['meta_query'] ) ) {
                $prepared_args['meta_query'] = array();
            }

            // Include bookings with matching shop OR no shop (for backward compatibility)
            $prepared_args['meta_query'][] = array(
                'relation' => 'OR',
                array(
                    'key'     => '_sln_booking_shop',
                    'value'   => $request->get_param('shop'),
                    'compare' => '=',
                ),
                array(
                    'key'     => '_sln_booking_shop',
                    'compare' => 'NOT EXISTS',
                ),
            );
        }

        if ($request->get_param('services')) {

            if ( ! isset( $prepared_args['meta_query'] ) ) {
                $prepared_args['meta_query'] = array();
            }

            $prepared_args['meta_query'][] = array(
                'key'     => '_sln_booking_services',
                'value'   => implode('|', array_map(function ($v) {
                    return sprintf('\"service\"\;\i\:%s\;', $v);
                }, $request->get_param('services'))),
                'compare' => 'REGEXP',
            );
        }

        $s = $request->get_param('search');

        if ($s !== '') {

            if ( ! isset( $prepared_args['meta_query'] ) ) {
                $prepared_args['meta_query'] = array();
            }

            $prepared_args['meta_query'][] = array(
                'relation' => 'OR',
                array(
                    'key'     => '_sln_booking_firstname',
                    'value'   => $s,
                    'compare' => 'LIKE',
                ),
                array(
                    'key'     => '_sln_booking_lastname',
                    'value'   => $s,
                    'compare' => 'LIKE',
                ),
                array(
                    'key'     => '_sln_booking_email',
                    'value'   => $s,
                    'compare' => 'LIKE',
                ),
                array(
                    'key'     => '_sln_booking_phone',
                    'value'   => $s,
                    'compare' => 'LIKE',
                ),
            );
        }

        $bookings = array();
        $plugin = SLN_Plugin::getInstance();

        $isCurrUserAtt = false;
        $assistantsIDs = array();
        $currentUserRoles = wp_get_current_user()->roles;
        if (in_array(SLN_Plugin::USER_ROLE_STAFF, $currentUserRoles) || in_array(SLN_Plugin::USER_ROLE_WORKER, $currentUserRoles)) {
            $isCurrUserAtt = true;

            $repo       = $plugin->getRepository(SLN_Plugin::POST_TYPE_ATTENDANT);
            $attendants = $repo->getAll();

            foreach ($attendants as $attendant) {
                if ($attendant->getMeta('staff_member_id') == get_current_user_id() && $attendant->getIsStaffMemberAssignedToBookingsOnly()) {
                    $assistantsIDs[] = $attendant->getId();
                }
            }
        }

	$prepared_args = apply_filters('sln_api_bookings_get_items_prepared_args', $prepared_args, $request);

        $query = new WP_Query( $prepared_args );

        try {
            foreach ( $query->posts as $booking ) {
                $data        = $this->prepare_item_for_response( $booking, $request );
                if (!$isCurrUserAtt || empty($assistantsIDs) || ($isCurrUserAtt && array_intersect($assistantsIDs, $data->getAttendantsIds()))) {
                    $bookings[] = $this->prepare_response_for_collection($data);
                }
            }
        } catch (\Exception $ex) {
            return new WP_Error( 'salon_rest_cannot_view', __( sprintf('Sorry, resource list error (%s).', $ex->getMessage()), 'salon-booking-system' ), array( 'status' => 404 ) );
        }

        $response = $this->success_response(array('items' => $bookings));

        // Store pagination values for headers then unset for count query.
        $per_page = (int) $prepared_args['posts_per_page'];
        $page     = ceil( ( ( (int) $prepared_args['offset'] ) / $per_page ) + 1 );

	$prepared_args['fields'] = 'ID';

        $total = $query->found_posts;

        if ( $total < 1 ) {
            // Out-of-bounds, run the query again without LIMIT for total count.
            unset( $prepared_args['posts_per_page'] );
            unset( $prepared_args['offset'] );
            $count_query = new WP_Query( $prepared_args );
            $total = $count_query->found_posts;
        }

        $response->header( 'X-WP-Total', (int) $total );

        $max_pages = ceil( $total / $per_page );

        $response->header( 'X-WP-TotalPages', (int) $max_pages );

        $base = add_query_arg( $request->get_query_params(), rest_url( sprintf( '/%s/%s', $this->namespace, $this->rest_base ) ) );

        if ( $page > 1 ) {
            $prev_page = $page - 1;
            if ( $prev_page > $max_pages ) {
                $prev_page = $max_pages;
            }
            $prev_link = add_query_arg( 'page', $prev_page, $base );
            $response->link_header( 'prev', $prev_link );
        }

        if ( $max_pages > $page ) {
            $next_page = $page + 1;
            $next_link = add_query_arg( 'page', $next_page, $base );
            $response->link_header( 'next', $next_link );
        }

        return $response;
    }

    public function get_upcoming_items( $request )
    {
	$current_datetime = \SLN_TimeFunc::currentDateTime();

	$from_date = $current_datetime->format('Y-m-d');
	$from_time = $current_datetime->format('H:i:s');

	$hours = $this->sanitize_upcoming_hours($request['hours']);
	$to_datetime = $current_datetime->add(new \DateInterval('PT'.($hours * 3600).'S'));

	$to_date = $to_datetime->format('Y-m-d');
	$to_time = $to_datetime->format('H:i:s');

	$prepared_args = array(
	    'orderby'	    => 'sln_booking_date sln_booking_time',
	    'order'	    => 'ASC',
	    'post_type'	    => self::POST_TYPE,
	    'post_status'   => $request->get_param('statuses'),
        'nopaging'      => true
	);

	if ($from_date === $to_date) {

	    $prepared_args1 = array_merge($prepared_args, array(
		'meta_query' => array(
		    array(
			'sln_booking_date' => array(
			    'key'     => '_sln_booking_date',
			    'value'   => $from_date,
			    'compare' => '=',
			    'type'    => 'DATE',
			),
			'sln_booking_time' => array(
			    'key'     => '_sln_booking_time',
			    'value'   => $from_time,
			    'compare' => '>=',
			    'type'    => 'TIME',
			),
			array(
			    'key'     => '_sln_booking_time',
			    'value'   => $to_time,
			    'compare' => '<=',
			    'type'    => 'TIME',
			),
		    ),
		),
	    ));

	    $query1 = new WP_Query( apply_filters('sln_api_bookings_get_upcoming_items_prepared_args', $prepared_args1, $request) );
	    $posts  = $query1->posts;

	} else {

	    $prepared_args1 = array_merge($prepared_args, array(
		'meta_query' => array(
		    array(
			'sln_booking_date' => array(
			    'key'     => '_sln_booking_date',
			    'value'   => $from_date,
			    'compare' => '=',
			    'type'    => 'DATE',
			),
			'sln_booking_time' => array(
			    'key'     => '_sln_booking_time',
			    'value'   => $from_time,
			    'compare' => '>=',
			    'type'    => 'TIME',
			),
		    ),
		),
	    ));

	    $prepared_args2 = array_merge($prepared_args, array(
		'meta_query' => array(
		    array(
			'sln_booking_date' => array(
			    'key'     => '_sln_booking_date',
			    'value'   => $from_date,
			    'compare' => '>',
			    'type'    => 'DATE',
			),
			array(
			    'key'     => '_sln_booking_date',
			    'value'   => $to_date,
			    'compare' => '<',
			    'type'    => 'DATE',
			),
			'sln_booking_time' => array(
			    'key'     => '_sln_booking_time',
			    'compare' => 'EXISTS',
			    'type'    => 'TIME',
			),
		    ),
		),
	    ));

	    $prepared_args3 = array_merge($prepared_args, array(
		'meta_query' => array(
		    array(
			'sln_booking_date' => array(
			    'key'     => '_sln_booking_date',
			    'value'   => $to_date,
			    'compare' => '=',
			    'type'    => 'DATE',
			),
			'sln_booking_time' => array(
			    'key'     => '_sln_booking_time',
			    'value'   => $to_time,
			    'compare' => '<=',
			    'type'    => 'TIME',
			),
		    ),
		),
	    ));

	    $query1 = new WP_Query( apply_filters('sln_api_bookings_get_upcoming_items_prepared_args', $prepared_args1, $request) );
	    $query2 = new WP_Query( apply_filters('sln_api_bookings_get_upcoming_items_prepared_args', $prepared_args2, $request) );
	    $query3 = new WP_Query( apply_filters('sln_api_bookings_get_upcoming_items_prepared_args', $prepared_args3, $request) );

	    $posts = array_merge($query1->posts, $query2->posts, $query3->posts);
	}

        $bookings = array();
        $plugin = SLN_Plugin::getInstance();

        $isCurrUserAtt = false;
        $assistantsIDs = array();
        $currentUserRoles = wp_get_current_user()->roles;
        if (in_array(SLN_Plugin::USER_ROLE_STAFF, $currentUserRoles) || in_array(SLN_Plugin::USER_ROLE_WORKER, $currentUserRoles)) {
            $isCurrUserAtt = true;

            $repo       = $plugin->getRepository(SLN_Plugin::POST_TYPE_ATTENDANT);
            $attendants = $repo->getAll();

            foreach ($attendants as $attendant) {
                if ($attendant->getMeta('staff_member_id') == get_current_user_id() && $attendant->getIsStaffMemberAssignedToBookingsOnly()) {
                    $assistantsIDs[] = $attendant->getId();
                }
            }
        }

        try {
            foreach ( $posts as $booking ) {
                $data        = $this->prepare_item_for_response( $booking, $request );
                if (!$isCurrUserAtt || empty($assistantsIDs) || ($isCurrUserAtt && array_intersect($assistantsIDs, $data->getAttendantsIds()))) {
                    $bookings[] = $this->prepare_response_for_collection($data);
                }
            }
        } catch (\Exception $ex) {
            return new WP_Error( 'salon_rest_cannot_view', __( sprintf('Sorry, resource list error (%s).', $ex->getMessage()), 'salon-booking-system' ), array( 'status' => 404 ) );
        }

        $response = $this->success_response(array('items' => $bookings));

        return $response;
    }

    public function prepare_item_for_response( $booking, $request )
    {
        return SLN_Plugin::getInstance()->createBooking($booking);
    }

    /**
     * Featured image URL (thumbnail size) for mobile UI chips.
     *
     * @param \SLN_Wrapper_AttendantInterface|array|null $attendant
     * @return string
     */
    protected function get_attendant_thumbnail_url_for_response( $attendant ) {
        if ( empty( $attendant ) ) {
            return '';
        }
        if ( is_array( $attendant ) ) {
            foreach ( $attendant as $att ) {
                if ( ! $att || ! is_object( $att ) || ! method_exists( $att, 'getId' ) ) {
                    continue;
                }
                $thumb = wp_get_attachment_image_url( (int) get_post_thumbnail_id( $att->getId() ), 'thumbnail' );
                if ( $thumb ) {
                    return $thumb;
                }
            }
            return '';
        }
        if ( is_object( $attendant ) && method_exists( $attendant, 'getId' ) ) {
            $thumb = wp_get_attachment_image_url( (int) get_post_thumbnail_id( $attendant->getId() ), 'thumbnail' );
            return $thumb ? $thumb : '';
        }
        return '';
    }

    public function prepare_response_for_collection($booking)
    {
        $tmp_services = $booking->getBookingServices();
        $tmp_services = $tmp_services ? $tmp_services->getItems() : array();
        $services     = array();

        foreach ($tmp_services as $service) {
            if($attendant = $service->getAttendant()){
                if(!is_array($attendant)){
                    $attName = $attendant->getName();
                    $attId = $attendant->getId();
                }else{
                    $attName = \SLN_Wrapper_Attendant::implodeArrayAttendantsName(', ', $attendant);
                    $attId = \SLN_Wrapper_Attendant::getArrayAttendantsValue('getId', $attendant);
                }
            }else{
                $attName = null;
                $attId = null;
            }
            $assistant_image_url = $this->get_attendant_thumbnail_url_for_response( ! empty( $attendant ) ? $attendant : null );
            $services[] = array(
                'start_at'       => $service->getStartsAt()->format('H:i'),
                'end_at'         => $service->getEndsAt()->format('H:i'),
                'service_id'     => $service->getService() ? $service->getService()->getId() : null,
                'service_name'   => $service->getService() ? $service->getService()->getName() : null,
                'service_price'  => $service->getService() ? $service->getService()->getPrice() : null,
                'assistant_id'   => $attId,
                'assistant_name' => $attName,
                'assistant_image_url' => $assistant_image_url,
                'resource_id'   => $service->getResource() ? $service->getResource()->getId() : null,
                'resource_name' => $service->getResource() ? $service->getResource()->getTitle() : null,
            );
        }

        $tmp_discounts  = $booking->getMeta('discounts') ? $booking->getMeta('discounts') : array();
        $discounts      = array();

        foreach($tmp_discounts as $discountID) {
            $discount = new \SLB_Discount_Wrapper_Discount($discountID);
            $discounts[] = array(
                'id'            => $discount->getId(),
                'name'          => $discount->getName(),
                'amount'        => $discount->getAmount(),
                'type'          => $discount->getAmountType(),
                'amount_string' => $discount->getAmountString(),
            );
        }

        $tmp_discounts  = $booking->getMeta('discounts') ? $booking->getMeta('discounts') : array();
        $discounts      = array();

        foreach($tmp_discounts as $discountID) {
            $discount = new \SLB_Discount_Wrapper_Discount($discountID);
            $discounts[] = array(
                'id'            => $discount->getId(),
                'name'          => $discount->getName(),
                'amount'        => $discount->getAmount(),
                'type'          => $discount->getAmountType(),
                'amount_string' => $discount->getAmountString(),
            );
        }

        $booking_fields = SLN_Enum_CheckoutFields::forBooking();
        $custom_fields  = array();

        foreach($booking_fields as $field) {
            if (!$field->isAdditional()) {
                continue;
            }
            $value = $field->isCustomer() && $booking->getCustomer() && $field->isAdditional() ? $field->getValue($booking->getCustomer()->getId())
            : (in_array('_sln_booking_' . $field['key'], get_post_custom_keys($booking->getId()) ?? array()) ? $booking->getMeta($field['key']) : (null !== $field['default_value'] ? $field['default_value'] : ''));
            $custom_fields[] = array(
                'key'         => $field['key'],
                'value'       => $value,
                'label'       => __(sprintf('%s', $field['label']), 'salon-booking-system'),
                'type'        => $field['type'],
                'is_customer' => (bool) $field->isCustomer(),
            );
        }

        $photos = $booking->getCustomer() ? $booking->getCustomer()->getPhotos() : array();

        $customer_personal_note = $booking->getCustomer() ? $booking->getCustomer()->getMeta('personal_note') : '';

        $customer_photos = array();

        foreach ($photos as $i => $photo) {
            $photo_url = wp_get_attachment_image_url($photo['attachment_id'], 'large');
            if (!$photo_url) {
                continue;
            }
            $customer_photos[] = array_merge($photo, array('url' => $photo_url));
        }

        usort($customer_photos, function ($a, $b) {
            $key = 'default';
            if ($a[$key] === $b[$key]) {
                return 0;
            }
            return $a[$key] > $b[$key] ? -1 : 1;
        });

        $response = array(
            'id'                  => $booking->getId(),
            'created'             => $booking->getPostDate()->getTimestamp(),
            'date'                => $booking->getDate()->format('Y-m-d'),
            'time'                => $booking->getTime()->format('H:i'),
            'status'              => $booking->getStatus(),
            'customer_id'         => $booking->getCustomer() ? $booking->getCustomer()->getId() : $booking->getCustomer(),
            'customer_first_name' => $booking->getFirstname(),
            'customer_last_name'  => $booking->getLastname(),
            'customer_email'      => $booking->getEmail(),
            'customer_phone_country_code' => $booking->getSmsPrefix(),
            'customer_phone'      => $booking->getPhone(),
            'customer_address'    => $booking->getAddress(),
            'customer_photos'     => $customer_photos,
            'customer_personal_note' => $customer_personal_note,
            'language'            => SLN_Helper_Multilingual::getBookingLanguage($booking),
            'services'            => $services,
            'discounts'           => $booking->getMeta('discounts') ? $booking->getMeta('discounts') : array(),
            'discounts_details'   => $discounts,
            'duration'            => $booking->getDuration()->format('H:i'),
            'amount'              => $booking->getAmount(),
            'deposit'             => $booking->getDeposit(),
            'paid_remained'       => $booking->getPaidRemainedAmount(),
            'currency'            => SLN_Plugin::getInstance()->getSettings()->getCurrencySymbol(),
            'transaction_id'      => $booking->getTransactionId(),
            'note'                => $booking->getNote(),
            'admin_note'          => $booking->getAdminNote(),
            'no_show'             => get_post_meta($booking->getId(), 'no_show', true) == 1,
            // Rules the booking breaks since it was saved anyway (empty when it breaks none).
            'availability_violations' => array_map(function ($violation) {
                return array('title' => $violation['title'], 'message' => $violation['message']);
            }, \SLN_Helper_AvailabilityViolations::getForcedViolations($booking->getId())),
            'rating'              => $booking->getRating(),
            'feedback'            => $this->get_booking_feedback($booking->getId()),
            'custom_fields'       => $custom_fields,
        );

        if ( ! $this->current_user_can_list_bookings() ) {
            unset($response['admin_note']);
        }

	return apply_filters('sln_api_bookings_prepare_response_for_collection', $response, $booking);
    }

    /**
     * Get booking feedback/review comment
     * 
     * @param int $booking_id
     * @return string
     */
    private function get_booking_feedback($booking_id)
    {
        $comments = get_comments("post_id={$booking_id}&type=sln_review&status=approve");
        $comment  = isset($comments[0]) ? $comments[0] : null;
        
        return !empty($comment) ? $comment->comment_content : '';
    }

    /**
     * Check permissions for creating a booking via Mobile REST API
     * Implements bot protection using reCAPTCHA
     * 
     * @param WP_REST_Request $request
     * @return bool|WP_Error
     */
    public function create_item_permissions_check( $request )
    {
        // If user is logged in and has proper capabilities, allow
        if (is_user_logged_in() && current_user_can('edit_posts')) {
            return true;
        }

        // Rate limiting check FIRST (prevents brute force before reCAPTCHA)
        if (class_exists('SLN_Helper_RateLimiter') && SLN_Helper_RateLimiter::isEnabled()) {
            if (!SLN_Helper_RateLimiter::checkRateLimit()) {
                SLN_Plugin::addLog('[Rate Limit] Mobile API booking creation blocked - too many attempts');
                return new WP_Error(
                    'salon_rest_rate_limit',
                    __('Too many booking attempts. Please try again in a few minutes.', 'salon-booking-system'),
                    array('status' => 429)
                );
            }
        }

        // For public bookings, require reCAPTCHA verification
        if (SLN_Helper_RecaptchaVerifier::isEnabled()) {
            $token = $request->get_param('recaptcha_token');
            
            if (!SLN_Helper_RecaptchaVerifier::verify($token, 'api_booking_create')) {
                SLN_Plugin::addLog('[reCAPTCHA] Mobile API booking creation blocked - verification failed');
                return new WP_Error(
                    'salon_rest_bot_detected',
                    __('Bot verification failed. Please try again.', 'salon-booking-system'),
                    array('status' => 403)
                );
            }
            
            SLN_Plugin::addLog('[reCAPTCHA] Mobile API booking creation verified successfully');
        }

        return true;
    }

    public function create_item( $request )
    {
        if ($request->get_param('id')) {

            $query = new WP_Query(array(
                'post_type' => self::POST_TYPE,
                'p'         => $request->get_param('id'),
            ));

            if ( $query->posts ) {
                return new WP_Error( 'salon_rest_cannot_view', __( 'Sorry, resource already exists.', 'salon-booking-system' ), array( 'status' => 409 ) );
            }
        }

        try {

	    do_action('sln_api_bookings_create_item_before_create_post', $request);

	    $customer_id = $request->get_param('customer_id');

	    if ( ! $customer_id && $request->get_param('customer_email') && $request->get_param('save_as_new_customer') ) {
		$customer_id = $this->create_new_customer($request);
	    }

            $this->validate_customer_id($customer_id);

            if ( $customer_id ) {
                $customer_data  = $this->get_customer_data_by_id($customer_id);
            }

            $cloned_request = clone $request;

            if ( ! empty( $customer_data ) ) {
                $cloned_request->set_default_params(array_merge($cloned_request->get_default_params(), $customer_data));
            }

            $data = $this->create_item_post($cloned_request, $customer_id);

        } catch (\Exception $ex) {
            if ( ! empty( $this->conflicts ) ) {
                return $this->conflict_error();
            }
            return new WP_Error( 'salon_rest_cannot_create', $ex->getMessage(), array( 'status' => $ex->getCode() ? $ex->getCode() : 404 ) );
        }

        $response = $this->success_response(array(
	    'id'	  => $data['id'],
	    'customer_id' => $data['customer_id']
	));

        $response->set_status(201);

        return $response;
    }

    /**
     * Staff accounts are booking operators: don't let one become the customer.
     * A booking they already own stays editable.
     *
     * @param int $customer_id
     * @param int $current_customer_id
     * @throws \Exception
     */
    protected function validate_customer_id($customer_id, $current_customer_id = 0)
    {
        if ( $customer_id && $customer_id != $current_customer_id && SLN_Wrapper_Customer::isStaff((int)$customer_id) ) {
            throw new \Exception(esc_html__( 'A staff account cannot be set as the booking customer.', 'salon-booking-system' ), 400);
        }
    }

    protected function get_customer_data_by_id($customer_id)
    {
        $user = new WP_User($customer_id);

        if( ! $user->ID ) {
	    throw new \Exception(esc_html__( "Customer doesn't exists.", 'salon-booking-system' ), 500);
        }

        return array(
            'customer_first_name' => $user->user_firstname,
            'customer_last_name'  => $user->user_lastname,
            'customer_email'      => $user->user_email,
            'customer_phone_country_code' => get_user_meta($user->ID, '_sln_sms_prefix', true),
            'customer_phone'      => get_user_meta($user->ID, '_sln_phone', true),
            'customer_address'    => get_user_meta($user->ID, '_sln_address', true),
            'language'            => SLN_Helper_Multilingual::sanitizeLanguageCode(get_user_meta($user->ID, '_sln_language', true)),
        );
    }

    protected function create_new_customer($request)
    {
	$email = $request->get_param('customer_email');

	if ( ! $email ) {
	    throw new \Exception(esc_html__( 'Customer email empty.', 'salon-booking-system' ));
	}

	$user = get_user_by('email', $email);

	if ( $user ) {
	    return SLN_Wrapper_Customer::isStaff($user) ? 0 : $user->ID;
	}

        $id = wp_create_user($email, wp_generate_password(), $email);

	if ( is_wp_error($id) ) {
	    throw new \Exception(esc_html__( 'Create new customer error.', 'salon-booking-system' ));
	}

        $id = wp_update_user(array(
            'ID'         => $id,
            'user_email' => $email,
            'first_name' => $request->get_param('customer_first_name'),
            'last_name'  => $request->get_param('customer_last_name'),
            'role'       => SLN_Plugin::USER_ROLE_CUSTOMER,
        ));

        if ( is_wp_error($id) ) {
            throw new \Exception(esc_html__( 'Save new customer error.', 'salon-booking-system' ));
        }

        $meta = array(
            '_sln_phone'    => $request->get_param('customer_phone'),
            '_sln_address'  => $request->get_param('customer_address'),
        );

        if ($request->get_param('customer_phone_country_code') !== null) {
            $meta['_sln_sms_prefix'] = $request->get_param('customer_phone_country_code');
        }

        $new_customer_lang = SLN_Helper_Multilingual::sanitizeLanguageCode($request->get_param('language'));
        if ($new_customer_lang) {
            $meta['_sln_language'] = $new_customer_lang;
        }

        foreach ($meta as $key => $value) {
            update_user_meta($id, $key, $value);
        }

        return $id;
    }

    public function get_item( $request )
    {
        $query = $this->get_item_query($request->get_param('id'), $request);

        if ( ! $query->posts ) {
            return new WP_Error( 'salon_rest_cannot_view', __( 'Sorry, resource not found.', 'salon-booking-system' ), array( 'status' => 404 ) );
        }

        try {
            $booking = $this->prepare_item_for_response(current($query->posts), $request);

            $currentUserRoles = wp_get_current_user()->roles;
            if (in_array(SLN_Plugin::USER_ROLE_STAFF, $currentUserRoles) || in_array(SLN_Plugin::USER_ROLE_WORKER, $currentUserRoles)) {
                $plugin        = SLN_Plugin::getInstance();
                $assistantsIDs = array();
                $attendants    = $plugin->getRepository(SLN_Plugin::POST_TYPE_ATTENDANT)->getAll();

                foreach ($attendants as $attendant) {
                    if ($attendant->getMeta('staff_member_id') == get_current_user_id() && $attendant->getIsStaffMemberAssignedToBookingsOnly()) {
                        $assistantsIDs[] = $attendant->getId();
                    }
                }

                if (!empty($assistantsIDs) && !array_intersect($assistantsIDs, $booking->getAttendantsIds())) {
                    return new WP_Error( 'salon_rest_cannot_view', __( 'Sorry, resource not found.', 'salon-booking-system' ), array( 'status' => 404 ) );
                }
            }

            $booking = $this->prepare_response_for_collection($booking);
        } catch (\Exception $ex) {
            return new WP_Error( 'salon_rest_cannot_view', __( sprintf('Sorry, get resource error (%s).', $ex->getMessage()), 'salon-booking-system' ), array( 'status' => 404 ) );
        }

        return $this->success_response(array('items' => array($booking)));
    }

    public function update_item( $request )
    {
	$booking_id = $request->get_url_params()['id'];

	$query = $this->get_item_query($booking_id, $request);

        if ( ! $query->posts ) {
            return new WP_Error( 'salon_rest_cannot_view', __( 'Sorry, resource not found.', 'salon-booking-system' ), array( 'status' => 404 ) );
        }

        try {
            $bookingObj = $this->prepare_item_for_response(current($query->posts), $request);
            if ( ! $this->current_user_can_access_booking($bookingObj, false) ) {
                return new WP_Error( 'salon_rest_cannot_update', __( 'Sorry, you cannot edit resource.', 'salon-booking-system' ), array( 'status' => 403 ) );
            }
            $booking = $this->prepare_response_for_collection($bookingObj);
        } catch (\Exception $ex) {
            return new WP_Error( 'salon_rest_cannot_view', __( sprintf('Sorry, get resource error (%s).', $ex->getMessage()), 'salon-booking-system' ), array( 'status' => 404 ) );
        }

        try {

	    //do_action('sln_api_bookings_update_item_before_update_post', $request, $booking_id);

            $cloned_request = clone $request;

	    $cloned_request->set_default_params($booking);

	    $customer_id = $request->get_param('customer_id');

	    if ( ! $customer_id  && $request->get_param('customer_email') && $request->get_param('save_as_new_customer') ) {
		$customer_id = $this->create_new_customer($request);
	    }

            $this->validate_customer_id($customer_id, $booking['customer_id']);

            if ( $customer_id && $booking['customer_id'] != $customer_id ) {
                $customer_data  = $this->get_customer_data_by_id($customer_id);
                $cloned_request->set_default_params(array_merge($cloned_request->get_default_params(), $customer_data));
            }

	    if ( ! $customer_id ) {
		$customer_id = $booking['customer_id'];
	    }

            $data = $this->update_item_post($cloned_request, $booking_id, $customer_id);

        } catch (\Exception $ex) {
            if ( ! empty( $this->conflicts ) ) {
                return $this->conflict_error();
            }
            return new WP_Error( 'salon_rest_cannot_update', $ex->getMessage(), array( 'status' => $ex->getCode() ? $ex->getCode() : 404 ) );
        }

	return $this->success_response(array(
	    'id'	  => $data['id'],
	    'customer_id' => $data['customer_id']
	));
    }

    public function delete_item( $request )
    {
	$query = $this->get_item_query($request->get_param('id'), $request);

        if ( ! $query->posts ) {
            return new WP_Error( 'salon_rest_cannot_delete', __( 'Sorry, resource not found.', 'salon-booking-system' ), array( 'status' => 404 ) );
        }

        if ( ! $this->current_user_can_access_booking(current($query->posts)->ID, false) ) {
            return new WP_Error( 'salon_rest_cannot_delete', __( 'Sorry, you cannot delete resource.', 'salon-booking-system' ), array( 'status' => 403 ) );
        }

        wp_trash_post($request->get_param('id'));

        return $this->success_response();
    }

    public function pay_remaining_amount( $request )
    {
	$query = $this->get_item_query($request->get_param('id'), $request);

        if ( ! $query->posts ) {
            return new WP_Error( 'salon_rest_cannot_pay_remaining_amount', __( 'Sorry, resource not found.', 'salon-booking-system' ), array( 'status' => 404 ) );
        }

        if ( ! $this->current_user_can_access_booking($request->get_param('id'), false) ) {
            return new WP_Error( 'salon_rest_cannot_pay_remaining_amount', __( 'Sorry, you cannot access resource.', 'salon-booking-system' ), array( 'status' => 403 ) );
        }

        $booking = new SLN_Wrapper_Booking($request->get_param('id'));
        $mail    = $booking->getEmail();

        if($mail) {
            $args       = compact('booking');
            $args['to'] = $mail;
            SLN_Plugin::getInstance()->sendMail('mail/pay_remaining_amount', $args);
            $data = array('success' => 1);
        } else {
            $data = array('error' => __('Please specify an email', 'salon-booking-system'));
        }

        return $this->success_response($data);
    }

    protected function create_item_post($request, $customer_id)
    {
		$bb = new SLN_Wrapper_Booking_Builder(SLN_Plugin::getInstance());

        // Diagnostic logging (when debug enabled) to trace PWA booking payload issues
        if (SLN_Plugin::isDebugEnabled()) {
            SLN_Plugin::addLog('[API Booking Create] Incoming payload: date=' . $request->get_param('date')
                . ', time=' . $request->get_param('time')
                . ', services=' . wp_json_encode($request->get_param('services')));
        }

        $date = $request->get_param('date');
        $time = $request->get_param('time');
        if (empty($date) || empty($time)) {
            throw new \Exception(__('Date and time are required for the booking.', 'salon-booking-system'), 400);
        }

        $bb->setDate($date);
        $bb->setTime($time);

        $bb->set('firstname', $request->get_param('customer_first_name'));
        $bb->set('lastname', $request->get_param('customer_last_name'));
        $bb->set('email', $request->get_param('customer_email'));
        $bb->set('phone', $request->get_param('customer_phone'));
        if ($request->get_param('customer_phone_country_code') !== null) {
            $bb->set('sms_prefix', $request->get_param('customer_phone_country_code'));
        }
        $bb->set('address', $request->get_param('customer_address'));
        $bb->set('discounts', $request->get_param('discounts'));
        $bb->set('note', $request->get_param('note'));

        $language = SLN_Helper_Multilingual::sanitizeLanguageCode($request->get_param('language'));
        if (!$language) {
            $language = SLN_Helper_Multilingual::sanitizeLanguageCode(SLN_Helper_Multilingual::getCurrentLanguage());
        }
        if ($language) {
            $bb->set('language', $language);
        }

        $booking_fields  = SLN_Enum_CheckoutFields::forBooking();
        $_custom_fields  = $request->get_param('custom_fields') ?: array();
        $custom_fields   = array();

        foreach ((array) $_custom_fields as $field) {
            $custom_fields[$field['key']] = $field['value'];
        }

        foreach($booking_fields as $field) {
            if (!$field->isAdditional()) {
                continue;
            }
            $value = $custom_fields[$field['key']] ? $custom_fields[$field['key']] : '';
            if ($field->isCustomer() && $customer_id && !SLN_Wrapper_Customer::isStaff((int)$customer_id)) {
                update_user_meta($customer_id, '_sln_' . $field['key'], $value);
            } else {
                $bb->set($field['key'], $value);
            }
        }

        $services = array();
        $resources = array();

        $request_services = $request->get_param('services');
        if (empty($request_services) || !is_array($request_services)) {
            throw new \Exception(__('At least one service is required for the booking.', 'salon-booking-system'), 400);
        }

        foreach (array_filter($request_services) as $service) {
            $service_id   = isset($service['service_id']) ? $service['service_id'] : null;
            $assistant_id = isset($service['assistant_id']) ? $service['assistant_id'] : null;
            if (empty($service_id)) {
                continue;
            }
            $services[] = array(
                'attendant' => $assistant_id !== null && $assistant_id !== '' ? $assistant_id : 0,
                'service'   => $service_id,
            );
            $resources[$service_id] = $service['resource_id'] ?? '';
        }

        if (empty($services)) {
            throw new \Exception(__('At least one service with a valid service ID is required.', 'salon-booking-system'), 400);
        }

        $this->validate_assistants_count($request_services);

        $bb->set('services', $services);
        $bb->setResources($resources);

	do_action('sln_api_bookings_create_item_post_before_valid', $bb, $request);

        $availability_violations = $this->validate_availability($bb, null, array(), $request);

	$this->request	   = $request;
	$this->customer_id = $customer_id;

	add_filter( 'sln.booking_builder.getCreateStatus', array( $this, 'get_booking_create_status' ));

	add_filter( 'sln.booking_builder.create.getPostArgs', array( $this, 'get_booking_create_get_post_args' ));

        $bb->create();

	remove_filter( 'sln.booking_builder.getCreateStatus', array( $this, 'get_booking_create_status' ));

	remove_filter( 'sln.booking_builder.create.getPostArgs', array( $this, 'get_booking_create_get_post_args' ));

	$booking = $bb->getLastBooking();

        if (is_array($availability_violations)) {
            \SLN_Helper_AvailabilityViolations::recordOverride($booking->getId(), $availability_violations);
        }

        if ($request->get_param('customer_personal_note') !== null && $customer = $booking->getCustomer()) {
            $customer->setMeta('personal_note', sanitize_textarea_field($request->get_param('customer_personal_note')));
        }

	    add_post_meta($booking->getId(), '_'.SLN_Plugin::POST_TYPE_BOOKING.'_origin_source', SLN_Enum_BookingOrigin::ORIGIN_MOBILE);
	    
	    // Track the WordPress user who created the booking (admin/staff, not customer)
	    add_post_meta($booking->getId(), '_'.SLN_Plugin::POST_TYPE_BOOKING.'_created_by_user_id', get_current_user_id());

        $this->persist_booking_phone_meta($booking->getId(), $request);
        $this->sync_customer_contact_meta($customer_id, $request);

        if ($language) {
            SLN_Helper_Multilingual::persistLanguage($booking->getId(), $language, $booking->getUserId(), true);
        }

        return array(
	    'id'	  => $booking->getId(),
	    'customer_id' => $booking->getUserId(),
	);
    }

    protected function update_item_post($request, $id, $customer_id)
    {
        $bb = new SLN_Wrapper_Booking_Builder(SLN_Plugin::getInstance());

        $bb->setDate($request->get_param('date'));
        $bb->setTime($request->get_param('time'));

        $services = array();
        $resources = array();
        $services_durations = array(); // Track custom durations from PWA drag-to-resize
        $has_custom_durations = false;

        foreach (array_filter($request->get_param('services')) as $service) {
            $service_id = isset($service['service_id']) ? $service['service_id'] : '';
            
            $services[] = array(
                'attendant' => isset($service['assistant_id']) ? $service['assistant_id'] : '',
                'service'   => $service_id,
            );
            
            if ($service_id) {
                $resources[$service_id] = $service['resource_id'] ?? '';
                
                // Extract custom duration if provided (from PWA drag-to-resize)
                if (isset($service['duration']) && !empty($service['duration'])) {
                    // Validate format: HH:MM
                    if (preg_match('/^\d{2}:\d{2}$/', $service['duration'])) {
                        $services_durations[$service_id] = $service['duration'];
                        $has_custom_durations = true;
                    }
                }
            }
        }

        $this->validate_assistants_count($request->get_param('services'), new SLN_Wrapper_Booking($id));

        $bb->set('services', $services);
        $bb->setResources($resources);

	do_action('sln_api_bookings_update_item_post_before_valid', $bb, $request);

        $availability_violations = $this->validate_availability($bb, new SLN_Wrapper_Booking($id), $services_durations, $request);

        $this->booking_id = $id;

        add_filter( 'sln.repository.booking.processCriteria', array( $this, 'process_bookings_criteria' ));

        remove_filter( 'sln.repository.booking.processCriteria', array( $this, 'process_bookings_criteria' ));

        $booking = $this->prepare_item_for_response($id, $request);

        $prev_status = $booking->getStatus();
        $old_booking_services = $booking->getMeta('services');

        $h = new SLN_Metabox_Helper();
        $is_modified = false;
        $m = SLN_Plugin::getInstance()->messages();

        $meta = array(
            '_sln_booking_date'      => $request->get_param('date'),
            '_sln_booking_time'      => $request->get_param('time'),
            '_sln_booking_firstname' => $request->get_param('customer_first_name'),
            '_sln_booking_lastname'  => $request->get_param('customer_last_name'),
            '_sln_booking_email'     => $request->get_param('customer_email'),
            '_sln_booking_phone'     => $request->get_param('customer_phone'),
            '_sln_booking_sms_prefix' => $request->get_param('customer_phone_country_code'),
            '_sln_booking_address'   => $request->get_param('customer_address'),
            '_sln_booking_services'  => $bb->getBookingServices()->toArrayRecursive(),
            '_sln_booking_services_resources' => $bb->getResources(),
            '_sln_booking_discounts' => $request->get_param('discounts'),
            '_sln_booking_note'      => $request->get_param('note'),
            '_sln_booking_admin_note' => $request->get_param('admin_note'),
        );

        $booking_fields  = SLN_Enum_CheckoutFields::forBooking();
        $_custom_fields  = $request->get_param('custom_fields');
        $custom_fields   = array();

        foreach($_custom_fields as $field) {
            $custom_fields[$field['key']] = $field['value'];
        }

        foreach($booking_fields as $field) {
            if (!$field->isAdditional()) {
                continue;
            }
            $value = $custom_fields[$field['key']] ? $custom_fields[$field['key']] : '';
            if ($field->isCustomer() && $customer_id && !SLN_Wrapper_Customer::isStaff((int)$customer_id)) {
                update_user_meta($customer_id, '_sln_' . $field['key'], $value);
            } else {
                $meta['_sln_booking_' . $field['key']] = $value;
            }
        }

        if($h->isMetaNewForPost($id, $meta) && $prev_status != 'auto-draft') {
            $is_modified = true;
        }

        $name      = $request->get_param('customer_first_name').' '.$request->get_param('customer_last_name');
        $datetime  = SLN_Plugin::getInstance()->format()->datetime($bb->getDateTime());

	$args = array(
            'ID'          => $id,
            'post_title'  => $name.' - '.$datetime,
            'post_type'   => self::POST_TYPE,
            'post_author' => (int)$customer_id,
            'meta_input'  => $meta,
        );

        $id = wp_update_post($args);

        if ( is_wp_error($id) ) {
            throw new \Exception(esc_html__( 'Save post error.', 'salon-booking-system' ));
        }

        // Explicitly persist admin_note as a safeguard against meta_input being
        // silently dropped by caching plugins or wp_insert_post_data filters.
        $admin_note_value = $request->get_param('admin_note');
        if ( $admin_note_value !== null ) {
            update_post_meta( $id, '_sln_booking_admin_note', $admin_note_value );
        }

        $this->persist_booking_phone_meta($id, $request);
        $this->sync_customer_contact_meta($customer_id, $request);

        if (is_array($availability_violations)) {
            \SLN_Helper_AvailabilityViolations::recordOverride($id, $availability_violations);
        }

        // Track the last editor and edit time, same as back-end saves (SLN_Metabox_Booking)
        $current_user_id = get_current_user_id();
        if ($current_user_id) {
            update_post_meta($id, '_sln_booking_last_edited_by_user_id', $current_user_id);
            update_post_meta($id, '_sln_booking_last_edited_at', current_time('mysql'));
        }

        $language_param = $request->get_param('language');
        if ($language_param !== null && $language_param !== '') {
            SLN_Helper_Multilingual::persistLanguage($id, $language_param, $customer_id, true);
        }

        $booking = $this->prepare_item_for_response($id, $request);

        do_action('sln.api.booking.pre_eval', $booking, $request->get_param('discounts'));
        $booking->evalBookingServices();
        $booking->evalTotal();
        $booking->evalDuration();
        
        // Apply custom durations from PWA drag-to-resize feature
        if ($has_custom_durations) {
            $booking_services = $booking->getMeta('services');
            $duration_updated = false;
            
            foreach ($booking_services as &$booking_service) {
                $service_id = isset($booking_service['service']) ? $booking_service['service'] : null;
                
                if ($service_id && isset($services_durations[$service_id])) {
                    // Apply custom duration. The PWA sends the full span of the line,
                    // but the stored duration is per unit (end = duration * count).
                    $count = isset($booking_service['count']) ? max(1, (int) $booking_service['count']) : 1;
                    $minutes = (int) round(\SLN_Func::getMinutesFromDuration($services_durations[$service_id]) / $count);
                    $booking_service['duration'] = \SLN_Func::convertToHoursMins(max(1, $minutes));
                    // Remove break duration (user set total duration)
                    $booking_service['break_duration'] = '00:00';
                    $booking_service['break_duration_data'] = array('from' => 0, 'to' => 0);
                    // Remove total_duration (will be recalculated)
                    unset($booking_service['total_duration']);
                    $duration_updated = true;
                }
            }
            
            // Save updated services with custom durations
            if ($duration_updated) {
                update_post_meta($id, '_sln_booking_services', $booking_services);
                
                // Reload booking and recalculate durations
                $booking = $this->prepare_item_for_response($id, $request);
                $booking->evalDuration();
            }
        }
        
        $booking->setStatus($request->get_param('status'));

        if(!$is_modified) {
            if($prev_status != 'auto-draft' &&
            $old_booking_services != $booking->getMeta('services')) {
                $is_modified = true;
            }
        }

        if ($prev_status != $booking->getStatus()) {
            if($prev_status != 'auto-draft' && in_array($booking->getStatus(), $m->getStatusForSummary())) {
                $is_modified = true; //if booking status was changed to PAID or PAY_LATER from backend, send booking modified notification
            } else {
                $is_modified = false; //status changed email was sent, no need to send booking modified email
            }
        }

        if($is_modified) {
            $m->setDisabled(false);
            $m->sendBookingModified($booking);
            synch_a_booking($booking, true);
        }

        if ($request->get_param('customer_personal_note') !== null && $customer = $booking->getCustomer()) {
            $customer->setMeta('personal_note', sanitize_textarea_field($request->get_param('customer_personal_note')));
        }

	do_action('sln_api_bookings_update_item_post', $id, $bb);

        return array(
	    'id'	  => $booking->getId(),
	    'customer_id' => $booking->getUserId(),
	);
    }

    /**
     * Check a create/update against every availability rule (opening hours, holidays,
     * calendar locks, Google Calendar events, assistant schedule and bookings, service
     * and resource availability, booking limits).
     *
     * A booking that breaks rules is refused with a 409 (code salon_rest_booking_conflict)
     * listing them, so the PWA can show them in its "Save anyway" modal. Administrators,
     * salon staff and shop managers then resend the same request with availability_override set to the
     * signature of the list they confirmed, and the booking is saved and flagged.
     * ignore_conflicts=true is still accepted from those users, for older app versions.
     * Other users cannot skip the check.
     *
     * When an existing booking keeps its date, time, services and assistants (editing
     * notes or customer data), nothing is checked and its flag stays as it is.
     *
     * @param SLN_Wrapper_Booking_Builder $bb
     * @param SLN_Wrapper_Booking|null    $current_booking    Booking being edited, excluded from the check.
     * @param array                       $services_durations service_id => 'HH:MM' full line span from PWA drag-to-resize.
     * @param WP_REST_Request|null        $request
     *
     * @return array[]|null The rules the saved booking breaks (to record), or null when not checked.
     *
     * @throws \Exception When rules are broken and the user did not confirm them (or cannot).
     */
    /**
     * Services that need several assistants at the same time must get exactly
     * that many. On update, services whose assistants did not change are skipped,
     * so moving an older booking that has fewer assistants keeps working.
     *
     * @throws \Exception 400 when a service has the wrong number of assistants.
     */
    protected function validate_assistants_count($request_services, $current_booking = null)
    {
        if (!SLN_Plugin::getInstance()->getSettings()->isAttendantsEnabled() || !is_array($request_services)) {
            return;
        }

        $saved = array();
        if ($current_booking && $current_booking->getId()) {
            foreach ($current_booking->getBookingServices()->getItems() as $bs) {
                $att = $bs->getAttendant();
                $ids = is_array($att) ? \SLN_Wrapper_Attendant::getArrayAttendantsValue('getId', $att) : ($att ? array($att->getId()) : array());
                $ids = array_map('intval', (array) $ids);
                sort($ids);
                $saved[(int) $bs->getService()->getId()] = $ids;
            }
        }

        foreach (array_filter($request_services) as $item) {
            if (empty($item['service_id'])) {
                continue;
            }
            $service = SLN_Plugin::getInstance()->createService((int) $item['service_id']);
            if (!$service || !$service->isAttendantsEnabled() || !$service->isMultipleAttendantsForServiceEnabled()) {
                continue;
            }
            $ids = isset($item['assistant_id']) ? (array) $item['assistant_id'] : array();
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
            if (empty($ids)) {
                continue;
            }
            sort($ids);
            if (isset($saved[$service->getId()]) && $saved[$service->getId()] === $ids) {
                continue;
            }
            $required = max(1, (int) $service->getCountMultipleAttendants());
            if (count($ids) !== $required) {
                throw new \Exception(esc_html(sprintf(
                    /* translators: 1: number of assistants, 2: service name */
                    __('Select %1$d assistants for "%2$s".', 'salon-booking-system'),
                    $required,
                    $service->getName()
                )), 400);
            }
        }
    }

    protected function validate_availability($bb, $current_booking = null, $services_durations = array(), $request = null)
    {
        $this->conflicts  = array();
        $this->violations = array();

        $bookingServices = $bb->getBookingServices();
        if (!empty($services_durations)) {
            // Check the timeline that will be saved: same per-unit duration and no break, as update_item_post applies.
            $counts = $bb->getCountServices();
            $items  = array();
            // Builder services are either a list of array('service' => id, 'attendant' => id) or service_id => attendant_id.
            foreach ($bb->getAttendantsIds() as $key => $item) {
                $service_id = is_array($item) && isset($item['service']) ? $item['service'] : $key;
                $item       = is_array($item) && isset($item['service']) ? $item : array('service' => $service_id, 'attendant' => $item);
                if (isset($services_durations[$service_id])) {
                    $count   = isset($counts[$service_id]) ? max(1, (int) $counts[$service_id]) : 1;
                    $minutes = (int) round(\SLN_Func::getMinutesFromDuration($services_durations[$service_id]) / $count);
                    $item['duration']            = \SLN_Func::convertToHoursMins(max(1, $minutes));
                    $item['break_duration']      = '00:00';
                    $item['break_duration_data'] = array('from' => 0, 'to' => 0);
                }
                $items[$key] = $item;
            }
            $bookingServices = \SLN_Wrapper_Booking_Services::build($items, $bb->getDateTime(), 0, $counts);
        }

        if ($current_booking && $current_booking->getId() && $this->is_same_booking_time($current_booking, $bookingServices)) {
            return null;
        }

        // Hold the start time until this request ends (the booking is saved by then), so a
        // concurrent front-end checkout or editor save for the slot runs its check after it.
        if (!\SLN_Helper_SlotLock::acquire(\SLN_Helper_SlotLock::key($bb->getDateTime()))) {
            throw new \Exception(esc_html__('Another booking for this time is being saved right now. Please try again.', 'salon-booking-system'), 409);
        }

        $checker    = new \SLN_Helper_AvailabilityViolations();
        $violations = $checker->check($bookingServices, $current_booking);
        if (empty($violations)) {
            return array();
        }

        $canForce = \SLN_Helper_AvailabilityViolations::currentUserCanForce();
        if ($canForce && $request) {
            $token = (string) $request->get_param('availability_override');
            if (
                \SLN_Helper_AvailabilityViolations::isConfirmed($violations, $token)
                || rest_sanitize_boolean($request->get_param('ignore_conflicts'))
            ) {
                return $violations;
            }
        }

        $this->violations       = $violations;
        $this->conflict_summary = $this->get_conflict_summary($bookingServices, $request);
        $this->conflicts        = array_values(array_map(function ($violation) {
            return wp_strip_all_tags($violation['message']);
        }, $violations));
        throw new \Exception(esc_html(reset($this->conflicts)), 409);
    }

    /**
     * @param \SLN_Wrapper_Booking_Services $bookingServices
     * @param WP_REST_Request|null          $request
     *
     * @return string
     */
    protected function get_conflict_summary($bookingServices, $request = null)
    {
        $items = $bookingServices->getItems();
        if (empty($items)) {
            return '';
        }
        $start = null;
        $end   = null;
        $names = array();
        foreach ($items as $bs) {
            if (!$start || $bs->getStartsAt() < $start) {
                $start = $bs->getStartsAt();
            }
            if (!$end || $bs->getEndsAt() > $end) {
                $end = $bs->getEndsAt();
            }
            $attendants = $bs->getAttendant();
            foreach (is_array($attendants) ? $attendants : array($attendants) as $attendant) {
                if ($attendant instanceof \SLN_Wrapper_AttendantInterface) {
                    $names[$attendant->getId()] = $attendant->getName();
                }
            }
        }
        $format   = SLN_Plugin::getInstance()->format();
        $customer = $request ? trim($request->get_param('customer_first_name').' '.$request->get_param('customer_last_name')) : '';

        return implode(' · ', array_filter(array(
            $customer,
            \SLN_TimeFunc::translateDate('l', $start->getTimestamp(), $start->getTimezone()).' '.$format->date($start),
            $format->time($start).' → '.$format->time($end),
            implode(', ', $names),
        )));
    }

    /**
     * Whether the booking keeps its stored date, time, services, assistants and durations.
     *
     * @param SLN_Wrapper_Booking          $current_booking
     * @param SLN_Wrapper_Booking_Services $bookingServices
     *
     * @return bool
     */
    protected function is_same_booking_time($current_booking, $bookingServices)
    {
        $signature = function ($items) {
            $ret = array();
            foreach ($items as $bs) {
                $attendants = $bs->getAttendant();
                $ids = array();
                foreach (is_array($attendants) ? $attendants : array($attendants) as $attendant) {
                    if ($attendant instanceof \SLN_Wrapper_AttendantInterface) {
                        $ids[] = (int) $attendant->getId();
                    }
                }
                sort($ids);
                $ret[] = array(
                    'service' => $bs->getService() ? (int) $bs->getService()->getId() : 0,
                    'att'     => $ids,
                    'start'   => $bs->getStartsAt()->format('Y-m-d H:i'),
                    'end'     => $bs->getEndsAt()->format('Y-m-d H:i'),
                );
            }

            return $ret;
        };

        return $signature($current_booking->getBookingServices()->getItems()) == $signature($bookingServices->getItems());
    }

    /**
     * The 409 returned when the booking breaks availability rules.
     *
     * data.conflicts keeps the plain messages older app versions show; data.violations,
     * data.signature and data.summary feed the "Save anyway" modal.
     *
     * @return WP_Error
     */
    protected function conflict_error()
    {
        return new WP_Error(
            'salon_rest_booking_conflict',
            implode(' ', $this->conflicts),
            array(
                'status'     => 409,
                'conflicts'  => $this->conflicts,
                'violations' => $this->violations,
                'signature'  => \SLN_Helper_AvailabilityViolations::signature($this->violations),
                'summary'    => $this->conflict_summary,
                'can_force'  => \SLN_Helper_AvailabilityViolations::currentUserCanForce(),
            )
        );
    }

    /**
     * Persist booking phone fields explicitly (meta_input can be stripped by filters).
     *
     * @param int             $booking_id
     * @param WP_REST_Request $request
     */
    protected function persist_booking_phone_meta($booking_id, $request)
    {
        $phone = $request->get_param('customer_phone');
        if ($phone !== null) {
            update_post_meta($booking_id, '_sln_booking_phone', $phone);
        }

        $prefix = $request->get_param('customer_phone_country_code');
        if ($prefix !== null) {
            update_post_meta($booking_id, '_sln_booking_sms_prefix', $prefix);
        }
    }

    /**
     * Keep linked customer profile phone aligned with booking edits (admin parity).
     *
     * @param int             $customer_id
     * @param WP_REST_Request $request
     */
    protected function sync_customer_contact_meta($customer_id, $request)
    {
        if (!$customer_id || SLN_Wrapper_Customer::isStaff((int)$customer_id)) {
            return;
        }

        $phone = $request->get_param('customer_phone');
        if ($phone !== null) {
            update_user_meta($customer_id, '_sln_phone', $phone);
        }

        $prefix = $request->get_param('customer_phone_country_code');
        if ($prefix !== null) {
            update_user_meta($customer_id, '_sln_sms_prefix', $prefix);
        }
    }


    public function process_bookings_criteria($criteria)
    {
        if ( ! isset($criteria['@wp_query']) ) {
            $criteria['@wp_query'] = array();
        }

        $criteria['@wp_query']['post__not_in'] = array($this->booking_id);

        return $criteria;
    }

    public function get_booking_create_status($status)
    {
	return $this->request->get_param('status') ? $this->request->get_param('status') : $status;
    }

    public function get_booking_create_get_post_args($args)
    {
	$args['post_author'] = (int)$this->customer_id;

	return $args;
    }

    protected function get_item_query($item_id, $request) {

	$prepared_args = array(
            'post_type' => self::POST_TYPE,
            'p'         => $item_id,
        );

	$prepared_args = apply_filters('sln_api_bookings_get_item_query_prepared_args', $prepared_args, $request);

	$query = new WP_Query($prepared_args);

	return $query;
    }

    public function get_item_schema()
    {
        $schema = array(
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'service',
            'type'       => 'object',
            'properties' => array(
                'id' => array(
                    'description' => __( 'Unique identifier for the resource.', 'salon-booking-system' ),
                    'type'        => 'integer',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'readonly'    => true,
                    ),
                ),
                'created' => array(
                    'description' => __( 'Created timestamp for the resource.', 'salon-booking-system' ),
                    'type'        => 'integer',
                    'context'     => array( 'view' ),
                    'arg_options' => array(
                        'readonly' => true,
                    ),
                ),
                'date' => array(
                    'description' => __( 'The date for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'format'      => 'YYYY-MM-DD',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'required'          => true,
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
                    ),
                ),
                'time' => array(
                    'description' => __( 'The time for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'format'      => 'HH:ii',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'required'          => true,
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
                    ),
                ),
                'status' => array(
                    'description' => __( 'The status for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'enum'        => array(
                        'sln-b-pendingpayment', 'sln-b-pending', 'sln-b-paid', 'sln-b-paylater', 'sln-b-canceled', 'sln-b-confirmed', 'sln-b-error'
                    ),
                    'arg_options' => array(
                        'required'  => true,
                    ),
                ),
                'customer_id' => array(
                    'description' => __( 'The customer id for the resource.', 'salon-booking-system' ),
                    'type'        => 'integer',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'default' => 0,
                    ),
                ),
                'customer_first_name' => array(
                    'description' => __( 'The customer first name for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'sanitize_callback' => 'sanitize_text_field',
                        'default'           => '',
                    ),
                ),
                'customer_last_name' => array(
                    'description' => __( 'The customer last name for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'sanitize_callback' => 'sanitize_text_field',
                        'default'           => '',
                    ),
                ),
                'customer_email' => array(
                    'description' => __( 'The customer email for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'format'      => 'email',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'sanitize_callback' => 'sanitize_text_field',
                        'default'           => '',
                        'validate_callback' => array($this, 'rest_validate_empty_string')
                    ),
                ),
                'customer_phone' => array(
                    'description' => __( 'The customer phone for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'sanitize_callback' => 'sanitize_text_field',
                        'default'           => '',
                    ),
                ),
                'customer_phone_country_code' => array(
                    'description' => __( 'The customer phone country code for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'sanitize_callback' => 'sanitize_text_field',
                        'default'           => '',
                    ),
                ),
                'customer_address' => array(
                    'description' => __( 'The customer address for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'sanitize_callback' => 'sanitize_text_field',
                        'default'           => '',
                    ),
                ),
                'language' => array(
                    'description' => __( 'Customer notification language (WPML/Polylang code).', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
                'customer_photos' => array(
                    'description' => __( 'Photos of the customer.', 'salon-booking-system' ),
                    'type'        => 'array',
                    'items'       => array(
                        'type' => 'object',
                        'properties' => array(
                            'attachment_id' => array(
                                'description' => __( 'Unique identifier for the photo.', 'salon-booking-system' ),
                                'type'        => 'integer',
                                'context'     => array( 'view', 'edit'),
                                'arg_options' => array(
                                    'readonly'    => true,
                                ),
                            ),
                            'url' => array(
                                'description' => __( 'Url file for the photo.', 'salon-booking-system' ),
                                'type'        => 'integer',
                                'context'     => array( 'view', 'edit'),
                                'arg_options' => array(
                                    'readonly'    => true,
                                ),
                            ),
                            'default' => array(
                                'description' => __( 'Is default of the photo.', 'salon-booking-system' ),
                                'type'        => 'integer',
                                'context'     => array( 'view', 'edit'),
                                'arg_options' => array(
                                    'readonly'    => true,
                                ),
                            ),
                            'created' => array(
                                'description' => __( 'Created timestamp of the photo.', 'salon-booking-system' ),
                                'type'        => 'integer',
                                'context'     => array( 'view', 'edit'),
                                'arg_options' => array(
                                    'readonly'    => true,
                                ),
                            ),
                        ),
                    ),
                    'context'     => array( 'view' ),
                    'arg_options' => array(
                        'readonly'=> true,
                    ),
                ),
                'services' => array(
                    'description' => __( 'The services for the resource.', 'salon-booking-system' ),
                    'type'        => 'array',
                    'context'     => array( 'view', 'edit' ),
                    'items'  => array(
                        'description' => __( 'The service item.', 'salon-booking-system' ),
                        'type'        => 'object',
                        'context'     => array( 'view', 'edit' ),
                        'required'    => array( 'service_id', 'assistant_id' ),
                        'properties'  => array(
                            'start_at' => array(
                                'description' => __( 'The start at.', 'salon-booking-system' ),
                                'type'        => 'string',
                                'format'      => 'HH:ii',
                                'context'     => array( 'view' ),
                                'arg_options' => array(
                                    'readonly' => true,
                                    'default'  => '',
                                ),
                            ),
                            'end_at' => array(
                                'description' => __( 'The end at.', 'salon-booking-system' ),
                                'type'        => 'string',
                                'format'      => 'HH:ii',
                                'context'     => array( 'view' ),
                                'arg_options' => array(
                                    'readonly' => true,
                                    'default'  => '',
                                ),
                            ),
                            'service_id' => array(
                                'description' => __( 'The service id.', 'salon-booking-system' ),
                                'type'        => 'integer',
                                'context'     => array( 'view', 'edit' ),
                                'arg_options' => array(
                                    'required' => true,
                                ),
                            ),
                            'service_name' => array(
                                'description' => __( 'The service name.', 'salon-booking-system' ),
                                'type'        => 'string',
                                'context'     => array( 'view' ),
                            ),
                            'service_price' => array(
                                'description' => __( 'The service price.', 'salon-booking-system' ),
                                'type'        => 'number',
                                'context'     => array( 'view' ),
                            ),
                            'assistant_id' => array(
                                'description' => __( 'The assistant id.', 'salon-booking-system' ),
                                'type'        => array( 'integer', 'array' ),
                                'items'       => array( 'type' => 'integer' ),
                                'context'     => array( 'view', 'edit' ),
                                'arg_options' => array(
                                    'required' => true,
                                ),
                            ),
                            'assistant_name' => array(
                                'description' => __( 'The assistant name.', 'salon-booking-system' ),
                                'type'        => 'string',
                                'context'     => array( 'view' ),
                            ),
                            'resource_id' => array(
                                'description' => __( 'The resource id.', 'salon-booking-system' ),
                                'type'        => 'integer',
                                'context'     => array( 'view', 'edit' ),
                                'arg_options' => array(
                                    'required' => true,
                                ),
                            ),
                            'resource_name' => array(
                                'description' => __( 'The resource name.', 'salon-booking-system' ),
                                'type'        => 'string',
                                'context'     => array( 'view' ),
                            ),
                        ),
                    ),
                    'arg_options' => array(
                        'default'           => array(),
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
                    ),
                ),
                'discounts' => array(
                    'description' => __( 'The discounts ids for the resource.', 'salon-booking-system' ),
                    'type'        => 'array',
                    'items'       => array(
                        'type' => 'integer',
                    ),
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'default' => array(),
                    ),
                ),
                'duration' => array(
                    'description' => __( 'The duration for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'format'      => 'HH:ii',
                    'context'     => array( 'view' ),
                    'arg_options' => array(
                        'readonly'          => true,
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
                    ),
                ),
                'amount' => array(
                    'description' => __( 'The amount for the resource.', 'salon-booking-system' ),
                    'type'        => 'number',
                    'context'     => array( 'view' ),
                    'arg_options' => array(
                        'readonly' => true,
                    ),
                ),
                'deposit' => array(
                    'description' => __( 'The deposit for the resource.', 'salon-booking-system' ),
                    'type'        => 'number',
                    'context'     => array( 'view' ),
                    'arg_options' => array(
                        'readonly' => true,
                    ),
                ),
                'paid_remained' => array(
                    'description' => __( 'The paid remained amount for the resource.', 'salon-booking-system' ),
                    'type'        => 'number',
                    'context'     => array( 'view' ),
                    'arg_options' => array(
                        'readonly' => true,
                    ),
                ),
                'currency' => array(
                    'description' => __( 'The currency symbol the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view' ),
                    'arg_options' => array(
                        'readonly' => true,
                    ),
                ),
                'transaction_id' => array(
                    'description' => __( 'The transaction id for the resource.', 'salon-booking-system' ),
                    'type'        => 'array',
                    'items'       => array(
                        'type' => 'string',
                    ),
                    'context'     => array( 'view' ),
                    'arg_options' => array(
                        'readonly' => true,
                    ),
                ),
                'note' => array(
                    'description' => __( 'The description for the resource.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view' ),
                    'arg_options' => array(
                        'sanitize_callback' => 'sanitize_text_field',
                        'default'           => '',
                    ),
                ),
                'admin_note' => array(
                    'description' => __( 'The admin note for the booking.', 'salon-booking-system' ),
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'arg_options' => array(
                        'sanitize_callback' => 'sanitize_text_field',
                        'default'           => '',
                    ),
                ),
                'custom_fields' => array(
                    'description' => __( 'The custom fields for the resource.', 'salon-booking-system' ),
                    'type'        => 'array',
                    'context'     => array( 'view', 'edit' ),
                    'items'  => array(
                        'description' => __( 'The custom field item.', 'salon-booking-system' ),
                        'type'        => 'object',
                        'context'     => array( 'view', 'edit' ),
                        'required'    => array( 'key', 'value' ),
                        'properties'  => array(
                            'key' => array(
                                'description' => __( 'The key', 'salon-booking-system' ),
                                'type'        => 'string',
                                'context'     => array( 'view', 'edit' ),
                                'arg_options' => array(
                                    'required' => true,
                                ),
                            ),
                            'value' => array(
                                'description' => __( 'The value', 'salon-booking-system' ),
                                'type'        => array('string', 'number', 'boolean', 'array'),
                                'context'     => array( 'view', 'edit' ),
                                'arg_options' => array(
                                    'required' => true,
                                ),
                            ),
                            'label' => array(
                                'description' => __( 'The label', 'salon-booking-system' ),
                                'type'        => 'string',
                                'context'     => array( 'view' ),
                            ),
                            'type' => array(
                                'description' => __( 'The type', 'salon-booking-system' ),
                                'type'        => 'string',
                                'context'     => array( 'view' ),
                            ),
                        ),
                    ),
                    'arg_options' => array(
                        'default'           => array(),
                        'validate_callback' => array($this, 'rest_validate_request_arg'),
                    ),
                ),
            )
        );

        return apply_filters('sln_api_bookings_get_item_schema', $schema);
    }

    /**
     * Toggle no-show status for a booking
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function toggle_no_show( $request )
    {
        if ( ! defined( 'SLN_VERSION_PAY' ) || ! SLN_VERSION_PAY ) {
            return new WP_Error(
                'salon_rest_forbidden',
                __( 'This feature requires Salon Booking System PRO.', 'salon-booking-system' ),
                array( 'status' => 403 )
            );
        }

        $bookingId = $request->get_param('bookingId');
        $noShow = $request->get_param('noShow');
        $currentUserId = get_current_user_id();
        $currentTime = current_time('mysql');

        // Validate booking exists
        if (!$bookingId || !get_post($bookingId)) {
            return new WP_Error(
                'salon_rest_booking_not_found',
                __('Booking not found', 'salon-booking-system'),
                array('status' => 404)
            );
        }

        // Toggle the value
        if ($noShow === 0) {
            $noShow = 1;
            
            // Store metadata when marking as no-show
            update_post_meta($bookingId, 'no_show', 1);
            update_post_meta($bookingId, 'no_show_marked_at', $currentTime);
            update_post_meta($bookingId, 'no_show_marked_by', $currentUserId);
            
            // Log action
            SLN_Plugin::getInstance()->addLog(sprintf(
                'Booking #%d marked as no-show by user #%d (%s) via mobile API',
                $bookingId,
                $currentUserId,
                wp_get_current_user()->display_name
            ));
            
            // Fire action hook for extensions
            do_action('sln.booking.marked_no_show', $bookingId, $currentUserId);
            
        } else {
            $noShow = 0;
            
            // Store metadata when unmarking
            update_post_meta($bookingId, 'no_show', 0);
            update_post_meta($bookingId, 'no_show_unmarked_at', $currentTime);
            
            // Log action
            SLN_Plugin::getInstance()->addLog(sprintf(
                'Booking #%d unmarked as no-show by user #%d (%s) via mobile API',
                $bookingId,
                $currentUserId,
                wp_get_current_user()->display_name
            ));
            
            // Fire action hook for extensions
            do_action('sln.booking.unmarked_no_show', $bookingId, $currentUserId);
        }

        // Get booking for customer info
        try {
            $booking = SLN_Plugin::getInstance()->createBooking($bookingId);
            $customerId = $booking->getUserId();
            $customerName = $booking->getDisplayName();
        } catch (Exception $e) {
            $customerId = 0;
            $customerName = '';
        }

        return rest_ensure_response(array(
            'success'      => true,
            'id'           => $bookingId,
            'noShow'       => $noShow,
            'markedAt'     => $currentTime,
            'markedBy'     => $currentUserId,
            'markedByName' => wp_get_current_user()->display_name,
            'customerId'   => $customerId,
            'customerName' => $customerName,
        ));
    }

}