<?php
/**
 * Plugin Name: Wholesale Pro for WooCommerce
 * Description: Custom Wholesale Approval and Group Discount System.
 * Version: 1.0.0
 * Author: Tarikul Islam
 */

if (!defined('ABSPATH'))
    exit;

define('WPW_PATH', plugin_dir_path(__FILE__));

// ইউজার রোল তৈরি করা (প্লাগইন অ্যাক্টিভেশনের সময়)
register_activation_hook(__FILE__, 'wpw_create_wholesale_roles');

function wpw_create_wholesale_roles()
{
    add_role('pending_reseller', 'Pending Reseller', array('read' => true));
    add_role('approved_reseller', 'Approved Reseller', array('read' => true));
}

// Include Files
require_once WPW_PATH . 'includes/class-settings.php';
require_once WPW_PATH . 'includes/class-registration.php';
require_once WPW_PATH . 'includes/class-admin-approval.php';
require_once WPW_PATH . 'includes/class-pricing.php';

// Add Settings link to Plugin List
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'wpw_add_settings_link');
function wpw_add_settings_link($links)
{
    $settings_link = '<a href="' . admin_url('users.php?post_type=wholesale_group') . '">Settings</a>';
    array_unshift($links, $settings_link);
    return $links;
}