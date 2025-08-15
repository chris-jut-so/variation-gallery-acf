# Variation Gallery via ACF (Pro)

Adds an ACF Gallery field to each WooCommerce variation so you can show a dedicated image gallery when a variation is selected. The plugin integrates into the Variations tab, exposes a small REST API, and swaps the frontend gallery using the native WooCommerce gallery markup (Elementor Product Images compatible).

- **Author**: jut-so GmbH
- **Text Domain**: `variation-gallery-acf`
- **Requires Plugins**: Advanced Custom Fields Pro, WooCommerce

## Table of Contents
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Frontend behavior](#frontend-behavior)
- [REST API](#rest-api)
- [Developer notes](#developer-notes)
- [Compatibility](#compatibility)
- [Troubleshooting](#troubleshooting)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Features
- **Variation-level gallery**: Adds a gallery field per variation via ACF Pro.
- **Seamless admin UI**: Field renders directly inside the WooCommerce Variations tab; works with AJAX-added rows.
- **Automatic save**: Values are saved with the variation and stored as attachment IDs.
- **Frontend gallery swap**: On variation selection, the main product gallery is replaced with the variation’s gallery.
- **Elementor compatible**: Uses core WooCommerce gallery markup, so Elementor Product Images widget works out of the box.
- **REST API**: Simple endpoint to GET/PUT variation gallery image IDs.
- **WPML aware**: Marks the `variation_gallery` custom field as translatable.

## Requirements
- WordPress (recent version recommended)
- WooCommerce
- Advanced Custom Fields Pro (ACF Pro)

## Installation
1. Ensure WooCommerce and ACF Pro are installed and active.
2. Copy or clone this plugin into `wp-content/plugins/variation-gallery-acf/`.
3. Activate the plugin in WordPress under Plugins.

## Usage
1. Edit a variable product in the WordPress admin.
2. In the Variations tab, open a variation row.
3. Use the **Variation Gallery** field to add one or more images for that variation.
4. Update the product. On the product page, selecting that variation will swap the main gallery.

Notes:
- The variation’s main image (if set) is included first, followed by images from the ACF gallery field.
- Images are stored as attachment IDs for performance and interoperability.

## Frontend behavior
The script `assets/js/vgacf-frontend.js`:
- Listens for WooCommerce variation events (`found_variation`, `reset_data`).
- Replaces the `.woocommerce-product-gallery__wrapper` HTML with the variation-specific slides.
- Re-initializes the core WooCommerce gallery (`wc-single-product`) and guards Flexslider calls to avoid errors before initialization.

This relies on the standard WooCommerce single product gallery markup. It also works with Elementor’s Product Images widget because it renders the same underlying markup.

## REST API
Custom endpoint to manage variation gallery IDs programmatically.

- **Base**: `/wp-json/variation-gallery/v1`
- **Route**: `/variation/<id>` where `<id>` is a `product_variation` post ID.

### GET variation gallery
Request:
```bash
curl -X GET \
  "https://your-site.example/wp-json/variation-gallery/v1/variation/123" \
  -H "Authorization: Bearer <token>"
```
Response (200):
```json
{
  "variation_id": 123,
  "image_ids": [11, 22, 33]
}
```

### PUT variation gallery
Request:
```bash
curl -X PUT \
  "https://your-site.example/wp-json/variation-gallery/v1/variation/123" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"image_ids": [11, 22, 33]}'
```
Response (200):
```json
{
  "variation_id": 123,
  "image_ids": [11, 22, 33],
  "updated": true
}
```
Permissions: You must be able to edit the target variation (`current_user_can('edit_post', <id>)`).

### Variation JSON additions
When WooCommerce prepares variation JSON for the product page, this plugin augments it with:
- `variation_gallery_ids`: number[] — the IDs stored via ACF
- `variation_gallery_html`: string — ready-to-insert gallery slide HTML

## Developer notes
- Constants:
  - `VGACF_GROUP_KEY` — ACF field group key
  - `VGACF_FIELD_KEY` — ACF field key (field name is `variation_gallery`)
- Key hooks:
  - `acf/init` — defines the field group for `product_variation`
  - `admin_enqueue_scripts` — ensures ACF uploader and re-initialization after AJAX
  - `woocommerce_product_after_variable_attributes` — renders the field inside variation rows
  - `woocommerce_save_product_variation` — saves field values per variation
  - `woocommerce_available_variation` — adds gallery HTML/IDs to variation JSON
  - `wp_enqueue_scripts` — enqueues `vgacf-frontend`
  - `rest_api_init` — registers `variation-gallery/v1` endpoint and optional `wp/v2` field
  - `wpml_config_array` — marks `variation_gallery` as translatable

### JavaScript
- Listens for: `found_variation`, `reset_data` on `form.variations_form`.
- Works with core Woo gallery and Flexslider re-initialization.

## Compatibility
- **Themes**: Requires templates that use standard WooCommerce single product gallery markup.
- **Elementor**: Compatible with the Product Images widget (leverages the same markup).
- **WPML**: The `variation_gallery` custom field is registered as translatable.

## Troubleshooting
- Gallery doesn’t swap:
  - Ensure the product is variable and the selected variation has images.
  - Confirm that your single product template includes the standard WooCommerce gallery and that `wc-single-product` is enqueued.
- Variation JSON lacks fields:
  - Check that the plugin is active, WooCommerce is active, and you’re on a variable product.
- Conflicts with custom galleries:
  - Third-party gallery replacements may require adaptation as they might not follow Woo’s default markup.

## Contributing
Contributions and issues are welcome. Please open an issue with steps to reproduce and environment details. For PRs, follow WordPress PHP coding standards and keep changes focused.

## Changelog
- 1.1.0 — Initial public release.

## License
Copyright (c) jut-so GmbH. See `LICENSE` for details.
