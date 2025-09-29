# Installation Guide - WooCommerce Orders Map Plugin

## Quick Start

### 1. Prerequisites
- WordPress 5.0 or higher
- WooCommerce 3.0 or higher
- PHP 7.4 or higher
- HTTPS enabled (required for location tracking)

### 2. Installation Steps

#### Option A: Manual Installation
1. Download the plugin files
2. Upload to `/wp-content/plugins/woocommerce-orders-map/`
3. Activate the plugin in WordPress admin
4. Configure settings (see Configuration section below)

#### Option B: WordPress Admin Upload
1. Go to **Plugins > Add New**
2. Click **Upload Plugin**
3. Choose the plugin zip file
4. Click **Install Now**
5. Click **Activate Plugin**

### 3. Initial Configuration

#### Step 1: Map Settings
1. Go to **Settings > Orders Map**
2. Choose your map provider:
   - **OpenStreetMap** (recommended, free)
   - **Mapbox** (requires API key)
   - **CartoDB** (free)
   - **Ordnance Survey** (UK only, requires API key)
3. Set your store location (latitude/longitude)
4. Configure default zoom level

#### Step 2: Add Drivers
1. Go to **WooCommerce > Drivers**
2. Click **Add New Driver**
3. Fill in driver details:
   - Driver ID (unique identifier)
   - Display Name
   - Email
   - Phone
   - Vehicle type
   - Capacity
4. Click **Save Driver**

#### Step 3: Configure Notifications
1. Go to **Settings > Orders Map**
2. Scroll to **Driver Notifications** section
3. Enable desired notification types:
   - Email (built-in)
   - SMS (requires external service)
   - Telegram (requires bot token)
   - WhatsApp (requires Business API)
4. Customize message templates

#### Step 4: Geocode Existing Orders
1. Go to **WooCommerce > Geocode Backfill**
2. Set limit (default: 200 orders)
3. Click **Run Backfill**
4. Wait for completion

### 4. Testing the Installation

#### Test Order Visualization
1. Go to **WooCommerce > Orders Map**
2. Verify orders appear on the map
3. Test filtering by status and date
4. Try selecting and assigning orders

#### Test Driver Dashboard
1. Create a test driver
2. Assign an order to the driver
3. Visit `/driver-dashboard/?driver=YOUR_DRIVER_ID`
4. Verify driver can see assigned orders
5. Test location tracking (requires HTTPS)

#### Test Notifications
1. Assign an order to a driver
2. Check if notification was sent
3. View **WooCommerce > Notification Log** for details

### 5. Common Setup Issues

#### Map Not Loading
- **Problem**: Blank map or loading errors
- **Solution**: 
  - Check browser console for JavaScript errors
  - Verify map provider API key (if required)
  - Try switching to OpenStreetMap (no API key needed)

#### Orders Not Showing
- **Problem**: No orders visible on map
- **Solution**:
  - Run the geocoding backfill tool
  - Check if orders have valid shipping addresses
  - Verify orders have coordinates in database

#### Location Tracking Not Working
- **Problem**: Driver location not updating
- **Solution**:
  - Ensure site uses HTTPS
  - Check browser geolocation permissions
  - Verify driver dashboard access

#### Notifications Not Sending
- **Problem**: Drivers not receiving notifications
- **Solution**:
  - Check notification settings
  - Verify driver email/phone is correct
  - Check notification logs for errors
  - Test with email notifications first

### 6. Advanced Configuration

#### Custom Map Styling
Add custom CSS to your theme:

```css
/* Custom map container */
#womt-map {
    border-radius: 8px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

/* Custom markers */
.womt-dot {
    border: 3px solid #fff !important;
    box-shadow: 0 2px 6px rgba(0,0,0,0.3) !important;
}
```

#### Custom Notification Templates
Use these placeholders in your templates:
- `{driver_name}` - Driver's display name
- `{order_id}` - Order number
- `{customer_name}` - Customer name
- `{address}` - Delivery address
- `{total}` - Order total
- `{store_name}` - Store name
- `{tracking_url}` - Driver dashboard URL
- `{action}` - Pickup or Delivery

#### API Integration
Use the REST API endpoints for custom integrations:

```javascript
// Get orders
fetch('/wp-json/womt/v1/orders')
  .then(response => response.json())
  .then(orders => console.log(orders));

// Assign driver
fetch('/wp-json/womt/v1/assign-driver', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'X-WP-Nonce': 'your-nonce'
  },
  body: JSON.stringify({
    order_id: 123,
    driver_id: 'driver1'
  })
});
```

### 7. Maintenance

#### Regular Tasks
- Monitor notification logs for failed deliveries
- Update driver information as needed
- Check geocoding accuracy for new addresses
- Review and optimize routes

#### Database Cleanup
The plugin stores location data and notification logs. Consider periodic cleanup:

```sql
-- Clean old location data (older than 30 days)
DELETE FROM wp_womt_driver_locations 
WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY);

-- Clean old notification logs (older than 90 days)
DELETE FROM wp_womt_notification_logs 
WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
```

### 8. Support

If you encounter issues:

1. **Check the logs**: Go to **WooCommerce > Notification Log**
2. **Enable debug mode**: Add to wp-config.php:
   ```php
   define('WP_DEBUG', true);
   define('WP_DEBUG_LOG', true);
   ```
3. **Check browser console**: Look for JavaScript errors
4. **Verify requirements**: Ensure all prerequisites are met

### 9. Next Steps

After successful installation:

1. **Train your drivers** on using the dashboard
2. **Set up monitoring** for failed notifications
3. **Customize templates** for your brand
4. **Plan route optimization** strategies
5. **Consider advanced features** like automated assignment

## Troubleshooting Checklist

- [ ] WooCommerce is active
- [ ] Plugin is activated
- [ ] Store location is set
- [ ] At least one driver is added
- [ ] Orders have been geocoded
- [ ] HTTPS is enabled
- [ ] Browser permissions are granted
- [ ] API keys are valid (if using paid services)
- [ ] Notification settings are configured
- [ ] Driver dashboard is accessible

## Need Help?

If you need assistance with installation or configuration, please:

1. Check this guide thoroughly
2. Review the main README.md file
3. Check the notification logs for errors
4. Contact support with specific error messages
