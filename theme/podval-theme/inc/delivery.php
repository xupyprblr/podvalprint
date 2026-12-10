<?php
/**
 * Способы получения заказа: один список для формы заявки, оформления заказа и заказа в админке.
 *
 * Тексты — inc/copy-data.php, блок 'delivery'. Плата за пересылку Европочтой — реестр цен,
 * extras.europost (её можно поменять или выключить в «Подвальный Принт → Цены»).
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

/**
 * Способы получения в порядке показа.
 *
 * @param bool $with_discuss Добавить в конец «Обсудим позже» (форма заявки).
 * @return array<string, array> ключ => title, desc, side, badge, soon, address.
 */
function podval_delivery_options( bool $with_discuss = false ): array {
	$copy = (array) podval_copy( 'delivery' );
	$out  = array();
	foreach ( (array) ( $copy['options'] ?? array() ) as $key => $o ) {
		$o = wp_parse_args(
			(array) $o,
			array( 'title' => '', 'desc' => '', 'side' => '', 'badge' => '', 'soon' => false, 'address' => false )
		);
		if ( 'europost' === $key ) {
			$fee = podval_delivery_europost_fee();
			if ( $fee > 0 ) {
				$o['side'] = '+' . podval_price_num( $fee ) . ' Br';
				$o['fee']  = $fee;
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
 * Плата за пересылку Европочтой (BYN); 0 — если выключена в центре цен.
 */
function podval_delivery_europost_fee(): float {
	$x = function_exists( 'podval_prices' ) ? ( podval_prices()['extras']['europost'] ?? array() ) : array();
	return ! empty( $x['enabled'] ) && ! empty( $x['price'] ) ? (float) $x['price'] : 0.0;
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
			'' !== $o['side'] ? '<span class="pp-option__price">' . esc_html( $o['side'] ) . '</span>' : '',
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
