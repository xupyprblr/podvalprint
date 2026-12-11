<?php
/**
 * Корзина по макету design/screens/Cart.html (компоненты pp-).
 *
 * Действия (количество, удаление, промокод, очистка) обрабатываются в functions.php,
 * кнопки находит assets/js/checkout.js по классам podval-cart__*. Тексты — inc/copy-data.php, 'cart'.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( function_exists( 'WC' ) && WC()->cart ) {
	WC()->cart->calculate_totals();
}

$c          = (array) podval_copy( 'cart' );
$cart       = WC()->cart;
$cart_items = $cart ? $cart->get_cart() : array();
$is_empty   = empty( $cart_items );
$count      = $cart ? (int) $cart->get_cart_contents_count() : 0;

/** «1 вещь», «2 вещи», «5 вещей». */
$podval_cart_plural = static function ( int $n, array $forms ): string {
	$forms = array_values( $forms ) + array( '', '', '' );
	$m10   = $n % 10;
	$m100  = $n % 100;
	if ( 1 === $m10 && 11 !== $m100 ) {
		return $n . ' ' . $forms[0];
	}
	if ( $m10 >= 2 && $m10 <= 4 && ( $m100 < 10 || $m100 >= 20 ) ) {
		return $n . ' ' . $forms[1];
	}
	return $n . ' ' . $forms[2];
};

// Ссылка на «свой принт»: категория custom-design, если есть.
$own_url  = '';
$own_term = get_term_by( 'slug', 'custom-design', 'product_cat' );
if ( $own_term && ! is_wp_error( $own_term ) ) {
	$own_link = get_term_link( $own_term );
	$own_url  = is_wp_error( $own_link ) ? '' : $own_link;
}

// Есть ли в корзине свой макет или шаблон: тогда показываем «Проверка макета».
$has_design = false;
$has_tpl    = false;
foreach ( $cart_items as $ci ) {
	if ( ! empty( $ci['podval_tpl'] ) ) {
		$has_tpl    = true;
		$has_design = true;
	}
	if ( ! empty( $ci['podval_artwork'] ) ) {
		$has_design = true;
	}
}
?>

<div class="podval-cart pp-cartpage">
	<div class="pp-wrap">
		<nav aria-label="<?php esc_attr_e( 'Хлебные крошки', 'podval-print' ); ?>">
			<ol class="pp-crumbs">
				<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( $c['home'] ?? '' ); ?></a></li>
				<li><span aria-current="page"><?php echo esc_html( $c['title'] ?? '' ); ?></span></li>
			</ol>
		</nav>

		<div class="pp-cartpage__head">
			<h1 class="pp-h pp-h--1"><?php echo esc_html( $c['title'] ?? '' ); ?></h1>
			<?php if ( ! $is_empty ) : ?>
				<span class="pp-lead pp-muted"><?php echo esc_html( $podval_cart_plural( $count, (array) ( $c['count'] ?? array() ) ) ); ?></span>
			<?php endif; ?>
		</div>

<?php if ( $is_empty ) : ?>

		<div class="pp-cartpage__empty">
			<span class="pp-cartpage__empty-icon"><?php echo podval_pp_icon( 'cart', 'l' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
			<h2 class="pp-h pp-h--3"><?php echo esc_html( $c['empty'] ?? '' ); ?></h2>
			<p class="pp-muted"><?php echo esc_html( $c['empty_text'] ?? '' ); ?></p>
			<div class="pp-cartpage__empty-actions">
				<a class="pp-btn pp-btn--accent" href="<?php echo esc_url( podval_get_catalog_url() ); ?>"><?php echo esc_html( $c['empty_shop'] ?? '' ); ?><?php echo podval_pp_icon( 'arrow-right' ); // phpcs:ignore ?></a>
				<?php if ( $own_url ) : ?>
					<a class="pp-btn pp-btn--secondary" href="<?php echo esc_url( $own_url ); ?>"><?php echo esc_html( $c['empty_own'] ?? '' ); ?></a>
				<?php endif; ?>
			</div>
		</div>

<?php else : ?>

		<div class="pp-cartpage__layout">

			<div class="pp-cartpage__items">
			<?php
			foreach ( $cart_items as $cart_item_key => $cart_item ) :
				$product      = $cart_item['data'];
				$variation_id = $cart_item['variation_id'];
				$quantity     = (int) $cart_item['quantity'];
				if ( ! $product || ! $product->exists() || 0 === $quantity ) {
					continue;
				}

				// Набор: позиция podval_bundle с _bundle_meta.
				$bm = ! empty( $cart_item['_bundle_meta'] ) && is_array( $cart_item['_bundle_meta'] ) ? $cart_item['_bundle_meta'] : null;

				if ( $bm ) {
					$thumb_id  = (int) ( $bm['thumbnail_id'] ?? 0 );
					$thumbnail = $thumb_id
						? wp_get_attachment_image( $thumb_id, 'woocommerce_thumbnail', false, array( 'alt' => esc_attr( $bm['bundle_name'] ) ) )
						: $product->get_image( 'woocommerce_thumbnail' );
					if ( ! $thumbnail && ! empty( $bm['shirts'][0]['image'] ) ) {
						$thumbnail = '<img src="' . esc_url( $bm['shirts'][0]['image'] ) . '" alt="' . esc_attr( $bm['bundle_name'] ) . '">';
					}
					$product_name = 'Набор: ' . $bm['bundle_name'];
					$permalink    = ! empty( $bm['bundle_url'] ) ? $bm['bundle_url'] : '';
					$line_total   = wc_price( (float) $bm['total_price'] );
					$unit_price   = '';
					$meta_parts   = array();
				} else {
					$thumbnail = $product->get_image( 'woocommerce_thumbnail' );
					// Собранный в конструкторе макет вместо фото товара: по нему видно, что именно собрано.
					$preview_id = (int) ( $cart_item['podval_tpl']['preview_id'] ?? ( $cart_item['podval_ctor']['preview_id'] ?? 0 ) );
					if ( $preview_id ) {
						$tpl_thumb = wp_get_attachment_image( $preview_id, 'woocommerce_thumbnail', false, array( 'alt' => esc_attr( $product->get_name() ) ) );
						if ( $tpl_thumb ) {
							$thumbnail = $tpl_thumb;
						}
					}
					$product_name = $product->get_name();
					$permalink    = $product->get_permalink( $cart_item );
					$line_total   = wc_price( (float) $product->get_price() * $quantity );
					$unit_price   = wc_price( (float) $product->get_price() );

					// Атрибуты вариации: «Размер L · Чёрный».
					$meta_parts = array();
					if ( $variation_id && ! empty( $cart_item['variation'] ) ) {
						foreach ( $cart_item['variation'] as $attr_key => $attr_val ) {
							if ( '' === $attr_val ) {
								continue;
							}
							$tax = str_replace( 'attribute_', '', $attr_key );
							if ( taxonomy_exists( $tax ) ) {
								$term = get_term_by( 'slug', $attr_val, $tax );
								if ( $term && ! is_wp_error( $term ) ) {
									$attr_val = $term->name;
								}
							}
							$label        = wc_attribute_label( $tax, $product );
							$meta_parts[] = $label ? $label . ' ' . $attr_val : $attr_val;
						}
					}
					// Название вариации WooCommerce дописывает «- L»: атрибут уже в строке под названием.
					if ( $variation_id && $product->get_parent_id() ) {
						$parent = wc_get_product( $product->get_parent_id() );
						if ( $parent ) {
							$product_name = $parent->get_name();
						}
					}
				}

				$aw = ! $bm && ! empty( $cart_item['podval_artwork'] ) ? $cart_item['podval_artwork'] : null;
				?>
				<article class="podval-cart__item pp-cartpage__item<?php echo $bm ? ' podval-cart__item--bundle' : ''; ?>" data-key="<?php echo esc_attr( $cart_item_key ); ?>"<?php echo $bm ? ' data-bundle="1"' : ''; ?>>

					<a class="pp-cartpage__img" href="<?php echo esc_url( $permalink ); ?>" tabindex="-1" aria-hidden="true"><?php echo $thumbnail; // phpcs:ignore ?></a>

					<div class="pp-cartpage__info">
						<div>
							<h2 class="pp-cartpage__name"><a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $product_name ); ?></a></h2>
							<?php if ( $meta_parts ) : ?>
								<p class="pp-small pp-cartpage__meta"><?php echo esc_html( implode( ' · ', $meta_parts ) ); ?></p>
							<?php endif; ?>
						</div>

						<?php if ( $bm ) : ?>
							<div class="podval-cart__bundle-meta">
								<?php if ( ! empty( $bm['discount_percent'] ) ) : ?>
									<span class="pp-badge pp-badge--new">−<?php echo (int) $bm['discount_percent']; ?>%</span>
								<?php endif; ?>
								<?php if ( ! empty( $bm['saved'] ) && (float) $bm['saved'] > 0 ) : ?>
									<span class="pp-small">экономия <?php echo wc_price( (float) $bm['saved'] ); // phpcs:ignore ?></span>
								<?php endif; ?>
							</div>
							<?php if ( ! empty( $bm['shirts'] ) ) : ?>
								<details class="podval-cart__bundle-comp" open>
									<summary class="podval-cart__bundle-comp-sum"><?php echo (int) count( $bm['shirts'] ); ?> футболки в наборе</summary>
									<ol class="podval-cart__bundle-comp-list">
										<?php
										foreach ( $bm['shirts'] as $sh ) :
											$parts = array_filter( array( $sh['color'] ?? '', $sh['size'] ?? '', $sh['type'] ?? '' ) );
											?>
											<li><span class="podval-cart__bundle-comp-name"><?php echo esc_html( $sh['name'] ); ?></span><?php if ( $parts ) : ?> <span class="pp-small"><?php echo esc_html( implode( ' · ', $parts ) ); ?></span><?php endif; ?></li>
										<?php endforeach; ?>
									</ol>
								</details>
							<?php endif; ?>
						<?php endif; ?>

						<?php
						if ( $aw ) :
							$file_count = ! empty( $aw['files'] ) ? count( $aw['files'] ) : 0;
							$pc_extra   = 0;
							$pc_place   = 0;
							foreach ( (array) ( $aw['extra_files'] ?? array() ) as $pc_fid ) {
								if ( '1' === get_post_meta( (int) $pc_fid, '_podval_placement', true ) ) {
									$pc_place++;
								} else {
									$pc_extra++;
								}
							}
							?>
							<div class="podval-cart__artwork-badge-row">
								<?php
								if ( $file_count > 0 ) :
									$slot_labels = array( 'front' => 'перед', 'back' => 'спина', 'sleeve' => 'рукав' );
									$slot_names  = array();
									foreach ( array_keys( $aw['files'] ) as $slot ) {
										$slot_names[] = $slot_labels[ $slot ] ?? $slot;
									}
									$word = 1 === $file_count ? 'принт' : ( $file_count < 5 ? 'принта' : 'принтов' );
									?>
									<span class="podval-cart__artwork-badge"><?php echo podval_pp_icon( 'image', 's' ); // phpcs:ignore ?><?php echo esc_html( 'Прикреплено ' . $file_count . ' ' . $word . ' (' . implode( ', ', $slot_names ) . ')' ); ?></span>
								<?php elseif ( ! empty( $aw['skipped'] ) ) : ?>
									<span class="podval-cart__artwork-badge podval-cart__artwork-badge--pending"><?php echo podval_pp_icon( 'clock', 's' ); // phpcs:ignore ?>Файл будет отправлен позже</span>
								<?php endif; ?>
								<?php if ( ! empty( $aw['comment'] ) ) : ?>
									<span class="podval-cart__artwork-badge podval-cart__artwork-badge--comment" title="<?php echo esc_attr( $aw['comment'] ); ?>"><?php echo podval_pp_icon( 'text', 's' ); // phpcs:ignore ?>Комментарий к печати</span>
								<?php endif; ?>
								<?php if ( $pc_place > 0 ) : ?>
									<span class="podval-cart__artwork-badge podval-cart__artwork-badge--placement"><?php echo podval_pp_icon( 'center', 's' ); // phpcs:ignore ?>Расположение задано</span>
								<?php endif; ?>
								<?php
								if ( $pc_extra > 0 ) :
									$pc_w = 1 === $pc_extra ? 'доп. файл' : ( $pc_extra < 5 ? 'доп. файла' : 'доп. файлов' );
									?>
									<span class="podval-cart__artwork-badge podval-cart__artwork-badge--extra"><?php echo podval_pp_icon( 'layers', 's' ); // phpcs:ignore ?><?php echo esc_html( $pc_extra . ' ' . $pc_w ); ?></span>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<div class="pp-cartpage__controls">
							<?php if ( $bm ) : ?>
								<span class="pp-small"><?php echo esc_html( $c['set'] ?? '' ); ?></span>
							<?php else : ?>
								<div class="pp-stepper podval-cart__qty" data-key="<?php echo esc_attr( $cart_item_key ); ?>">
									<button type="button" class="podval-cart__qty-minus" aria-label="<?php esc_attr_e( 'Меньше', 'podval-print' ); ?>"><?php echo podval_pp_icon( 'minus', 's' ); // phpcs:ignore ?></button>
									<output class="podval-cart__qty-num"><?php echo (int) $quantity; ?></output>
									<button type="button" class="podval-cart__qty-plus" aria-label="<?php esc_attr_e( 'Больше', 'podval-print' ); ?>"><?php echo podval_pp_icon( 'plus', 's' ); // phpcs:ignore ?></button>
								</div>
								<?php if ( $aw ) : ?>
									<a class="pp-btn pp-btn--text pp-btn--s" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo podval_pp_icon( 'plus', 's' ); // phpcs:ignore ?><?php echo esc_html( $c['add_more'] ?? '' ); ?></a>
								<?php endif; ?>
							<?php endif; ?>
							<button type="button" class="pp-btn pp-btn--text pp-btn--s pp-cartpage__remove podval-cart__remove" data-key="<?php echo esc_attr( $cart_item_key ); ?>"><?php echo esc_html( $c['remove'] ?? '' ); ?></button>
						</div>
					</div>

					<div class="pp-cartpage__price">
						<span class="pp-price pp-price--s podval-cart__item-total"><?php echo $line_total; // phpcs:ignore ?></span>
						<?php if ( $unit_price ) : ?>
							<span class="pp-small podval-cart__item-unit"<?php echo $quantity < 2 ? ' hidden' : ''; ?>><?php echo $unit_price; // phpcs:ignore ?> / шт.</span>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
			</div>

			<aside class="pp-cartpage__summary" aria-label="<?php echo esc_attr( $c['summary'] ?? '' ); ?>">
				<h2 class="pp-h pp-h--3"><?php echo esc_html( $c['summary'] ?? '' ); ?></h2>
				<dl class="pp-breakdown">
					<div><dt><?php echo esc_html( ( $c['items'] ?? '' ) . ' · ' . $count . ' шт.' ); ?></dt><dd><?php echo $cart->get_cart_subtotal(); // phpcs:ignore ?></dd></div>
					<?php foreach ( $cart->get_coupons() as $code => $coupon ) : ?>
						<div><dt><?php echo esc_html( ( $c['coupon'] ?? '' ) . ' ' . strtoupper( (string) $code ) ); ?></dt><dd>−<?php echo wc_price( (float) $cart->get_coupon_discount_amount( $code, $cart->display_cart_ex_tax ) ); // phpcs:ignore ?></dd></div>
					<?php endforeach; ?>
					<?php if ( $has_design ) : ?>
						<div><dt><?php echo esc_html( $c['check'] ?? '' ); ?></dt><dd><?php echo esc_html( $c['check_val'] ?? '' ); ?></dd></div>
					<?php endif; ?>
					<div><dt><?php echo esc_html( $c['delivery'] ?? '' ); ?></dt><dd class="pp-cartpage__soft"><?php echo esc_html( $c['delivery_val'] ?? '' ); ?></dd></div>
					<div class="is-total"><dt><?php echo esc_html( $c['total'] ?? '' ); ?></dt><dd><span class="pp-price podval-cart__summary-price"><?php echo $cart->get_cart_total(); // phpcs:ignore ?></span></dd></div>
				</dl>

				<?php if ( wc_coupons_enabled() ) : ?>
					<div class="pp-field">
						<label class="pp-field__label" for="podval-coupon-code"><?php echo esc_html( $c['promo_label'] ?? '' ); ?></label>
						<div class="pp-cartpage__promo">
							<input class="pp-input" type="text" id="podval-coupon-code" placeholder="<?php echo esc_attr( $c['promo_ph'] ?? '' ); ?>" autocomplete="off">
							<button type="button" id="podval-coupon-apply" class="pp-btn pp-btn--secondary"><?php echo esc_html( $c['promo_btn'] ?? '' ); ?></button>
						</div>
					</div>
				<?php endif; ?>

				<a class="pp-btn pp-btn--accent pp-btn--l pp-btn--block" href="<?php echo esc_url( wc_get_checkout_url() ); ?>"><?php echo esc_html( $c['checkout'] ?? '' ); ?><?php echo podval_pp_icon( 'arrow-right', 'l' ); // phpcs:ignore ?></a>
				<span class="pp-small pp-cartpage__steps"><?php echo esc_html( $c['steps'] ?? '' ); ?></span>

				<?php if ( $has_tpl && $own_url ) : ?>
					<a class="pp-btn pp-btn--secondary pp-btn--block" href="<?php echo esc_url( $own_url ); ?>"><?php echo esc_html( $c['more_tpl'] ?? '' ); ?></a>
				<?php endif; ?>

				<?php if ( ! empty( $c['perks'] ) ) : ?>
					<ul class="pp-cartpage__perks">
						<?php foreach ( (array) $c['perks'] as $perk ) : ?>
							<li><?php echo podval_pp_icon( (string) ( $perk['icon'] ?? 'check' ) ); // phpcs:ignore ?><?php echo esc_html( $perk['text'] ?? '' ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<button type="button" id="podval-cart-clear" class="pp-btn pp-btn--text pp-btn--s pp-cartpage__clear"><?php echo esc_html( $c['clear'] ?? '' ); ?></button>
			</aside>

		</div>

<?php endif; ?>

	</div>
</div>

<?php
get_footer();
