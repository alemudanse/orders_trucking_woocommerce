<?php
/**
 * Geocoding Functions
 */

/* ----------------------------
 * Geocoding and order meta
 * ---------------------------- */
function womt_geocode_os_places($address) {
    $endpoint = womt_get_os_endpoint();
    $key = womt_get_os_key();
    if (!$endpoint || !$key) return null;

    $url = add_query_arg([
        'query' => $address,
        'key'   => $key,
    ], trailingslashit($endpoint).'find');

    $resp = wp_remote_get($url, ['timeout'=>15, 'headers'=>['Accept'=>'application/json']]);
    if (is_wp_error($resp)) return null;
    $data = json_decode(wp_remote_retrieve_body($resp), true);
    if (!$data) return null;

    // OS Places common outputs include DPA or GAZETTEER_ENTRY with LAT/LNG
    if (!empty($data['results'][0]['DPA'])) {
        $dpa = $data['results'][0]['DPA'];
        if (!empty($dpa['LAT']) && !empty($dpa['LNG'])) {
            return ['lat'=>(float)$dpa['LAT'], 'lng'=>(float)$dpa['LNG']];
        }
    }
    if (!empty($data['results'][0]['GAZETTEER_ENTRY'])) {
        $g = $data['results'][0]['GAZETTEER_ENTRY'];
        if (!empty($g['LAT']) && !empty($g['LON'])) {
            return ['lat'=>(float)$g['LAT'], 'lng'=>(float)$g['LON']];
        }
    }
    return null;
}

function womt_geocode_fallback_osm($address) {
    $url = add_query_arg(['format'=>'json','q'=>$address], 'https://nominatim.openstreetmap.org/search');
    $resp = wp_remote_get($url, ['timeout'=>15, 'headers'=>['User-Agent'=>'Woo Orders Map']]);
    if (is_wp_error($resp)) return null;
    $data = json_decode(wp_remote_retrieve_body($resp), true);
    if (!empty($data[0]['lat']) && !empty($data[0]['lon'])) {
        return ['lat'=>(float)$data[0]['lat'], 'lng'=>(float)$data[0]['lon']];
    }
    return null;
}

function womt_geocode_address($address) {
    $address = trim((string) $address);
    if ($address === '') return null;
    $key = 'womt_geo_'.md5($address);
    $cached = get_transient($key);
    if ($cached) return $cached;

    $pos = womt_geocode_os_places($address);
    if (!$pos) $pos = womt_geocode_fallback_osm($address);
    if ($pos) set_transient($key, $pos, DAY_IN_SECONDS * 14);
    return $pos;
}

function womt_order_full_shipping_address($order) {
    if (!is_a($order, 'WC_Order')) {
        return '';
    }
    
    return implode(', ', array_filter([
        $order->get_shipping_address_1(),
        $order->get_shipping_address_2(),
        $order->get_shipping_city(),
        $order->get_shipping_state(),
        $order->get_shipping_postcode(),
        $order->get_shipping_country(),
    ]));
}

add_action('woocommerce_after_order_object_save', function($order){
    if (!is_a($order, 'WC_Order')) return;
    
    // if shipping changes or on first save, ensure lat/lng
    $lat = $order->get_meta('_womt_lat', true);
    $lng = $order->get_meta('_womt_lng', true);
    if (!$lat || !$lng) {
        $addr = womt_order_full_shipping_address($order);
        if ($addr) {
            $pos = womt_geocode_address($addr);
            if ($pos) {
                $order->update_meta_data('_womt_lat', $pos['lat']);
                $order->update_meta_data('_womt_lng', $pos['lng']);
                $order->save();
            }
        }
    }
}, 20, 1);

/* ----------------------------
 * Geocode Backfill Page
 * ---------------------------- */
function womt_render_geo_backfill_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    
    if (!empty($_POST['run']) && check_admin_referer('womt-geo-backfill')) {
        $limit = (int) ($_POST['limit'] ?? 200);
        $orders = get_posts([
            'post_type' => 'shop_order',
            'post_status' => array_keys(wc_get_order_statuses()),
            'numberposts' => $limit,
            'meta_query' => [
                'relation' => 'OR',
                [
                    'key' => '_womt_lat',
                    'compare' => 'NOT EXISTS'
                ],
                [
                    'key' => '_womt_lng',
                    'compare' => 'NOT EXISTS'
                ]
            ]
        ]);
        
        $done = 0;
        foreach ($orders as $p) {
            $o = wc_get_order($p->ID);
            if (!$o) continue;
            $addr = womt_order_full_shipping_address($o);
            if (!$addr) continue;
            $pos = womt_geocode_address($addr);
            if ($pos) {
                $o->update_meta_data('_womt_lat', $pos['lat']);
                $o->update_meta_data('_womt_lng', $pos['lng']);
                $o->save();
                $done++;
            }
        }
        echo '<div class="updated"><p>Backfill done. Updated '.$done.' orders.</p></div>';
    }
    ?>
    <div class="wrap">
        <h1>Geocode Backfill</h1>
        <form method="post">
            <?php wp_nonce_field('womt-geo-backfill'); ?>
            <p>Geocode and store coordinates for orders missing them.</p>
            <p><label>Limit: <input type="number" name="limit" value="200" min="1" max="2000"></label></p>
            <?php submit_button('Run Backfill', 'primary', 'run'); ?>
        </form>
    </div>
    <?php
}
