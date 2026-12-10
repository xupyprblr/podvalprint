<?php
/**
 * Раздел Deadlock — лендинг по design/screens/Deadlock.html (и DeadlockMobile.html).
 *
 * Тёмная тема включается настройкой раздела theme = dark (inc/design.php).
 * Тексты — inc/copy-data.php → catalog → cats → deadlock → page.
 * Коллекция — товары категории; товары с меткой мерча (page.merch.tag) выводятся в блоке канала.
 * Карточка кладёт товар в корзину сразу с выбранным размером: обычная форма WooCommerce
 * без JS — радиокнопка размера передаёт variation_id, атрибуты WooCommerce берёт из вариации.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

$cfg  = podval_pp_catalog();
$term = $cfg['term'];
$page = (array) ( $cfg['page'] ?? array() );
$hero = (array) ( $page['hero'] ?? array() );
$col  = (array) ( $page['collection'] ?? array() );
$mer  = (array) ( $page['merch'] ?? array() );
$how  = (array) ( $page['how'] ?? array() );
$self = $term ? get_term_link( $term ) : '';
$self = is_string( $self ) ? $self : '';

// Товары раздела: коллекция и мерч канала.
$products = $term ? wc_get_products( array(
	'status'     => 'publish',
	'limit'      => 60,
	'category'   => array( $term->slug ),
	'orderby'    => 'menu_order',
	'order'      => 'ASC',
	'visibility' => 'catalog',
) ) : array();
$chan_tag  = (string) ( $mer['tag'] ?? '' );
$collection = array();
$chan_items      = array();
foreach ( $products as $p ) {
	if ( '' !== $chan_tag && has_term( $chan_tag, 'product_tag', $p->get_id() ) ) {
		$chan_items[] = $p;
	} else {
		$collection[] = $p;
	}
}

/** 1 модель, 3 модели, 5 моделей. */
if ( ! function_exists( 'podval_dl_plural' ) ) {
	function podval_dl_plural( int $n ): string {
		$m10  = $n % 10;
		$m100 = $n % 100;
		if ( 1 === $m10 && 11 !== $m100 ) {
			return __( 'модель', 'podval-print' );
		}
		return ( $m10 >= 2 && $m10 <= 4 && ( $m100 < 12 || $m100 > 14 ) ) ? __( 'модели', 'podval-print' ) : __( 'моделей', 'podval-print' );
	}
}

/** Фото товара: n-е из главного и галереи. */
$podval_dl_img = static function ( $product, int $n, string $size, array $attr = array() ): string {
	if ( ! $product ) {
		return '';
	}
	$ids = array_values( array_filter( array_merge( array( (int) $product->get_image_id() ), array_map( 'intval', $product->get_gallery_image_ids() ) ) ) );
	$id  = $ids[ $n ] ?? ( $ids[0] ?? 0 );
	return $id ? wp_get_attachment_image( $id, $size, false, $attr + array( 'loading' => 'lazy', 'decoding' => 'async' ) ) : '';
};

/**
 * Карточка DeadlockCard: фото в рамке, наклейки, размеры, цена и «В корзину».
 *
 * @param WC_Product $product Товар.
 * @param bool       $compact Карточка мерча: без размеров, кнопка ведёт в товар.
 */
$podval_dl_card = static function ( $product, bool $compact ) use ( $col, $mer, $self, $podval_dl_img ): string {
	$url   = $product->get_permalink();
	$price = $product->is_type( 'variable' ) ? $product->get_variation_price( 'min', true ) : $product->get_price();
	$days  = (int) ( $col['days'] ?? 30 );
	$made  = $product->get_date_created();
	$fresh = $made && ( time() - $made->getTimestamp() ) < $days * DAY_IN_SECONDS;

	// Размеры и остаток — из вариаций: размер => ID вариации (0 — нет в наличии).
	$sizes = array();
	$left  = null;
	if ( ! $compact && $product->is_type( 'variable' ) ) {
		$attrs = $product->get_variation_attributes();
		if ( 1 === count( $attrs ) ) {
			$name = (string) array_key_first( $attrs );
			foreach ( (array) $attrs[ $name ] as $v ) {
				$sizes[ (string) $v ] = 0;
			}
			foreach ( $product->get_available_variations( 'objects' ) as $var ) {
				$val = (string) ( $var->get_attributes()[ sanitize_title( $name ) ] ?? '' );
				if ( isset( $sizes[ $val ] ) && $var->is_in_stock() && $var->is_purchasable() ) {
					$sizes[ $val ] = $var->get_id();
				}
				if ( $var->managing_stock() ) {
					$left = (int) $left + max( 0, (int) $var->get_stock_quantity() );
				}
			}
		}
	}

	$meta = (string) ( $col['meta'] ?? '' );
	if ( null !== $left && ! empty( $col['left'] ) ) {
		$meta .= ( '' !== $meta ? ' · ' : '' ) . sprintf( (string) $col['left'], $left );
	}

	$out  = '<article class="pp-card pp-card--deco pp-dl-card">';
	$out .= '<a class="pp-card__media pp-tex-night" href="' . esc_url( $url ) . '" tabindex="-1" aria-hidden="true">';
	if ( $fresh && ! empty( $col['new'] ) ) {
		$out .= '<span class="pp-card__badges"><span class="pp-badge pp-badge--new">' . esc_html( $col['new'] ) . '</span></span>';
	}
	$out .= $podval_dl_img( $product, 0, 'woocommerce_single', array( 'alt' => $product->get_name() ) );
	$out .= '</a><div class="pp-card__body">';
	$out .= '<h3 class="pp-card__title"><a href="' . esc_url( $url ) . '">' . esc_html( $product->get_name() ) . '</a></h3>';
	if ( '' !== $meta ) {
		$out .= '<p class="pp-card__meta">' . esc_html( $meta ) . '</p>';
	}

	if ( $sizes && $product->is_purchasable() ) {
		$any   = (bool) array_filter( $sizes );
		$out  .= '<form class="pp-dl-card__form" method="post" action="' . esc_url( ( $self ?: $url ) . '#collection' ) . '">';
		$out  .= '<input type="hidden" name="add-to-cart" value="' . (int) $product->get_id() . '"><input type="hidden" name="quantity" value="1">';
		$out  .= '<div class="pp-dl-sizes" role="radiogroup" aria-label="' . esc_attr( $col['size'] ?? '' ) . '">';
		foreach ( $sizes as $val => $var_id ) {
			$out .= '<label class="pp-chip pp-dl-size' . ( $var_id ? '' : ' is-off' ) . '"><input type="radio" name="variation_id" value="' . (int) $var_id . '" required' . ( $var_id ? '' : ' disabled' ) . ( $var_id && 'M' === (string) $val ? ' checked' : '' ) . '>' . esc_html( $val ) . '</label>';
		}
		$out .= '</div><div class="pp-card__foot">' . podval_pp_price_html( is_numeric( $price ) ? (float) $price : null, '', 's' );
		$out .= '<button type="submit" class="pp-btn pp-btn--accent pp-btn--s"' . ( $any ? '' : ' disabled' ) . '>' . podval_pp_icon( 'cart', 's' ) . esc_html( $col['add'] ?? '' ) . '</button></div></form>';
	} else {
		$out .= '<div class="pp-card__foot">' . podval_pp_price_html( is_numeric( $price ) ? (float) $price : null, $product->is_type( 'variable' ) ? __( 'от', 'podval-print' ) : '', 's' );
		$out .= '<a class="pp-btn pp-btn--secondary pp-btn--s" href="' . esc_url( $url ) . '">' . esc_html( $compact ? ( $mer['pick'] ?? '' ) : ( $col['more'] ?? '' ) ) . '</a></div>';
	}
	return $out . '</div></article>';
};

get_header();
?>

<div class="pp-dl pp-grain">
	<div class="pp-wrap" style="padding-top:16px">
		<nav aria-label="<?php esc_attr_e( 'Хлебные крошки', 'podval-print' ); ?>">
			<ol class="pp-crumbs">
				<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( $cfg['home'] ?? '' ); ?></a></li>
				<li><span aria-current="page"><?php echo esc_html( $cfg['title'] ?? '' ); ?></span></li>
			</ol>
		</nav>
	</div>

	<?php /* ---------- Первый экран ---------- */ ?>
	<section class="pp-wrap pp-dl-hero">
		<div class="pp-dl-hero__text">
			<?php if ( ! empty( $hero['kicker'] ) ) : ?><span class="pp-label pp-muted"><?php echo esc_html( $hero['kicker'] ); ?></span><?php endif; ?>
			<h1 class="pp-h pp-h--display pp-dl-hero__title"><?php echo wp_kses( (string) ( $hero['title'] ?? $cfg['title'] ?? '' ), array( 'span' => array( 'class' => true ) ) ); ?></h1>
			<?php if ( ! empty( $hero['lead'] ) ) : ?><p class="pp-lead pp-muted"><?php echo esc_html( $hero['lead'] ); ?></p><?php endif; ?>
			<div class="pp-dl-hero__actions">
				<?php if ( ! empty( $hero['primary'] ) && $collection ) : ?>
					<a class="pp-btn pp-btn--accent pp-btn--l" href="#collection"><?php echo esc_html( $hero['primary'] ); ?><?php echo podval_pp_icon( 'arrow-right' ); // phpcs:ignore ?></a>
				<?php endif; ?>
				<?php if ( ! empty( $hero['secondary'] ) ) : ?><a class="pp-btn pp-btn--secondary pp-btn--l" href="#kanal"><?php echo esc_html( $hero['secondary'] ); ?></a><?php endif; ?>
			</div>
			<?php if ( ! empty( $hero['route'] ) ) : ?>
				<ol class="pp-dl-route">
					<?php foreach ( array_values( (array) $hero['route'] ) as $i => $stop ) : ?>
						<?php if ( $i > 0 ) : ?><li aria-hidden="true" class="pp-route"></li><?php endif; ?>
						<li class="pp-dl-route__stop"><span class="pp-marker"><?php echo (int) $i + 1; ?></span><span class="pp-small"><?php echo esc_html( $stop ); ?></span></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</div>
		<div class="pp-dl-hero__collage">
			<?php
			$f1 = $podval_dl_img( $collection[0] ?? null, 1, 'woocommerce_single', array( 'alt' => isset( $collection[0] ) ? $collection[0]->get_name() : '', 'loading' => 'eager', 'fetchpriority' => 'high' ) );
			$f2 = $podval_dl_img( $collection[1] ?? ( $collection[0] ?? null ), 0, 'woocommerce_single', array( 'alt' => isset( $collection[1] ) ? $collection[1]->get_name() : '' ) );
			?>
			<div class="pp-frame pp-frame--tilt pp-tex-night pp-dl-hero__f1"><?php echo $f1; // phpcs:ignore ?></div>
			<div class="pp-frame pp-tex-night pp-dl-hero__f2"><?php echo $f2; // phpcs:ignore ?></div>
			<?php $stk = array_values( (array) ( $hero['stickers'] ?? array() ) ); ?>
			<?php if ( ! empty( $stk[0] ) ) : ?><span class="pp-sticker pp-dl-hero__s1"><?php echo esc_html( $stk[0] ); ?></span><?php endif; ?>
			<?php if ( ! empty( $stk[1] ) ) : ?><span class="pp-sticker pp-sticker--paper pp-dl-hero__s2"><?php echo esc_html( $stk[1] ); ?></span><?php endif; ?>
			<?php if ( ! empty( $hero['note']['text'] ) ) : ?>
				<div class="pp-note pp-dl-hero__note"><b><?php echo esc_html( $hero['note']['title'] ?? '' ); ?></b><?php echo esc_html( $hero['note']['text'] ); ?></div>
			<?php endif; ?>
		</div>
	</section>
	<div class="pp-hazard"></div>

	<?php /* ---------- 1. Коллекция ---------- */ ?>
	<section class="pp-wrap pp-dl-sec" id="collection">
		<div class="pp-dl-sec__head">
			<span class="pp-marker pp-marker--l">1</span>
			<div class="pp-dl-sec__titles">
				<span class="pp-label pp-muted"><?php echo esc_html( trim( ( $col['label'] ?? '' ) . ( $collection ? ' · ' . count( $collection ) . ' ' . podval_dl_plural( count( $collection ) ) : '' ) ) ); ?></span>
				<h2 class="pp-h pp-h--2"><?php echo esc_html( $col['title'] ?? '' ); ?></h2>
			</div>
		</div>
		<?php if ( function_exists( 'woocommerce_output_all_notices' ) ) { woocommerce_output_all_notices(); } ?>
		<?php echo podval_pp_answer( (array) ( $cfg['answer'] ?? array() ), (string) ( $cfg['answer_tag'] ?? '' ) ); // phpcs:ignore ?>
		<?php if ( $collection ) : ?>
			<div class="pp-dl-grid">
				<?php foreach ( $collection as $p ) { echo $podval_dl_card( $p, false ); } // phpcs:ignore ?>
			</div>
		<?php else : ?>
			<p class="pp-text pp-muted"><?php echo esc_html( $cfg['empty'] ?? '' ); ?></p>
		<?php endif; ?>
	</section>

	<?php /* ---------- 2. Мерч канала ---------- */ ?>
	<?php if ( ! empty( $mer['title'] ) ) : ?>
		<section id="kanal" class="pp-dl-chan">
			<div class="pp-torn-top"></div>
			<div class="pp-dl-chan__body">
				<div class="pp-wrap pp-dl-chan__inner">
					<div class="pp-dl-chan__text">
						<div class="pp-dl-sec__head"><span class="pp-marker pp-marker--l">2</span><span class="pp-label pp-muted"><?php echo esc_html( $mer['label'] ?? '' ); ?></span></div>
						<h2 class="pp-h pp-h--2"><?php echo esc_html( $mer['title'] ); ?></h2>
						<?php if ( ! empty( $mer['text'] ) ) : ?><p class="pp-text pp-muted"><?php echo esc_html( $mer['text'] ); ?></p><?php endif; ?>
						<?php
						$socials = array_filter( array(
							'YouTube'  => array( podval_pp_link( 'youtube' ) ),
							'Telegram' => array( podval_pp_link( 'telegram' ) ),
						), static function ( $s ) {
							return '' !== $s[0];
						} );
						?>
						<?php if ( $socials ) : ?>
							<div class="pp-dl-hero__actions">
								<?php foreach ( $socials as $label => $s ) : ?>
									<a class="pp-btn pp-btn--secondary" href="<?php echo esc_url( $s[0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $label ); ?></a>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
						<?php if ( ! empty( $mer['note']['text'] ) ) : ?>
							<div class="pp-note pp-dl-chan__note"><b><?php echo esc_html( $mer['note']['title'] ?? '' ); ?></b><?php echo esc_html( $mer['note']['text'] ); ?></div>
						<?php endif; ?>
					</div>
					<div class="pp-dl-chan__cards">
						<?php if ( $chan_items ) : ?>
							<?php foreach ( $chan_items as $p ) { echo $podval_dl_card( $p, true ); } // phpcs:ignore ?>
						<?php else : ?>
							<div class="pp-dl-chan__empty">
								<span class="pp-sticker"><?php esc_html_e( 'Скоро', 'podval-print' ); ?></span>
								<p class="pp-text"><?php echo esc_html( $mer['empty'] ?? '' ); ?></p>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<div class="pp-torn-bottom"></div>
		</section>
	<?php endif; ?>

	<?php /* ---------- 3. Как получить + FAQ ---------- */ ?>
	<section class="pp-wrap pp-dl-sec pp-dl-how">
		<div class="pp-dl-how__steps">
			<div class="pp-dl-sec__head"><span class="pp-marker pp-marker--l">3</span><span class="pp-label pp-muted"><?php echo esc_html( $how['label'] ?? '' ); ?></span></div>
			<h2 class="pp-h pp-h--2"><?php echo esc_html( $how['title'] ?? '' ); ?></h2>
			<?php if ( ! empty( $how['steps'] ) ) : ?>
				<ol class="pp-dl-steps">
					<?php foreach ( array_values( (array) $how['steps'] ) as $i => $st ) : ?>
						<li><span class="pp-marker pp-marker--s"><?php echo esc_html( mb_substr( 'абвгдеж', $i, 1 ) ); ?></span><div><b><?php echo esc_html( $st[0] ?? '' ); ?></b><p class="pp-small"><?php echo esc_html( $st[1] ?? '' ); ?></p></div></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</div>
		<?php if ( ! empty( $page['faq'] ) ) : ?>
			<div class="pp-faq pp-dl-how__faq">
				<?php foreach ( (array) $page['faq'] as $n => $item ) : ?>
					<details<?php echo 0 === $n ? ' open' : ''; ?>><summary><?php echo esc_html( $item['q'] ); ?></summary><div class="pp-faq__a"><?php echo podval_pp_text( (string) $item['a'] ); // phpcs:ignore ?></div></details>
				<?php endforeach; ?>
			</div>
			<?php
			if ( function_exists( 'podval_seo_faq_schema' ) ) {
				podval_seo_faq_schema( (array) $page['faq'] );
			}
			?>
		<?php endif; ?>
	</section>
</div>

<?php
get_footer();
