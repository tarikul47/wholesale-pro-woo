<?php
// 1. Add fields to registration form
add_action('woocommerce_register_form', 'wpw_add_reseller_checkbox');
function wpw_add_reseller_checkbox()
{
    ?>
    <p class="form-row form-row-wide">
        <label class="woocommerce-form__label woocommerce-form__label-for-checkbox">
            <input type="checkbox" name="apply_for_reseller" id="apply_for_reseller" value="1" />
            <span>Apply for a Reseller/Wholesale Account?</span>
        </label>
    </p>
    <?php
}

// 2. Disable default WooCommerce account email (only when reseller applies)
add_action('init', 'wpw_intercept_registration_email');

function wpw_intercept_registration_email() {
    if (isset($_POST['apply_for_reseller']) && $_POST['apply_for_reseller'] == '1') {
        add_filter('woocommerce_email_enabled_customer_new_account', '__return_false');
    }
}

// 3. Save data, assign custom role and send custom email
// Using lower priority (20) to ensure custom logic runs after core customer creation
add_action('woocommerce_created_customer', 'wpw_save_reseller_field', 20);
function wpw_save_reseller_field($customer_id)
{
    if (isset($_POST['apply_for_reseller']) && $_POST['apply_for_reseller'] == '1') {
        $user = new WP_User($customer_id);
        
        // Change role to pending
        $user->set_role('pending_reseller');
        update_user_meta($customer_id, 'is_reseller_applied', 'yes');

        // Send custom email notification using WooCommerce template
        $to = $user->user_email;
        $subject = 'Your Account Created & Reseller Application Received!';
        
        $message = "Hello " . $user->display_name . ",<br><br>";
        $message .= "Your account has been successfully created. We have also received your application for a reseller/wholesale account.<br>";
        $message .= "Your application is currently pending approval by our administrators.<br>";
        $message .= "Once approved, you will be able to login and enjoy special wholesale pricing.<br><br>";
        $message .= "We will notify you via email as soon as your status is updated.<br><br>";
        $message .= "Regards,<br>" . get_bloginfo('name');

        // Send HTML email using WooCommerce mailer
        $mailer = WC()->mailer();
        $wrapped_message = $mailer->wrap_message($subject, $message);
        $mailer->send($to, $subject, $wrapped_message);
    }
}

/**
 * 4. Display Reseller Status Notice on My Account page (Persistent Dismissal)
 */
add_action('woocommerce_account_content', 'wpw_reseller_status_notice', 5);
function wpw_reseller_status_notice()
{
    $user_id = get_current_user_id();
    $user = wp_get_current_user();
    
    // Check if user has already dismissed the relevant notice
    $is_pending = in_array('pending_reseller', (array) $user->roles);
    $is_approved = in_array('approved_reseller', (array) $user->roles);
    
    $notice_type = $is_pending ? 'pending' : ($is_approved ? 'approved' : '');
    if (!$notice_type || get_user_meta($user_id, 'wpw_dismissed_notice_' . $notice_type, true)) {
        return;
    }

    ?>
    <style>
        .wpw-custom-notice { position: relative; padding-right: 40px !important; }
        .wpw-custom-notice::before { display: none !important; }
        .wpw-notice-close {
            position: absolute; top: 50%; right: 15px; transform: translateY(-50%);
            cursor: pointer; font-size: 20px; font-weight: bold; opacity: 0.6;
            color: inherit; line-height: 1; z-index: 9;
        }
        .wpw-notice-close:hover { opacity: 1; }
    </style>
    <?php

    $close_btn = '<span class="wpw-notice-close" data-type="' . $notice_type . '" title="Dismiss">&times;</span>';

    if ($is_pending) {
        wc_print_notice('Your reseller account application is currently under review. You will be notified via email once it is approved. ' . $close_btn, 'notice', array('class' => 'wpw-custom-notice'));
    } elseif ($is_approved) {
        wc_print_notice('Your reseller account is active! You can now enjoy special wholesale pricing on our products. ' . $close_btn, 'success', array('class' => 'wpw-custom-notice'));
    }
}

/**
 * Handle persistent dismissal script in footer
 */
add_action('wp_footer', 'wpw_reseller_dismiss_script');
function wpw_reseller_dismiss_script() {
    if (!is_account_page()) return;
    ?>
    <script type="text/javascript">
        jQuery(document).ready(function($) {
            $(document).on('click', '.wpw-notice-close', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var $notice = $btn.closest('div'); // Target the surrounding notice div
                var type = $btn.attr('data-type');
                
                // Hide immediately
                $notice.fadeOut(300, function() { $(this).remove(); });
                
                // Save dismissal state in background
                $.post('<?php echo admin_url('admin-ajax.php'); ?>', {
                    action: 'wpw_dismiss_reseller_notice',
                    notice_type: type,
                    security: '<?php echo wp_create_nonce("wpw-dismiss-nonce"); ?>'
                }, function(response) {
                    console.log('Notice ' + type + ' dismissed.');
                });
            });
        });
    </script>
    <?php
}

/**
 * Handle AJAX for notice dismissal
 */
add_action('wp_ajax_wpw_dismiss_reseller_notice', 'wpw_handle_dismiss_notice');
function wpw_handle_dismiss_notice() {
    check_ajax_referer('wpw-dismiss-nonce', 'security');
    $user_id = get_current_user_id();
    $type = isset($_POST['notice_type']) ? sanitize_text_field($_POST['notice_type']) : '';
    if ($user_id && in_array($type, ['pending', 'approved'])) {
        update_user_meta($user_id, 'wpw_dismissed_notice_' . $type, true);
    }
    wp_die();
}

/**
 * 5. Add Status Badge next to My Account greeting
 */
add_action('woocommerce_account_dashboard', 'wpw_add_status_badge_to_greeting');
function wpw_add_status_badge_to_greeting() {
    $user = wp_get_current_user();
    $badge = '';
    
    if (in_array('pending_reseller', (array) $user->roles)) {
        $badge = '<span class="reseller-badge pending" style="background: #ff9800; color: #fff; padding: 2px 10px; border-radius: 4px; font-size: 11px; margin-left: 10px; font-weight: bold; text-transform: uppercase;">Pending Reseller</span>';
    } elseif (in_array('approved_reseller', (array) $user->roles)) {
        $badge = '<span class="reseller-badge verified" style="background: #4caf50; color: #fff; padding: 2px 10px; border-radius: 4px; font-size: 11px; margin-left: 10px; font-weight: bold; text-transform: uppercase;">Verified Reseller</span>';
    }

    if ($badge) {
        ?>
        <script type="text/javascript">
            document.addEventListener('DOMContentLoaded', function() {
                var content = document.querySelector('.woocommerce-MyAccount-content');
                if (content) {
                    var greeting = content.querySelector('p');
                    if (greeting && (greeting.innerText.includes('Hello') || greeting.innerText.includes('Logout'))) {
                        greeting.style.display = 'flex';
                        greeting.style.alignItems = 'center';
                        greeting.style.flexWrap = 'wrap';
                        var badgeWrapper = document.createElement('span');
                        badgeWrapper.innerHTML = '<?php echo $badge; ?>';
                        greeting.appendChild(badgeWrapper.firstChild);
                    }
                }
            });
        </script>
        <?php
    }
}