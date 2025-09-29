<?php
/**
 * Orders Map Page
 */

/* ----------------------------
 * Admin Menu Items
 * ---------------------------- */
add_action('admin_menu', function(){
    add_submenu_page('woocommerce', 'Orders Map', 'Orders Map', 'manage_woocommerce', 'womt-orders-map', 'womt_render_orders_map_page');
    add_submenu_page(null, 'Geocode Backfill', 'Geocode Backfill', 'manage_woocommerce', 'womt-geo-backfill', 'womt_render_geo_backfill_page');
    add_submenu_page('woocommerce', 'Driver Notification Log', 'Notification Log', 'manage_woocommerce', 'womt-notification-log', 'womt_render_notification_log_page');
    add_submenu_page('woocommerce', 'Driver Dashboard', 'Driver Dashboard', 'manage_woocommerce', 'womt-driver-dashboard', function(){
        wp_redirect(home_url('/driver-dashboard/'));
        exit;
    });
});

/* ----------------------------
 * Orders Map Page (with driver filter default Show All)
 * ---------------------------- */
function womt_render_orders_map_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    
    $drivers = womt_get_drivers();
    $store = womt_store_details();
    $zoom = womt_default_zoom();
    $product = womt_get_map_product();
    $api = womt_get_os_key();
    $nonce = wp_create_nonce('wp_rest');
    
    wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css');
    wp_enqueue_style('leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css');
    wp_enqueue_style('leaflet-markercluster-default', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css');
    
    // Add custom CSS for live tracking
    wp_add_inline_style('leaflet', '
        .driver-live-marker {
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        .womt-live-status {
            position: absolute;
            top: 10px;
            left: 10px;
            background: rgba(255,255,255,0.9);
            padding: 8px 12px;
            border-radius: 4px;
            font-size: 12px;
            z-index: 1000;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .womt-live-status.active {
            background: rgba(40, 167, 69, 0.9);
            color: white;
        }
    ');
    
    wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], false, true);
    wp_enqueue_script('leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js', ['leaflet'], false, true);
    
    wp_localize_script('leaflet', 'womt_data', [
        'store' => $store,
        'drivers' => $drivers,
        'zoom' => $zoom,
        'product' => $product,
        'api' => $api,
        'nonce' => $nonce,
        'rest_url' => rest_url('womt/v1'),
        'admin_url' => admin_url(),
        'order_statuses' => array_keys(wc_get_order_statuses())
    ]);
    ?>
    <div class="wrap">
        <h1>Orders Map</h1>
        <div style="margin:10px 0;padding:10px;border:1px solid #ddd;background:#fff;">
            <form id="womt-filters" onsubmit="return false;">
                <label>Status:
                    <select id="womt-status">
                        <option value="">All</option>
                        <?php foreach (wc_get_order_statuses() as $k=>$label): ?>
                            <option value="<?php echo esc_attr(substr($k,3)); ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label style="margin-left:10px;">From: <input type="date" id="womt-after"></label>
                <label style="margin-left:10px;">To: <input type="date" id="womt-before"></label>
                <button class="button" id="womt-apply">Apply</button>
                <button class="button" id="womt-geo-backfill" style="float:right;">Backfill Geocodes</button>
            </form>
        </div>

        <div id="womt-map-container" style="width:100%;height:600px;border:1px solid #ddd;position:relative;">
            <div id="womt-map" style="width:100%;height:100%;"></div>
            <div id="womt-map-loading" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);display:none;">
                <div class="spinner is-active" style="float:none;"></div>
                <p style="margin-top:10px;">Loading map...</p>
            </div>
            <div id="womt-map-message" style="position:absolute;top:10px;right:10px;background:#fff;padding:10px;border-radius:4px;box-shadow:0 1px 3px rgba(0,0,0,0.1);display:none;max-width:300px;z-index:1000;"></div>
            <div id="womt-live-status" class="womt-live-status" style="display:none;">
                <span id="womt-live-indicator">●</span> Live Tracking: <span id="womt-live-count">0</span> drivers
            </div>
        </div>
        <p style="margin-top:10px;">
            <label>Driver:
                <select id="womt-driver">
                    <option value="__all__" selected>Show All</option>
                    <option value="">— Unassigned —</option>
                    <?php foreach ($drivers as $id=>$d): ?>
                        <option value="<?php echo esc_attr($id); ?>"><?php echo esc_html(($d['display_name'] ?: $id).' ('.$id.')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
                <button class="button button-primary" id="womt-assign-selected">Assign Selected</button>
                <button class="button" id="womt-route-preview">Route Preview (Store → Selected)</button>
                <button class="button" id="womt-live-tracking">Live Driver Tracking</button>
                <button class="button" id="womt-refresh-locations">Refresh Locations</button>
        </p>
    </div>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const loadingEl = document.getElementById('womt-map-loading');
        if (loadingEl) loadingEl.style.display = 'block';

        function showMapMessage(message, type = 'info') {
            const messageEl = document.getElementById('womt-map-message');
            if (!messageEl) return;
            messageEl.innerHTML = message;
            messageEl.style.display = 'block';
            messageEl.style.backgroundColor = type === 'error' ? '#fff3f3' : '#f1f1f1';
            messageEl.style.borderLeft = type === 'error' ? '4px solid #d63638' : '4px solid #72aee6';
            setTimeout(() => { messageEl.style.display = 'none'; }, 5000);
        }

        function initMap() {
            try {
                const mapContainer = document.getElementById('womt-map');
                if (!mapContainer) { showMapMessage('Map container not found.', 'error'); return; }
                if (typeof L === 'undefined') { showMapMessage('Map library not loaded.', 'error'); return; }

                const map = L.map('womt-map').setView([womt_data.store.lat, womt_data.store.lng], womt_data.zoom);
                const tileSources = [];

                if (womt_data.product === 'OpenStreetMap') {
                    tileSources.push({ url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '© OpenStreetMap contributors' });
                    tileSources.push({ url: 'https://a.tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '© OpenStreetMap contributors' });
                    tileSources.push({ url: 'https://b.tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '© OpenStreetMap contributors' });
                    tileSources.push({ url: 'https://c.tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '© OpenStreetMap contributors' });
                } else if (womt_data.product === 'Mapbox' && womt_data.api) {
                    tileSources.push({ url: 'https://api.mapbox.com/styles/v1/mapbox/streets-v11/tiles/{z}/{x}/{y}?access_token=' + womt_data.api, attribution: '© Mapbox' });
                } else if (womt_data.product === 'CartoDB') {
                    tileSources.push({ url: 'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', attribution: '© CartoDB' });
                } else if (womt_data.product === 'Zoomstack') {
                    tileSources.push({ url: `https://api.os.uk/maps/raster/v1/zxy/Zoomstack/{z}/{x}/{y}.png?key=${womt_data.api}`, attribution: '© Ordnance Survey' });
                } else if (womt_data.api && (womt_data.product === 'Leisure' || womt_data.product === 'Outdoor' || womt_data.product === 'Road')) {
                    tileSources.push({ url: `https://api.os.uk/maps/raster/v1/zxy/${womt_data.product}/{z}/{x}/{y}.png?key=${womt_data.api}`, attribution: '© Ordnance Survey' });
                }

                if (tileSources.length === 0) {
                    tileSources.push({ url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '© OpenStreetMap contributors' });
                    tileSources.push({ url: 'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', attribution: '© CartoDB' });
                    showMapMessage('Using fallback map tiles', 'info');
                }

                let currentTileSourceIndex = 0;
                let currentTileLayer = null;
                let tileErrorCount = 0;
                function loadTileSource(index) {
                    if (index >= tileSources.length) { showMapMessage('All map tile sources failed.', 'error'); return; }
                    const source = tileSources[index];
                    if (currentTileLayer) { map.removeLayer(currentTileLayer); }
                    currentTileLayer = L.tileLayer(source.url, {
                        maxZoom: 20,
                        attribution: source.attribution,
                        errorTileUrl: 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
                        detectRetina: false
                    });
                    currentTileLayer.on('tileerror', function(error) {
                        tileErrorCount++;
                        fetch(`${womt_data.rest_url}/log-tile-error`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': womt_data.nonce },
                            credentials: 'same-origin',
                            body: JSON.stringify({ message: `Tile error for source ${index}: ${error.message || 'Unknown'}` })
                        }).catch(()=>{});
                        if (tileErrorCount > 3) {
                            tileErrorCount = 0;
                            currentTileSourceIndex++;
                            loadTileSource(currentTileSourceIndex);
                        }
                    });
                    currentTileLayer.addTo(map);
                }
                loadTileSource(0);

                const storeMarker = L.marker([womt_data.store.lat, womt_data.store.lng], {
                    title: womt_data.store.name,
                    icon: L.icon({ iconUrl: 'https://maps.gstatic.com/mapfiles/ms2/micons/blue-dot.png', iconSize: [32, 32], iconAnchor: [16, 32] })
                }).addTo(map).bindPopup(`<strong>${womt_data.store.name}</strong><br>${womt_data.store.address}`);

                const clusters = L.markerClusterGroup();
                map.addLayer(clusters);

                const selectedIds = new Set();
                let currentMarkers = [];
                let currentPolyline = null;
                let driverMarkers = new Map();
                let driverRoutes = new Map();
                let liveTrackingActive = false;
                let locationRefreshInterval = null;

                function getRandomColor() {
                    const letters = '0123456789ABCDEF';
                    let color = '#';
                    for (let i = 0; i < 6; i++) color += letters[Math.floor(Math.random() * 16)];
                    return color;
                }
                function dot(color) {
                    return L.divIcon({
                        className: 'womt-dot',
                        html: `<div style="width:14px;height:14px;border-radius:50%;background:${color};border:2px solid #fff;box-shadow:0 0 0 1px #333;"></div>`,
                        iconSize: [14, 14],
                        iconAnchor: [7, 7]
                    });
                }

                function fetchOrders() {
                    const s = document.getElementById('womt-status').value;
                    const after = document.getElementById('womt-after').value;
                    const before = document.getElementById('womt-before').value;
                    const url = new URL(`${womt_data.rest_url}/orders`);
                    if (s) url.searchParams.set('status', s);
                    if (after) url.searchParams.set('after', after);
                    if (before) url.searchParams.set('before', before);
                    return fetch(url.toString(), { credentials: 'same-origin', headers: { 'X-WP-Nonce': womt_data.nonce } })
                        .then(r => { if (!r.ok) throw new Error(`HTTP ${r.status}`); return r.json(); });
                }

                function renderOrders(list) {
                    clusters.clearLayers();
                    currentMarkers.forEach(m => m.off());
                    currentMarkers = [];
                    selectedIds.clear();
                    if (currentPolyline) { map.removeLayer(currentPolyline); currentPolyline = null; }

                    if (!Array.isArray(list) || list.length === 0) {
                        showMapMessage('No orders found. Try changing the filters.', 'info');
                        return;
                    }
                    const group = [];
                    let count = 0;

                    list.forEach(o => {
                        if (!o.lat || !o.lng) return;
                        count++;
                        const color = getRandomColor();
                        const marker = L.marker([o.lat, o.lng], {icon: dot(color)});
                        marker.bindPopup(`
                            <div style="min-width:220px">
                                <div><strong>Order #${o.id}</strong></div>
                                <div>${o.customer || ''}</div>
                                <div style="color:#666;font-size:12px;margin:4px 0;">${o.address || ''}</div>
                                <div>Status: <strong>${o.status}</strong></div>
                                <div>Driver: <strong>${o.driver || '—'}</strong></div>
                                <div>Total: £${(o.total || 0).toFixed(2)}</div>
                                <p style="margin-top:8px;">
                                    <label><input type="checkbox" class="womt-select" data-id="${o.id}"> Select</label>
                                    <a href="${o.edit_url}" class="button" style="float:right;">Edit</a>
                                </p>
                            </div>
                        `);
                        marker.on('popupopen', () => {
                            setTimeout(() => {
                                const cb = document.querySelector('.leaflet-popup .womt-select');
                                if (cb) {
                                    cb.checked = selectedIds.has(String(o.id));
                                    cb.addEventListener('change', (e) => {
                                        if (e.target.checked) selectedIds.add(String(o.id));
                                        else selectedIds.delete(String(o.id));
                                    });
                                }
                            }, 0);
                        });
                        clusters.addLayer(marker);
                        currentMarkers.push(marker);
                        group.push(marker);
                    });

                    if (count === 0) {
                        showMapMessage('No orders have coordinates. Please run the backfill tool.', 'error');
                        return;
                    }
                    if (group.length) {
                        const fg = new L.featureGroup(group.concat([storeMarker]));
                        map.fitBounds(fg.getBounds().pad(0.1));
                    }
                    showMapMessage(`Loaded ${count} orders on the map`, 'info');
                }

                function applyFilters() {
                    if (loadingEl) loadingEl.style.display = 'block';
                    fetchOrders()
                        .then(list => Array.isArray(list) ? list : [])
                        .then(list => {
                            const driver = document.getElementById('womt-driver').value;
                            if (driver === '__all__') return list;
                            if (driver === '') return list.filter(o => !o.driver);
                            return list.filter(o => o.driver === driver);
                        })
                        .then(renderOrders)
                        .catch(e => showMapMessage('Failed to load orders: ' + e.message, 'error'))
                        .finally(() => { if (loadingEl) loadingEl.style.display = 'none'; });
                }

                document.getElementById('womt-apply').addEventListener('click', applyFilters);
                document.getElementById('womt-geo-backfill').addEventListener('click', () => {
                    if (!confirm('Backfill up to 200 orders missing coordinates now?')) return;
                    window.open(`${womt_data.admin_url}admin.php?page=womt-geo-backfill`, '_blank');
                });

                const assignBtn = document.getElementById('womt-assign-selected');
                assignBtn.addEventListener('click', () => {
                    const driver = document.getElementById('womt-driver').value;
                    if (driver === '__all__') { showMapMessage('Choose a specific driver or Unassigned to assign.', 'error'); return; }
                    if (selectedIds.size === 0) { showMapMessage('No orders selected', 'error'); return; }
                    const promises = [];
                    selectedIds.forEach(id => {
                        promises.push(fetch(`${womt_data.rest_url}/assign-driver`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': womt_data.nonce },
                            credentials: 'same-origin',
                            body: JSON.stringify({order_id: Number(id), driver_id: driver})
                        }).then(r => { if (!r.ok) throw new Error(`HTTP ${r.status}`); return r.json(); }));
                    });
                    Promise.all(promises).then(() => { showMapMessage('Orders assigned successfully', 'info'); applyFilters(); })
                        .catch(e => showMapMessage('Error assigning orders: ' + e.message, 'error'));
                });

                document.getElementById('womt-route-preview').addEventListener('click', () => {
                    if (selectedIds.size === 0) { showMapMessage('Select at least one order', 'error'); return; }
                    const points = [];
                    points.push({lat: womt_data.store.lat, lng: womt_data.store.lng});
                    const lookup = {};
                    currentMarkers.forEach(m => {
                        const p = m.getLatLng();
                        const html = m.getPopup() && m.getPopup().getContent() || '';
                        const match = String(html).match(/Order #(\d+)/);
                        if (match) lookup[match[1]] = p;
                    });
                    selectedIds.forEach(id => { const p = lookup[id]; if (p) points.push({lat: p.lat, lng: p.lng}); });
                    if (points.length < 2) { showMapMessage('No coordinates found for selection', 'error'); return; }

                    fetch(`${womt_data.rest_url}/route-preview`, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json', 'X-WP-Nonce': womt_data.nonce},
                        credentials: 'same-origin',
                        body: JSON.stringify(points)
                    })
                    .then(r => { if (!r.ok) throw new Error(`HTTP ${r.status}`); return r.json(); })
                    .then(data => {
                        if (currentPolyline) { map.removeLayer(currentPolyline); currentPolyline = null; }
                        if (data && data.polyline && data.polyline.coordinates) {
                            currentPolyline = L.geoJSON({type: 'LineString', coordinates: data.polyline.coordinates}, { style: {color: '#f2542d', weight: 4} }).addTo(map);
                            const fg = new L.featureGroup([currentPolyline, storeMarker]);
                            map.fitBounds(fg.getBounds().pad(0.15));
                            showMapMessage('Route preview generated', 'info');
                        } else {
                            showMapMessage('No route available', 'error');
                        }
                    })
                    .catch(e => showMapMessage('Route preview failed: ' + e.message, 'error'));
                });

                // Live driver tracking functions
                function fetchDriverLocations() {
                    const drivers = womt_data.drivers;
                    Object.keys(drivers).forEach(driverId => {
                        fetch(`${womt_data.rest_url}/get-driver-location?driver_id=${driverId}`, {
                            credentials: 'same-origin',
                            headers: { 'X-WP-Nonce': womt_data.nonce }
                        })
                        .then(r => r.ok ? r.json() : null)
                        .then(data => {
                            if (data && data.lat && data.lng) {
                                updateDriverMarker(driverId, data);
                                updateDriverRoute(driverId, data);
                            }
                        })
                        .catch(e => console.log('Driver location fetch failed:', e));
                    });
                }

                function updateDriverMarker(driverId, locationData) {
                    const driver = womt_data.drivers[driverId];
                    if (!driver) return;

                    const lat = locationData.lat;
                    const lng = locationData.lng;
                    const accuracy = locationData.accuracy || 0;
                    const timestamp = locationData.timestamp;

                    // Remove existing marker
                    if (driverMarkers.has(driverId)) {
                        map.removeLayer(driverMarkers.get(driverId));
                    }

                    // Create new driver marker
                    const driverMarker = L.marker([lat, lng], {
                        icon: L.divIcon({
                            className: 'driver-live-marker',
                            html: `<div style="background: ${driver.color || '#0073aa'}; color: white; border-radius: 50%; width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; font-weight: bold; border: 3px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.4);">D</div>`,
                            iconSize: [30, 30],
                            iconAnchor: [15, 15]
                        })
                    }).addTo(map);

                    // Add accuracy circle if available
                    if (accuracy > 0) {
                        const accuracyCircle = L.circle([lat, lng], {
                            radius: accuracy,
                            color: driver.color || '#0073aa',
                            fillColor: driver.color || '#0073aa',
                            fillOpacity: 0.1,
                            weight: 2
                        }).addTo(map);
                        driverMarker.accuracyCircle = accuracyCircle;
                    }

                    // Add popup with driver info
                    const timeAgo = timestamp ? new Date(timestamp).toLocaleTimeString() : 'Unknown';
                    driverMarker.bindPopup(`
                        <div style="min-width:200px">
                            <div><strong>Driver: ${driver.display_name || driverId}</strong></div>
                            <div>Vehicle: ${driver.vehicle || 'N/A'}</div>
                            <div>Phone: ${driver.phone || 'N/A'}</div>
                            <div>Last Update: ${timeAgo}</div>
                            <div>Accuracy: ${Math.round(accuracy)}m</div>
                            <p style="margin-top:8px;">
                                <button class="button" onclick="centerOnDriver('${driverId}')">Center Map</button>
                                <button class="button" onclick="showDriverRoute('${driverId}')">Show Route</button>
                            </p>
                        </div>
                    `);

                    driverMarkers.set(driverId, driverMarker);
                    
                    // Update live tracking count
                    updateLiveTrackingCount();
                }

                function updateDriverRoute(driverId, locationData) {
                    const driver = womt_data.drivers[driverId];
                    if (!driver) return;

                    // Get driver's assigned orders
                    fetch(`${womt_data.rest_url}/driver-orders?driver_id=${driverId}`, {
                        credentials: 'same-origin',
                        headers: { 'X-WP-Nonce': womt_data.nonce }
                    })
                    .then(r => r.ok ? r.json() : [])
                    .then(orders => {
                        if (orders.length === 0) return;

                        // Get route from driver location to first order
                        const firstOrder = orders[0];
                        if (firstOrder.lat && firstOrder.lng) {
                            const coords = [
                                `${locationData.lng},${locationData.lat}`,
                                `${firstOrder.lng},${firstOrder.lat}`
                            ];

                            fetch(`https://router.project-osrm.org/route/v1/driving/${coords.join(';')}?overview=full&geometries=geojson`)
                            .then(r => r.json())
                            .then(data => {
                                if (data.routes && data.routes[0]) {
                                    const route = data.routes[0];
                                    
                                    // Remove existing route
                                    if (driverRoutes.has(driverId)) {
                                        map.removeLayer(driverRoutes.get(driverId));
                                    }

                                    // Create route polyline
                                    const routePolyline = L.geoJSON({
                                        type: 'LineString',
                                        coordinates: route.geometry.coordinates
                                    }, {
                                        style: {
                                            color: driver.color || '#0073aa',
                                            weight: 4,
                                            opacity: 0.8
                                        }
                                    }).addTo(map);

                                    driverRoutes.set(driverId, routePolyline);
                                }
                            })
                            .catch(e => console.log('Route calculation failed:', e));
                        }
                    })
                    .catch(e => console.log('Driver orders fetch failed:', e));
                }

                function startLiveTracking() {
                    if (liveTrackingActive) return;
                    
                    liveTrackingActive = true;
                    document.getElementById('womt-live-tracking').textContent = 'Stop Live Tracking';
                    document.getElementById('womt-live-tracking').style.backgroundColor = '#dc3545';
                    
                    // Show live status indicator
                    const statusEl = document.getElementById('womt-live-status');
                    statusEl.style.display = 'block';
                    statusEl.classList.add('active');
                    
                    // Initial fetch
                    fetchDriverLocations();
                    
                    // Set up interval for updates (every 30 seconds)
                    locationRefreshInterval = setInterval(fetchDriverLocations, 30000);
                    
                    showMapMessage('Live driver tracking started', 'info');
                }

                function stopLiveTracking() {
                    if (!liveTrackingActive) return;
                    
                    liveTrackingActive = false;
                    document.getElementById('womt-live-tracking').textContent = 'Live Driver Tracking';
                    document.getElementById('womt-live-tracking').style.backgroundColor = '';
                    
                    // Hide live status indicator
                    const statusEl = document.getElementById('womt-live-status');
                    statusEl.style.display = 'none';
                    statusEl.classList.remove('active');
                    
                    if (locationRefreshInterval) {
                        clearInterval(locationRefreshInterval);
                        locationRefreshInterval = null;
                    }
                    
                    showMapMessage('Live driver tracking stopped', 'info');
                }

                function centerOnDriver(driverId) {
                    const marker = driverMarkers.get(driverId);
                    if (marker) {
                        map.setView(marker.getLatLng(), 15);
                    }
                }

                function showDriverRoute(driverId) {
                    const route = driverRoutes.get(driverId);
                    const marker = driverMarkers.get(driverId);
                    
                    if (route && marker) {
                        const bounds = new L.featureGroup([route, marker]).getBounds();
                        map.fitBounds(bounds.pad(0.1));
                    }
                }

                function updateLiveTrackingCount() {
                    const count = driverMarkers.size;
                    const countEl = document.getElementById('womt-live-count');
                    if (countEl) {
                        countEl.textContent = count;
                    }
                }

                // Event listeners for live tracking
                document.getElementById('womt-live-tracking').addEventListener('click', () => {
                    if (liveTrackingActive) {
                        stopLiveTracking();
                    } else {
                        startLiveTracking();
                    }
                });

                document.getElementById('womt-refresh-locations').addEventListener('click', () => {
                    fetchDriverLocations();
                    showMapMessage('Driver locations refreshed', 'info');
                });

                // Make functions globally available
                window.centerOnDriver = centerOnDriver;
                window.showDriverRoute = showDriverRoute;

                applyFilters();
                map.on('load', function() { if (loadingEl) loadingEl.style.display = 'none'; });
            } catch (error) {
                showMapMessage('Error initializing map: ' + error.message, 'error');
                if (loadingEl) loadingEl.style.display = 'none';
            }
        }
        
        if (typeof L !== 'undefined') { initMap(); }
        else {
            const checkLeaflet = setInterval(() => { if (typeof L !== 'undefined') { clearInterval(checkLeaflet); initMap(); } }, 100);
            setTimeout(() => { clearInterval(checkLeaflet); if (typeof L === 'undefined') { console.error('Leaflet failed to load'); } }, 5000);
        }
    });
    </script>
    </div>
    <?php
}
