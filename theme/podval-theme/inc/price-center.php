<?php
/**
 * Центр цен: «Подвальный Принт → Цены» — все цены сайта на одной странице.
 *
 * Что правится здесь:
 *   - изделия с одним нанесением, допечать (вторая сторона, рукав), срочный заказ;
 *   - DTF-печать: перенос по форматам и тиражу, печать в рулон;
 *   - курс RUB для переключателя валют (theme_mod podval_currency_*, их читает inc/currency.php);
 *   - сверка цен товаров WooCommerce с реестром и пересчёт одной кнопкой.
 *
 * Хранение — опция podval_price_center. Она накладывается на дефолты реестра
 * (inc/prices.php) фильтром podval_prices, поэтому функции реестра, калькуляторы,
 * конструктор шаблонов и шорткод [podval_price] получают новые цены без изменений.
 * Пустая опция — действуют дефолты из кода.
 *
 * Какие товары считаются из реестра:
 *   - шаблоны принтов (мета _podval_tpl_group) — цена классической футболки,
 *     надбавки конструктора добавляются поверх;
 *   - вариативные товары с атрибутом «Модель» — изделие по модели + допечать
 *     по атрибутам «Где печатаем» и «Печать на рукаве».
 * Остальные товары (Deadlock, мерч) — с ручной ценой, сюда не попадают.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

const PODVAL_PC_OPT = 'podval_price_center';

/** Сохранённые цены центра. */
function podval_pc_get(): array {
	return (array) get_option( PODVAL_PC_OPT, array() );
}

/* =============================================
   ЦЕНЫ ЦЕНТРА → РЕЕСТР
   ============================================= */
add_filter( 'podval_prices', function ( $d ) {
	$o = podval_pc_get();

	foreach ( (array) ( $o['garments'] ?? array() ) as $key => $g ) {
		if ( ! isset( $d['garments'][ $key ] ) ) {
			continue;
		}
		if ( isset( $g['price'] ) && is_numeric( $g['price'] ) ) {
			$d['garments'][ $key ]['price'] = (float) $g['price'];
		}
		if ( isset( $g['placeholder'] ) ) {
			$d['garments'][ $key ]['placeholder'] = (bool) $g['placeholder'];
		}
	}
	foreach ( (array) ( $o['placements'] ?? array() ) as $key => $price ) {
		if ( isset( $d['placements'][ $key ] ) && is_numeric( $price ) ) {
			$d['placements'][ $key ]['price'] = (float) $price;
		}
	}
	foreach ( (array) ( $o['extras'] ?? array() ) as $key => $x ) {
		if ( ! isset( $d['extras'][ $key ] ) ) {
			continue;
		}
		if ( isset( $x['price'] ) && is_numeric( $x['price'] ) ) {
			$d['extras'][ $key ]['price'] = (float) $x['price'];
		}
		if ( isset( $x['enabled'] ) ) {
			$d['extras'][ $key ]['enabled'] = (bool) $x['enabled'];
		}
	}
	// Плата Европочты раньше хранилась в extras.europost — берём её, пока цены доставки не сохранены.
	if ( ! isset( $o['delivery']['europost'] ) && isset( $o['extras']['europost']['price'] ) ) {
		$old                       = $o['extras']['europost'];
		$o['delivery']['europost'] = array( 'price' => empty( $old['enabled'] ) ? 0 : $old['price'] );
	}
	foreach ( (array) ( $o['delivery'] ?? array() ) as $key => $x ) {
		if ( ! isset( $d['delivery'][ $key ] ) ) {
			continue;
		}
		if ( array_key_exists( 'price', (array) $x ) ) {
			$d['delivery'][ $key ]['price'] = is_numeric( $x['price'] ) ? (float) $x['price'] : 0.0;
		}
		if ( isset( $x['promo'] ) ) {
			$d['delivery'][ $key ]['promo'] = (bool) $x['promo'];
		}
	}
	if ( isset( $o['transfer'] ) && is_array( $o['transfer'] ) ) {
		foreach ( $d['transfer'] as $size => $cells ) {
			if ( isset( $o['transfer'][ $size ] ) ) {
				$d['transfer'][ $size ] = podval_pc_cells( $o['transfer'][ $size ], count( $cells ) );
			}
		}
	}
	if ( isset( $o['roll'] ) && is_array( $o['roll'] ) ) {
		$d['roll']['price'] = podval_pc_cells( $o['roll'], count( $d['roll']['price'] ) );
	}
	return $d;
}, 5 );

/** Ряд ячеек: число или null («договорная»), ровно $n штук. */
function podval_pc_cells( array $cells, int $n ): array {
	$out = array();
	for ( $i = 0; $i < $n; $i++ ) {
		$v     = $cells[ $i ] ?? null;
		$out[] = ( null === $v || '' === $v ) ? null : (float) $v;
	}
	return $out;
}

/** Число из поля формы: «12,5» → 12.5, пусто или не число → null. */
function podval_pc_num( $v ): ?float {
	$v = str_replace( array( ' ', ',' ), array( '', '.' ), trim( (string) $v ) );
	return ( '' !== $v && is_numeric( $v ) && (float) $v >= 0 ) ? round( (float) $v, 2 ) : null;
}

/* =============================================
   ТОВАРЫ WOOCOMMERCE ↔ РЕЕСТР
   ============================================= */

/** Имена атрибутов и значений, по которым вариация переводится в цену реестра. */
function podval_pc_attrs(): array {
	return (array) apply_filters( 'podval_pc_attrs', array(
		'model'          => 'Модель',
		'placement'      => 'Где печатаем',
		'placement_both' => 'С обеих сторон',
		'sleeve'         => 'Печать на рукаве',
		'sleeve_yes'     => 'Да',
	) );
}

/** Значение «Модели» → ключ изделия реестра: по названиям моделей конструктора и реестра. */
function podval_pc_model_key( string $value ): string {
	$value = mb_strtolower( trim( $value ) );
	$map   = array();
	if ( function_exists( 'podval_tpl_garment_options' ) ) {
		foreach ( (array) ( podval_tpl_garment_options()['type']['options'] ?? array() ) as $key => $opt ) {
			$map[ mb_strtolower( (string) $opt['label'] ) ] = $key;
		}
	}
	foreach ( podval_prices()['garments'] as $key => $g ) {
		$map[ mb_strtolower( (string) $g['label'] ) ] = $key;
		$map[ $key ] = $key;
	}
	return $map[ $value ] ?? '';
}

/**
 * Сверка: строки [ id, parent, name, variant, current, target ].
 * target = null — цену по реестру посчитать нельзя (изделие без цены, неизвестная модель).
 */
function podval_pc_plan(): array {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return array();
	}
	$rows    = array();
	$classic = podval_price_garment( 'classic' );

	// Шаблоны принтов: цена классической футболки.
	$tpl_ids = get_posts( array(
		'post_type'   => 'product',
		'post_status' => array( 'publish', 'draft', 'private', 'pending' ),
		'numberposts' => -1,
		'fields'      => 'ids',
		'meta_key'    => '_podval_tpl_group', // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	foreach ( $tpl_ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p || $p->is_type( 'variable' ) ) {
			continue;
		}
		$rows[] = array(
			'id'      => $p->get_id(),
			'parent'  => 0,
			'name'    => $p->get_name(),
			'variant' => __( 'шаблон — классическая футболка', 'podval-print' ),
			'current' => '' === $p->get_regular_price() ? null : (float) $p->get_regular_price(),
			'target'  => $classic,
		);
	}

	// Вариативные товары с атрибутом «Модель».
	$a   = podval_pc_attrs();
	$ids = get_posts( array(
		'post_type'   => 'product',
		'post_status' => array( 'publish', 'draft', 'private', 'pending' ),
		'numberposts' => -1,
		'fields'      => 'ids',
		'tax_query'   => array( array( 'taxonomy' => 'product_type', 'field' => 'slug', 'terms' => 'variable' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	$second = podval_price_placement( 'second_side' );
	$sleeve = podval_price_placement( 'sleeve' );
	foreach ( $ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p ) {
			continue;
		}
		$names = array();
		foreach ( $p->get_attributes() as $attr ) {
			$names[ mb_strtolower( $attr->get_name() ) ] = $attr->get_name();
		}
		if ( ! isset( $names[ mb_strtolower( $a['model'] ) ] ) ) {
			continue;
		}
		foreach ( $p->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			if ( ! $v ) {
				continue;
			}
			$model = (string) $v->get_attribute( $a['model'] );
			$place = (string) $v->get_attribute( $a['placement'] );
			$slv   = (string) $v->get_attribute( $a['sleeve'] );
			$key   = podval_pc_model_key( $model );
			$base  = '' !== $key ? podval_price_garment( $key ) : null;

			$target = $base;
			if ( null !== $target && mb_strtolower( $place ) === mb_strtolower( $a['placement_both'] ) ) {
				$target = null !== $second ? $target + $second : null;
			}
			if ( null !== $target && mb_strtolower( $slv ) === mb_strtolower( $a['sleeve_yes'] ) ) {
				$target = null !== $sleeve ? $target + $sleeve : null;
			}
			$rows[] = array(
				'id'      => $v->get_id(),
				'parent'  => $p->get_id(),
				'name'    => $p->get_name(),
				'variant' => wc_get_formatted_variation( $v, true, false, false ),
				'current' => '' === $v->get_regular_price() ? null : (float) $v->get_regular_price(),
				'target'  => $target,
			);
		}
	}
	return $rows;
}

/** Строка расходится с реестром. */
function podval_pc_row_differs( array $row ): bool {
	return null !== $row['target'] && ( null === $row['current'] || abs( $row['current'] - $row['target'] ) > 0.001 );
}

/**
 * Записывает цены реестра в товары, которые с ним расходятся.
 *
 * @return int Сколько товаров и вариаций обновлено.
 */
function podval_pc_apply(): int {
	$n       = 0;
	$parents = array();
	foreach ( podval_pc_plan() as $row ) {
		if ( ! podval_pc_row_differs( $row ) ) {
			continue;
		}
		$p = wc_get_product( $row['id'] );
		if ( ! $p ) {
			continue;
		}
		$p->set_regular_price( wc_format_decimal( $row['target'] ) );
		$p->save();
		$n++;
		if ( $row['parent'] ) {
			$parents[ $row['parent'] ] = true;
		}
	}
	foreach ( array_keys( $parents ) as $pid ) {
		WC_Product_Variable::sync( $pid );
		wc_delete_product_transients( $pid );
	}
	return $n;
}

/* =============================================
   СТРАНИЦА В АДМИНКЕ
   ============================================= */
add_action( 'admin_menu', function () {
	add_submenu_page( PODVAL_ADMIN_MENU, 'Цены', 'Цены', 'manage_woocommerce', 'podval-prices', 'podval_pc_page', 1 );
}, 20 );

/** Поле цены. */
function podval_pc_input( string $name, $value, string $placeholder = '' ): string {
	$value = ( null === $value || '' === $value ) ? '' : wc_format_localized_decimal( (string) $value );
	return '<input type="text" inputmode="decimal" class="small-text" style="width:90px" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '">';
}

function podval_pc_page(): void {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Недостаточно прав.', 'podval-print' ) );
	}
	$d    = podval_prices();
	$plan = podval_pc_plan();
	$diff = array_filter( $plan, 'podval_pc_row_differs' );
	$cur  = (string) ( $d['currency'] ?? 'BYN' );
	?>
	<div class="wrap podval-pc">
		<h1>Цены</h1>
		<p class="description" style="max-width:760px">Все цены сайта в одном месте: калькуляторы лендингов, конструктор шаблонов, тексты с ценами и товары WooCommerce считаются отсюда. Цены — в <?php echo esc_html( $cur ); ?>, за одну вещь с печатью.</p>

		<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success is-dismissible"><p>
				Цены сохранены.
				<?php if ( isset( $_GET['synced'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
					Обновлено товаров и вариаций: <?php echo (int) $_GET['synced']; // phpcs:ignore ?>.
				<?php endif; ?>
			</p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="podval_price_center">
			<?php wp_nonce_field( 'podval_price_center' ); ?>

			<h2>Изделия</h2>
			<p class="description">Цена изделия с одним нанесением: печать и перенос включены. «Заглушка» — цена ещё не утверждена: на рабочем сайте изделие идёт как «цена по запросу».</p>
			<table class="widefat striped" style="max-width:760px">
				<thead><tr><th>Изделие</th><th>Цена</th><th>Заглушка</th></tr></thead>
				<tbody>
				<?php foreach ( $d['garments'] as $key => $g ) : ?>
					<tr>
						<td><?php echo esc_html( $g['label'] ); ?> <code><?php echo esc_html( $key ); ?></code></td>
						<td><?php echo podval_pc_input( "garments[$key][price]", $g['price'] ?? '' ); // phpcs:ignore ?></td>
						<td><input type="checkbox" name="garments[<?php echo esc_attr( $key ); ?>][placeholder]" value="1" <?php checked( ! empty( $g['placeholder'] ) ); ?>></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2>Допечать и опции</h2>
			<table class="widefat striped" style="max-width:760px">
				<thead><tr><th>Что</th><th>Доплата</th><th>Включено</th></tr></thead>
				<tbody>
				<?php foreach ( $d['placements'] as $key => $pl ) : ?>
					<tr>
						<td><?php echo esc_html( $pl['label'] ); ?> <code><?php echo esc_html( $key ); ?></code></td>
						<td><?php echo podval_pc_input( "placements[$key]", $pl['price'] ?? '' ); // phpcs:ignore ?></td>
						<td><span class="description">всегда</span></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ( (array) ( $d['extras'] ?? array() ) as $key => $x ) : ?>
					<tr>
						<td><?php echo esc_html( $x['label'] ); ?> <code><?php echo esc_html( $key ); ?></code><?php if ( ! empty( $x['hint'] ) ) : ?><br><span class="description"><?php echo esc_html( $x['hint'] ); ?></span><?php endif; ?></td>
						<td><?php echo podval_pc_input( "extras[$key][price]", $x['price'] ?? '' ); // phpcs:ignore ?></td>
						<td><input type="checkbox" name="extras[<?php echo esc_attr( $key ); ?>][enabled]" value="1" <?php checked( ! empty( $x['enabled'] ) ); ?>></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">Оверсайз в конструкторе шаблонов стоит как разница «оверсайз − классика», вторая сторона — как доплата выше.</p>

			<h2>Доставка</h2>
			<p class="description">Цена добавляется к заказу при выборе способа. Пусто или 0 — бесплатно. «Акция» — доставка бесплатная, а цена показывается зачёркнутой рядом с «Бесплатно». СДЭК считается по тарифу в своём плагине, самовывоз бесплатный.</p>
			<table class="widefat striped" style="max-width:760px">
				<thead><tr><th>Способ</th><th>Цена</th><th>Акция: бесплатно</th></tr></thead>
				<tbody>
				<?php foreach ( (array) ( $d['delivery'] ?? array() ) as $key => $x ) : ?>
					<tr>
						<td><?php echo esc_html( $x['label'] ); ?> <code><?php echo esc_html( $key ); ?></code><?php if ( ! empty( $x['hint'] ) ) : ?><br><span class="description"><?php echo esc_html( $x['hint'] ); ?></span><?php endif; ?></td>
						<td><?php echo podval_pc_input( "delivery[$key][price]", $x['price'] ?? '', '0' ); // phpcs:ignore ?></td>
						<td><input type="checkbox" name="delivery[<?php echo esc_attr( $key ); ?>][promo]" value="1" <?php checked( ! empty( $x['promo'] ) ); ?>></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2>DTF: печать с переносом</h2>
			<p class="description">Цена за один принт по формату и тиражу. Пустая ячейка — «договорная».</p>
			<table class="widefat striped" style="max-width:760px">
				<thead><tr><th>Формат</th>
					<?php foreach ( $d['tiers'] as $tier ) : ?><th><?php echo esc_html( $tier['label'] ); ?> шт</th><?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $d['transfer'] as $size => $cells ) : ?>
					<tr>
						<td><?php echo esc_html( $size . ' · ' . ( $d['sizes'][ $size ]['label'] ?? '' ) ); ?></td>
						<?php foreach ( $cells as $i => $v ) : ?>
							<td><?php echo podval_pc_input( "transfer[$size][$i]", $v, 'догов.' ); // phpcs:ignore ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2>DTF: печать в рулон</h2>
			<p class="description">Цена за метр по метражу заказа. Пустая ячейка — «договорная».</p>
			<table class="widefat striped" style="max-width:760px">
				<thead><tr><?php foreach ( $d['roll']['labels'] as $label ) : ?><th><?php echo esc_html( $label ); ?></th><?php endforeach; ?></tr></thead>
				<tbody><tr>
					<?php foreach ( $d['roll']['price'] as $i => $v ) : ?>
						<td><?php echo podval_pc_input( "roll[$i]", $v, 'догов.' ); // phpcs:ignore ?></td>
					<?php endforeach; ?>
				</tr></tbody>
			</table>

			<h2>Валюта</h2>
			<p class="description">Оплата всегда в BYN. Переключатель в шапке показывает цены в RUB по курсу ниже, с округлением вверх.</p>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Переключатель BYN / RUB</th><td><label><input type="checkbox" name="currency[enabled]" value="1" <?php checked( (bool) get_theme_mod( 'podval_currency_enabled', true ) ); ?>> показывать в шапке</label></td></tr>
				<tr><th scope="row">Курс: 1 BYN =</th><td><?php echo podval_pc_input( 'currency[rate]', get_theme_mod( 'podval_currency_rate', '28.8' ) ); // phpcs:ignore ?> RUB</td></tr>
				<tr><th scope="row">Округление RUB</th><td><?php echo podval_pc_input( 'currency[round_step]', get_theme_mod( 'podval_currency_round_step', '50' ) ); // phpcs:ignore ?> вверх до кратного</td></tr>
			</table>

			<h2>Товары WooCommerce</h2>
			<p class="description" style="max-width:760px">Шаблоны принтов стоят как классическая футболка; вариативные товары с атрибутом «Модель» — изделие плюс допечать по вариации. Остальные товары (Deadlock, мерч) — с ручной ценой.</p>
			<?php if ( $plan ) : ?>
				<p><?php printf( 'Товаров и вариаций по реестру: %d, расходится: <strong>%d</strong>.', count( $plan ), count( $diff ) ); ?></p>
				<?php if ( $diff ) : ?>
					<table class="widefat striped" style="max-width:760px">
						<thead><tr><th>Товар</th><th>Вариант</th><th>Сейчас</th><th>По реестру</th></tr></thead>
						<tbody>
						<?php foreach ( array_slice( $diff, 0, 50 ) as $row ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( get_edit_post_link( $row['parent'] ?: $row['id'] ) ); ?>"><?php echo esc_html( $row['name'] ); ?></a></td>
								<td><?php echo esc_html( wp_strip_all_tags( (string) $row['variant'] ) ); ?></td>
								<td><?php echo null === $row['current'] ? '—' : esc_html( wc_format_localized_decimal( (string) $row['current'] ) ); ?></td>
								<td><strong><?php echo esc_html( wc_format_localized_decimal( (string) $row['target'] ) ); ?></strong></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php if ( count( $diff ) > 50 ) : ?><p class="description">И ещё <?php echo (int) ( count( $diff ) - 50 ); ?>.</p><?php endif; ?>
				<?php endif; ?>
			<?php else : ?>
				<p class="description">Товаров, которые считаются по реестру, пока нет.</p>
			<?php endif; ?>
			<p><label><input type="checkbox" name="sync" value="1" checked> после сохранения записать цены реестра в товары, которые расходятся</label></p>

			<?php submit_button( 'Сохранить цены' ); ?>
		</form>
	</div>
	<?php
}

/* =============================================
   СОХРАНЕНИЕ
   ============================================= */
add_action( 'admin_post_podval_price_center', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Недостаточно прав.', 'podval-print' ) );
	}
	check_admin_referer( 'podval_price_center' );
	$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- поля чистятся ниже поштучно
	$d  = podval_prices();
	$o  = array();

	foreach ( array_keys( $d['garments'] ) as $key ) {
		$price = podval_pc_num( $in['garments'][ $key ]['price'] ?? '' );
		$o['garments'][ $key ] = array(
			'price'       => $price,
			'placeholder' => ! empty( $in['garments'][ $key ]['placeholder'] ),
		);
	}
	foreach ( array_keys( $d['placements'] ) as $key ) {
		$o['placements'][ $key ] = podval_pc_num( $in['placements'][ $key ] ?? '' );
	}
	foreach ( array_keys( (array) ( $d['extras'] ?? array() ) ) as $key ) {
		$o['extras'][ $key ] = array(
			'price'   => podval_pc_num( $in['extras'][ $key ]['price'] ?? '' ),
			'enabled' => ! empty( $in['extras'][ $key ]['enabled'] ),
		);
	}
	foreach ( array_keys( (array) ( $d['delivery'] ?? array() ) ) as $key ) {
		$o['delivery'][ $key ] = array(
			'price' => podval_pc_num( $in['delivery'][ $key ]['price'] ?? '' ),
			'promo' => ! empty( $in['delivery'][ $key ]['promo'] ),
		);
	}
	foreach ( $d['transfer'] as $size => $cells ) {
		$row = array();
		foreach ( array_keys( $cells ) as $i ) {
			$row[] = podval_pc_num( $in['transfer'][ $size ][ $i ] ?? '' );
		}
		$o['transfer'][ $size ] = $row;
	}
	$o['roll'] = array();
	foreach ( array_keys( $d['roll']['price'] ) as $i ) {
		$o['roll'][] = podval_pc_num( $in['roll'][ $i ] ?? '' );
	}
	update_option( PODVAL_PC_OPT, $o, true );

	$rate = podval_pc_num( $in['currency']['rate'] ?? '' );
	$step = absint( $in['currency']['round_step'] ?? 0 );
	set_theme_mod( 'podval_currency_enabled', empty( $in['currency']['enabled'] ) ? 0 : 1 );
	if ( $rate ) {
		set_theme_mod( 'podval_currency_rate', (string) $rate );
	}
	if ( $step ) {
		set_theme_mod( 'podval_currency_round_step', $step );
	}

	podval_prices( true );
	$args = array( 'page' => 'podval-prices', 'saved' => 1 );
	if ( ! empty( $in['sync'] ) ) {
		$args['synced'] = podval_pc_apply();
	}
	if ( function_exists( 'podval_flush_all_cache' ) ) {
		podval_flush_all_cache( 'prices' );
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
} );
