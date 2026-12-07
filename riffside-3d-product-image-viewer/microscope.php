<?php
namespace Riffside\ProductModels;
defined( 'ABSPATH' ) || exit;

function guide_editor( $post, $model_id ) {
    $guide = product_guide( $post->ID, $model_id );
    ?>
    <hr>
    <div class="yh-guide-editor" data-saved-model="<?php echo esc_attr( $model_id ); ?>" data-src="<?php echo esc_url( attachment_url( $model_id ) ); ?>" data-library="<?php echo esc_url( asset( 'model-viewer.min.js' ) ); ?>" data-guide="<?php echo esc_attr( wp_json_encode( $guide ?: null ) ); ?>">
        <button type="button" class="button yh-mark-open">علامت‌گذاری روی مدل</button>
        <p class="yh-guide-summary" aria-live="polite"></p>
        <details>
            <summary>ورود راهنمای آماده</summary>
            <label>فایل راهنما (<bdi>JSON</bdi>) <input type="file" class="yh-guide-file" accept=".json,application/json" style="max-inline-size:100%"></label>
        </details>
        <input type="hidden" name="yh_guide_json" value="">
        <dialog class="yh-mark-dialog" aria-labelledby="yh-mark-title">
          <header><h2 id="yh-mark-title">علامت‌گذاری روی مدل</h2><button type="button" class="button yh-mark-close">بستن</button></header>
          <div class="yh-mark-layout">
            <div class="yh-mark-canvas"></div>
            <div class="yh-mark-fields">
              <label>انتخاب نقطه <select class="yh-mark-list"></select></label>
              <label>عنوان نقطه <input class="yh-part-title" list="yh-part-suggestions" autocomplete="off"></label>
              <datalist id="yh-part-suggestions"><?php foreach ( array( 'چشمی', 'مانیتور', 'پشت', 'جلو', 'اقلام همراه', 'پایه' ) as $title ) : ?><option value="<?php echo esc_attr( $title ); ?>"></option><?php endforeach; ?></datalist>
              <label>توضیح برای مشتری <textarea class="yh-part-text" rows="3"></textarea></label>
              <label><input type="checkbox" class="yh-part-visible" checked> نمایش این نقطه</label>
              <button type="button" class="button yh-mark-pick">انتخاب محل روی مدل</button>
              <p>مدل را بچرخانید و روی قطعه بزنید. کادر نهایی را با چرخ موس یا دو انگشت تنظیم کنید.</p>
              <button type="button" class="button button-primary yh-mark-save">ثبت نقطه و نمای فعلی</button>
              <button type="button" class="button-link-delete yh-mark-delete">حذف نقطه</button>
              <p class="yh-mark-status" role="status"></p>
            </div>
          </div>
        </dialog>
    </div>
    <?php
}

function valid_triplet( $v ) {
    if ( ! is_array( $v ) || array_keys( $v ) !== array( 0, 1, 2 ) ) return false;
    foreach ( $v as $n ) if ( ! is_numeric( $n ) || ! is_finite( (float) $n ) ) return false;
    return true;
}

function parse_guide( $json, $manual_id = 0 ) {
    $input = json_decode( $json, true );
    $manual = $manual_id && $manual_id === ( $input['manualModel'] ?? null );
    $hash = $input['modelSha256'] ?? '';
    if ( ! in_array( $input['type'] ?? '', array( 'product', 'microscope' ), true ) || ( $input['version'] ?? null ) !== 1 ||
        ! is_string( $hash ) || ( ! ( $manual && '' === $hash ) && ! preg_match( '/^[a-f0-9]{64}$/D', $hash ) ) ||
        ! is_array( $input['parts'] ?? null ) || ( ! $manual && empty( $input['parts'] ) ) ) return false;
    $parts = array();
    foreach ( $input['parts'] as $p ) {
        if ( ! is_array( $p ) || ! is_string( $p['id'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $p['id'] ) || isset( $parts[ $p['id'] ] ) ||
            ! valid_triplet( $p['position'] ?? null ) || ! valid_triplet( $p['normal'] ?? null ) || ! valid_triplet( $p['orbit'] ?? null ) ||
            ( isset( $p['target'] ) && ! valid_triplet( $p['target'] ) ) ||
            ( isset( $p['fov'] ) && ( ! is_numeric( $p['fov'] ) || ! is_finite( (float) $p['fov'] ) || $p['fov'] < 12 || $p['fov'] > 54 ) ) ||
            ! array_filter( array_map( 'floatval', $p['normal'] ) ) || $p['orbit'][1] < 0 || $p['orbit'][1] > 180 || $p['orbit'][2] <= 0 ||
            ! is_numeric( $p['radius'] ?? null ) || ! is_finite( (float) $p['radius'] ) || $p['radius'] <= 0 ||
            ! is_string( $p['title'] ?? null ) || ! is_string( $p['text'] ?? null ) || ( isset( $p['visible'] ) && ! is_bool( $p['visible'] ) ) ) return false;
        $title = sanitize_text_field( $p['title'] );
        $text = sanitize_textarea_field( $p['text'] );
        if ( '' === $title || '' === $text ) return false;
        $parts[ $p['id'] ] = array(
            'id' => $p['id'], 'title' => $title, 'text' => $text, 'visible' => $p['visible'] ?? true,
            'position' => array_map( 'floatval', $p['position'] ), 'normal' => array_map( 'floatval', $p['normal'] ),
            'orbit' => array_map( 'floatval', $p['orbit'] ), 'radius' => (float) $p['radius'],
            'target' => array_map( 'floatval', $p['target'] ?? $p['position'] ), 'fov' => (float) ( $p['fov'] ?? 30 ),
        );
    }
    return array( 'type' => $input['type'], 'version' => 1, 'modelSha256' => $hash, 'parts' => array_values( $parts ) );
}

function save_guide( $product, $model_id ) {
    if ( ! $model_id || ! isset( $_POST['yh_guide_json'] ) || '' === $_POST['yh_guide_json'] ) return;
    $raw = wp_unslash( $_POST['yh_guide_json'] );
    $guide = is_string( $raw ) ? parse_guide( $raw, $model_id ) : false;
    if ( ! $guide ) {
        return new \WP_Error( 'invalid_guide', 'راهنمای قطعات ذخیره نشد. قالب فایل و عنوان و توضیح هر قطعه را بررسی کنید.' );
    }
    $path = get_attached_file( $model_id );
    $hash = $path && is_readable( $path ) ? hash_file( 'sha256', $path ) : false;
    if ( ! $hash || ( $guide['modelSha256'] && $hash !== $guide['modelSha256'] ) ) {
        return new \WP_Error( 'wrong_model', 'راهنما به این فایل سه‌بعدی تعلق ندارد. فایل راهنمای همان مدل را انتخاب کنید.' );
    }
    if ( ! $guide['parts'] ) {
        $product->delete_meta_data( GUIDE_META );
        return;
    }
    $guide['modelSha256'] = $hash;
    $guide['attachment'] = $model_id;
    $product->update_meta_data( GUIDE_META, $guide );
}
