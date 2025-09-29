<?php
/**
 * Plugin Name: WooCommerce Orders Map
 * Description: Order visualization with shipping addresses, basic driver management, manual assignment, simple route planning, admin dashboard widget.
 * Version: 1.0.0
 * Author: Ataklti K
 * Requires Plugins: woocommerce
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/* ----------------------------
 * Dependency check (multisite safe)
 * ---------------------------- */
function womt_wc_active() {
    if (!function_exists('is_plugin_active')) {
        include_once(ABSPATH . 'wp-admin/includes/plugin.php');
    }
    
    $active = (array) get_option('active_plugins', []);
    if (is_multisite()) {
        $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
    }
    return in_array('woocommerce/woocommerce.php', $active, true) || 
           (function_exists('is_plugin_active_for_network') && is_plugin_active_for_network('woocommerce/woocommerce.php'));
}

if (!womt_wc_active()) {
    add_action('admin_notices', function(){
        echo '<div class="error"><p>WooCommerce Orders Map requires WooCommerce to be installed and active.</p></div>';
    });
    return;
}

/* ----------------------------
 * Constants / Options
 * ---------------------------- */
define('WOMT_OPT_DRIVERS', 'womt_drivers');
define('WOMT_OPT_OS_API_KEY', 'womt_os_api_key');
define('WOMT_OPT_OS_ENDPOINT', 'womt_os_api_endpoint');
define('WOMT_OPT_MAP_PRODUCT', 'womt_os_map_product');
define('WOMT_OPT_STORE_LAT', 'womt_store_lat');
define('WOMT_OPT_STORE_LNG', 'womt_store_lng');
define('WOMT_OPT_STORE_NAME', 'womt_store_name');
define('WOMT_OPT_STORE_ADDR', 'womt_store_address');
define('WOMT_OPT_DEFAULT_ZOOM', 'womt_default_zoom');
define('WOMT_OPT_DRIVER_EMAIL_ENABLED', 'womt_driver_email_enabled');
define('WOMT_OPT_DRIVER_SMS_ENABLED', 'womt_driver_sms_enabled');
define('WOMT_OPT_DRIVER_EMAIL_TEMPLATE', 'womt_driver_email_template');
define('WOMT_OPT_DRIVER_SMS_TEMPLATE', 'womt_driver_sms_template');
define('WOMT_OPT_DRIVER_TELEGRAM_ENABLED', 'womt_driver_telegram_enabled');
define('WOMT_OPT_DRIVER_WHATSAPP_ENABLED', 'womt_driver_whatsapp_enabled');
define('WOMT_OPT_DRIVER_TELEGRAM_TEMPLATE', 'womt_driver_telegram_template');
define('WOMT_OPT_DRIVER_WHATSAPP_TEMPLATE', 'womt_driver_whatsapp_template');
define('WOMT_OPT_TELEGRAM_BOT_TOKEN', 'womt_telegram_bot_token');
define('WOMT_OPT_WHATSAPP_API_URL', 'womt_whatsapp_api_url');
define('WOMT_OPT_WHATSAPP_API_TOKEN', 'womt_whatsapp_api_token');

/* ----------------------------
 * Activation
 * ---------------------------- */
register_activation_hook(__FILE__, 'womt_activate_plugin');

function womt_activate_plugin() {
    // Set default options
    add_option(WOMT_OPT_OS_ENDPOINT, 'https://api.os.uk/search/places/v1');
    add_option(WOMT_OPT_MAP_PRODUCT, 'OpenStreetMap'); // Default to OpenStreetMap
    add_option(WOMT_OPT_DEFAULT_ZOOM, 14);
    add_option(WOMT_OPT_DRIVER_EMAIL_ENABLED, 1);
    add_option(WOMT_OPT_DRIVER_SMS_ENABLED, 0);
    add_option(WOMT_OPT_DRIVER_EMAIL_TEMPLATE, "Hello {driver_name},\n\nA new order has been assigned to you for {action}:\n\nOrder: #{order_id}\nCustomer: {customer_name}\nAddress: {address}\nTotal: {total}\n\nAccess your driver dashboard: {tracking_url}\n\nThank you,\n{store_name}");
    add_option(WOMT_OPT_DRIVER_SMS_TEMPLATE, "New order for {action}: #{order_id} for {customer_name} at {address}. Total: {total}. Dashboard: {tracking_url}");
    add_option(WOMT_OPT_DRIVER_TELEGRAM_ENABLED, 0);
    add_option(WOMT_OPT_DRIVER_WHATSAPP_ENABLED, 0);
    add_option(WOMT_OPT_DRIVER_TELEGRAM_TEMPLATE, " *{action}*\n\nOrder: #{order_id}\nCustomer: {customer_name}\nAddress: {address}\nTotal: {total}\n\nDashboard: {tracking_url}\n\n{store_name}");
    add_option(WOMT_OPT_DRIVER_WHATSAPP_TEMPLATE, " *{action}*\n\nOrder: #{order_id}\nCustomer: {customer_name}\nAddress: {address}\nTotal: {total}\n\nDashboard: {tracking_url}\n\n{store_name}");
    add_option(WOMT_OPT_TELEGRAM_BOT_TOKEN, '');
    add_option(WOMT_OPT_WHATSAPP_API_URL, '');
    add_option(WOMT_OPT_WHATSAPP_API_TOKEN, '');
    
    // Create notification log table
    womt_create_notification_log_table();
    womt_create_telegram_chats_table();
    womt_create_driver_locations_table();
    
    flush_rewrite_rules();
}

register_deactivation_hook(__FILE__, function(){
    flush_rewrite_rules();
});

/* ----------------------------
 * Database Tables
 * ---------------------------- */
function womt_create_notification_log_table() {
    global $wpdb;
    
    $charset_collate = $wpdb->get_charset_collate();
    $table_name = $wpdb->prefix . 'womt_notification_logs';
    
    $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        driver_id varchar(50) NOT NULL,
        order_id int(11) NOT NULL,
        notification_type varchar(20) NOT NULL,
        recipient varchar(100) NOT NULL,
        message text NOT NULL,
        status varchar(20) NOT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

function womt_create_telegram_chats_table() {
    global $wpdb;
    
    $charset_collate = $wpdb->get_charset_collate();
    $table_name = $wpdb->prefix . 'womt_telegram_chats';
    
    $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        phone varchar(20) NOT NULL,
        chat_id varchar(50) NOT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY phone (phone)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

function womt_create_driver_locations_table() {
    global $wpdb;
    
    $charset_collate = $wpdb->get_charset_collate();
    $table_name = $wpdb->prefix . 'womt_driver_locations';
    
    $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        driver_id varchar(50) NOT NULL,
        lat decimal(10,8) NOT NULL,
        lng decimal(11,8) NOT NULL,
        accuracy decimal(8,2) DEFAULT NULL,
        heading decimal(5,2) DEFAULT NULL,
        speed decimal(8,2) DEFAULT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY driver_id (driver_id),
        KEY created_at (created_at)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

/* ----------------------------
 * Helper Functions
 * ---------------------------- */
function womt_get_drivers() {
    $drivers = get_option(WOMT_OPT_DRIVERS, []);
    return is_array($drivers) ? $drivers : [];
}

function womt_save_drivers(array $drivers) {
    update_option(WOMT_OPT_DRIVERS, $drivers, false);
}

function womt_get_os_key() { 
    return trim((string) get_option(WOMT_OPT_OS_API_KEY, '')); 
}

function womt_get_os_endpoint() { 
    return trim((string) get_option(WOMT_OPT_OS_ENDPOINT, 'https://api.os.uk/search/places/v1')); 
}

function womt_get_map_product() { 
    return (string) get_option(WOMT_OPT_MAP_PRODUCT, 'OpenStreetMap'); 
}

function womt_default_zoom() { 
    return (int) get_option(WOMT_OPT_DEFAULT_ZOOM, 14); 
}

function womt_store_details() {
    return [
        'name' => (string) get_option(WOMT_OPT_STORE_NAME, get_bloginfo('name')),
        'address' => (string) get_option(WOMT_OPT_STORE_ADDR, ''),
        'lat' => (float) get_option(WOMT_OPT_STORE_LAT, 51.507351),
        'lng' => (float) get_option(WOMT_OPT_STORE_LNG, -0.127758),
    ];
}

/* ----------------------------
 * Settings page
 * ---------------------------- */
add_action('admin_menu', function(){
    add_options_page('Orders Map Settings', 'Orders Map', 'manage_options', 'womt-settings', 'womt_render_settings_page');
});

function womt_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    
    if ($_POST && check_admin_referer('womt-settings')) {
        update_option(WOMT_OPT_OS_API_KEY, sanitize_text_field($_POST[WOMT_OPT_OS_API_KEY] ?? ''));
        update_option(WOMT_OPT_OS_ENDPOINT, esc_url_raw($_POST[WOMT_OPT_OS_ENDPOINT] ?? ''));
        update_option(WOMT_OPT_MAP_PRODUCT, sanitize_text_field($_POST[WOMT_OPT_MAP_PRODUCT] ?? 'OpenStreetMap'));
        update_option(WOMT_OPT_DEFAULT_ZOOM, (int) ($_POST[WOMT_OPT_DEFAULT_ZOOM] ?? 14));
        update_option(WOMT_OPT_STORE_NAME, sanitize_text_field($_POST[WOMT_OPT_STORE_NAME] ?? ''));
        update_option(WOMT_OPT_STORE_ADDR, sanitize_textarea_field($_POST[WOMT_OPT_STORE_ADDR] ?? ''));
        update_option(WOMT_OPT_STORE_LAT, (float) ($_POST[WOMT_OPT_STORE_LAT] ?? 0));
        update_option(WOMT_OPT_STORE_LNG, (float) ($_POST[WOMT_OPT_STORE_LNG] ?? 0));
        
        // Update driver notification settings
        update_option(WOMT_OPT_DRIVER_EMAIL_ENABLED, isset($_POST[WOMT_OPT_DRIVER_EMAIL_ENABLED]) ? 1 : 0);
        update_option(WOMT_OPT_DRIVER_SMS_ENABLED, isset($_POST[WOMT_OPT_DRIVER_SMS_ENABLED]) ? 1 : 0);
        update_option(WOMT_OPT_DRIVER_EMAIL_TEMPLATE, sanitize_textarea_field($_POST[WOMT_OPT_DRIVER_EMAIL_TEMPLATE] ?? ''));
        update_option(WOMT_OPT_DRIVER_SMS_TEMPLATE, sanitize_textarea_field($_POST[WOMT_OPT_DRIVER_SMS_TEMPLATE] ?? ''));
        update_option(WOMT_OPT_DRIVER_TELEGRAM_ENABLED, isset($_POST[WOMT_OPT_DRIVER_TELEGRAM_ENABLED]) ? 1 : 0);
        update_option(WOMT_OPT_DRIVER_WHATSAPP_ENABLED, isset($_POST[WOMT_OPT_DRIVER_WHATSAPP_ENABLED]) ? 1 : 0);
        update_option(WOMT_OPT_DRIVER_TELEGRAM_TEMPLATE, sanitize_textarea_field($_POST[WOMT_OPT_DRIVER_TELEGRAM_TEMPLATE] ?? ''));
        update_option(WOMT_OPT_DRIVER_WHATSAPP_TEMPLATE, sanitize_textarea_field($_POST[WOMT_OPT_DRIVER_WHATSAPP_TEMPLATE] ?? ''));
        update_option(WOMT_OPT_TELEGRAM_BOT_TOKEN, sanitize_text_field($_POST[WOMT_OPT_TELEGRAM_BOT_TOKEN] ?? ''));
        update_option(WOMT_OPT_WHATSAPP_API_URL, esc_url_raw($_POST[WOMT_OPT_WHATSAPP_API_URL] ?? ''));
        update_option(WOMT_OPT_WHATSAPP_API_TOKEN, sanitize_text_field($_POST[WOMT_OPT_WHATSAPP_API_TOKEN] ?? ''));
        
        echo '<div class="updated"><p>Settings saved.</p></div>';
    }
    
    $api = esc_attr(womt_get_os_key());
    $endpoint = esc_attr(womt_get_os_endpoint());
    $product = esc_attr(womt_get_map_product());
    $zoom = womt_default_zoom();
    $store = womt_store_details();
    $email_enabled = get_option(WOMT_OPT_DRIVER_EMAIL_ENABLED, 1);
    $sms_enabled = get_option(WOMT_OPT_DRIVER_SMS_ENABLED, 0);
    $email_template = get_option(WOMT_OPT_DRIVER_EMAIL_TEMPLATE, '');
    $sms_template = get_option(WOMT_OPT_DRIVER_SMS_TEMPLATE, '');
    $telegram_enabled = get_option(WOMT_OPT_DRIVER_TELEGRAM_ENABLED, 0);
    $whatsapp_enabled = get_option(WOMT_OPT_DRIVER_WHATSAPP_ENABLED, 0);
    $telegram_template = get_option(WOMT_OPT_DRIVER_TELEGRAM_TEMPLATE, '');
    $whatsapp_template = get_option(WOMT_OPT_DRIVER_WHATSAPP_TEMPLATE, '');
    $telegram_token = get_option(WOMT_OPT_TELEGRAM_BOT_TOKEN, '');
    $whatsapp_url = get_option(WOMT_OPT_WHATSAPP_API_URL, '');
    $whatsapp_token = get_option(WOMT_OPT_WHATSAPP_API_TOKEN, '');
    ?>
    <div class="wrap">
        <h1>Orders Map Settings</h1>
        <form method="post">
            <?php wp_nonce_field('womt-settings'); ?>
            <h2>Map Settings</h2>
            <table class="form-table">
                <tr><th>OS Data Hub API Key</th><td><input name="<?php echo esc_attr(WOMT_OPT_OS_API_KEY); ?>" type="text" value="<?php echo $api; ?>" size="60"></td></tr>
                <tr><th>OS API Endpoint</th><td><input name="<?php echo esc_attr(WOMT_OPT_OS_ENDPOINT); ?>" type="text" value="<?php echo $endpoint; ?>" size="60"></td></tr>
                <tr>
                    <th>Map Product</th>
                    <td>
                        <select name="<?php echo esc_attr(WOMT_OPT_MAP_PRODUCT); ?>">
                            <option value="OpenStreetMap" <?php selected($product, 'OpenStreetMap'); ?>>OpenStreetMap (Free, Recommended)</option>
                            <option value="Mapbox" <?php selected($product, 'Mapbox'); ?>>Mapbox (Requires API Key)</option>
                            <option value="CartoDB" <?php selected($product, 'CartoDB'); ?>>CartoDB (Free)</option>
                            <option value="Zoomstack" <?php selected($product, 'Zoomstack'); ?>>Zoomstack (Requires OS API Key)</option>
                            <option value="Leisure" <?php selected($product, 'Leisure'); ?>>Leisure (Requires OS API Key)</option>
                            <option value="Outdoor" <?php selected($product, 'Outdoor'); ?>>Outdoor (Requires OS API Key)</option>
                            <option value="Road" <?php selected($product, 'Road'); ?>>Road (Requires OS API Key)</option>
                        </select>
                        <p class="description">OpenStreetMap is recommended for most users as it's free and reliable.</p>
                    </td>
                </tr>
                <tr><th>Default Zoom</th>
                    <td>
                        <select name="<?php echo esc_attr(WOMT_OPT_DEFAULT_ZOOM); ?>">
                            <?php for($i=10;$i<=20;$i++): ?>
                                <option value="<?php echo $i; ?>" <?php selected($zoom, $i); ?>><?php echo $i; ?></option>
                            <?php endfor; ?>
                        </select>
                    </td>
                </tr>
                <tr><th>Store Name</th><td><input name="<?php echo esc_attr(WOMT_OPT_STORE_NAME); ?>" type="text" value="<?php echo esc_attr($store['name']); ?>" size="60"></td></tr>
                <tr><th>Store Address</th><td><textarea name="<?php echo esc_attr(WOMT_OPT_STORE_ADDR); ?>" rows="2" cols="60"><?php echo esc_textarea($store['address']); ?></textarea></td></tr>
                <tr><th>Store Latitude</th><td><input name="<?php echo esc_attr(WOMT_OPT_STORE_LAT); ?>" type="text" value="<?php echo esc_attr($store['lat']); ?>"></td></tr>
                <tr><th>Store Longitude</th><td><input name="<?php echo esc_attr(WOMT_OPT_STORE_LNG); ?>" type="text" value="<?php echo esc_attr($store['lng']); ?>"></td></tr>
            </table>
            
            <h2>Driver Notifications</h2>
            <table class="form-table">
                <tr><th>Enable Email Notifications</th>
                    <td>
                        <label><input type="checkbox" name="<?php echo esc_attr(WOMT_OPT_DRIVER_EMAIL_ENABLED); ?>" value="1" <?php checked($email_enabled); ?>> Send email notifications to drivers when orders are assigned</label>
                    </td>
                </tr>
                <tr><th>Enable SMS Notifications</th>
                    <td>
                        <label><input type="checkbox" name="<?php echo esc_attr(WOMT_OPT_DRIVER_SMS_ENABLED); ?>" value="1" <?php checked($sms_enabled); ?>> Send SMS notifications to drivers when orders are assigned</label>
                    </td>
                </tr>
                <tr><th>Enable Telegram Notifications</th>
                    <td>
                        <label><input type="checkbox" name="<?php echo esc_attr(WOMT_OPT_DRIVER_TELEGRAM_ENABLED); ?>" value="1" <?php checked($telegram_enabled); ?>> Send Telegram notifications to drivers when orders are assigned</label>
                    </td>
                </tr>
                <tr><th>Enable WhatsApp Notifications</th>
                    <td>
                        <label><input type="checkbox" name="<?php echo esc_attr(WOMT_OPT_DRIVER_WHATSAPP_ENABLED); ?>" value="1" <?php checked($whatsapp_enabled); ?>> Send WhatsApp notifications to drivers when orders are assigned</label>
                    </td>
                </tr>
                <tr><th>Telegram Bot Token</th>
                    <td>
                        <input name="<?php echo esc_attr(WOMT_OPT_TELEGRAM_BOT_TOKEN); ?>" type="text" value="<?php echo esc_attr($telegram_token); ?>" size="60">
                        <p class="description">Get this from @BotFather on Telegram</p>
                    </td>
                </tr>
                <tr><th>WhatsApp API URL</th>
                    <td>
                        <input name="<?php echo esc_attr(WOMT_OPT_WHATSAPP_API_URL); ?>" type="text" value="<?php echo esc_attr($whatsapp_url); ?>" size="60">
                        <p class="description">Your WhatsApp Business API endpoint</p>
                    </td>
                </tr>
                <tr><th>WhatsApp API Token</th>
                    <td>
                        <input name="<?php echo esc_attr(WOMT_OPT_WHATSAPP_API_TOKEN); ?>" type="text" value="<?php echo esc_attr($whatsapp_token); ?>" size="60">
                        <p class="description">Your WhatsApp API authentication token</p>
                    </td>
                </tr>
                <tr><th>Email Template</th>
                    <td>
                        <textarea name="<?php echo esc_attr(WOMT_OPT_DRIVER_EMAIL_TEMPLATE); ?>" rows="6" cols="60"><?php echo esc_textarea($email_template); ?></textarea>
                        <p class="description">Available tags: {driver_name}, {order_id}, {customer_name}, {address}, {total}, {store_name}, {tracking_url}, {action}</p>
                    </td>
                </tr>
                <tr><th>SMS Template</th>
                    <td>
                        <textarea name="<?php echo esc_attr(WOMT_OPT_DRIVER_SMS_TEMPLATE); ?>" rows="4" cols="60"><?php echo esc_textarea($sms_template); ?></textarea>
                        <p class="description">Available tags: {driver_name}, {order_id}, {customer_name}, {address}, {total}, {action}</p>
                    </td>
                </tr>
                <tr><th>Telegram Template</th>
                    <td>
                        <textarea name="<?php echo esc_attr(WOMT_OPT_DRIVER_TELEGRAM_TEMPLATE); ?>" rows="6" cols="60"><?php echo esc_textarea($telegram_template); ?></textarea>
                        <p class="description">Available tags: {driver_name}, {order_id}, {customer_name}, {address}, {total}, {store_name}, {tracking_url}, {action}</p>
                    </td>
                </tr>
                <tr><th>WhatsApp Template</th>
                    <td>
                        <textarea name="<?php echo esc_attr(WOMT_OPT_DRIVER_WHATSAPP_TEMPLATE); ?>" rows="6" cols="60"><?php echo esc_textarea($whatsapp_template); ?></textarea>
                        <p class="description">Available tags: {driver_name}, {order_id}, {customer_name}, {address}, {total}, {store_name}, {tracking_url}, {action}</p>
                    </td>
                </tr>
            </table>
            
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

/* ----------------------------
 * Include additional files
 * ---------------------------- */
require_once plugin_dir_path(__FILE__) . 'includes/drivers.php';
require_once plugin_dir_path(__FILE__) . 'includes/geocoding.php';
require_once plugin_dir_path(__FILE__) . 'includes/notifications.php';
require_once plugin_dir_path(__FILE__) . 'includes/rest-api.php';
require_once plugin_dir_path(__FILE__) . 'includes/map-page.php';
require_once plugin_dir_path(__FILE__) . 'includes/driver-dashboard.php';

/* ----------------------------
 * Driver Dashboard Shortcode
 * ---------------------------- */
add_shortcode('driver_dashboard', 'womt_driver_dashboard_shortcode');
add_action('template_redirect', 'womt_handle_driver_dashboard');

function womt_driver_dashboard_shortcode($atts) {
    ob_start();
    womt_render_driver_dashboard();
    return ob_get_clean();
}

function womt_handle_driver_dashboard() {
    if (is_page() && strpos($_SERVER['REQUEST_URI'], '/driver-dashboard/') !== false) {
        womt_render_driver_dashboard();
        exit;
    }
}

/* ----------------------------
 * Notification Log Page
 * ---------------------------- */
function womt_render_notification_log_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'womt_notification_logs';
    
    $logs = $wpdb->get_results("SELECT * FROM $table_name ORDER BY created_at DESC LIMIT 100");
    
    ?>
    <div class="wrap">
        <h1>Driver Notification Log</h1>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Driver ID</th>
                    <th>Order ID</th>
                    <th>Type</th>
                    <th>Recipient</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Message</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="8">No notifications found.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?php echo esc_html($log->id); ?></td>
                            <td><?php echo esc_html($log->driver_id); ?></td>
                            <td><?php echo esc_html($log->order_id); ?></td>
                            <td><?php echo esc_html($log->notification_type); ?></td>
                            <td><?php echo esc_html($log->recipient); ?></td>
                            <td><?php echo esc_html($log->status); ?></td>
                            <td><?php echo esc_html($log->created_at); ?></td>
                            <td><?php echo esc_html(substr($log->message, 0, 100)) . (strlen($log->message) > 100 ? '...' : ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
