<?php
namespace Riffside\ProductModels;
defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_style( 'yh-model-tools', asset( 'gallery.css' ), array(), VERSION );
    wp_enqueue_script( 'yh-model-tools', asset( 'gallery.js' ), array(), VERSION, true );
} );

add_filter( 'woocommerce_product_tabs', function ( $tabs ) {
    $specs = 'additional_information';
    $model = array( 'product_3d' => array(
        'title' => 'نمای سه‌بعدی محصول',
        'priority' => ( $tabs[ $specs ]['priority'] ?? 20 ) - 1,
        'callback' => __NAMESPACE__ . '\\panel',
    ) );
    $keys = array_keys( $tabs );
    $index = array_search( $specs, $keys, true );
    if ( false === $index ) $index = isset( $tabs['description'] ) ? array_search( 'description', $keys, true ) + 1 : 0;
    return array_slice( $tabs, 0, $index, true ) + $model + array_slice( $tabs, $index, null, true );
}, PHP_INT_MAX );

function panel() {
    $id = current_model();
    $url = attachment_url( $id );
    if ( ! $url ) return;
    $poster = get_the_post_thumbnail_url( get_queried_object_id(), 'large' );
    $labels = array( 'front' => 'جلو', 'rear' => 'پشت' );
    $label = 'نمای سه‌بعدی ' . get_the_title( get_queried_object_id() );
    $guide = product_guide( get_queried_object_id(), $id );
    $parts = array_values( array_filter( $guide['parts'] ?? array(), static function ( $part ) { return $part['visible']; } ) );
    if ( $parts ) {
        $labels = array_diff( $labels, array_column( $parts, 'title' ) );
    }
    ?>
    <div class="yh-product-model" data-name="<?php echo esc_attr( $label ); ?>" data-src="<?php echo esc_url( $url ); ?>" data-library="<?php echo esc_url( asset( 'model-viewer.min.js' ) ); ?>">
        <div class="yh-model-stage"><div class="yh-model-display">
            <?php if ( $poster ) : ?><img class="yh-model-poster" width="960" height="960" loading="lazy" decoding="async" fetchpriority="low" data-yh-poster="<?php echo esc_url( $poster ); ?>" alt="<?php echo esc_attr( $label ); ?>" hidden><?php endif; ?>
            <button type="button" class="yh-button yh-model-play">چرخاندن مدل</button>
        </div>
        <?php if ( $parts ) : ?>
        <aside class="yh-guide" aria-label="راهنمای قطعات محصول" data-module="<?php echo esc_url( add_query_arg( 'ver', VERSION, asset( 'microscope.js' ) ) ); ?>" data-parts="<?php echo esc_attr( wp_json_encode( $parts ) ); ?>" hidden>
            <h3>قطعات محصول</h3>
            <p class="yh-guide-help">یک قطعه را روی مدل یا از این فهرست انتخاب کنید.</p>
            <div class="yh-guide-options" role="group" aria-label="انتخاب قطعه"></div>
            <div class="yh-guide-info" aria-live="polite" aria-atomic="true"><h4></h4><p></p></div>
            <button type="button" class="yh-guide-reset" hidden>بازگشت به نمای کلی</button>
        </aside>
        <?php endif; ?></div>
        <p class="yh-model-status" role="status" hidden></p>
        <?php if ( $labels ) : ?><div class="yh-model-controls" hidden>
            <div role="group" aria-label="زاویهٔ دید"><?php foreach ( $labels as $key => $text ) : ?>
                <button type="button" data-view="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $text ); ?></button>
            <?php endforeach; ?></div>
        </div><?php endif; ?>
    </div>
    <?php
}
