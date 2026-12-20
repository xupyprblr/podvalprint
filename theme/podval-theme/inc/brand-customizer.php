<?php
/**
 * Контакты и реквизиты в Кастомайзере.
 *
 * Значение, заданное в «Внешний вид → Настроить → Подвальный Принт → Контакты и реквизиты»,
 * перекрывает podval_brand_defaults() через фильтр podval_brand. Пустое поле — берётся значение
 * из inc/brand.php, а если и там пусто, блок на сайте не выводится.
 *
 * Так реквизиты живут в базе сайта, а не в публичном репозитории: на деве — заглушки,
 * на проде — настоящие данные, код один.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

/**
 * Поля раздела: ключ podval_brand() => [ подпись, тип, подсказка ].
 * Тип: text, textarea, url, email, lines (textarea → массив строк).
 */
function podval_brand_customizer_fields(): array {
	return array(
		'tagline'        => array( 'Слоган', 'text', 'Короткая фраза под названием.' ),
		'description'    => array( 'Описание для поисковиков', 'textarea', 'Одно-два предложения о мастерской: попадает в разметку LocalBusiness.' ),
		'phone'          => array( 'Телефон', 'text', 'В формате +375 (29) 000-00-00.' ),
		'email'          => array( 'E-mail', 'email', '' ),
		'telegram'       => array( 'Telegram', 'url', 'Ссылка вида https://t.me/имя.' ),
		'instagram'      => array( 'Instagram', 'url', 'Ссылка на профиль.' ),
		'tiktok'         => array( 'TikTok', 'url', 'Ссылка вида https://www.tiktok.com/@имя.' ),
		'youtube'        => array( 'YouTube', 'url', 'Ссылка на канал. Он же выводится в разделе Deadlock.' ),
		'street_address' => array( 'Улица и дом', 'text', 'Для разметки: «ул. Примерная, 1».' ),
		'address'        => array( 'Адрес для посетителей', 'text', 'Как показывать на сайте: «Минск, ул. Примерная, 1, вход со двора».' ),
		'hours'          => array( 'Часы работы', 'lines', 'Каждая строка — отдельная строка на сайте: «Пн–Пт 10:00–19:00».' ),
		'map_embed_url'  => array( 'Карта (ссылка для встраивания)', 'url', 'Адрес из кода вставки Яндекс Карт или Google Maps (src у iframe).' ),
		'geo_lat'        => array( 'Широта', 'text', 'Например 53.9006.' ),
		'geo_lng'        => array( 'Долгота', 'text', 'Например 27.5590.' ),
		'legal_name'     => array( 'Продавец (юрлицо или ИП)', 'text', 'Полное наименование, как в свидетельстве о регистрации.' ),
		'unp'            => array( 'УНП', 'text', '' ),
		'legal_address'  => array( 'Юридический адрес', 'text', '' ),
		'postal_address' => array( 'Почтовый адрес', 'text', '' ),
		'trade_register' => array( 'Торговый реестр', 'text', 'Номер и дата включения в Торговый реестр Республики Беларусь.' ),
		'bank_details'   => array( 'Банковские реквизиты', 'textarea', 'Р/с, банк, БИК.' ),
	);
}

/** Имя theme_mod для ключа бренда. */
function podval_brand_mod_name( string $key ): string {
	return 'podval_brand_' . $key;
}

/**
 * Значения из Кастомайзера поверх конфига. Пустые поля не трогают конфиг.
 */
add_filter(
	'podval_brand',
	function ( $brand ) {
		if ( ! function_exists( 'get_theme_mod' ) ) {
			return $brand;
		}
		foreach ( podval_brand_customizer_fields() as $key => $field ) {
			$raw = get_theme_mod( podval_brand_mod_name( $key ), '' );
			if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
				continue;
			}
			if ( 'lines' === $field[1] ) {
				$lines = array_values( array_filter( array_map( 'trim', explode( "\n", str_replace( "\r", '', $raw ) ) ), 'strlen' ) );
				if ( $lines ) {
					$brand[ $key ] = $lines;
				}
				continue;
			}
			$brand[ $key ] = trim( $raw );
		}
		return $brand;
	},
	5
);

/**
 * [podval_brand key="phone"] — значение бренда в тексте страницы из редактора
 * (оферта, доставка, контакты), чтобы реквизиты не вписывались туда строкой.
 * link="1" — телефон, e-mail и мессенджеры ссылкой. Пустое значение — пусто.
 */
add_shortcode(
	'podval_brand',
	function ( $atts ) {
		$atts    = shortcode_atts( array( 'key' => '', 'link' => '' ), (array) $atts, 'podval_brand' );
		$allowed = array( 'name', 'name_latin', 'city', 'phone', 'email', 'telegram', 'instagram', 'tiktok', 'youtube', 'address', 'hours', 'legal_name', 'unp', 'legal_address', 'postal_address', 'trade_register' );
		$key     = sanitize_key( $atts['key'] );
		if ( ! in_array( $key, $allowed, true ) ) {
			return '';
		}
		$value = podval_brand( $key );
		if ( is_array( $value ) ) {
			return implode( '<br>', array_map( 'esc_html', $value ) );
		}
		$value = (string) $value;
		if ( '' === $value ) {
			return '';
		}
		if ( ! empty( $atts['link'] ) ) {
			if ( 'phone' === $key ) {
				return '<a href="tel:' . esc_attr( podval_brand_tel( $value ) ) . '">' . esc_html( $value ) . '</a>';
			}
			if ( 'email' === $key ) {
				return '<a href="mailto:' . esc_attr( $value ) . '">' . esc_html( $value ) . '</a>';
			}
			$networks = podval_social_networks();
			if ( isset( $networks[ $key ] ) ) {
				return '<a href="' . esc_url( $value ) . '" target="_blank" rel="noopener">' . esc_html( $networks[ $key ] ) . '</a>';
			}
		}
		return esc_html( $value );
	}
);

add_action(
	'customize_register',
	function ( WP_Customize_Manager $wp_customize ) {
		$wp_customize->add_section(
			'podval_brand_contacts',
			array(
				'title'       => 'Контакты и реквизиты',
				'panel'       => 'podval_panel',
				'priority'    => 5,
				'description' => 'Выводятся в шапке, подвале, на главной, в оферте и в разметке для поисковиков. Пустое поле — блок не показывается. Соцсети с заполненной ссылкой сами появляются в подвале, мобильном меню, на страницах «Контакты» и «О нас», в письмах и в разметке.',
			)
		);

		$sanitizers = array(
			'text'     => 'sanitize_text_field',
			'textarea' => 'sanitize_textarea_field',
			'lines'    => 'sanitize_textarea_field',
			'url'      => 'esc_url_raw',
			'email'    => 'sanitize_email',
		);

		foreach ( podval_brand_customizer_fields() as $key => $field ) {
			list( $label, $type, $hint ) = $field;
			$id = podval_brand_mod_name( $key );
			$wp_customize->add_setting(
				$id,
				array(
					'default'           => '',
					'sanitize_callback' => $sanitizers[ $type ],
				)
			);
			$wp_customize->add_control(
				$id,
				array(
					'label'       => $label,
					'description' => $hint,
					'section'     => 'podval_brand_contacts',
					'type'        => in_array( $type, array( 'textarea', 'lines' ), true ) ? 'textarea' : ( 'email' === $type ? 'email' : ( 'url' === $type ? 'url' : 'text' ) ),
				)
			);
		}
	}
);
