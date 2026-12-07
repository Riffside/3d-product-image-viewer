<?php
namespace Riffside\ProductModels;
defined( 'ABSPATH' ) || exit;

const MANAGER_SLUG = 'yh-product-models';

add_action( 'admin_menu', function () {
    if ( ! can_upload_models() || ! function_exists( 'wc_get_product' ) ) return;
    add_menu_page( 'مدل‌های سه‌بعدی', 'مدل‌های سه‌بعدی', 'edit_products', MANAGER_SLUG, __NAMESPACE__ . '\\manager_page', 'dashicons-products', 57 );
} );

function model_revision( $id ) {
    return hash( 'sha256', serialize( array( get_post_meta( $id, MODEL_META, true ), get_post_meta( $id, GUIDE_META, true ) ) ) );
}

function manager_url( $args = array() ) {
    return add_query_arg( array_merge( array( 'page' => MANAGER_SLUG ), $args ), admin_url( 'admin.php' ) );
}

function managed_product( $id ) {
    if ( ! can_upload_models() || 'product' !== get_post_type( $id ) || in_array( get_post_status( $id ), array( 'trash', 'auto-draft' ), true ) || ! current_user_can( 'edit_post', $id ) ) {
        wp_die( 'دسترسی به مدیریت مدل این محصول امکان‌پذیر نیست.', '', array( 'response' => 403 ) );
    }
    $product = wc_get_product( $id );
    if ( ! $product ) wp_die( 'محصول پیدا نشد.', '', array( 'response' => 404 ) );
    return $product;
}

add_action( 'admin_post_yh_save_product_model', function () {
    $id = absint( $_POST['product_id'] ?? 0 );
    $product = managed_product( $id );
    check_admin_referer( 'yh_model_' . $id, 'yh_model_nonce' );
    if ( ! isset( $_POST['yh_model_attachment'], $_POST['yh_model_revision'] ) ) {
        wp_die( 'فرم ذخیرهٔ مدل کامل نیست.', '', array( 'response' => 400, 'back_link' => true ) );
    }
    $result = apply_model_changes( $product, wp_unslash( $_POST['yh_model_attachment'] ) );
    if ( is_wp_error( $result ) ) wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) );
    $product->save_meta_data();
    clean_post_cache( $id );
    do_action( 'litespeed_purge_post', $id );
    wp_safe_redirect( manager_url( array( 'product_id' => $id, 'saved' => '1' ) ), 303 );
    exit;
} );

function manager_page() {
    if ( ! can_upload_models() ) wp_die( 'دسترسی کافی ندارید.', '', array( 'response' => 403 ) );
    $id = absint( $_GET['product_id'] ?? 0 );
    $search = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
    ?>
    <div class="wrap yh-model-manager" lang="fa" dir="rtl">
        <h1>مدل‌های سه‌بعدی</h1>
        <?php if ( $id ) :
            $product = managed_product( $id ); ?>
            <p><a href="<?php echo esc_url( manager_url() ); ?>">بازگشت به فهرست مدل‌ها</a></p>
            <?php if ( isset( $_GET['saved'] ) && '1' === $_GET['saved'] ) : ?>
                <div class="notice notice-success inline" role="status"><p>تغییرات مدل این محصول ذخیره شد.</p></div>
            <?php endif; ?>
            <form id="yh-product-model-file" class="yh-manager-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <h2><bdi><?php echo esc_html( $product->get_name() ); ?></bdi></h2>
                <input type="hidden" name="action" value="yh_save_product_model">
                <input type="hidden" name="product_id" value="<?php echo esc_attr( $id ); ?>">
                <?php editor( get_post( $id ) ); ?>
                <?php submit_button( 'ذخیرهٔ تغییرات مدل' ); ?>
            </form>
        <?php else : ?>
            <form class="yh-manager-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
                <input type="hidden" name="page" value="<?php echo esc_attr( MANAGER_SLUG ); ?>">
                <label for="yh-model-query">جست‌وجوی محصول</label>
                <div>
                    <input type="search" id="yh-model-query" name="q" dir="auto" placeholder="نام محصول، کد کالا یا شناسه" value="<?php echo esc_attr( $search ); ?>">
                    <button class="button">جست‌وجو</button>
                    <?php if ( '' !== $search ) : ?><a href="<?php echo esc_url( manager_url() ); ?>">فهرست مدل‌ها</a><?php endif; ?>
                </div>
            </form>
            <?php manager_list( $search ); ?>
        <?php endif; ?>
    </div>
    <?php
}

function manager_list( $search ) {
    $page = max( 1, absint( $_GET['paged'] ?? 1 ) );
    $args = array(
        'post_type' => 'product', 'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future' ),
        'posts_per_page' => 20, 'paged' => $page, 'orderby' => array( 'title' => 'ASC', 'ID' => 'ASC' ),
        'update_post_term_cache' => false,
    );
    if ( ! current_user_can( 'edit_others_products' ) ) $args['author'] = get_current_user_id();
    if ( '' === $search ) {
        $args['meta_query'] = array( array( 'key' => MODEL_META, 'value' => 0, 'type' => 'NUMERIC', 'compare' => '>' ) );
    } else {
        $code = str_replace( array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ), range( 0, 9 ), $search );
        $match = ctype_digit( $code ) && 'product' === get_post_type( (int) $code ) ? (int) $code : wc_get_product_id_by_sku( $code );
        if ( $match && 'product_variation' === get_post_type( $match ) ) $match = wp_get_post_parent_id( $match );
        if ( $match ) {
            $args['p'] = $match;
        } else {
            $args['s'] = $search;
            $args['search_columns'] = array( 'post_title' );
        }
    }
    $query = new \WP_Query( $args );
    ?>
    <h2><?php echo '' === $search ? 'محصولات دارای مدل' : 'نتیجهٔ جست‌وجو'; ?></h2>
    <ul class="yh-manager-list">
        <?php $any = false;
        foreach ( $query->posts as $post ) :
            if ( ! current_user_can( 'edit_post', $post->ID ) ) continue;
            $model_id = (int) get_post_meta( $post->ID, MODEL_META, true );
            $model_url = attachment_url( $model_id );
            $parts = product_guide( $post->ID, $model_id )['parts'] ?? array();
            $any = true; ?>
            <li>
                <div><strong><bdi><?php echo esc_html( get_the_title( $post ) ); ?></bdi></strong>
                    <span><?php if ( $model_url ) : ?><bdi dir="ltr"><?php echo esc_html( wp_basename( wp_parse_url( $model_url, PHP_URL_PATH ) ) ); ?></bdi> · <?php echo esc_html( number_format_i18n( count( $parts ) ) ); ?> نقطه<?php else : ?>بدون مدل<?php endif; ?></span>
                </div>
                <a class="button" href="<?php echo esc_url( manager_url( array( 'product_id' => $post->ID ) ) ); ?>"><?php echo $model_url ? 'ویرایش مدل' : 'اتصال مدل'; ?><span class="screen-reader-text"> <?php echo esc_html( get_the_title( $post ) ); ?></span></a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ( ! $any ) : ?><p><?php echo '' === $search ? 'برای اتصال اولین مدل، محصول را در کادر بالا جست‌وجو کنید.' : 'محصولی پیدا نشد.'; ?></p><?php endif;
    if ( $query->max_num_pages > 1 ) : ?>
        <nav aria-label="صفحه‌های فهرست مدل‌ها"><?php
            echo wp_kses_post( paginate_links( array(
                'base' => str_replace( 'PAGE_NUM', '%#%', manager_url( array( 'q' => $search, 'paged' => 'PAGE_NUM' ) ) ),
                'format' => '', 'current' => $page, 'total' => $query->max_num_pages, 'prev_text' => 'قبلی', 'next_text' => 'بعدی',
            ) ) );
        ?></nav>
    <?php endif;
}
