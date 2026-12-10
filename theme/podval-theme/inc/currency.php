<?php
/**
 * Podval Print — Currency Switcher (BYN / RUB)
 *
 * - Курс, шаг округления и включение — «Подвальный Принт → Цены» (inc/price-center.php),
 *   хранятся в theme_mod podval_currency_enabled / _rate / _round_step
 * - PHP helpers for raw price data attributes
 * - JS-based conversion (cache-safe — no server-side switching)
 *
 *
 */
defined( 'ABSPATH' ) || exit;

/* ══════════════════════════════════════════
   FILTER: добавляем data-price-byn к wc_price() output
   ══════════════════════════════════════════ */
add_filter( 'wc_price', function( $return, $price, $args ) {
    if ( ! get_theme_mod( 'podval_currency_enabled', true ) ) {
        return $return;
    }
    // Добавляем data-атрибут с сырой ценой в BYN для JS-конвертации
    $raw = floatval( $price );
    $return = str_replace(
        '<span class="woocommerce-Price-amount amount"',
        '<span class="woocommerce-Price-amount amount" data-price-byn="' . esc_attr( $raw ) . '"',
        $return
    );
    return $return;
}, 10, 3 );


/* ══════════════════════════════════════════
   FILTER: Cart total — add data attribute
   ══════════════════════════════════════════ */
add_filter( 'woocommerce_cart_totals_order_total_html', function( $value ) {
    if ( ! get_theme_mod( 'podval_currency_enabled', true ) ) {
        return $value;
    }
    $total = WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0;
    return '<span data-price-byn="' . esc_attr( $total ) . '">' . $value . '</span>';
} );


/* ══════════════════════════════════════════
   ENQUEUE: currency.js + config
   ══════════════════════════════════════════ */
add_action( 'wp_enqueue_scripts', function() {
    if ( ! get_theme_mod( 'podval_currency_enabled', true ) ) {
        return;
    }

    wp_enqueue_script(
        'podval-currency',
        function_exists( 'podval_js_file' )
            ? podval_js_file( 'currency.js' )
            : get_template_directory_uri() . '/assets/js/currency.js',
        [],
        wp_get_theme()->get( 'Version' ) ?: '2.0.26',
        true
    );

    wp_localize_script( 'podval-currency', 'PodvalCurrency', [
        'rate'      => (float) get_theme_mod( 'podval_currency_rate', 28.8 ),
        'roundStep' => (int) get_theme_mod( 'podval_currency_round_step', 50 ),
        'symbol'    => '₽',
        'bynSymbol' => 'Br',
    ] );
}, 20 );
