<?php
/**
 * Plugin Name: 3D Product Image Viewer for WooCommerce
 * Author: Riffside
 * Author URI: https://riffside.ir/
 * Update URI: https://riffside.ir/tools/riffside-3d-product-image-viewer
 * Description: نمایش مدل سه‌بعدی در صفحهٔ محصول ووکامرس، با مدیریت فایل، علامت‌گذاری قطعات و نمایش توضیح هر قطعه.
 * Version: 1.3.3
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */
namespace Riffside\ProductModels;

defined( 'ABSPATH' ) || exit;

const MODEL_META = '_riffside_3d_product_model_attachment';
const MIME = 'model/gltf-binary';
const VERSION = '1.3.3';
const GUIDE_META = '_riffside_3d_product_guide';

function product_guide( $product_id, $model_id ) {
    $guide = get_post_meta( $product_id, GUIDE_META, true );
    return $model_id && is_array( $guide ) && (int) ( $guide['attachment'] ?? 0 ) === $model_id ? $guide : array();
}

if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
    require_once __DIR__ . '/microscope.php';
    require_once __DIR__ . '/manager.php';
}

function can_upload_models() {
    return current_user_can( 'upload_files' ) && current_user_can( 'edit_products' );
}

function is_model_file( $path ) {
    if ( ! is_file( $path ) || ! is_readable( $path ) || filesize( $path ) < 24 ) {
        return false;
    }
    $stream = fopen( $path, 'rb' );
    if ( ! $stream ) return false;
    try {
        $header = unpack( 'a4magic/Vversion/Vsize/Vjson_size/a4chunk', fread( $stream, 20 ) );
        if ( ! $header || 'glTF' !== $header['magic'] || 2 !== $header['version'] ||
            filesize( $path ) !== $header['size'] || 'JSON' !== $header['chunk'] ||
            $header['json_size'] < 4 || $header['json_size'] % 4 || $header['json_size'] > $header['size'] - 20 ) {
            return false;
        }
        $json = json_decode( fread( $stream, $header['json_size'] ), true );
        return '2.0' === ( $json['asset']['version'] ?? '' ) && ! empty( $json['meshes'] );
    } finally {
        fclose( $stream );
    }
}

add_filter( 'upload_mimes', function ( $types ) {
    if ( can_upload_models() ) $types['glb'] = MIME;
    return $types;
} );

function validate_upload( $file ) {
    if ( empty( $file['error'] ) && 'glb' === strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) &&
        ( ! can_upload_models() || ! is_model_file( $file['tmp_name'] ) ) ) {
        $file['error'] = 'بارگذاری انجام نشد. فایل GLB معتبرِ دارای مدل را انتخاب کنید.';
    }
    return $file;
}
add_filter( 'wp_handle_upload_prefilter', __NAMESPACE__ . '\\validate_upload' );
add_filter( 'wp_handle_sideload_prefilter', __NAMESPACE__ . '\\validate_upload' );

add_filter( 'wp_check_filetype_and_ext', function ( $data, $file, $name, $mimes ) {
    if ( 'glb' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) || ! can_upload_models() ) return $data;
    $allowed = wp_check_filetype( $name, $mimes );
    if ( MIME === $allowed['type'] && is_model_file( $file ) ) {
        return array( 'ext' => 'glb', 'type' => MIME, 'proper_filename' => false );
    }
    return array( 'ext' => false, 'type' => false, 'proper_filename' => false );
}, 10, 4 );

function attachment_url( $id ) {
    if ( ! $id || 'attachment' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) || MIME !== get_post_mime_type( $id ) ) return '';
    return wp_get_attachment_url( $id ) ?: '';
}

add_action( 'add_meta_boxes_product', function () {
    if ( can_upload_models() ) add_meta_box( 'yh-product-model-file', 'مدل سه‌بعدی محصول', __NAMESPACE__ . '\\editor', 'product', 'side' );
} );
add_action( 'admin_enqueue_scripts', function ( $hook ) {
    $screen = get_current_screen();
    $manager = 'toplevel_page_' . MANAGER_SLUG === $hook;
    if ( ! can_upload_models() || ( ! $manager && ( ! $screen || 'post' !== $screen->base || 'product' !== $screen->post_type ) ) ) return;
    wp_enqueue_style( 'yh-model-editor', asset( 'editor.css' ), array(), VERSION );
    if ( $manager && empty( $_GET['product_id'] ) ) return;
    wp_enqueue_media();
    wp_enqueue_script( 'yh-model-editor', plugins_url( 'assets/editor.js', __FILE__ ), array( 'media-editor' ), VERSION, true );
} );
function editor( $post ) {
    $id = (int) get_post_meta( $post->ID, MODEL_META, true );
    $url = attachment_url( $id );
    wp_nonce_field( 'yh_model_' . $post->ID, 'yh_model_nonce' );
    ?>
    <input type="hidden" name="yh_model_revision" value="<?php echo esc_attr( model_revision( $post->ID ) ); ?>">
    <p>فایل <bdi>GLB</bdi> را بارگذاری یا از کتابخانه انتخاب کنید.</p>
    <input name="yh_model_attachment" type="hidden" value="<?php echo $url ? esc_attr( $id ) : ''; ?>">
    <p aria-live="polite"><bdi class="yh-model-filename" style="overflow-wrap:anywhere"><?php echo $url ? esc_html( wp_basename( wp_parse_url( $url, PHP_URL_PATH ) ) ) : ''; ?></bdi></p>
    <button type="button" class="button yh-model-select">انتخاب یا بارگذاری مدل</button>
    <button type="button" class="button-link yh-model-clear" <?php echo $url ? '' : 'hidden'; ?>>حذف مدل از محصول</button>
    <?php
    guide_editor( $post, $id );
}
add_action( 'woocommerce_admin_process_product_object', function ( $product ) {
    $id = $product->get_id();
    if ( ! isset( $_POST['yh_model_nonce'], $_POST['yh_model_attachment'] ) ||
        ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yh_model_nonce'] ) ), 'yh_model_' . $id ) ||
        ! current_user_can( 'edit_post', $id ) || ! can_upload_models() ) return;
    $result = apply_model_changes( $product, wp_unslash( $_POST['yh_model_attachment'] ) );
    if ( is_wp_error( $result ) ) \WC_Admin_Meta_Boxes::add_error( $result->get_error_message() );
} );

function apply_model_changes( $product, $value ) {
    if ( isset( $_POST['yh_model_revision'] ) && model_revision( $product->get_id() ) !== $_POST['yh_model_revision'] ) {
        return new \WP_Error( 'stale_model', 'مدل یا راهنمای این محصول در پنجرهٔ دیگری تغییر کرده است. صفحه را دوباره باز کنید و تغییر را روی نسخهٔ تازه انجام دهید.' );
    }
    if ( '' === $value || '0' === $value ) {
        $product->delete_meta_data( MODEL_META );
        return;
    }
    if ( ! is_string( $value ) || ! ctype_digit( $value ) || ! attachment_url( (int) $value ) || ! current_user_can( 'read_post', (int) $value ) ) {
        return new \WP_Error( 'invalid_model', 'مدل انتخاب‌شده در دسترس نیست. یک فایل GLB از کتابخانه انتخاب کنید.' );
    }
    $model_id = (int) $value;
    $result = save_guide( $product, $model_id );
    if ( is_wp_error( $result ) ) return $result;
    $product->update_meta_data( MODEL_META, $model_id );
}

function current_model() {
    if ( ! function_exists( 'is_product' ) || ! is_product() ) return 0;
    return (int) get_post_meta( get_queried_object_id(), MODEL_META, true );
}
function asset( $file ) {
    return plugins_url( 'assets/' . $file, __FILE__ );
}
add_action( 'wp', function () {
    if ( attachment_url( current_model() ) ) require_once __DIR__ . '/storefront.php';
} );
