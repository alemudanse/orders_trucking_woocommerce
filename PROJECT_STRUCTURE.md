# WooCommerce Orders Map Plugin - Project Structure

## File Organization

```
woocommerce-orders-map/
├── woocommerce-orders-map.php          # Main plugin file
├── README.md                           # Comprehensive documentation
├── INSTALLATION.md                     # Step-by-step installation guide
├── PROJECT_STRUCTURE.md                # This file
└── includes/                           # Modular PHP files
    ├── drivers.php                     # Driver management functions
    ├── geocoding.php                   # Address geocoding and backfill
    ├── notifications.php               # Driver notification system
    ├── rest-api.php                    # REST API endpoints
    ├── map-page.php                    # Admin orders map interface
    └── driver-dashboard.php            # Driver dashboard and mobile interface
```

## Main Plugin File (`woocommerce-orders-map.php`)

### Core Components
- **Plugin Header**: WordPress plugin metadata
- **Dependency Check**: Ensures WooCommerce is active
- **Constants**: Plugin option names and settings
- **Activation/Deactivation**: Database table creation and cleanup
- **Helper Functions**: Utility functions for settings and data
- **Settings Page**: Admin configuration interface
- **File Includes**: Loads modular components
- **Shortcodes**: Driver dashboard shortcode
- **Notification Log**: Admin interface for notification history

### Key Functions
- `womt_wc_active()` - Checks WooCommerce dependency
- `womt_activate_plugin()` - Plugin activation setup
- `womt_create_*_table()` - Database table creation
- `womt_get_drivers()` - Retrieve driver data
- `womt_store_details()` - Get store location settings
- `womt_render_settings_page()` - Admin settings interface

## Driver Management (`includes/drivers.php`)

### Features
- **Driver CRUD**: Create, read, update, delete drivers
- **Admin Interface**: WordPress admin page for driver management
- **Driver Properties**: ID, name, contact info, vehicle, capacity, availability
- **Visual Customization**: Colors and icons for map display

### Key Functions
- `womt_render_drivers_page()` - Admin driver management interface
- Driver form handling and validation
- Driver data persistence

## Geocoding System (`includes/geocoding.php`)

### Features
- **Multiple Providers**: OS Places API and OpenStreetMap fallback
- **Address Processing**: Full shipping address compilation
- **Caching**: Transient caching for geocoded addresses
- **Backfill Tool**: Bulk geocoding for existing orders
- **Automatic Geocoding**: New order address processing

### Key Functions
- `womt_geocode_os_places()` - Ordnance Survey API geocoding
- `womt_geocode_fallback_osm()` - OpenStreetMap fallback
- `womt_geocode_address()` - Main geocoding function with caching
- `womt_order_full_shipping_address()` - Compile complete address
- `womt_render_geo_backfill_page()` - Admin backfill interface

## Notification System (`includes/notifications.php`)

### Features
- **Multi-Channel**: Email, SMS, Telegram, WhatsApp
- **Template System**: Customizable message templates
- **Placeholder Support**: Dynamic content insertion
- **Delivery Tracking**: Success/failure logging
- **Driver Integration**: Automatic notification on assignment

### Key Functions
- `womt_send_driver_notification()` - Main notification dispatcher
- `womt_format_driver_notification()` - Template processing
- `womt_log_driver_notification()` - Delivery logging
- `womt_send_telegram()` - Telegram API integration
- `womt_send_whatsapp()` - WhatsApp API integration
- `womt_trigger_driver_notification()` - Assignment hook handler

## REST API (`includes/rest-api.php`)

### Admin Endpoints
- `GET /orders` - Retrieve orders with coordinates
- `POST /assign-driver` - Assign driver to order
- `POST /route-preview` - Generate route preview
- `POST /log-tile-error` - Log map tile errors

### Driver Endpoints
- `POST /driver-verify` - Verify driver credentials
- `GET /driver-orders` - Get driver's assigned orders
- `POST /update-order-status` - Update order status
- `POST /update-driver-location` - Update driver location
- `GET /get-driver-location` - Get current driver location
- `POST /get-driver-route` - Get route to specific order

### Key Functions
- `womt_rest_get_orders()` - Order data retrieval
- `womt_rest_assign_driver()` - Driver assignment
- `womt_rest_route_preview()` - Route calculation
- `womt_rest_update_driver_location()` - Location tracking
- `womt_rest_get_driver_route()` - Live routing

## Map Interface (`includes/map-page.php`)

### Features
- **Interactive Map**: Leaflet-based order visualization
- **Multiple Tile Sources**: OpenStreetMap, Mapbox, CartoDB, OS
- **Order Filtering**: By status, date range, driver
- **Driver Assignment**: Visual order-to-driver assignment
- **Route Preview**: Store to selected orders routing
- **Error Handling**: Tile loading fallbacks and user feedback

### Key Functions
- `womt_render_orders_map_page()` - Main map interface
- JavaScript map initialization and interaction
- Order filtering and visualization
- Driver assignment workflow

## Driver Dashboard (`includes/driver-dashboard.php`)

### Features
- **Mobile-First Design**: Responsive driver interface
- **Order Management**: View and update assigned orders
- **Live Tracking**: Real-time GPS location updates
- **Route Guidance**: Visual route with progress tracking
- **Status Updates**: Mark orders as picked up/delivered
- **Login System**: Driver ID-based authentication

### Key Functions
- `womt_render_driver_dashboard()` - Main dashboard interface
- `womt_render_driver_login()` - Driver authentication
- `womt_get_driver_orders()` - Retrieve driver's orders
- `womt_ajax_update_driver_location()` - Location update handler
- `womt_ajax_update_order_status()` - Status update handler

## Database Schema

### Tables Created
1. **`wp_womt_notification_logs`**
   - Stores all notification attempts
   - Tracks delivery status and errors
   - Enables debugging and analytics

2. **`wp_womt_telegram_chats`**
   - Maps phone numbers to Telegram chat IDs
   - Enables Telegram notification delivery

3. **`wp_womt_driver_locations`**
   - Stores driver location history
   - Enables live tracking and analytics
   - Supports speed, heading, and accuracy data

### WordPress Options
- Driver data storage
- Map configuration settings
- Notification preferences
- Store location details

## JavaScript Architecture

### Map Interface
- **Leaflet Integration**: Interactive mapping library
- **Marker Clustering**: Efficient order visualization
- **Tile Management**: Multiple provider fallbacks
- **Route Calculation**: OSRM integration for routing

### Driver Dashboard
- **Geolocation API**: GPS tracking integration
- **Real-time Updates**: Location and status updates
- **Responsive Design**: Mobile-optimized interface
- **Route Visualization**: Progress tracking display

## Security Features

### Input Validation
- All user inputs sanitized and validated
- Nonce verification for all forms
- Capability checks for admin functions
- SQL injection protection

### Data Protection
- XSS prevention
- Secure API endpoints
- Permission-based access control
- HTTPS requirement for location tracking

## Performance Optimizations

### Caching
- Geocoded address caching (14 days)
- Transient storage for API responses
- Efficient database queries

### Resource Management
- Conditional script loading
- Optimized map tile requests
- Minimal JavaScript footprint
- Responsive image handling

## Integration Points

### WooCommerce Hooks
- `woocommerce_after_order_object_save` - Automatic geocoding
- `woocommerce_process_shop_order_meta` - Driver assignment notifications

### WordPress Hooks
- `admin_menu` - Admin interface registration
- `rest_api_init` - REST API endpoint registration
- `template_redirect` - Driver dashboard routing

### Custom Hooks
- `womt_order_assigned` - Triggered on driver assignment
- Various filters for data customization

## File Dependencies

### External Libraries
- **Leaflet**: Map visualization
- **Leaflet MarkerCluster**: Order clustering
- **OSRM**: Route calculation
- **OpenStreetMap**: Free map tiles

### WordPress Dependencies
- **WooCommerce**: E-commerce functionality
- **WordPress REST API**: API endpoints
- **WordPress Admin**: Admin interface
- **WordPress Database**: Data persistence

## Configuration Options

### Map Settings
- Provider selection (OpenStreetMap, Mapbox, CartoDB, OS)
- API key configuration
- Store location coordinates
- Default zoom level

### Driver Settings
- Contact information requirements
- Vehicle and capacity tracking
- Availability management
- Visual customization options

### Notification Settings
- Multi-channel configuration
- Template customization
- Delivery tracking
- Error handling

## Error Handling

### Map Errors
- Tile loading fallbacks
- JavaScript error catching
- User-friendly error messages
- Automatic provider switching

### API Errors
- Network timeout handling
- Service unavailability fallbacks
- Detailed error logging
- User notification system

### Database Errors
- Connection failure handling
- Query error logging
- Graceful degradation
- Data integrity checks

## Future Extensibility

### Plugin Architecture
- Modular file organization
- Hook-based customization
- Filter system for data modification
- Action system for event handling

### API Design
- RESTful endpoint structure
- Consistent response format
- Comprehensive error handling
- Version management ready

### Database Design
- Normalized table structure
- Indexed for performance
- Extensible schema
- Migration support

This structure provides a solid foundation for the WooCommerce Orders Map plugin while maintaining code organization, security, and performance standards.
