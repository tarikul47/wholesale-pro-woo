<?php
if (!defined('ABSPATH'))
    exit;

/**
 * 1. Change product display price
 */
add_filter('woocommerce_product_get_price', 'wpw_apply_group_discount', 99, 2);
add_filter('woocommerce_product_variation_get_price', 'wpw_apply_group_discount', 99, 2);

function wpw_apply_group_discount($price, $product)
{
    // Return original price if in admin, not logged in, or price is empty
    if (is_admin() || !is_user_logged_in() || empty($price)) {
        return $price;
    }

    // Static variable to prevent multiple discount applications
    static $processed_products = [];
    $product_id = $product->get_id();
    if (isset($processed_products[$product_id])) {
        return $processed_products[$product_id];
    }

    $user_id = get_current_user_id();
    $group_id = get_user_meta($user_id, 'wholesale_group_id', true);

    if ($group_id) {
        $type = get_post_meta($group_id, '_group_discount_type', true);
        $amount = (float) get_post_meta($group_id, '_group_discount_amount', true);
        $original_price = (float) $price;

        if ($amount > 0) {
            if ($type === 'percent') {
                // 20% discount means price will be 80% of original
                $discount_amount = $original_price * ($amount / 100);
                $price = $original_price - $discount_amount;
            } else {
                $price = $original_price - $amount;
            }
        }
    }

    $final_price = ($price < 0) ? 0 : $price;
    $processed_products[$product_id] = $final_price; // Cache result

    return $final_price;
}

/**
 * 2. Ensure correct price in Cart page
 */
add_action('woocommerce_before_calculate_totals', 'wpw_apply_custom_cart_price', 99);
function wpw_apply_custom_cart_price($cart)
{
    if (is_admin() && !defined('DOING_AJAX'))
        return;
    if (!is_user_logged_in())
        return;

    $user_id = get_current_user_id();
    $group_id = get_user_meta($user_id, 'wholesale_group_id', true);

    if (!$group_id)
        return;

    $type = get_post_meta($group_id, '_group_discount_type', true);
    $amount = (float) get_post_meta($group_id, '_group_discount_amount', true);

    foreach ($cart->get_cart() as $cart_item) {
        $product = $cart_item['data'];

        // Always start calculation from regular price for safety
        $base_price = (float) $product->get_regular_price();

        if ($amount > 0) {
            if ($type === 'percent') {
                $discounted_price = $base_price - ($base_price * ($amount / 100));
            } else {
                $discounted_price = $base_price - $amount;
            }
            $product->set_price($discounted_price);
        }
    }
}

/**
 * 3. Show Original Price, Discounted Price and Discount Amount (e.g. 20% Off)
 */
add_filter('woocommerce_get_price_html', 'wpw_show_discounted_price_with_original', 99, 2);

function wpw_show_discounted_price_with_original($price_html, $product)
{
    // Show normal price if not logged in or in admin
    if (is_admin() || !is_user_logged_in()) {
        return $price_html;
    }

    $user_id = get_current_user_id();
    $group_id = get_user_meta($user_id, 'wholesale_group_id', true);

    // If user has a group
    if ($group_id) {
        $regular_price = (float) $product->get_regular_price();
        $sale_price    = (float) $product->get_price();

        if ($sale_price > 0 && $sale_price < $regular_price) {
            $formatted_price = wc_format_sale_price($regular_price, $sale_price);
            
            // Get discount amount from group settings
            $type = get_post_meta($group_id, '_group_discount_type', true);
            $amount = get_post_meta($group_id, '_group_discount_amount', true);
            
            $discount_text = '';
            if ($type === 'percent') {
                $discount_text = '<span class="wholesale-discount-badge" style="background: #e91e63; color: #fff; padding: 2px 6px; border-radius: 3px; font-size: 12px; margin-left: 5px;">' . esc_html($amount) . '% Off</span>';
            } else {
                $discount_text = '<span class="wholesale-discount-badge" style="background: #e91e63; color: #fff; padding: 2px 6px; border-radius: 3px; font-size: 12px; margin-left: 5px;">' . wc_price($amount) . ' Off</span>';
            }

            return $formatted_price . ' ' . $discount_text;
        }
    }

    return $price_html;
}