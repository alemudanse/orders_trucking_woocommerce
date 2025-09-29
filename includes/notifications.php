<?php
/**
 * Driver Notification Functions
 */

/* ----------------------------
 * Driver Notifications
 * ---------------------------- */
function womt_send_driver_notification($driver_id, $order_id) {
    // Get driver details
    $drivers = womt_get_drivers();
    if (!isset($drivers[$driver_id])) return false;
    
    $driver = $drivers[$driver_id];
    $order = wc_get_order($order_id);
    if (!$order) return false;
    
    // Determine action based on order status
    $action = 'Pickup';
    if ($order->get_status() === 'completed') {
        $action = 'Delivery';
    }
    
    // Get notification settings
    $email_enabled = get_option(WOMT_OPT_DRIVER_EMAIL_ENABLED);
    $sms_enabled = get_option(WOMT_OPT_DRIVER_SMS_ENABLED);
    $telegram_enabled = get_option(WOMT_OPT_DRIVER_TELEGRAM_ENABLED);
    $whatsapp_enabled = get_option(WOMT_OPT_DRIVER_WHATSAPP_ENABLED);
    
    // Prepare notification data
    $notification_data = [
        'driver_name' => $driver['display_name'] ?: $driver_id,
        'order_id' => $order_id,
        'customer_name' => $order->get_formatted_billing_full_name(),
        'address' => $order->get_formatted_shipping_address(),
        'total' => $order->get_total(),
        'store_name' => get_bloginfo('name'),
        'tracking_url' => 'https://spickandspanlaundry.co.uk/driver-dashboard/' . $driver_id,
        'action' => $action
    ];
    
    // Send email notification
    if ($email_enabled && !empty($driver['email'])) {
        $subject = "New Order for {$action} #" . $order_id;
        $message = womt_format_driver_notification(
            get_option(WOMT_OPT_DRIVER_EMAIL_TEMPLATE, 
                "Hello {driver_name},\n\nA new order has been assigned to you for {action}:\n\nOrder: #{order_id}\nCustomer: {customer_name}\nAddress: {address}\nTotal: {total}\n\nAccess your driver dashboard: {tracking_url}\n\nThank you,\n{store_name}"),
            $notification_data
        );
        
        $result = wp_mail($driver['email'], $subject, $message);
        womt_log_driver_notification(
            $driver_id, 
            $order_id, 
            'email', 
            $driver['email'], 
            $message, 
            $result ? 'sent' : 'failed'
        );
    }
    
    // Send SMS notification
    if ($sms_enabled && !empty($driver['phone'])) {
        $message = womt_format_driver_notification(
            get_option(WOMT_OPT_DRIVER_SMS_TEMPLATE, 
                "New order for {action}: #{order_id} for {customer_name} at {address}. Total: {total}. Dashboard: {tracking_url}"),
            $notification_data
        );
        
        try {
            womt_send_sms($driver['phone'], $message);
            womt_log_driver_notification(
                $driver_id, 
                $order_id, 
                'sms', 
                $driver['phone'], 
                $message, 
                'sent'
            );
        } catch (Exception $e) {
            womt_log_driver_notification(
                $driver_id, 
                $order_id, 
                'sms', 
                $driver['phone'], 
                $message, 
                'failed: ' . $e->getMessage()
            );
        }
    }
    
    // Send Telegram notification
    if ($telegram_enabled && !empty($driver['phone'])) {
        $message = womt_format_driver_notification(
            get_option(WOMT_OPT_DRIVER_TELEGRAM_TEMPLATE, 
                " *{action}*\n\nOrder: #{order_id}\nCustomer: {customer_name}\nAddress: {address}\nTotal: {total}\n\nDashboard: {tracking_url}\n\n{store_name}"),
            $notification_data
        );
        
        try {
            womt_send_telegram($driver['phone'], $message);
            womt_log_driver_notification(
                $driver_id, 
                $order_id, 
                'telegram', 
                $driver['phone'], 
                $message, 
                'sent'
            );
        } catch (Exception $e) {
            womt_log_driver_notification(
                $driver_id, 
                $order_id, 
                'telegram', 
                $driver['phone'], 
                $message, 
                'failed: ' . $e->getMessage()
            );
        }
    }
    
    // Send WhatsApp notification
    if ($whatsapp_enabled && !empty($driver['phone'])) {
        $message = womt_format_driver_notification(
            get_option(WOMT_OPT_DRIVER_WHATSAPP_TEMPLATE, 
                " *{action}*\n\nOrder: #{order_id}\nCustomer: {customer_name}\nAddress: {address}\nTotal: {total}\n\nDashboard: {tracking_url}\n\n{store_name}"),
            $notification_data
        );
        
        try {
            womt_send_whatsapp($driver['phone'], $message);
            womt_log_driver_notification(
                $driver_id, 
                $order_id, 
                'whatsapp', 
                $driver['phone'], 
                $message, 
                'sent'
            );
        } catch (Exception $e) {
            womt_log_driver_notification(
                $driver_id, 
                $order_id, 
                'whatsapp', 
                $driver['phone'], 
                $message, 
                'failed: ' . $e->getMessage()
            );
        }
    }
    
    return true;
}

function womt_format_driver_notification($template, $data) {
    foreach ($data as $key => $value) {
        $template = str_replace('{' . $key . '}', $value, $template);
    }
    return $template;
}

function womt_log_driver_notification($driver_id, $order_id, $type, $recipient, $message, $status) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'womt_notification_logs';
    
    $wpdb->insert(
        $table_name,
        [
            'driver_id' => $driver_id,
            'order_id' => $order_id,
            'notification_type' => $type,
            'recipient' => $recipient,
            'message' => $message,
            'status' => $status,
            'created_at' => current_time('mysql')
        ]
    );
}

function womt_send_sms($phone, $message) {
    // This is a placeholder for SMS functionality
    // In a real implementation, you would integrate with an SMS service like Twilio, Nexmo, etc.
    // For now, we'll just log the attempt
    error_log("SMS would be sent to $phone: $message");
}

function womt_send_telegram($phone, $message) {
    $bot_token = get_option(WOMT_OPT_TELEGRAM_BOT_TOKEN, '');
    if (!$bot_token) {
        throw new Exception('Telegram bot token not configured');
    }
    
    // Get chat ID from phone number (you'll need to store a phone->chat_id mapping)
    $chat_id = womt_get_telegram_chat_id($phone);
    if (!$chat_id) {
        throw new Exception('Telegram chat ID not found for phone: ' . $phone);
    }
    
    $url = "https://api.telegram.org/bot{$bot_token}/sendMessage";
    $response = wp_remote_post($url, [
        'body' => [
            'chat_id' => $chat_id,
            'text' => $message,
            'parse_mode' => 'Markdown'
        ],
        'timeout' => 15
    ]);
    
    if (is_wp_error($response)) {
        throw new Exception($response->get_error_message());
    }
    
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($body['ok'])) {
        throw new Exception('Telegram API error: ' . ($body['description'] ?? 'Unknown error'));
    }
}

function womt_get_telegram_chat_id($phone) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'womt_telegram_chats';
    $phone_norm = preg_replace('/\D+/', '', (string) $phone);
    if ($phone_norm === '') return '';
    return (string) $wpdb->get_var($wpdb->prepare("SELECT chat_id FROM $table_name WHERE phone = %s", $phone_norm));
}

function womt_send_whatsapp($phone, $message) {
    $api_url = get_option(WOMT_OPT_WHATSAPP_API_URL, '');
    $api_token = get_option(WOMT_OPT_WHATSAPP_API_TOKEN, '');
    if (!$api_url || !$api_token) {
        throw new Exception('WhatsApp API not configured');
    }
    $payload = [
        'to' => $phone,
        'text' => $message
    ];
    $response = wp_remote_post($api_url, [
        'headers' => [
            'Authorization' => 'Bearer ' . $api_token,
            'Content-Type' => 'application/json'
        ],
        'body' => wp_json_encode($payload),
        'timeout' => 20
    ]);
    if (is_wp_error($response)) {
        throw new Exception($response->get_error_message());
    }
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (isset($body['error'])) {
        throw new Exception('WhatsApp API error: ' . (is_string($body['error']) ? $body['error'] : wp_json_encode($body['error'])));
    }
}

/* ----------------------------
 * Driver notification hooks
 * ---------------------------- */
add_action('womt_order_assigned', 'womt_trigger_driver_notification', 10, 2);
add_action('woocommerce_process_shop_order_meta', 'womt_order_edit_driver_notification', 20, 1);

function womt_trigger_driver_notification($order_id, $driver_id) {
    if (!empty($driver_id)) {
        womt_send_driver_notification($driver_id, $order_id);
    }
}

function womt_order_edit_driver_notification($order_id) {
    if (!current_user_can('edit_shop_orders')) return;
    $order = wc_get_order($order_id);
    if (!$order) return;
    $old_driver = $order->get_meta('_assigned_driver', true);
    $new_driver = isset($_POST['_assigned_driver']) ? sanitize_text_field($_POST['_assigned_driver']) : '';
    if ($new_driver && $new_driver !== $old_driver) {
        womt_send_driver_notification($new_driver, $order_id);
    }
}
