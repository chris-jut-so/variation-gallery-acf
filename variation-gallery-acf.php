<?php
/**
 * Plugin Name: Variation Gallery via ACF (Pro)
 * Description: Adds an ACF Gallery field per WooCommerce variation, renders it in the Variations tab, exposes it via REST, and swaps the frontend gallery on selection (Elementor compatible).
 * Author: jut-so GmbH
 * Version: 1.1.0
 * Requires Plugins: advanced-custom-fields-pro, woocommerce
 * Text Domain: variation-gallery-acf
 */

if (!defined('ABSPATH')) exit;

/** ----------------------------------------------------------------
 *  Constants (field keys)
 *  ---------------------------------------------------------------- */
const VGACF_GROUP_KEY = 'group_variation_gallery';
const VGACF_FIELD_KEY = 'field_variation_gallery'; // keep in sync with definitions below

/** ----------------------------------------------------------------
 *  0) WPML: mark our meta key as translatable (per-language values)
 *      This mirrors having a wpml-config.xml with:
 *        <custom-fields><custom-field action="translate">variation_gallery</custom-field></custom-fields>
 *  ---------------------------------------------------------------- */
add_filter('wpml_config_array', function ($config) {
    if (!isset($config['custom-fields']['custom-field'])) {
        $config['custom-fields']['custom-field'] = [];
    }
    $config['custom-fields']['custom-field'][] = [
        'action' => 'translate',
        'key'    => 'variation_gallery',
    ];
    return $config;
});

/** ----------------------------------------------------------------
 *  1) Define the ACF field group for product variations (ACF PRO)
 *  ---------------------------------------------------------------- */
add_action('acf/init', function () {
    if (!function_exists('acf_add_local_field_group')) return;

    // Enable ACF REST (not strictly required but handy for admin/REST)
    if (function_exists('acf_update_setting')) {
        acf_update_setting('rest_api_enabled', true);
    }

    acf_add_local_field_group([
        'key'           => VGACF_GROUP_KEY,
        'title'         => 'Variation Gallery',
        'show_in_rest'  => 1,
        'location'      => [[[
            'param'    => 'post_type',
            'operator' => '==',
            'value'    => 'product_variation',
        ]]],
        'fields'        => [[
            'key'           => VGACF_FIELD_KEY,
            'label'         => 'Variation Gallery',
            'name'          => 'variation_gallery',
            'type'          => 'gallery',
            'instructions'  => 'Images shown when this variation is selected. Replaces the main product gallery.',
            'return_format' => 'id',      // store attachment IDs
            'preview_size'  => 'thumbnail',
            'insert'        => 'append',
            'library'       => 'all',
            'max'           => 0,         // unlimited
        ]],
        'active'        => true,
    ]);
});

/** ----------------------------------------------------------------
 *  Admin: initialize ACF fields when variations are (re)loaded via AJAX
 *  ---------------------------------------------------------------- */
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'post.php' && $hook !== 'post-new.php') return;
    if (!function_exists('get_current_screen')) return;
    $screen = get_current_screen();
    if (!$screen || $screen->post_type !== 'product') return;

    // Ensure ACF input + uploader are available on the product edit screen.
    if (function_exists('acf_enqueue_scripts')) {
        acf_enqueue_scripts(['uploader' => true]);
    } elseif (function_exists('wp_enqueue_media')) {
        wp_enqueue_media();
    }

    // After Woo reloads variation rows via AJAX, (re)initialize ACF fields inside.
    $inline = <<<'JS'
jQuery(function($){
  var $container = $('#variable_product_options');
  function initACF(){
    if (window.acf && typeof acf.do_action === 'function') {
      acf.do_action('append', $container);
    }
  }
  $(document.body).on('woocommerce_variations_loaded woocommerce_variations_added woocommerce_variations_refreshed', initACF);
  // Also run once on initial load in case rows are present.
  setTimeout(initACF, 0);
});
JS;

    // Attach after ACF scripts so acf.do_action is available.
    if (wp_script_is('acf-input', 'registered') || wp_script_is('acf-input', 'enqueued')) {
        wp_add_inline_script('acf-input', $inline, 'after');
    } else {
        // Fallback: enqueue a tiny handle to carry the inline code.
        wp_register_script('vgacf-admin-init', '', ['jquery'], null, true);
        wp_enqueue_script('vgacf-admin-init');
        wp_add_inline_script('vgacf-admin-init', $inline, 'after');
    }
});

/** ----------------------------------------------------------------
 *  2) Render the ACF field inside the WooCommerce Variations tab
 *  ---------------------------------------------------------------- */
add_action('woocommerce_product_after_variable_attributes', function ($loop, $variation_data, $variation) {
    if (!function_exists('acf_render_field_wrap')) return;

    // Make sure ACF uploader is ready
    if (function_exists('acf_enqueue_uploader')) {
        acf_enqueue_uploader();
    }

    $variation_id = $variation->ID;

    // Load the field object IN CONTEXT of this variation (so ACFML/ACF see the right post)
    $field = function_exists('acf_maybe_get_field')
        ? acf_maybe_get_field(VGACF_FIELD_KEY, $variation_id)
        : (function_exists('acf_get_field') ? acf_get_field(VGACF_FIELD_KEY) : false);

    if (!$field || !is_array($field)) return;

    // Load raw value (IDs) without formatting
    $field['value']  = function_exists('get_field') ? get_field($field['name'], $variation_id, false) : [];
    // Ensure input names are unique per variation row
    $field['prefix'] = 'acf[' . $variation_id . ']';

    echo '<div class="form-row form-row-full">';
    echo '<label style="font-weight:600; display:block; margin-bottom:6px;">' . esc_html($field['label']) . '</label>';
    acf_render_field_wrap($field);
    echo '</div>';
}, 10, 3);

/** ----------------------------------------------------------------
 *  3) Save the ACF values for each variation on product save
 *     (pass FIELD ARRAY to acf_update_value so ACFML can hook safely)
 *  ---------------------------------------------------------------- */
add_action('woocommerce_save_product_variation', function ($variation_id, $i) {
    if (empty($_POST['acf'][$variation_id]) || !is_array($_POST['acf'][$variation_id])) return;

    $posted = $_POST['acf'][$variation_id];

    foreach ($posted as $field_key => $value) {
        // Only handle our field, ignore anything unexpected
        if ($field_key !== VGACF_FIELD_KEY) {
            continue;
        }

        // Normalize to array of integers (gallery)
        $value = is_array($value)
            ? array_values(array_unique(array_filter(array_map('intval', $value))))
            : [];

        // IMPORTANT: get the FIELD ARRAY (not just the key) so ACFML's hooks receive the right shape
        $field = function_exists('acf_get_field') ? acf_get_field($field_key) : null;

        if (is_array($field) && function_exists('acf_update_value')) {
            acf_update_value($value, $variation_id, $field);
        } else {
            // Fallback if ACF isn't available for any reason
            update_post_meta($variation_id, 'variation_gallery', $value);
        }
    }
}, 10, 2);

/** ----------------------------------------------------------------
 *  4) Add variation gallery HTML to Woo's variation JSON
 *     (used by our frontend script to swap galleries)
 *  ---------------------------------------------------------------- */
add_filter('woocommerce_available_variation', function ($data, $product, $variation_obj) {

    $slides = [];

    // Main variation image first (if exists)
    $main_id = method_exists($variation_obj, 'get_image_id') ? $variation_obj->get_image_id() : 0;
    if ($main_id) {
        $slides[] = wc_get_gallery_image_html($main_id, true);
    }

    // Extra gallery images from ACF (raw IDs)
    $gallery_ids = function_exists('get_field') ? get_field('variation_gallery', $variation_obj->get_id(), false) : [];
    if (is_array($gallery_ids)) {
        foreach ($gallery_ids as $attachment_id) {
            $attachment_id = (int) $attachment_id;
            if ($attachment_id > 0) {
                $slides[] = wc_get_gallery_image_html($attachment_id);
            }
        }
    }

    // Provide both IDs and ready-to-insert HTML
    $data['variation_gallery_ids']  = array_map('intval', (array) $gallery_ids);
    $data['variation_gallery_html'] = implode('', $slides);

    return $data;
}, 10, 3);

/** ----------------------------------------------------------------
 *  5) Frontend: swap the gallery on variation selection
 *     Works with Elementor Product Images (uses core Woo markup)
 *  ---------------------------------------------------------------- */
add_action('wp_enqueue_scripts', function () {
    // Ensure Woo’s gallery script is present
    wp_enqueue_script('wc-single-product');

    $script_url = plugins_url('assets/js/vgacf-frontend.js', __FILE__);
    wp_register_script('vgacf-frontend', $script_url, ['jquery', 'wc-single-product'], '1.0.0', true);
    wp_enqueue_script('vgacf-frontend');
});

/** ----------------------------------------------------------------
 *  6) Custom REST endpoint to GET/PUT variation gallery IDs
 *     Route:  /wp-json/variation-gallery/v1/variation/<id>
 *     Body (PUT): { "image_ids": [1,2,3] }
 *  ---------------------------------------------------------------- */
add_action('rest_api_init', function () {
    register_rest_route('variation-gallery/v1', '/variation/(?P<id>\d+)', [
        [
            'methods'             => WP_REST_Server::READABLE, // GET
            'permission_callback' => function (WP_REST_Request $request) {
                $id = (int) $request['id'];
                return $id && current_user_can('edit_post', $id);
            },
            'callback'            => function (WP_REST_Request $request) {
                $id = (int) $request['id'];
                if (!$id || get_post_type($id) !== 'product_variation') {
                    return new WP_Error('vgacf_invalid_id', 'Invalid variation ID.', ['status' => 400]);
                }

                $ids = function_exists('get_field') ? get_field('variation_gallery', $id, false) : [];
                $ids = array_map('intval', (array) $ids);

                return new WP_REST_Response([
                    'variation_id' => $id,
                    'image_ids'    => $ids,
                ], 200);
            },
            'args'                => [],
        ],
        [
            'methods'             => WP_REST_Server::EDITABLE, // PUT/PATCH
            'permission_callback' => function (WP_REST_Request $request) {
                $id = (int) $request['id'];
                return $id && current_user_can('edit_post', $id);
            },
            'callback'            => function (WP_REST_Request $request) {
                $id       = (int) $request['id'];
                $imageIds = $request->get_param('image_ids');

                if (!$id || get_post_type($id) !== 'product_variation') {
                    return new WP_Error('vgacf_invalid_id', 'Invalid variation ID.', ['status' => 400]);
                }
                if (!is_array($imageIds)) {
                    return new WP_Error('vgacf_invalid_body', 'Provide "image_ids" as an array of attachment IDs.', ['status' => 400]);
                }

                // Sanitize & validate each ID
                $clean = [];
                foreach ($imageIds as $maybeId) {
                    $aid = (int) $maybeId;
                    if ($aid <= 0) continue;
                    $p = get_post($aid);
                    if ($p && $p->post_type === 'attachment') {
                        $mime = get_post_mime_type($aid);
                        if ($mime && strpos($mime, 'image/') === 0) {
                            $clean[] = $aid;
                        }
                    }
                }

                // Update via ACF with FIELD ARRAY when possible (so ACFML hooks in correctly)
                $field = function_exists('acf_get_field') ? acf_get_field(VGACF_FIELD_KEY) : null;

                if (is_array($field) && function_exists('acf_update_value')) {
                    acf_update_value($clean, $id, $field);
                } elseif (function_exists('update_field')) {
                    // Fallback via key (still fine if ACF is loaded)
                    update_field(VGACF_FIELD_KEY, $clean, $id);
                } else {
                    // Ultimate fallback
                    update_post_meta($id, 'variation_gallery', $clean);
                }

                return new WP_REST_Response([
                    'variation_id' => $id,
                    'image_ids'    => $clean,
                    'updated'      => true,
                ], 200);
            },
            'args'                => [
                'image_ids' => [
                    'required' => false,
                    'type'     => 'array',
                ],
            ],
        ],
    ]);
});

/** ----------------------------------------------------------------
 *  7) (Optional) Expose field on WP core REST for product_variation
 *     This only applies if product_variation is available under wp/v2.
 *  ---------------------------------------------------------------- */
add_action('rest_api_init', function () {
    register_rest_field('product_variation', 'variation_gallery', [
        'get_callback'    => function ($object) {
            $ids = function_exists('get_field') ? get_field('variation_gallery', $object['id'], false) : [];
            return array_map('intval', (array) $ids);
        },
        'update_callback' => function ($value, $object) {
            $id = (int) $object->ID;
            if (!current_user_can('edit_post', $id)) return false;
            $clean = array_values(array_unique(array_filter(array_map('intval', (array) $value))));

            $field = function_exists('acf_get_field') ? acf_get_field(VGACF_FIELD_KEY) : null;

            if (is_array($field) && function_exists('acf_update_value')) {
                acf_update_value($clean, $id, $field);
                return true;
            }
            if (function_exists('update_field')) {
                return update_field(VGACF_FIELD_KEY, $clean, $id);
            }
            return update_post_meta($id, 'variation_gallery', $clean);
        },
        'schema'          => [
            'description' => 'Additional image IDs for this variation.',
            'type'        => 'array',
            'items'       => ['type' => 'integer'],
            'context'     => ['view', 'edit'],
        ],
    ]);
});
