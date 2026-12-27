<?php
/**
 * Способы получения заказа: один список для формы заявки, оформления заказа и заказа в админке.
 *
 * Тексты — inc/copy-data.php, блок 'delivery'. Цены способов — реестр цен, раздел delivery
 * («Подвальный Принт → Цены → Доставка»): цена, 0 — бесплатно, «акция» — бесплатно с зачёркнутой ценой.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

/**
 * Показывать ли блок «Получение» в формах заявок (лендинги услуг, карточка услуги).
 *
 * Пока скрыт: на практике заявку оставляют, чтобы списаться, а способ
 * получения всё равно обсуждают в переписке. Без блока сервер пишет в заявку
 * «Обсудим позже». Вернуть — фильтром podval_lead_delivery или здесь.
 *
 * @return bool
 */
function podval_lead_delivery_on(): bool {
	return (bool) apply_filters( 'podval_lead_delivery', false );
}

/**
 * Способы получения в порядке показа.
 *
 * @param bool $with_discuss Добавить в конец «Обсудим позже» (форма заявки).
 * @return array<string, array> ключ => title, desc, side, badge, soon, address,
 *                              fee (добавляется к заказу), old (зачёркнутая цена акции).
 */
function podval_delivery_options( bool $with_discuss = false ): array {
	$copy = (array) podval_copy( 'delivery' );
	$out  = array();
	foreach ( (array) ( $copy['options'] ?? array() ) as $key => $o ) {
		$o = wp_parse_args(
			(array) $o,
			array( 'title' => '', 'desc' => '', 'side' => '', 'badge' => '', 'promo_badge' => '', 'soon' => false, 'address' => false, 'fee' => 0.0, 'old' => 0.0 )
		);
		$p = podval_delivery_price( (string) $key );
		if ( null !== $p && empty( $o['soon'] ) ) {
			$free = podval_copy( 'delivery' )['free'] ?? 'Бесплатно';
			if ( $p['fee'] > 0 ) {
				$o['side'] = '+' . podval_price_num( $p['fee'] ) . ' Br';
				$o['fee']  = $p['fee'];
			} else {
				$o['side'] = (string) $free;
			}
			if ( $p['promo'] ) {
				$o['old']   = $p['price'];
				$o['badge'] = '' !== $o['badge'] ? $o['badge'] : $o['promo_badge'];
			}
		}
		$out[ $key ] = $o;
	}
	if ( $with_discuss && ! empty( $copy['discuss']['title'] ) ) {
		$out['discuss'] = wp_parse_args(
			(array) $copy['discuss'],
			array( 'desc' => '', 'side' => '', 'badge' => '', 'soon' => false, 'address' => false )
		);
	}
	return $out;
}

/**
 * Способы для оформления заказа: СДЭК — только когда плагин включён и в нём есть ключи.
 * Без ключей не найти ни город, ни пункт выдачи, и заказ не оформить.
 */
function podval_checkout_delivery_options(): array {
	$out = podval_delivery_options();
	if ( isset( $out['cdek'] ) && ! apply_filters( 'podval_cdek_available', false ) ) {
		unset( $out['cdek'] );
	}
	return $out;
}

/**
 * Цена способа из реестра.
 *
 * @return array{price: float, fee: float, promo: bool}|null price — обычная цена, fee — сколько
 *         добавить к заказу, promo — акция «бесплатно». null — способа нет в реестре (СДЭК, самовывоз).
 */
function podval_delivery_price( string $key ): ?array {
	$x = function_exists( 'podval_prices' ) ? ( podval_prices()['delivery'][ $key ] ?? null ) : null;
	if ( ! is_array( $x ) ) {
		return null;
	}
	$price = is_numeric( $x['price'] ?? null ) ? max( 0.0, (float) $x['price'] ) : 0.0;
	$promo = ! empty( $x['promo'] ) && $price > 0;
	return array(
		'price' => $price,
		'fee'   => $promo ? 0.0 : $price,
		'promo' => $promo,
	);
}

/**
 * Сколько добавить к заказу за способ (BYN); 0 — бесплатно или считается отдельно (СДЭК).
 */
function podval_delivery_fee( string $key ): float {
	$p = podval_delivery_price( $key );
	return $p ? $p['fee'] : 0.0;
}

/**
 * Подпись цены способа: «+5 Br», «Бесплатно», «<s>10 Br</s> Бесплатно» (акция). Готовый HTML.
 */
function podval_delivery_side_html( array $o ): string {
	$html = esc_html( (string) ( $o['side'] ?? '' ) );
	if ( ! empty( $o['old'] ) && empty( $o['soon'] ) ) {
		$html = '<s class="podval-old-price">' . esc_html( podval_price_num( (float) $o['old'] ) . ' Br' ) . '</s> ' . $html;
	}
	return $html;
}

/**
 * Подпись способа для заказа, письма и Telegram.
 */
function podval_delivery_label( string $key ): string {
	$all = podval_delivery_options( true );
	if ( isset( $all[ $key ] ) ) {
		return (string) $all[ $key ]['title'];
	}
	// Заказы, оформленные до смены списка.
	$legacy = array( 'yandex' => 'Яндекс Доставка', 'delivery' => 'Доставка' );
	return $legacy[ $key ] ?? $key;
}

/**
 * Способ по умолчанию: первый доступный.
 */
function podval_delivery_default( bool $with_discuss = false ): string {
	foreach ( podval_delivery_options( $with_discuss ) as $key => $o ) {
		if ( empty( $o['soon'] ) ) {
			return (string) $key;
		}
	}
	return '';
}

/**
 * Карточки выбора способа (компонент pp-option).
 *
 * @param string $name         Имя поля radio.
 * @param bool   $with_discuss Добавить «Обсудим позже».
 */
function podval_delivery_render( string $name, bool $with_discuss = false ): void {
	$checked = podval_delivery_default( $with_discuss );
	echo '<div class="pp-options" role="radiogroup">';
	foreach ( podval_delivery_options( $with_discuss ) as $key => $o ) {
		$soon = ! empty( $o['soon'] );
		printf(
			'<label class="pp-option pp-option--plain%1$s"><input type="radio" name="%2$s" value="%3$s"%4$s%5$s data-address="%6$s"><span class="pp-option__title">%7$s%8$s</span><span class="pp-option__side"><span class="pp-option__radio" aria-hidden="true"></span>%9$s</span>%10$s</label>',
			$soon ? ' is-disabled' : '',
			esc_attr( $name ),
			esc_attr( $key ),
			checked( $key, $checked, false ),
			$soon ? ' disabled' : '',
			! empty( $o['address'] ) ? '1' : '0',
			esc_html( $o['title'] ),
			'' !== $o['badge'] ? ' <span class="pp-option__badge">' . esc_html( $o['badge'] ) . '</span>' : '',
			'' !== $o['side'] ? '<span class="pp-option__price">' . podval_delivery_side_html( $o ) . '</span>' : '',
			'' !== $o['desc'] ? '<span class="pp-option__desc">' . esc_html( $o['desc'] ) . '</span>' : ''
		);
	}
	echo '</div>';
}

/**
 * Подсказка для поля адреса.
 */
function podval_delivery_address_hint(): string {
	$copy = (array) podval_copy( 'delivery' );
	return (string) ( $copy['address'] ?? '' );
}
