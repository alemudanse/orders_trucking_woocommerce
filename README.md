# WooCommerce Orders Map Plugin

A comprehensive WordPress plugin that provides order visualization with shipping addresses, driver management, manual assignment, route planning, and live tracking for WooCommerce stores.

## Features

### Phase 1 Features
- **Order Visualization**: Display WooCommerce orders on an interactive map with shipping addresses
- **Driver Management**: Add, edit, and manage delivery drivers with contact information
- **Manual Assignment**: Assign orders to specific drivers through the admin interface
- **Route Planning**: Preview routes from store to selected orders
- **Admin Dashboard**: Complete admin interface for managing orders and drivers
- **Driver Notifications**: Email, SMS, Telegram, and WhatsApp notifications for drivers
- **Live Location Tracking**: Real-time driver location updates
- **Progress Tracking**: Green/red route progress visualization
- **Geocoding**: Automatic address geocoding using multiple services
- **Driver Dashboard**: Mobile-friendly interface for drivers

## Installation

1. **Upload the plugin files** to your WordPress `/wp-content/plugins/woocommerce-orders-map/` directory
2. **Activate the plugin** through the 'Plugins' menu in WordPress
3. **Ensure WooCommerce is installed and active** (required dependency)

## Configuration

### 1. Map Settings
Navigate to **Settings > Orders Map** to configure:

- **Map Provider**: Choose from OpenStreetMap (free), Mapbox, CartoDB, or Ordnance Survey
- **API Keys**: Configure API keys for your chosen map provider
- **Store Location**: Set your store's latitude and longitude
- **Default Zoom Level**: Configure the default map zoom level

### 2. Driver Management
Go to **WooCommerce > Drivers** to:

- Add new drivers with contact information
- Set driver availability and capacity
- Configure driver colors and icons
- Manage driver details

### 3. Notification Settings
In **Settings > Orders Map**, configure:

- **Email Notifications**: Enable/disable email notifications to drivers
- **SMS Notifications**: Configure SMS service integration
- **Telegram Notifications**: Set up Telegram bot for driver notifications
- **WhatsApp Notifications**: Configure WhatsApp Business API
- **Message Templates**: Customize notification templates

## Usage

### Admin Interface

#### Orders Map
1. Navigate to **WooCommerce > Orders Map**
2. Use filters to view orders by status, date range, or driver
3. Select orders on the map to assign them to drivers
4. Use "Route Preview" to see optimized routes

#### Driver Management
1. Go to **WooCommerce > Drivers**
2. Add new drivers with required information
3. Set driver availability and vehicle details
4. Configure notification preferences

#### Geocoding
1. Use **WooCommerce > Geocode Backfill** to geocode existing orders
2. New orders are automatically geocoded when created

### Driver Dashboard

#### Access
- Drivers can access their dashboard at: `yoursite.com/driver-dashboard/`
- Login with their Driver ID

#### Features
- View assigned orders
- Update order status (Picked Up, Delivered)
- Real-time location tracking
- Interactive map with route guidance
- Mobile-responsive design

## API Endpoints

The plugin provides REST API endpoints for integration:

### Admin Endpoints
- `GET /wp-json/womt/v1/orders` - Get orders with coordinates
- `POST /wp-json/womt/v1/assign-driver` - Assign driver to order
- `POST /wp-json/womt/v1/route-preview` - Get route preview

### Driver Endpoints
- `POST /wp-json/womt/v1/driver-verify` - Verify driver credentials
- `GET /wp-json/womt/v1/driver-orders` - Get driver's assigned orders
- `POST /wp-json/womt/v1/update-order-status` - Update order status
- `POST /wp-json/womt/v1/update-driver-location` - Update driver location
- `GET /wp-json/womt/v1/get-driver-location` - Get driver's current location
- `POST /wp-json/womt/v1/get-driver-route` - Get route to specific order

## Map Providers

### OpenStreetMap (Recommended)
- **Free to use**
- **No API key required**
- **Reliable and fast**
- **Good global coverage**

### Mapbox
- **Requires API key**
- **High-quality maps**
- **Custom styling options**
- **Good performance**

### CartoDB
- **Free tier available**
- **No API key required**
- **Clean, modern design**

### Ordnance Survey (UK)
- **Requires OS Data Hub API key**
- **High-quality UK mapping**
- **Multiple map styles available**

## Driver Notifications

### Email Notifications
- Uses WordPress built-in mail system
- Customizable templates
- Supports placeholders: `{driver_name}`, `{order_id}`, `{customer_name}`, `{address}`, `{total}`, `{store_name}`, `{tracking_url}`, `{action}`

### SMS Notifications
- Placeholder for SMS service integration
- Configure with your preferred SMS provider (Twilio, Nexmo, etc.)

### Telegram Notifications
- Requires Telegram bot token
- Supports Markdown formatting
- Real-time delivery

### WhatsApp Notifications
- Requires WhatsApp Business API
- Supports rich messaging
- High delivery rates

## Live Tracking Features

### Real-time Location Updates
- GPS-based location tracking
- Configurable update intervals
- Accuracy reporting
- Speed and heading data

### Route Progress
- Visual progress indicators
- Green/red route coloring
- Real-time route updates
- Distance and time estimates

## Database Tables

The plugin creates three custom tables:

### `wp_womt_notification_logs`
- Stores all notification attempts
- Tracks delivery status
- Enables debugging and analytics

### `wp_womt_telegram_chats`
- Maps phone numbers to Telegram chat IDs
- Enables Telegram notifications

### `wp_womt_driver_locations`
- Stores driver location history
- Enables live tracking
- Supports analytics and reporting

## Customization

### Hooks and Filters
The plugin provides several hooks for customization:

```php
// Triggered when order is assigned to driver
do_action('womt_order_assigned', $order_id, $driver_id);

// Filter driver notification data
apply_filters('womt_driver_notification_data', $data, $driver_id, $order_id);
```

### CSS Customization
Override plugin styles by adding CSS to your theme:

```css
/* Custom driver marker */
.driver-marker {
    /* Your custom styles */
}

/* Custom order marker */
.order-marker {
    /* Your custom styles */
}
```

## Troubleshooting

### Common Issues

1. **Map not loading**
   - Check if Leaflet library is loading
   - Verify map provider API keys
   - Check browser console for errors

2. **Orders not showing on map**
   - Run the geocoding backfill tool
   - Check if orders have valid shipping addresses
   - Verify geocoding service is working

3. **Driver notifications not sending**
   - Check notification settings
   - Verify driver contact information
   - Check notification logs for errors

4. **Location tracking not working**
   - Ensure HTTPS is enabled
   - Check browser geolocation permissions
   - Verify driver dashboard access

### Debug Mode
Enable WordPress debug mode to see detailed error messages:

```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
```

## Requirements

- **WordPress**: 5.0 or higher
- **WooCommerce**: 3.0 or higher
- **PHP**: 7.4 or higher
- **MySQL**: 5.6 or higher
- **HTTPS**: Required for location tracking

## Security

- All user inputs are sanitized and validated
- Nonce verification for all forms
- Capability checks for admin functions
- SQL injection protection
- XSS prevention

## Performance

- Efficient database queries
- Caching for geocoded addresses
- Optimized map tile loading
- Minimal JavaScript footprint
- Responsive design

## Support

For support and feature requests, please contact the plugin developer or create an issue in the plugin repository.

## Changelog

### Version 1.0.0
- Initial release
- Order visualization on map
- Driver management system
- Manual order assignment
- Route planning and preview
- Driver notifications (Email, SMS, Telegram, WhatsApp)
- Live location tracking
- Driver dashboard
- Admin interface
- REST API endpoints

## License

This plugin is licensed under the GPL v2 or later.

## Credits

- **Leaflet**: Open-source JavaScript library for interactive maps
- **OpenStreetMap**: Free, open-source mapping data
- **OSRM**: Open Source Routing Machine for route calculation
- **WooCommerce**: E-commerce platform for WordPress
