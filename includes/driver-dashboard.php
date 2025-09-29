<?php
/**
 * Driver Dashboard
 */

/* ----------------------------
 * Driver Dashboard
 * ---------------------------- */
function womt_render_driver_dashboard() {
    $driver_id = sanitize_text_field($_GET['driver'] ?? '');
    
    if (!$driver_id) {
        womt_render_driver_login();
        return;
    }
    
    $drivers = get_option(WOMT_OPT_DRIVERS, []);
    if (!isset($drivers[$driver_id])) {
        echo '<div class="womt-driver-dashboard"><h2>Driver Not Found</h2><p>Invalid driver ID.</p></div>';
        return;
    }
    
    $driver = $drivers[$driver_id];
    $orders = womt_get_driver_orders($driver_id);
    
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Driver Dashboard - <?php echo esc_html($driver['display_name'] ?: $driver_id); ?></title>
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; margin: 0; padding: 20px; background: #f5f5f5; }
            .driver-header { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
            .driver-info h1 { margin: 0 0 10px 0; color: #333; }
            .driver-meta { color: #666; font-size: 14px; }
            .orders-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; margin-bottom: 20px; }
            .order-card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
            .order-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
            .order-id { font-weight: bold; color: #333; }
            .order-status { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; }
            .status-processing { background: #e7f3ff; color: #2271b1; }
            .status-out-for-delivery { background: #fff3cd; color: #856404; }
            .status-completed { background: #d4edda; color: #155724; }
            .order-details { margin-bottom: 15px; }
            .order-details p { margin: 5px 0; color: #666; font-size: 14px; }
            .order-actions { display: flex; gap: 10px; flex-wrap: wrap; }
            .btn { padding: 8px 16px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; text-decoration: none; display: inline-block; text-align: center; }
            .btn-primary { background: #007cba; color: white; }
            .btn-success { background: #28a745; color: white; }
            .btn-danger { background: #dc3545; color: white; }
            .btn:hover { opacity: 0.9; }
            .map-container { height: 400px; border-radius: 8px; overflow: hidden; margin-top: 20px; }
            .location-status { background: #e7f3ff; padding: 10px; border-radius: 4px; margin-bottom: 15px; font-size: 14px; }
            .location-status.active { background: #d4edda; }
            .location-status.error { background: #f8d7da; color: #721c24; }
            @media (max-width: 768px) {
                .orders-grid { grid-template-columns: 1fr; }
                .order-card { margin-bottom: 15px; }
                .btn { width: 100%; margin: 5px 0; }
                .map-container { height: 300px; }
            }
        </style>
    </head>
    <body>
        <div class="driver-header">
            <div class="driver-info">
                <h1><?php echo esc_html($driver['display_name'] ?: $driver_id); ?></h1>
                <div class="driver-meta">
                    <p><strong>Driver ID:</strong> <?php echo esc_html($driver_id); ?></p>
                    <p><strong>Phone:</strong> <?php echo esc_html($driver['phone'] ?? 'N/A'); ?></p>
                    <p><strong>Email:</strong> <?php echo esc_html($driver['email'] ?? 'N/A'); ?></p>
                </div>
            </div>
        </div>
        
        <div class="location-status" id="locationStatus">
            <strong>Location:</strong> <span id="locationText">Getting your location...</span>
        </div>
        
        <div class="orders-grid">
            <?php foreach ($orders as $order): ?>
                <div class="order-card" data-order-id="<?php echo esc_attr($order->get_id()); ?>">
                    <div class="order-header">
                        <span class="order-id">Order #<?php echo esc_html($order->get_id()); ?></span>
                        <span class="order-status status-<?php echo esc_attr($order->get_status()); ?>">
                            <?php echo esc_html(ucfirst(str_replace('-', ' ', $order->get_status()))); ?>
                        </span>
                    </div>
                    <div class="order-details">
                        <p><strong>Customer:</strong> <?php echo esc_html($order->get_formatted_billing_full_name()); ?></p>
                        <p><strong>Address:</strong> <?php echo esc_html($order->get_formatted_shipping_address()); ?></p>
                        <p><strong>Phone:</strong> <?php echo esc_html($order->get_billing_phone()); ?></p>
                        <p><strong>Email:</strong> <?php echo esc_html($order->get_billing_email()); ?></p>
                        <p><strong>Total:</strong> <?php echo $order->get_formatted_order_total(); ?></p>
                        <p><strong>Date:</strong> <?php echo $order->get_date_created()->format('Y-m-d H:i'); ?></p>
                    </div>
                    <div class="order-actions">
                        <?php if ($order->get_status() === 'processing'): ?>
                            <button class="btn btn-primary" onclick="updateOrderStatus(<?php echo $order->get_id(); ?>, 'out-for-delivery')">
                                Mark as Picked Up
                            </button>
                        <?php elseif ($order->get_status() === 'out-for-delivery'): ?>
                            <button class="btn btn-success" onclick="updateOrderStatus(<?php echo $order->get_id(); ?>, 'completed')">
                                Mark as Delivered
                            </button>
                        <?php endif; ?>
                        <button class="btn btn-primary" onclick="showOrderOnMap(<?php echo $order->get_id(); ?>)">
                            Show on Map
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <div class="map-container">
            <div id="driverMap" style="height: 100%;"></div>
        </div>
        
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
        <script>
            let driverMap, driverMarker, routeLayer, progressLayer;
            let currentLocation = null;
            let watchId = null;
            
            // Initialize map
            function initDriverMap() {
                driverMap = L.map('driverMap').setView([51.5074, -0.1278], 13);
                
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '© OpenStreetMap contributors'
                }).addTo(driverMap);
                
                // Start location tracking
                startLocationTracking();
            }
            
            // Start location tracking
            function startLocationTracking() {
                if (!navigator.geolocation) {
                    updateLocationStatus('Geolocation not supported', 'error');
                    return;
                }
                
                const options = {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 30000
                };
                
                watchId = navigator.geolocation.watchPosition(
                    (position) => {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;
                        const accuracy = position.coords.accuracy;
                        
                        currentLocation = { lat, lng, accuracy };
                        updateLocationStatus(`Lat: ${lat.toFixed(6)}, Lng: ${lng.toFixed(6)} (Accuracy: ${Math.round(accuracy)}m)`, 'active');
                        
                        // Update driver marker
                        if (driverMarker) {
                            driverMarker.setLatLng([lat, lng]);
                        } else {
                            driverMarker = L.marker([lat, lng], {
                                icon: L.divIcon({
                                    className: 'driver-marker',
                                    html: '<div style="background: #007cba; color: white; border-radius: 50%; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.3);">D</div>',
                                    iconSize: [30, 30],
                                    iconAnchor: [15, 15]
                                })
                            }).addTo(driverMap);
                        }
                        
                        // Send location to server
                        sendLocationToServer(lat, lng, accuracy);
                        
                        // Update route if we have orders
                        updateRoute();
                    },
                    (error) => {
                        let message = 'Location error: ';
                        switch(error.code) {
                            case error.PERMISSION_DENIED:
                                message += 'Permission denied';
                                break;
                            case error.POSITION_UNAVAILABLE:
                                message += 'Position unavailable';
                                break;
                            case error.TIMEOUT:
                                message += 'Request timeout';
                                break;
                            default:
                                message += 'Unknown error';
                                break;
                        }
                        updateLocationStatus(message, 'error');
                    },
                    options
                );
            }
            
            // Update location status display
            function updateLocationStatus(text, status) {
                const statusEl = document.getElementById('locationStatus');
                const textEl = document.getElementById('locationText');
                
                statusEl.className = `location-status ${status}`;
                textEl.textContent = text;
            }
            
            // Send location to server
            function sendLocationToServer(lat, lng, accuracy) {
                fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        action: 'womt_update_driver_location',
                        driver_id: '<?php echo esc_js($driver_id); ?>',
                        lat: lat,
                        lng: lng,
                        accuracy: accuracy,
                        nonce: '<?php echo wp_create_nonce('womt_driver_location'); ?>'
                    })
                }).catch(error => console.error('Location update failed:', error));
            }
            
            // Update route with progress
            function updateRoute() {
                if (!currentLocation) return;
                
                const orderCards = document.querySelectorAll('.order-card');
                const orderIds = Array.from(orderCards).map(card => card.dataset.orderId);
                
                if (orderIds.length === 0) return;
                
                // Get route from current location to all orders
                const waypoints = orderIds.map(id => {
                    const card = document.querySelector(`[data-order-id="${id}"]`);
                    const address = card.querySelector('.order-details p:nth-child(2)').textContent.replace('Address: ', '');
                    return address;
                });
                
                getRouteWithProgress(currentLocation.lat, currentLocation.lng, waypoints);
            }
            
            // Get route with progress coloring
            function getRouteWithProgress(startLat, startLng, waypoints) {
                const coordinates = `${startLng},${startLat};${waypoints.map(() => '0,0').join(';')}`;
                const url = `https://router.project-osrm.org/route/v1/driving/${coordinates}?overview=full&geometries=polyline`;
                
                fetch(url)
                    .then(response => response.json())
                    .then(data => {
                        if (data.routes && data.routes[0]) {
                            const route = data.routes[0];
                            const geometry = L.Polyline.fromEncoded(route.geometry);
                            
                            // Clear existing route
                            if (routeLayer) {
                                driverMap.removeLayer(routeLayer);
                            }
                            if (progressLayer) {
                                driverMap.removeLayer(progressLayer);
                            }
                            
                            // Create route layer
                            routeLayer = L.layerGroup();
                            
                            // Add full route in red
                            const redRoute = geometry.setStyle({
                                color: '#dc3545',
                                weight: 4,
                                opacity: 0.7
                            });
                            routeLayer.addLayer(redRoute);
                            
                            // Add progress route in green (simplified - you'd need to calculate actual progress)
                            const progressRoute = geometry.setStyle({
                                color: '#28a745',
                                weight: 6,
                                opacity: 0.9
                            });
                            routeLayer.addLayer(progressRoute);
                            
                            routeLayer.addTo(driverMap);
                            
                            // Fit map to route
                            driverMap.fitBounds(geometry.getBounds());
                        }
                    })
                    .catch(error => console.error('Route calculation failed:', error));
            }
            
            // Show specific order on map
            function showOrderOnMap(orderId) {
                const card = document.querySelector(`[data-order-id="${orderId}"]`);
                const address = card.querySelector('.order-details p:nth-child(2)').textContent.replace('Address: ', '');
                
                // Geocode address and show on map
                fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(address)}&limit=1`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.length > 0) {
                            const lat = parseFloat(data[0].lat);
                            const lng = parseFloat(data[0].lon);
                            
                            // Remove existing order markers
                            driverMap.eachLayer(layer => {
                                if (layer instanceof L.Marker && layer !== driverMarker) {
                                    driverMap.removeLayer(layer);
                                }
                            });
                            
                            // Add order marker
                            L.marker([lat, lng], {
                                icon: L.divIcon({
                                    className: 'order-marker',
                                    html: '<div style="background: #28a745; color: white; border-radius: 50%; width: 25px; height: 25px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 2px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.3);">O</div>',
                                    iconSize: [25, 25],
                                    iconAnchor: [12, 12]
                                })
                            }).addTo(driverMap);
                            
                            driverMap.setView([lat, lng], 15);
                        }
                    })
                    .catch(error => console.error('Geocoding failed:', error));
            }
            
            // Update order status
            function updateOrderStatus(orderId, newStatus) {
                fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        action: 'womt_update_order_status',
                        order_id: orderId,
                        status: newStatus,
                        nonce: '<?php echo wp_create_nonce('womt_update_order'); ?>'
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Failed to update order status: ' + (data.data || 'Unknown error'));
                    }
                })
                .catch(error => {
                    console.error('Status update failed:', error);
                    alert('Failed to update order status');
                });
            }
            
            // Initialize when page loads
            document.addEventListener('DOMContentLoaded', function() {
                initDriverMap();
            });
        </script>
    </body>
    </html>
    <?php
}

function womt_render_driver_login() {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Driver Login</title>
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; margin: 0; padding: 0; background: #f5f5f5; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
            .login-container { background: white; padding: 40px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); width: 100%; max-width: 400px; }
            .login-header { text-align: center; margin-bottom: 30px; }
            .login-header h1 { margin: 0 0 10px 0; color: #333; }
            .login-header p { margin: 0; color: #666; }
            .form-group { margin-bottom: 20px; }
            .form-group label { display: block; margin-bottom: 5px; color: #333; font-weight: 500; }
            .form-group input { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 16px; box-sizing: border-box; }
            .form-group input:focus { outline: none; border-color: #007cba; }
            .btn { width: 100%; padding: 12px; background: #007cba; color: white; border: none; border-radius: 4px; font-size: 16px; cursor: pointer; }
            .btn:hover { background: #005a87; }
            .error { background: #f8d7da; color: #721c24; padding: 10px; border-radius: 4px; margin-bottom: 20px; }
        </style>
    </head>
    <body>
        <div class="login-container">
            <div class="login-header">
                <h1>Driver Login</h1>
                <p>Enter your Driver ID to access your dashboard</p>
            </div>
            
            <form method="get">
                <div class="form-group">
                    <label for="driver">Driver ID:</label>
                    <input type="text" id="driver" name="driver" required placeholder="Enter your Driver ID">
                </div>
                <button type="submit" class="btn">Login</button>
            </form>
        </div>
    </body>
    </html>
    <?php
}

function womt_get_driver_orders($driver_id) {
    $args = [
        'limit' => -1,
        'status' => ['processing', 'out-for-delivery', 'completed'],
        'meta_query' => [
            [
                'key' => '_womt_driver_id',
                'value' => $driver_id,
                'compare' => '='
            ]
        ]
    ];
    
    return wc_get_orders($args);
}

// AJAX handlers for driver dashboard
add_action('wp_ajax_womt_update_driver_location', 'womt_ajax_update_driver_location');
add_action('wp_ajax_womt_update_order_status', 'womt_ajax_update_order_status');

function womt_ajax_update_driver_location() {
    check_ajax_referer('womt_driver_location', 'nonce');
    
    $driver_id = sanitize_text_field($_POST['driver_id']);
    $lat = floatval($_POST['lat']);
    $lng = floatval($_POST['lng']);
    $accuracy = floatval($_POST['accuracy']);
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'womt_driver_locations';
    
    $wpdb->insert(
        $table_name,
        [
            'driver_id' => $driver_id,
            'lat' => $lat,
            'lng' => $lng,
            'accuracy' => $accuracy,
            'created_at' => current_time('mysql')
        ]
    );
    
    wp_die();
}

function womt_ajax_update_order_status() {
    check_ajax_referer('womt_update_order', 'nonce');
    
    $order_id = intval($_POST['order_id']);
    $new_status = sanitize_text_field($_POST['status']);
    
    $order = wc_get_order($order_id);
    if (!$order) {
        wp_die(json_encode(['success' => false, 'data' => 'Order not found']));
    }
    
    $order->update_status($new_status);
    
    wp_die(json_encode(['success' => true]));
}
