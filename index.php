<?php
    /*
Plugin Name: WP Session: URL Parameter Tracker
Description: This super helpful little plugin allows you to track UTM parameters (such as utm_source, utm_medium etc) and match them with WPForms fields.
Version: 1.3
Author: Rhys Clay
Author URI: https://kahadigital.com.au
*/

    // Start PHP session
    function upt_start_session()
    {
        if (! session_id()) {
            session_start();
        }
    }
    add_action('init', 'upt_start_session');

    // Store specified URL parameters
    function upt_store_url_params()
    {
        $tracked_params = get_option('upt_tracked_params', []);

        if (! empty($tracked_params)) {
            foreach ($tracked_params as $param => $field_key) {
                if (isset($_GET[$param])) {
                    // Store in PHP session
                    $_SESSION[$param] = sanitize_text_field($_GET[$param]);

                    // Optional: Store in cookies for fallback
                    setcookie($param, sanitize_text_field($_GET[$param]), time() + (86400 * 7), "/");
                }
            }
        }
    }
    add_action('init', 'upt_store_url_params');

    // Add admin menu for plugin settings
    function upt_add_admin_menu()
    {
        add_options_page(
            'URL Parameter Tracker Settings',
            'URL Parameter Tracker',
            'manage_options',
            'url-parameter-tracker',
            'upt_settings_page'
        );
    }
    add_action('admin_menu', 'upt_add_admin_menu');

    // Register settings
    function upt_register_settings()
    {
        register_setting('upt_settings_group', 'upt_tracked_params', [
            'sanitize_callback' => 'upt_sanitize_tracked_params',
        ]);
    }
    add_action('admin_init', 'upt_register_settings');

    // Render settings page
    function upt_settings_page()
    {
        $tracked_params = get_option('upt_tracked_params', []);
    ?>
    <div class="wrap">
        <h1>URL Parameter Tracker Settings</h1>
        <form method="post" action="options.php">
            <?php
                settings_fields('upt_settings_group');
                ?>
            <table class="form-table" id="upt-tracker-table">
                <thead>
                    <tr>
                        <th>URL Parameter</th>
                        <th>WPForms Field ID</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (! empty($tracked_params)): ?>
<?php foreach ($tracked_params as $param => $field_key): ?>
                            <tr>
                                <td><input type="text" name="upt_tracked_params[<?php echo esc_attr($param); ?>]" value="<?php echo esc_attr($param); ?>" readonly /></td>
                                <td><input type="text" name="upt_tracked_params[<?php echo esc_attr($param); ?>]" value="<?php echo esc_attr($field_key); ?>" /></td>
                                <td><button type="button" class="button upt-remove-row">Remove</button></td>
                            </tr>
                        <?php endforeach; ?>
<?php endif; ?>
                </tbody>
            </table>
            <button type="button" class="button" id="upt-add-row">Add Parameter</button>
            <?php submit_button(); ?>
        </form>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const table = document.querySelector('#upt-tracker-table tbody');
            document.querySelector('#upt-add-row').addEventListener('click', function () {
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td><input type="text" name="upt_tracked_params[new_param][]" value="" /></td>
                    <td><input type="text" name="upt_tracked_params[new_field][]" value="" /></td>
                    <td><button type="button" class="button upt-remove-row">Remove</button></td>
                `;
                table.appendChild(row);
            });

            table.addEventListener('click', function (e) {
                if (e.target.classList.contains('upt-remove-row')) {
                    e.target.closest('tr').remove();
                }
            });
        });
    </script>
    <?php
        }

        // Sanitize and save tracked parameters
        function upt_sanitize_tracked_params($input)
        {
            $params = [];

            if (! empty($input['new_param']) && ! empty($input['new_field'])) {
                foreach ($input['new_param'] as $index => $param) {
                    $param     = sanitize_text_field($param);
                    $field_key = sanitize_text_field($input['new_field'][$index] ?? '');
                    if (! empty($param) && ! empty($field_key)) {
                        $params[$param] = $field_key;
                    }
                }
            }

            return $params;
        }

        // Prefill WPForms fields before rendering (front-end)
        add_filter('wpforms_field_properties', function ($properties, $field, $form_data) {
            $tracked_params = get_option('upt_tracked_params', []);

            if (! empty($tracked_params)) {
                foreach ($tracked_params as $param => $field_key) {
                    if ((string) $field['id'] === $field_key) {
                        $value = isset($_SESSION[$param])
                        ? sanitize_text_field($_SESSION[$param])
                        : (isset($_COOKIE[$param]) ? sanitize_text_field($_COOKIE[$param]) : null);

                        if ($value !== null) {
                            error_log('Prefilling field ' . $field['id'] . ' with value: ' . $value);
                            $properties['inputs']['primary']['attr']['value'] = $value;
                        }
                    }
                }
            }

            return $properties;
        }, 10, 3);

        // // Populate WPForms fields during form processing (server-side)
        // add_filter('wpforms_process_filter', function($fields, $entry, $form_data) {
        //     $tracked_params = get_option('upt_tracked_params', []);

        //     error_log('Tracked Params: ' . print_r($tracked_params, true));
        //     error_log('wpforms_process_filter hook triggered for form ID: ' . $form_data['id']);

        //     if (!empty($tracked_params)) {
        //         foreach ($tracked_params as $param => $field_key) {
        //             foreach ($fields as $field_id => $field) {
        //                 error_log('Checking field ID: ' . $field_id . ' against field_key: ' . $field_key);

        //                 if ((string) $field_id === $field_key) {
        //                     $value = isset($_SESSION[$param])
        //                         ? sanitize_text_field($_SESSION[$param])
        //                         : (isset($_COOKIE[$param]) ? sanitize_text_field($_COOKIE[$param]) : null);

        //                     error_log('Setting value for ' . $param . ' to ' . $value);

        //                     if ($value !== null) {
        //                         $fields[$field_id]['value'] = $value;
        //                     }
        //                 }
        //             }
        //         }
        //     }

        //     return $fields;
        // }, 10, 3);

        // Shortcode to display tracked parameters and their mapped WPForms field ID
        function upt_display_tracked_params_shortcode()
        {
            $tracked_params = get_option('upt_tracked_params', []);
            $output         = '<h3>Tracked Parameters and Mapped WPForms Fields</h3>';
            $output .= '<ul>';

            if (! empty($tracked_params)) {
                foreach ($tracked_params as $param => $field_key) {
                    $value = isset($_SESSION[$param]) ? sanitize_text_field($_SESSION[$param]) : (isset($_COOKIE[$param]) ? sanitize_text_field($_COOKIE[$param]) : 'Not set');
                    $output .= "<li><strong>Parameter:</strong> {$param} <strong>Value:</strong> {$value} <strong>Mapped WPForms Field ID:</strong> {$field_key}</li>";
                }
            } else {
                $output .= '<li>No parameters are being tracked.</li>';
            }

            $output .= '</ul>';
            return $output;
    }
    add_shortcode('show_tracked_params', 'upt_display_tracked_params_shortcode');