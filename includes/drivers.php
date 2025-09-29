<?php
/**
 * Driver Management Functions
 */

/* ----------------------------
 * Drivers admin (basic)
 * ---------------------------- */
add_action('admin_menu', function(){
    add_submenu_page('woocommerce','Drivers','Drivers','manage_woocommerce','womt-drivers', 'womt_render_drivers_page');
});

function womt_render_drivers_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    
    $drivers = womt_get_drivers();

    // Handle create/update
    if (!empty($_POST['womt_driver_save']) && check_admin_referer('womt_driver_form')) {
        $id = sanitize_text_field($_POST['id'] ?? '');
        if ($id !== '') {
            $drivers[$id] = [
                'display_name' => sanitize_text_field($_POST['display_name'] ?? ''),
                'email'        => sanitize_email($_POST['email'] ?? ''),
                'phone'        => sanitize_text_field($_POST['phone'] ?? ''),
                'vehicle'      => sanitize_text_field($_POST['vehicle'] ?? ''),
                'capacity'     => (int) ($_POST['capacity'] ?? 0),
                'available'    => isset($_POST['available']) ? 1 : 0,
                'icon'         => esc_url_raw($_POST['icon'] ?? ''),
                'color'        => sanitize_text_field($_POST['color'] ?? '#0073aa'),
            ];
            womt_save_drivers($drivers);
            echo '<div class="updated"><p>Driver saved.</p></div>';
        }
    }
    
    // Handle delete
    if (!empty($_POST['womt_driver_delete']) && check_admin_referer('womt_driver_form')) {
        $id = sanitize_text_field($_POST['id'] ?? '');
        if ($id && isset($drivers[$id])) {
            unset($drivers[$id]);
            womt_save_drivers($drivers);
            echo '<div class="updated"><p>Driver deleted.</p></div>';
        }
    }
    ?>
    <div class="wrap">
        <h1>Drivers</h1>
        <h2>Add / Edit Driver</h2>
        <form method="post" style="max-width:900px;">
            <?php wp_nonce_field('womt_driver_form'); ?>
            <table class="form-table">
                <tr><th>Driver ID</th><td><input name="id" type="text" required placeholder="driver1"></td></tr>
                <tr><th>Display Name</th><td><input name="display_name" type="text" placeholder="John Doe"></td></tr>
                <tr><th>Email</th><td><input name="email" type="email"></td></tr>
                <tr><th>Phone</th><td><input name="phone" type="text"></td></tr>
                <tr><th>Vehicle</th><td><input name="vehicle" type="text" placeholder="Van/Bike"></td></tr>
                <tr><th>Capacity</th><td><input name="capacity" type="number" min="0" value="0"></td></tr>
                <tr><th>Available</th><td><label><input name="available" type="checkbox" value="1"> Available</label></td></tr>
                <tr><th>Color</th><td><input name="color" type="text" value="#0073aa"></td></tr>
                <tr><th>Icon URL</th><td><input name="icon" type="text" placeholder="https://.../driver.png"></td></tr>
            </table>
            <p>
                <button class="button button-primary" name="womt_driver_save" value="1">Save Driver</button>
            </p>
        </form>

        <h2>Existing Drivers</h2>
        <table class="widefat striped">
            <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Vehicle</th><th>Capacity</th><th>Available</th><th>Color</th><th>Icon</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$drivers): ?>
                <tr><td colspan="10">No drivers.</td></tr>
            <?php else: foreach ($drivers as $id=>$d): ?>
                <tr>
                    <td><?php echo esc_html($id); ?></td>
                    <td><?php echo esc_html($d['display_name'] ?? ''); ?></td>
                    <td><?php echo esc_html($d['email'] ?? ''); ?></td>
                    <td><?php echo esc_html($d['phone'] ?? ''); ?></td>
                    <td><?php echo esc_html($d['vehicle'] ?? ''); ?></td>
                    <td><?php echo (int) ($d['capacity'] ?? 0); ?></td>
                    <td><?php echo !empty($d['available']) ? 'Yes' : 'No'; ?></td>
                    <td><span style="display:inline-block;width:16px;height:16px;background:<?php echo esc_attr($d['color'] ?? '#0073aa'); ?>;border:1px solid #ccc;"></span></td>
                    <td><?php echo !empty($d['icon']) ? '<img src="'.esc_url($d['icon']).'" style="height:24px;">' : '—'; ?></td>
                    <td>
                        <form method="post" onsubmit="return confirm('Delete this driver?');">
                            <?php wp_nonce_field('womt_driver_form'); ?>
                            <input type="hidden" name="id" value="<?php echo esc_attr($id); ?>">
                            <button class="button" name="womt_driver_delete" value="1">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
