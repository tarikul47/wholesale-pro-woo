<?php
if (!defined('ABSPATH'))
    exit;

/**
 * 1. Add 'Reseller Status' column to User table
 */
add_filter('manage_users_columns', 'wpw_add_status_column');
function wpw_add_status_column($columns)
{
    $columns['reseller_status'] = 'Reseller Status';
    return $columns;
}

/**
 * 2. Show status or Manage button in columns
 */
add_filter('manage_users_custom_column', 'wpw_show_status_column_content', 10, 3);
function wpw_show_status_column_content($value, $column_name, $user_id)
{
    if ('reseller_status' === $column_name) {
        $user = get_userdata($user_id);

        // If user is pending
        if (in_array('pending_reseller', (array) $user->roles)) {
            $approve_url = admin_url('users.php?page=pending-resellers');
            return '<a href="' . esc_url($approve_url) . '" class="button button-primary">Manage Approval</a>';
        }

        // If user is already approved
        if (in_array('approved_reseller', (array) $user->roles)) {
            return '<span style="color:green; font-weight:bold;">Approved Reseller</span>';
        }

        return '—';
    }
    return $value;
}

/**
 * 3. Handle reseller approval via action (Role update)
 */
add_action('admin_init', 'wpw_handle_reseller_approval');
function wpw_handle_reseller_approval()
{
    if (isset($_REQUEST['action']) && $_REQUEST['action'] === 'approve_reseller' && isset($_REQUEST['user'])) {
        if (!current_user_can('manage_options'))
            return;

        $user_id = intval($_REQUEST['user']);
        $user = new WP_User($user_id);

        if (in_array('pending_reseller', (array) $user->roles)) {
            // Change role to Approved Reseller
            $user->set_role('approved_reseller');

            // Save group ID if provided in request
            if (isset($_POST['wholesale_group_id'])) {
                update_user_meta($user_id, 'wholesale_group_id', sanitize_text_field($_POST['wholesale_group_id']));
            }

            // Send approval email notification using WooCommerce template
            $to = $user->user_email;
            $subject = 'Your Reseller Account has been Approved!';
            $message = "Hello " . $user->display_name . ",<br><br>";
            $message .= "Congratulations! Your reseller account has been approved.<br>";
            $message .= "You can now login to your account and enjoy wholesale discount prices.<br><br>";
            $message .= "Regards,<br>" . get_bloginfo('name');

            $mailer = WC()->mailer();
            $wrapped_message = $mailer->wrap_message($subject, $message);
            $mailer->send($to, $subject, $wrapped_message);

            wp_redirect(admin_url('users.php?page=pending-resellers&update=reseller_approved'));
            exit;
        }
    }
}

/**
 * 4. Separate Submenu for Pending Resellers with Count Badge
 */
add_action('admin_menu', 'wpw_pending_resellers_menu');
function wpw_pending_resellers_menu()
{
    $pending_count = count(get_users(array('role' => 'pending_reseller', 'fields' => 'ID')));
    $menu_label = 'Pending Resellers';

    if ($pending_count > 0) {
        $menu_label .= ' <span class="update-plugins count-' . $pending_count . '"><span class="plugin-count">' . $pending_count . '</span></span>';
    }

    add_submenu_page(
        'users.php',
        'Pending Resellers',
        $menu_label,
        'manage_options',
        'pending-resellers',
        'wpw_pending_resellers_page'
    );
}

/**
 * 4.1. Global Admin Notice for Pending Resellers
 */
add_action('admin_notices', 'wpw_pending_resellers_admin_notice');
function wpw_pending_resellers_admin_notice()
{
    // Only show to admins and on relevant pages to avoid clutter, or show everywhere if preferred
    if (!current_user_can('manage_options')) {
        return;
    }

    // Don't show on the pending resellers page itself
    $screen = get_current_screen();
    if ($screen && $screen->id === 'users_page_pending-resellers') {
        return;
    }

    $pending_count = count(get_users(array('role' => 'pending_reseller', 'fields' => 'ID')));

    if ($pending_count > 0) {
        $pending_url = admin_url('users.php?page=pending-resellers');
        ?>
        <div class="notice notice-info is-dismissible">
            <p>
                <strong>Wholesale Pro:</strong> There are <?php echo $pending_count; ?> new reseller applications waiting for approval.
                <a href="<?php echo esc_url($pending_url); ?>" class="button button-primary" style="margin-left: 10px;">Review Applications</a>
            </p>
        </div>
        <?php
    }
}

function wpw_pending_resellers_page()
{
    $args = array(
        'role' => 'pending_reseller',
        'orderby' => 'user_registered',
        'order' => 'DESC'
    );
    $pending_users = get_users($args);

    $groups = get_posts(array(
        'post_type' => 'wholesale_group',
        'numberposts' => -1,
        'post_status' => 'publish'
    ));

    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Pending Reseller Applications</h1>
        <hr class="wp-header-end">

        <?php if (isset($_GET['update']) && $_GET['update'] == 'reseller_approved'): ?>
            <div id="message" class="updated notice is-dismissible">
                <p>Reseller approved successfully and notification email sent.</p>
            </div>
        <?php endif; ?>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Registered Date</th>
                    <th>Assign Group & Approve</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($pending_users)): ?>
                    <?php foreach ($pending_users as $user): ?>
                        <tr>
                            <td><strong><?php echo esc_html($user->user_login); ?></strong></td>
                            <td><?php echo esc_html($user->user_email); ?></td>
                            <td><?php echo esc_html($user->user_registered); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="approve_reseller_action">
                                    <input type="hidden" name="user" value="<?php echo $user->ID; ?>">
                                    <?php wp_nonce_field('approve_reseller_nonce'); ?>

                                    <select name="wholesale_group_id" style="vertical-align: middle;">
                                        <option value="">Select Group</option>
                                        <?php foreach ($groups as $group): ?>
                                            <option value="<?php echo $group->ID; ?>"><?php echo esc_html($group->post_title); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="button button-primary">Approve & Assign</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4">No pending reseller applications found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

/**
 * 5. Handle post request for approval (from admin-post.php)
 */
add_action('admin_post_approve_reseller_action', 'wpw_handle_reseller_approval_post');
function wpw_handle_reseller_approval_post()
{
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }

    check_admin_referer('approve_reseller_nonce');

    $user_id = intval($_POST['user']);
    $group_id = sanitize_text_field($_POST['wholesale_group_id']);

    $user = new WP_User($user_id);
    if (in_array('pending_reseller', (array) $user->roles)) {
        $user->set_role('approved_reseller');
        update_user_meta($user_id, 'wholesale_group_id', $group_id);

        // Send approval email notification using WooCommerce template
        $to = $user->user_email;
        $subject = 'Your Reseller Account has been Approved!';
        $message = "Hello " . $user->display_name . ",<br><br>";
        $message .= "Congratulations! Your reseller account has been approved.<br>";
        $message .= "You can now login to your account and enjoy wholesale discount prices.<br><br>";
        $message .= "Regards,<br>" . get_bloginfo('name');

        $mailer = WC()->mailer();
        $wrapped_message = $mailer->wrap_message($subject, $message);
        $mailer->send($to, $subject, $wrapped_message);
    }

    wp_redirect(admin_url('users.php?page=pending-resellers&update=reseller_approved'));
    exit;
}

/**
 * 6. Dynamic Group Selection Dropdown on User Profile page
 */
add_action('show_user_profile', 'wpw_user_group_field');
add_action('edit_user_profile', 'wpw_user_group_field');

function wpw_user_group_field($user)
{
    // Currently saved group ID for the user
    $current_group_id = get_user_meta($user->ID, 'wholesale_group_id', true);

    // Fetch all Wholesale Group posts
    $groups = get_posts(array(
        'post_type' => 'wholesale_group',
        'numberposts' => -1,
        'post_status' => 'publish'
    ));
    ?>
    <hr>
    <h3>Wholesale & Group Settings</h3>
    <table class="form-table">
        <tr>
            <th><label for="wholesale_group_id">Assign Wholesale Group</label></th>
            <td>
                <select name="wholesale_group_id" id="wholesale_group_id">
                    <option value="">None (Retail Price)</option>
                    <?php foreach ($groups as $group): ?>
                        <option value="<?php echo $group->ID; ?>" <?php selected($current_group_id, $group->ID); ?>>
                            <?php echo esc_html($group->post_title); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description">Selecting a group will apply its discount settings to this user.</p>
            </td>
        </tr>
    </table>
    <?php
}

/**
 * 7. Save selected Group ID from profile
 */
add_action('personal_options_update', 'wpw_save_user_group');
add_action('edit_user_profile_update', 'wpw_save_user_group');

function wpw_save_user_group($user_id)
{
    if (current_user_can('edit_user', $user_id)) {
        if (isset($_POST['wholesale_group_id'])) {
            update_user_meta($user_id, 'wholesale_group_id', $_POST['wholesale_group_id']);
        }
    }
}