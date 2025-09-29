<?php
/**
 * REST API Endpoints
 */

/* ----------------------------
 * REST API Endpoints
 * ---------------------------- */
add_action('rest_api_init', function(){
    register_rest_route('womt/v1', '/orders', [
        'methods' => 'GET',
        'permission_callback' => function(){ return current_user_can('manage_woocommerce'); },
        'callback' => 'womt_rest_get_orders'
    ]);

    register_rest_route('womt/v1', '/assign-driver', [
        'methods' => 'POST',
        'permission_callback' => function(){ return current_user_can('manage_woocommerce'); },
        'callback' => 'womt_rest_assign_driver'
    ]);

    register_rest_route('womt/v1', '/route-preview', [
        'methods' => 'POST',
        'permission_callback' => function(){ return current_user_can('manage_woocommerce'); },
        'callback' => 'womt_rest_route_preview'
    ]);

    register_rest_route('womt/v1', '/log-tile-error', [
        'methods' => 'POST',
        'permission_callback' => function(){ return current_user_can('manage_woocommerce'); },
        'callback' => 'womt_rest_log_tile_error'
    ]);

    // Public driver endpoints
    register_rest_route('womt/v1', '/driver-verify', [
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => 'womt_rest_verify_driver'
    ]);

    register_rest_route('womt/v1', '/driver-orders', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => 'womt_rest_get_driver_orders'
    ]);

    register_rest_route('womt/v1', '/update-order-status', [
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => 'womt_rest_update_order_status'
    ]);

    // Live routing endpoints
    register_rest_route('womt/v1', '/update-driver-location', [
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => 'womt_rest_update_driver_location'
    ]);

    register_rest_route('womt/v1', '/get-driver-route', [
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => 'womt_rest_get_driver_route'
    ]);

    register_rest_route('womt/v1', '/get-driver-location', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => 'womt_rest_get_driver_location'
    ]);
});

function womt_rest_log_tile_error(WP_REST_Request $req) {
    $message = sanitize_text_field($req->get_param('message') ?: 'Unknown tile error');
    womt_log_driver_notification('system', 0, 'tile_error', 'system', $message, 'failed');
    return ['success' => true];
}

function womt_rest_get_orders(WP_REST_Request $req) {
    $status = $req->get_param('status');
    $after  = $req->get_param('after');
    $before = $req->get_param('before');

    $args = [
        'post_type' => 'shop_order',
        'post_status' => array_keys(wc_get_order_statuses()),
        'numberposts' => 500,
        'date_query' => [],
    ];
    
    if ($after || $before) {
        $dq = ['inclusive'=>true];
        if ($after) $dq['after'] = sanitize_text_field($after);
        if ($before) $dq['before'] = sanitize_text_field($before);
        $args['date_query'][] = $dq;
    }
    
    $posts = get_posts($args);
    $out = [];
    
    foreach ($posts as $p) {
        $o = wc_get_order($p->ID);
        if (!$o) continue;
        
        if ($status) {
            $filter = is_array($status) ? array_map('wc_sanitize_order_status_name', $status) : [wc_sanitize_order_status_name($status)];
            if (!in_array($o->get_status(), $filter, true)) continue;
        }
        
        $lat = $o->get_meta('_womt_lat', true);
        $lng = $o->get_meta('_womt_lng', true);
        if (!$lat || !$lng) continue;

        $driver = $o->get_meta('_assigned_driver', true);
        $out[] = [
            'id' => $o->get_id(),
            'status' => $o->get_status(),
            'driver' => $driver ?: '',
            'lat' => (float)$lat,
            'lng' => (float)$lng,
            'total' => (float)$o->get_total(),
            'customer' => $o->get_formatted_billing_full_name(),
            'address' => womt_order_full_shipping_address($o),
            'created' => $o->get_date_created() ? $o->get_date_created()->date('c') : null,
            'edit_url' => admin_url('post.php?post='.$o->get_id().'&action=edit'),
        ];
    }
    
    return rest_ensure_response($out);
}

function womt_rest_assign_driver(WP_REST_Request $req) {
    $orderId = (int) $req->get_param('order_id');
    $driver  = sanitize_text_field($req->get_param('driver_id') ?: '');
    $o = wc_get_order($orderId);
    
    if (!$o) {
        return new WP_Error('not_found', 'Order not found', ['status'=>404]);
    }
    
    $old_driver = $o->get_meta('_assigned_driver', true);
    
    if ($driver === '') {
        $o->delete_meta_data('_assigned_driver');
    } else {
        $drivers = womt_get_drivers();
        if (!isset($drivers[$driver])) {
            return new WP_Error('invalid_driver', 'Driver not found', ['status'=>400]);
        }
        $o->update_meta_data('_assigned_driver', $driver);
    }
    $o->save();
    
    if ($driver !== $old_driver && !empty($driver)) {
        do_action('womt_order_assigned', $orderId, $driver);
    }
    
    return ['success'=>true];
}

function womt_rest_route_preview(WP_REST_Request $req) {
    $points = $req->get_json_params();
    if (!is_array($points) || count($points) < 2) {
        return new WP_Error('invalid', 'At least 2 points required', ['status'=>400]);
    }
    $coords = array_map(function($p){
        $lat = (float)($p['lat'] ?? 0);
        $lng = (float)($p['lng'] ?? 0);
        return $lng.','.$lat;
    }, $points);
    
    $url = 'https://router.project-osrm.org/route/v1/driving/'.implode(';', $coords).'?overview=full&geometries=geojson';
    $resp = wp_remote_get($url, ['timeout'=>15]);
    
    if (is_wp_error($resp)) {
        return new WP_Error('route_error', $resp->get_error_message(), ['status'=>502]);
    }
    
    $body = json_decode(wp_remote_retrieve_body($resp), true);
    if (empty($body['routes'][0]['geometry'])) {
        return new WP_Error('route_error', 'No route', ['status'=>502]);
    }
    
    return [
        'polyline' => $body['routes'][0]['geometry'],
        'distance' => $body['routes'][0]['distance'] ?? null,
        'duration' => $body['routes'][0]['duration'] ?? null,
    ];
}

function womt_rest_verify_driver(WP_REST_Request $req) {
    $driver_id = sanitize_text_field($req->get_param('driver_id'));
    if (!$driver_id) {
        return new WP_Error('missing_driver_id', 'Driver ID required', ['status' => 400]);
    }
    
    $drivers = womt_get_drivers();
    if (!isset($drivers[$driver_id])) {
        return new WP_Error('invalid_driver', 'Driver not found', ['status' => 404]);
    }
    
    $driver = $drivers[$driver_id];
    return [
        'success' => true,
        'driver' => [
            'id' => $driver_id,
            'name' => $driver['display_name'] ?: $driver_id,
            'phone' => $driver['phone'] ?: '',
            'vehicle' => $driver['vehicle'] ?: ''
        ]
    ];
}

function womt_rest_get_driver_orders(WP_REST_Request $req) {
    $driver_id = sanitize_text_field($req->get_param('driver_id'));
    if (!$driver_id) {
        return new WP_Error('missing_driver_id', 'Driver ID required', ['status' => 400]);
    }
    
    $drivers = womt_get_drivers();
    if (!isset($drivers[$driver_id])) {
        return new WP_Error('invalid_driver', 'Driver not found', ['status' => 404]);
    }
    
    $posts = get_posts([
        'post_type' => 'shop_order',
        'post_status' => array_keys(wc_get_order_statuses()),
        'numberposts' => 200,
        'meta_query' => [
            [
                'key' => '_assigned_driver',
                'value' => $driver_id,
                'compare' => '='
            ]
        ]
    ]);
    $orders = [];
    foreach ($posts as $p) {
        $order = wc_get_order($p->ID);
        if (!$order) continue;
        $lat = $order->get_meta('_womt_lat', true);
        $lng = $order->get_meta('_womt_lng', true);
        $orders[] = [
            'id' => $order->get_id(),
            'status' => $order->get_status(),
            'customer' => $order->get_formatted_billing_full_name(),
            'address' => womt_order_full_shipping_address($order),
            'total' => $order->get_total(),
            'lat' => $lat ? (float)$lat : null,
            'lng' => $lng ? (float)$lng : null,
            'created' => $order->get_date_created() ? $order->get_date_created()->date('c') : null,
            'phone' => $order->get_billing_phone(),
            'email' => $order->get_billing_email()
        ];
    }
    return rest_ensure_response($orders);
}

function womt_rest_update_order_status(WP_REST_Request $req) {
    $driver_id = sanitize_text_field($req->get_param('driver_id'));
    $order_id = (int) $req->get_param('order_id');
    $new_status = sanitize_text_field($req->get_param('status'));
    if (!$driver_id || !$order_id || !$new_status) return new WP_Error('missing_params', 'Driver ID, Order ID, and Status required', ['status' => 400]);

    $drivers = womt_get_drivers();
    if (!isset($drivers[$driver_id])) return new WP_Error('invalid_driver', 'Driver not found', ['status' => 404]);

    $order = wc_get_order($order_id);
    if (!$order) return new WP_Error('order_not_found', 'Order not found', ['status' => 404]);

    $assigned_driver = $order->get_meta('_assigned_driver', true);
    if ($assigned_driver !== $driver_id) return new WP_Error('unauthorized', 'Order not assigned to this driver', ['status' => 403]);

    $valid_statuses = ['processing', 'out-for-delivery', 'completed', 'cancelled'];
    if (!in_array($new_status, $valid_statuses, true)) return new WP_Error('invalid_status', 'Invalid status', ['status' => 400]);

    $order->update_status($new_status);
    $order->add_order_note("Status updated to {$new_status} by driver {$driver_id}");
    return ['success' => true, 'message' => 'Order status updated successfully'];
}

function womt_rest_update_driver_location(WP_REST_Request $req) {
    $driver_id = sanitize_text_field($req->get_param('driver_id'));
    $lat = (float) $req->get_param('lat');
    $lng = (float) $req->get_param('lng');
    $accuracy = $req->get_param('accuracy') ? (float) $req->get_param('accuracy') : null;
    $heading = $req->get_param('heading') ? (float) $req->get_param('heading') : null;
    $speed = $req->get_param('speed') ? (float) $req->get_param('speed') : null;
    
    if (!$driver_id || !$lat || !$lng) {
        return new WP_Error('missing_params', 'Driver ID, latitude, and longitude required', ['status' => 400]);
    }
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'womt_driver_locations';
    
    $result = $wpdb->insert(
        $table_name,
        [
            'driver_id' => $driver_id,
            'lat' => $lat,
            'lng' => $lng,
            'accuracy' => $accuracy,
            'heading' => $heading,
            'speed' => $speed,
            'created_at' => current_time('mysql')
        ],
        ['%s', '%f', '%f', '%f', '%f', '%f', '%s']
    );
    
    if ($result === false) {
        return new WP_Error('db_error', 'Failed to save location', ['status' => 500]);
    }
    
    return ['success' => true, 'message' => 'Location updated'];
}

function womt_rest_get_driver_location(WP_REST_Request $req) {
    $driver_id = sanitize_text_field($req->get_param('driver_id'));
    if (!$driver_id) {
        return new WP_Error('missing_driver_id', 'Driver ID required', ['status' => 400]);
    }
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'womt_driver_locations';
    
    $location = $wpdb->get_row($wpdb->prepare(
        "SELECT lat, lng, accuracy, heading, speed, created_at 
         FROM $table_name 
         WHERE driver_id = %s 
         ORDER BY created_at DESC 
         LIMIT 1",
        $driver_id
    ));
    
    if (!$location) {
        return new WP_Error('no_location', 'No location found for driver', ['status' => 404]);
    }
    
    return [
        'lat' => (float) $location->lat,
        'lng' => (float) $location->lng,
        'accuracy' => $location->accuracy ? (float) $location->accuracy : null,
        'heading' => $location->heading ? (float) $location->heading : null,
        'speed' => $location->speed ? (float) $location->speed : null,
        'timestamp' => $location->created_at
    ];
}

function womt_rest_get_driver_route(WP_REST_Request $req) {
    $driver_id = sanitize_text_field($req->get_param('driver_id'));
    $order_id = (int) $req->get_param('order_id');
    
    if (!$driver_id || !$order_id) {
        return new WP_Error('missing_params', 'Driver ID and Order ID required', ['status' => 400]);
    }
    
    // Verify driver has access to this order
    $order = wc_get_order($order_id);
    if (!$order) {
        return new WP_Error('order_not_found', 'Order not found', ['status' => 404]);
    }
    
    $assigned_driver = $order->get_meta('_assigned_driver', true);
    if ($assigned_driver !== $driver_id) {
        return new WP_Error('unauthorized', 'Order not assigned to this driver', ['status' => 403]);
    }
    
    // Get driver's current location
    $driver_location = womt_rest_get_driver_location($req);
    if (is_wp_error($driver_location)) {
        return $driver_location;
    }
    
    // Get order location
    $order_lat = $order->get_meta('_womt_lat', true);
    $order_lng = $order->get_meta('_womt_lng', true);
    
    if (!$order_lat || !$order_lng) {
        return new WP_Error('no_order_location', 'Order location not found', ['status' => 404]);
    }
    
    // Get route from OSRM
    $coords = [
        $driver_location['lng'] . ',' . $driver_location['lat'],
        $order_lng . ',' . $order_lat
    ];
    
    $url = 'https://router.project-osrm.org/route/v1/driving/' . implode(';', $coords) . '?overview=full&geometries=geojson';
    $response = wp_remote_get($url, ['timeout' => 15]);
    
    if (is_wp_error($response)) {
        return new WP_Error('route_error', $response->get_error_message(), ['status' => 502]);
    }
    
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($body['routes'][0]['geometry'])) {
        return new WP_Error('route_error', 'No route found', ['status' => 502]);
    }
    
    $route = $body['routes'][0];
    
    return [
        'success' => true,
        'route' => [
            'geometry' => $route['geometry'],
            'distance' => $route['distance'],
            'duration' => $route['duration'],
            'waypoints' => $route['waypoints']
        ],
        'driver_location' => $driver_location,
        'destination' => [
            'lat' => (float) $order_lat,
            'lng' => (float) $order_lng
        ]
    ];
}
