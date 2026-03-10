<?php
if (!defined('ABSPATH'))
    exit;

/**
 * 1. Register 'Wholesale Group' Custom Post Type
 */
add_action('init', 'wpw_register_wholesale_group_cpt');
function wpw_register_wholesale_group_cpt()
{
    register_post_type('wholesale_group', array(
        'labels' => array(
            'name' => 'Wholesale Groups',
            'singular_name' => 'Group',
            'add_new_item' => 'Add New Wholesale Group',
            'edit_item' => 'Edit Group',
            'all_items' => 'All Wholesale Groups',
        ),
        'public' => false,
        'show_ui' => true,
        'menu_icon' => 'dashicons-groups',
        'supports' => array('title'),
        'hierarchical' => false,
        'show_in_menu' => 'users.php',
    ));
}

/**
 * 2. Add columns to Wholesale Group list table
 */
add_filter('manage_wholesale_group_posts_columns', 'wpw_set_wholesale_group_columns');
function wpw_set_wholesale_group_columns($columns) {
    $columns['discount_type'] = 'Discount Type';
    $columns['discount_amount'] = 'Amount';
    return $columns;
}

add_action('manage_wholesale_group_posts_custom_column', 'wpw_wholesale_group_column_content', 10, 2);
function wpw_wholesale_group_column_content($column, $post_id) {
    switch ($column) {
        case 'discount_type':
            $type = get_post_meta($post_id, '_group_discount_type', true);
            echo ($type === 'percent') ? 'Percentage (%)' : 'Fixed Amount (-)';
            break;
        case 'discount_amount':
            $amount = get_post_meta($post_id, '_group_discount_amount', true);
            $type = get_post_meta($post_id, '_group_discount_type', true);
            if ($type === 'percent') {
                echo esc_html($amount) . '%';
            } else {
                echo wc_price($amount);
            }
            break;
    }
}

/**
 * 3. Create Meta Box for discount input inside groups
 */
add_action('add_meta_boxes', 'wpw_add_group_meta_boxes');
function wpw_add_group_meta_boxes()
{
    add_meta_box(
        'group_discount_details',
        'Discount Configuration',
        'wpw_group_meta_box_html',
        'wholesale_group',
        'normal',
        'high'
    );
}

function wpw_group_meta_box_html($post)
{
    $type = get_post_meta($post->ID, '_group_discount_type', true);
    $amount = get_post_meta($post->ID, '_group_discount_amount', true);
    ?>
    <div style="padding: 10px;">
        <p>
            <label style="font-weight:bold;">Discount Type:</label><br>
            <select name="group_discount_type" style="width:100%; margin-top:5px;">
                <option value="percent" <?php selected($type, 'percent'); ?>>Percentage (%)</option>
                <option value="fixed" <?php selected($type, 'fixed'); ?>>Fixed Amount (-)</option>
            </select>
        </p>
        <p>
            <label style="font-weight:bold;">Amount:</label><br>
            <input type="number" step="0.01" name="group_discount_amount" value="<?php echo esc_attr($amount); ?>"
                style="width:100%; margin-top:5px;" placeholder="0.00" />
        </p>
    </div>
    <?php
}

/**
 * 4. Save Meta Box data
 */
add_action('save_post_wholesale_group', 'wpw_save_group_meta');
function wpw_save_group_meta($post_id)
{
    // Security check
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        return;
    if (!current_user_can('edit_post', $post_id))
        return;

    if (isset($_POST['group_discount_type'])) {
        update_post_meta($post_id, '_group_discount_type', sanitize_text_field($_POST['group_discount_type']));
    }
    if (isset($_POST['group_discount_amount'])) {
        update_post_meta($post_id, '_group_discount_amount', sanitize_text_field($_POST['group_discount_amount']));
    }
}