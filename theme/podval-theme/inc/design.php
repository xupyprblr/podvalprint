<?php
/**
 * Дизайн-система «Подвальный Принт» на сайте: стили, шрифты, иконки, логотип,
 * меню шапки и подвала, ссылки из текстов.
 *
 * Источник системы — design/system в репозитории; в тему её переносит
 * scripts/sync-design.sh (assets/css/pp/, assets/icons/).
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

/* =============================================
   СТИЛИ И ШРИФТЫ
   ============================================= */

/**
 * Токены, компоненты и слой сайта — блокирующими стилями: шапка, подвал и
 * главная свёрстаны только на них. Старые модули style-*.css грузятся после.
 */
add_action( 'wp_enqueue_scripts', function () {
	$uri = get_template_directory_uri() . '/assets';
	$ver = wp_get_theme( get_template() )->get( 'Version' ) ?: '0.1.0';

	wp_enqueue_style( 'podval-pp-tokens', $uri . '/css/pp/tokens.css', array(), $ver );
	wp_enqueue_style( 'podval-pp-bundle', $uri . '/css/pp/bundle.css', array( 'podval-pp-tokens' ), $ver );
	wp_enqueue_style( 'podval-pp-site', $uri . '/css/pp-site.css', array( 'podval-pp-bundle' ), $ver );

	wp_enqueue_script( 'podval-pp-shell', $uri . '/js/pp-shell.js', array(), $ver, array( 'in_footer' => true, 'strategy' => 'defer' ) );
}, 5 );

/** Старые модули грузятся после слоя сайта, чтобы их глобальные правила не перебивали систему. */
add_action( 'wp_enqueue_scripts', function () {
	global $wp_styles;
	if ( ! $wp_styles instanceof WP_Styles ) {
		return;
	}
	foreach ( $wp_styles->queue as $handle ) {
		if ( 0 === strpos( $handle, 'podval-style-' ) && isset( $wp_styles->registered[ $handle ] ) ) {
			$deps = &$wp_styles->registered[ $handle ]->deps;
			if ( ! in_array( 'podval-pp-site', $deps, true ) ) {
				$deps[] = 'podval-pp-site';
			}
		}
	}
}, 100 );

/** Предзагрузка шрифтов первого экрана: текст Golos Text и заголовки Onest, кириллица. */
add_action( 'wp_head', function () {
	$dir = get_template_directory_uri() . '/assets/fonts';
	foreach ( array( 'golos-text-cyrillic', 'onest-cyrillic' ) as $font ) {
		echo '<link rel="preload" href="' . esc_url( $dir . '/' . $font . '.woff2' ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
	}
}, 2 );

/** Класс-метка для стилей сайта и тема раздела на body. */
add_filter( 'body_class', function ( $classes ) {
	$classes[] = 'podval-pp';
	return $classes;
} );

/**
 * Тема раздела для атрибута data-theme у body: light по умолчанию,
 * dark — для раздела, который фильтр отнесёт к Deadlock.
 */
function podval_pp_body_theme(): string {
	$theme = (string) apply_filters( 'podval_pp_body_theme', 'light' );
	return in_array( $theme, array( 'light', 'dark' ), true ) ? $theme : 'light';
}

/* =============================================
   ИКОНКИ, ЛОГОТИП, ИЛЛЮСТРАЦИИ
   ============================================= */

/**
 * Inline SVG-иконка из набора системы (assets/icons/<имя>.svg).
 *
 * @param string $name Имя файла без расширения: cart, search, menu, arrow-right…
 * @param string $size '' (20px), 's' (16px) или 'l' (24px).
 */
function podval_pp_icon( string $name, string $size = '' ): string {
	static $cache = array();
	$name = sanitize_key( $name );
	if ( ! isset( $cache[ $name ] ) ) {
		$file           = get_template_directory() . '/assets/icons/' . $name . '.svg';
		$cache[ $name ] = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
	}
	if ( '' === $cache[ $name ] ) {
		return '';
	}
	$class = 'pp-icon' . ( $size ? ' pp-icon--' . sanitize_html_class( $size ) : '' );
	// Размеры и xmlns снимаем только с корневого <svg>: у <rect> внутри они нужны.
	$svg = preg_replace_callback(
		'/^\s*<svg\b[^>]*>/',
		function ( $m ) use ( $class ) {
			$open = preg_replace( '/\s(xmlns|width|height)="[^"]*"/', '', $m[0] );
			return preg_replace( '/^\s*<svg/', '<svg class="' . esc_attr( $class ) . '" aria-hidden="true" focusable="false"', $open, 1 );
		},
		trim( $cache[ $name ] ),
		1
	);
	return (string) $svg;
}

/**
 * Inline SVG-иллюстрация темы (assets/img/pp/<имя>.svg).
 *
 * @param string $name Имя файла без расширения.
 */
function podval_pp_svg( string $name ): string {
	$file = get_template_directory() . '/assets/img/pp/' . sanitize_file_name( $name ) . '.svg';
	return is_readable( $file ) ? trim( (string) file_get_contents( $file ) ) : '';
}

/**
 * Картинка темы: assets/img/<путь>, путь без расширения — ищется .webp, затем .jpg.
 * Готовый <img> с размерами, lazy по умолчанию. Файла нет — пусто.
 *
 * @param string $path  Например 'pp/pages/delivery' или 'tpl/dad-papa'.
 * @param string $alt   Подпись.
 * @param array  $attrs Доп. атрибуты (class, loading, fetchpriority, sizes).
 */
function podval_pp_theme_img( string $path, string $alt = '', array $attrs = array() ): string {
	$path = trim( str_replace( '..', '', $path ), '/' );
	foreach ( array( 'webp', 'jpg' ) as $ext ) {
		$file = get_template_directory() . '/assets/img/' . $path . '.' . $ext;
		if ( '' === $path || ! is_readable( $file ) ) {
			continue;
		}
		$size  = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$attrs = array_merge(
			array( 'loading' => 'lazy', 'decoding' => 'async' ),
			$size ? array( 'width' => $size[0], 'height' => $size[1] ) : array(),
			$attrs
		);
		$out = '<img src="' . esc_url( get_template_directory_uri() . '/assets/img/' . $path . '.' . $ext ) . '" alt="' . esc_attr( $alt ) . '"';
		foreach ( $attrs as $k => $v ) {
			$out .= ' ' . esc_attr( $k ) . '="' . esc_attr( (string) $v ) . '"';
		}
		return $out . '>';
	}
	return '';
}

/**
 * Текст страницы из редактора, разбитый по подзаголовкам h2: для раскрывающихся
 * блоков. Текст до первого h2 — вводный, с пустым заголовком.
 *
 * @param string $html Готовый HTML (после the_content).
 * @return array<int, array{title: string, html: string}>
 */
function podval_pp_content_sections( string $html ): array {
	$parts = preg_split( '#<h2\b[^>]*>(.*?)</h2>#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	$out   = array();
	$intro = trim( (string) array_shift( $parts ) );
	if ( '' !== wp_strip_all_tags( $intro ) ) {
		$out[] = array( 'title' => '', 'html' => $intro );
	}
	for ( $i = 0; $i + 1 < count( $parts ); $i += 2 ) {
		$out[] = array(
			'title' => trim( wp_strip_all_tags( $parts[ $i ] ) ),
			'html'  => trim( $parts[ $i + 1 ] ),
		);
	}
	return $out;
}

/**
 * Фото изделия из темы: assets/img/pp/garments/<имя>.webp (720 или 400 px, квадрат).
 */
function podval_pp_garment_img( string $name ): string {
	$name = sanitize_file_name( $name );
	return '' !== $name && is_readable( get_template_directory() . '/assets/img/pp/garments/' . $name . '.webp' )
		? get_template_directory_uri() . '/assets/img/pp/garments/' . $name . '.webp'
		: '';
}

/**
 * Словесный знак — inline, цвет берётся из темы (fill: currentColor).
 * Если в Customizer задан свой логотип, выводится он.
 */
function podval_pp_logo(): string {
	$name = (string) podval_brand( 'name', get_bloginfo( 'name' ) );
	if ( has_custom_logo() ) {
		$id  = (int) get_theme_mod( 'custom_logo' );
		$img = wp_get_attachment_image( $id, 'full', false, array( 'alt' => $name, 'loading' => 'eager', 'style' => 'height:40px;width:auto' ) );
		if ( $img ) {
			return $img;
		}
	}
	$svg = podval_pp_svg( 'logo-wordmark' );
	if ( '' === $svg ) {
		return '<span class="pp-h pp-h--3">' . esc_html( $name ) . '</span>';
	}
	return (string) preg_replace( '/^<svg/', '<svg role="img" aria-label="' . esc_attr( $name ) . '"', $svg, 1 );
}

/* =============================================
   ССЫЛКИ ИЗ ТЕКСТОВ
   ============================================= */

/**
 * URL по ссылке-описанию из inc/copy-data.php.
 *
 * Форматы: 'catalog', 'cart', 'home', 'route:<ключ>' (маршрут из brand.php),
 * 'cat:<слаг категории>', 'product:<слаг товара>', 'page:<слаг страницы>',
 * 'template:<файл шаблона страницы>', '#якорь', '/путь/' (от корня сайта),
 * 'tel' (телефон бренда), 'telegram', 'instagram', 'tiktok', 'youtube' (из бренда), https://… — как есть.
 * Страницы учитываются только опубликованные.
 * Пустая строка — ссылка не найдена: кнопку не выводить.
 *
 * @param string $spec Описание ссылки.
 */
function podval_pp_link( string $spec ): string {
	// Запасные варианты через «|»: 'cat:custom-design|catalog' — первая найденная ссылка.
	if ( false !== strpos( $spec, '|' ) ) {
		foreach ( explode( '|', $spec ) as $alt ) {
			$url = podval_pp_link( $alt );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return '';
	}
	$spec = trim( $spec );
	if ( '' === $spec ) {
		return '';
	}
	if ( '#' === $spec[0] ) {
		return $spec;
	}
	if ( '/' === $spec[0] ) {
		return home_url( $spec );
	}
	if ( preg_match( '#^https?://#', $spec ) ) {
		return $spec;
	}

	list( $type, $arg ) = array_pad( explode( ':', $spec, 2 ), 2, '' );
	switch ( $type ) {
		case 'home':
			return home_url( '/' );
		case 'catalog':
			return function_exists( 'podval_get_catalog_url' ) ? (string) podval_get_catalog_url() : home_url( '/' );
		case 'cart':
			return function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
		case 'tel':
			$tel = podval_brand_tel( (string) podval_brand( 'phone' ) );
			return '' !== $tel ? 'tel:' . $tel : '';
		case 'telegram':
		case 'instagram':
		case 'tiktok':
		case 'youtube':
			return (string) podval_brand( $type );
		case 'route':
			$page = podval_route_slug( $arg ) ? get_page_by_path( podval_route_slug( $arg ) ) : null;
			return $page && 'publish' === $page->post_status ? podval_url( $arg ) : '';
		case 'page':
			$page = get_page_by_path( $arg );
			return $page && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
		case 'template':
			$pages = get_posts( array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'meta_key'       => '_wp_page_template',
				'meta_value'     => $arg,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			) );
			return $pages ? (string) get_permalink( $pages[0] ) : '';
		case 'cat':
			$term = get_term_by( 'slug', $arg, 'product_cat' );
			$link = $term ? get_term_link( $term ) : '';
			return is_string( $link ) ? $link : '';
		case 'product':
			$post = get_page_by_path( $arg, OBJECT, 'product' );
			return $post && 'publish' === $post->post_status ? (string) get_permalink( $post ) : '';
	}
	return '';
}

/* =============================================
   МЕНЮ
   ============================================= */

/**
 * Пункты меню из области WordPress-меню: [ [ 'label', 'url', 'current', 'children' => [...] ], … ].
 *
 * @param string $location Область меню (primary, footer, footer_2).
 * @return array|null null — меню в области не назначено.
 */
function podval_pp_menu_items( string $location ): ?array {
	$locations = get_nav_menu_locations();
	if ( empty( $locations[ $location ] ) ) {
		return null;
	}
	$items = wp_get_nav_menu_items( $locations[ $location ] );
	if ( ! $items ) {
		return null;
	}
	_wp_menu_item_classes_by_context( $items );

	$tree = array();
	$refs = array();
	foreach ( $items as $item ) {
		$refs[ $item->ID ] = array(
			'label'    => $item->title,
			'desc'     => $item->description,
			'url'      => $item->url,
			'current'  => in_array( 'current-menu-item', (array) $item->classes, true ),
			'children' => array(),
			'parent'   => (int) $item->menu_item_parent,
		);
	}
	foreach ( $refs as $id => &$ref ) {
		if ( $ref['parent'] && isset( $refs[ $ref['parent'] ] ) ) {
			$refs[ $ref['parent'] ]['children'][] = &$ref;
		}
	}
	unset( $ref );
	foreach ( $refs as $id => $ref ) {
		if ( ! $ref['parent'] || ! isset( $refs[ $ref['parent'] ] ) ) {
			$tree[] = $ref;
		}
	}
	return $tree;
}

/**
 * Опубликованные SEO-лендинги для меню и подвала: [ label, desc, url, current, children ].
 * Подпись — «Короткое название» из мета-бокса лендинга, иначе H1.
 */
function podval_pp_landing_links(): array {
	if ( ! function_exists( 'podval_sl_landings' ) ) {
		return array();
	}
	$out = array();
	foreach ( podval_sl_landings() as $row ) {
		$out[] = array(
			'label'    => '' !== $row['short_title'] ? $row['short_title'] : $row['title'],
			'desc'     => (string) $row['excerpt'],
			'url'      => $row['url'],
			'current'  => is_page( $row['id'] ),
			'children' => array(),
		);
	}
	return $out;
}

/**
 * Основное меню. Пока меню «Основное» не собрано в админке, строится из того,
 * что уже есть на сайте: каталог с корневыми категориями и служебные страницы.
 */
function podval_pp_primary_nav(): array {
	$menu = podval_pp_menu_items( 'primary' );
	if ( null !== $menu ) {
		return $menu;
	}

	$nav      = array();
	$children = array();
	// Раздел Deadlock — отдельной кнопкой меню, не внутри «Каталога».
	$dl_slug  = (string) ( podval_copy( 'home' )['dark']['category'] ?? '' );
	$dl_term  = '' !== $dl_slug ? get_term_by( 'slug', $dl_slug, 'product_cat' ) : false;
	$dl_term  = $dl_term && ! is_wp_error( $dl_term ) && $dl_term->count > 0 ? $dl_term : null;
	$cats     = get_terms( array(
		'taxonomy'   => 'product_cat',
		'parent'     => 0,
		'hide_empty' => true,
		'number'     => 8,
		'orderby'    => 'menu_order',
		'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
	) );
	if ( ! is_wp_error( $cats ) ) {
		foreach ( $cats as $cat ) {
			if ( $dl_term && $cat->term_id === $dl_term->term_id ) {
				continue;
			}
			$link = get_term_link( $cat );
			if ( is_string( $link ) ) {
				$children[] = array( 'label' => $cat->name, 'desc' => '', 'url' => $link, 'current' => is_tax( 'product_cat', $cat->term_id ), 'children' => array() );
			}
		}
	}
	$nav[] = array(
		'label'    => __( 'Каталог', 'podval-print' ),
		'desc'     => '',
		'url'      => podval_pp_link( 'catalog' ),
		'current'  => function_exists( 'is_shop' ) && is_shop(),
		'children' => count( $children ) > 1 ? $children : array(),
	);

	$landings = podval_pp_landing_links();
	if ( $landings ) {
		$nav[] = array(
			'label'    => __( 'Печать', 'podval-print' ),
			'desc'     => '',
			'url'      => $landings[0]['url'],
			'current'  => (bool) array_filter( wp_list_pluck( $landings, 'current' ) ),
			'children' => count( $landings ) > 1 ? $landings : array(),
		);
	}

	if ( $dl_term ) {
		$link = get_term_link( $dl_term );
		if ( is_string( $link ) ) {
			$nav[] = array(
				'label'    => $dl_term->name,
				'desc'     => '',
				'url'      => $link,
				'current'  => is_tax( 'product_cat', $dl_term->term_id ) || ( is_singular( 'product' ) && has_term( $dl_term->term_id, 'product_cat' ) ),
				'children' => array(),
			);
		}
	}

	$labels = array(
		'delivery' => __( 'Доставка', 'podval-print' ),
		'about'    => __( 'О нас', 'podval-print' ),
		'contacts' => __( 'Контакты', 'podval-print' ),
	);
	foreach ( $labels as $route => $label ) {
		$url = podval_pp_link( 'route:' . $route );
		if ( '' !== $url ) {
			$nav[] = array( 'label' => $label, 'desc' => '', 'url' => $url, 'current' => is_page( podval_route_slug( $route ) ), 'children' => array() );
		}
	}
	return $nav;
}

/**
 * Колонки подвала: [ [ 'title', 'items' => [ [ 'label', 'url' ], … ] ], … ].
 * Области «Футер — магазин» и «Футер — информация» заменяют первые две колонки.
 */
/**
 * Ссылки на соцсети бренда иконками: <ul class="pp-socials">. Нет ни одной — пусто.
 *
 * @param array $args {
 *     @type bool     $labels Подписи рядом с иконками (кнопки-«пилюли»). По умолчанию — только иконки.
 *     @type string   $class  Доп. класс списка: pp-socials--ink (на тёмном фоне).
 *     @type string   $place  Где стоит блок — для аналитики (footer, mobile_menu, contacts…).
 *     @type string[] $only   Только эти сети.
 * }
 */
function podval_pp_socials( array $args = array() ): string {
	$socials = podval_socials( (array) ( $args['only'] ?? array() ) );
	if ( ! $socials ) {
		return '';
	}
	$labels = ! empty( $args['labels'] );
	$class  = 'pp-socials' . ( $labels ? ' pp-socials--labels' : '' ) . ( ! empty( $args['class'] ) ? ' ' . $args['class'] : '' );
	$place  = (string) ( $args['place'] ?? '' );
	$out    = '<ul class="' . esc_attr( $class ) . '">';
	foreach ( $socials as $key => $s ) {
		$out .= '<li><a class="pp-socials__a" href="' . esc_url( $s['url'] ) . '" target="_blank" rel="noopener me"'
			. ' data-social="' . esc_attr( $key ) . '"' . ( $place ? ' data-social-source="' . esc_attr( $place ) . '"' : '' )
			. ( $labels ? '' : ' aria-label="' . esc_attr( $s['label'] ) . '" title="' . esc_attr( $s['label'] ) . '"' ) . '>'
			. podval_pp_icon( $key )
			. ( $labels ? '<span>' . esc_html( $s['label'] ) . '</span>' : '' )
			. '</a></li>';
	}
	return $out . '</ul>';
}

function podval_pp_footer_columns(): array {
	$cols = array();

	$shop = podval_pp_menu_items( 'footer' );
	if ( null === $shop ) {
		$shop = array( array( 'label' => __( 'Каталог', 'podval-print' ), 'url' => podval_pp_link( 'catalog' ) ) );
		$cats = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => true, 'number' => 5, 'orderby' => 'menu_order', 'exclude' => array( (int) get_option( 'default_product_cat' ) ) ) );
		if ( ! is_wp_error( $cats ) ) {
			foreach ( $cats as $cat ) {
				$link = get_term_link( $cat );
				if ( is_string( $link ) ) {
					$shop[] = array( 'label' => $cat->name, 'url' => $link );
				}
			}
		}
	}
	foreach ( podval_pp_landing_links() as $l ) {
		$shop[] = array( 'label' => $l['label'], 'url' => $l['url'] );
	}
	$cols[] = array( 'title' => __( 'Печать', 'podval-print' ), 'items' => $shop );

	$info = podval_pp_menu_items( 'footer_2' );
	if ( null === $info ) {
		$info   = array();
		$routes = array(
			'delivery' => __( 'Доставка и оплата', 'podval-print' ),
			'returns'  => __( 'Гарантия и возврат', 'podval-print' ),
			'about'    => __( 'О нас', 'podval-print' ),
			'oferta'   => __( 'Публичная оферта', 'podval-print' ),
			'privacy'  => __( 'Политика конфиденциальности', 'podval-print' ),
		);
		foreach ( $routes as $route => $label ) {
			$url = podval_pp_link( 'route:' . $route );
			if ( '' !== $url ) {
				$info[] = array( 'label' => $label, 'url' => $url );
			}
		}
	}
	$cols[] = array( 'title' => __( 'Покупателям', 'podval-print' ), 'items' => $info );

	$contact = array();
	$phone   = (string) podval_brand( 'phone' );
	if ( '' !== $phone ) {
		$contact[] = array( 'label' => $phone, 'url' => 'tel:' . podval_brand_tel( $phone ) );
	}
	$email = (string) podval_brand( 'email' );
	if ( '' !== $email ) {
		$contact[] = array( 'label' => $email, 'url' => 'mailto:' . $email );
	}
	$url = podval_pp_link( 'route:contacts' );
	if ( '' !== $url ) {
		$contact[] = array( 'label' => __( 'Все контакты', 'podval-print' ), 'url' => $url );
	}
	$cols[] = array( 'title' => __( 'Связаться', 'podval-print' ), 'items' => $contact );

	return array_values( array_filter( $cols, function ( $c ) {
		return ! empty( $c['items'] );
	} ) );
}

/* =============================================
   ЦЕНЫ В ТЕКСТАХ И ТОВАРЫ
   ============================================= */

/** Текст с шорткодами (цены [podval_price]) → безопасный HTML. */
function podval_pp_text( string $text ): string {
	return wp_kses_post( do_shortcode( $text ) );
}

/** Цена в разметке системы: «от 55 Br». Пусто — цены нет. */
function podval_pp_price_html( ?float $price, string $from = '', string $size = '' ): string {
	if ( null === $price ) {
		return '';
	}
	$class = 'pp-price' . ( $size ? ' pp-price--' . sanitize_html_class( $size ) : '' );
	$out   = '<span class="' . esc_attr( $class ) . '">';
	if ( '' !== $from ) {
		$out .= '<span class="pp-price__from">' . esc_html( $from ) . '</span>';
	}
	return $out . podval_price_money( $price ) . '</span>';
}

/**
 * Товары WooCommerce для витрины главной: по слагу категории.
 *
 * @param string $cat   Слаг категории.
 * @param int    $limit Сколько.
 * @return WC_Product[]
 */
function podval_pp_products( string $cat, int $limit = 4 ): array {
	if ( '' === $cat || ! function_exists( 'wc_get_products' ) ) {
		return array();
	}
	return (array) wc_get_products( array(
		'status'   => 'publish',
		'limit'    => $limit,
		'category' => array( $cat ),
		'orderby'  => 'menu_order',
		'order'    => 'ASC',
	) );
}

/**
 * Карточка товара в разметке системы.
 *
 * @param WC_Product $product Товар.
 * @param string     $button  Текст кнопки.
 * @param bool       $deco    Карточка тёмного раздела.
 */
function podval_pp_product_card( $product, string $button, bool $deco = false ): string {
	$url   = $product->get_permalink();
	$img   = $product->get_image_id() ? wp_get_attachment_image( $product->get_image_id(), 'woocommerce_thumbnail', false, array( 'loading' => 'lazy', 'decoding' => 'async' ) ) : '';
	$price = $product->is_type( 'variable' ) ? $product->get_variation_price( 'min', true ) : $product->get_price();
	$from  = $product->is_type( 'variable' ) ? __( 'от', 'podval-print' ) : '';

	$out  = '<article class="pp-card' . ( $deco ? ' pp-card--deco' : '' ) . '">';
	$out .= '<div class="pp-card__media pp-card__media--sq ' . ( $deco ? 'pp-tex-night' : 'pp-tex-concrete' ) . '">' . ( $img ?: podval_pp_svg( 'tpl-word' ) ) . '</div>';
	$out .= '<div class="pp-card__body"><h3 class="pp-card__title"><a href="' . esc_url( $url ) . '">' . esc_html( $product->get_name() ) . '</a></h3>';
	$short = wp_strip_all_tags( (string) $product->get_short_description() );
	if ( '' !== $short ) {
		$out .= '<p class="pp-card__meta">' . esc_html( wp_trim_words( $short, 14 ) ) . '</p>';
	}
	$out .= '<div class="pp-card__foot">' . podval_pp_price_html( is_numeric( $price ) ? (float) $price : null, $from, 's' );
	$out .= '<a class="pp-btn pp-btn--secondary pp-btn--s" href="' . esc_url( $url ) . '">' . esc_html( $button ) . '</a></div></div></article>';
	return $out;
}

/* =============================================
   СЛУЖЕБНЫЕ СТРАНИЦЫ ПРИ АКТИВАЦИИ ТЕМЫ
   ============================================= */

/**
 * Создаёт черновики служебных страниц со слагами из маршрутов brand.php, если их нет.
 * Текст пишется в редакторе WordPress; пока страница — черновик, ссылки на неё не выводятся.
 */
function podval_pp_create_service_pages(): void {
	$titles = array(
		'about'    => __( 'О нас', 'podval-print' ),
		'contacts' => __( 'Контакты', 'podval-print' ),
		'delivery' => __( 'Доставка и оплата', 'podval-print' ),
		'returns'  => __( 'Гарантия и возврат', 'podval-print' ),
		'oferta'   => __( 'Публичная оферта', 'podval-print' ),
		'privacy'  => __( 'Политика конфиденциальности', 'podval-print' ),
	);
	foreach ( $titles as $route => $title ) {
		$slug = podval_route_slug( $route );
		if ( '' === $slug || false !== strpos( $slug, '/' ) || get_page_by_path( $slug ) ) {
			continue;
		}
		wp_insert_post( array(
			'post_type'   => 'page',
			'post_status' => 'draft',
			'post_title'  => $title,
			'post_name'   => $slug,
		) );
	}
}
add_action( 'after_switch_theme', 'podval_pp_create_service_pages' );

/* =============================================
   КАСТОМАЙЗЕР: картинка первого экрана главной
   front-page.php читает podval_pp_hero_image (ID вложения); без картинки — рисунок футболки.
   ============================================= */
add_action( 'customize_register', function ( WP_Customize_Manager $wp_customize ) {
	$wp_customize->add_section( 'podval_pp_home', array(
		'title'    => 'Главная: первый экран',
		'panel'    => 'podval_panel',
		'priority' => 6,
	) );
	$wp_customize->add_setting( 'podval_pp_hero_image', array(
		'default'           => 0,
		'sanitize_callback' => 'absint',
	) );
	$wp_customize->add_control( new WP_Customize_Media_Control( $wp_customize, 'podval_pp_hero_image', array(
		'label'       => 'Фото футболки на первом экране',
		'description' => 'Вертикальное 4:5, от 1200 px по ширине. Alt берётся из текстов главной.',
		'section'     => 'podval_pp_home',
		'mime_type'   => 'image',
	) ) );
} );

/* =============================================
   КАТАЛОГ И РАЗДЕЛЫ (woocommerce/archive-product.php)
   Тексты — inc/copy-data.php → 'catalog'.
   ============================================= */

/**
 * Настройки текущего раздела каталога: общие подписи + раздел из 'cats'
 * по слагу категории. На общем каталоге — только общие подписи.
 */
function podval_pp_catalog(): array {
	$base = (array) podval_copy( 'catalog', array() );
	$cats = (array) ( $base['cats'] ?? array() );
	unset( $base['cats'] );
	$base['shop_title'] = (string) ( $base['title'] ?? '' );

	$term = function_exists( 'is_product_category' ) && is_product_category() ? get_queried_object() : null;
	if ( ! $term instanceof WP_Term ) {
		return $base + array( 'term' => null );
	}
	$own = (array) ( $cats[ $term->slug ] ?? array() );
	if ( empty( $own['title'] ) ) {
		$own['title'] = $term->name;
	}
	if ( empty( $own['lead'] ) ) {
		$own['lead'] = wp_strip_all_tags( (string) term_description( $term ) );
	}
	return array_merge( $base, $own, array( 'term' => $term ) );
}

/** Раздел с theme = dark (Deadlock) открывается в тёмной теме. */
add_filter( 'podval_pp_body_theme', function ( $theme ) {
	if ( function_exists( 'is_product_category' ) && is_product_category() ) {
		$cfg = podval_pp_catalog();
		if ( 'dark' === ( $cfg['theme'] ?? '' ) ) {
			return 'dark';
		}
	}
	return $theme;
} );

/* Заголовок и описание раздела для поиска — из copy-data, бренд добавляет код. */
add_filter( 'wpseo_title', function ( $title ) {
	if ( function_exists( 'is_product_category' ) && is_product_category() ) {
		$cfg = podval_pp_catalog();
		if ( ! empty( $cfg['seo_title'] ) ) {
			return $cfg['seo_title'] . ' | ' . podval_brand( 'name' );
		}
	}
	return $title;
}, 15 );
add_filter( 'wpseo_metadesc', function ( $desc ) {
	if ( function_exists( 'is_product_category' ) && is_product_category() ) {
		$cfg = podval_pp_catalog();
		if ( ! empty( $cfg['seo_desc'] ) ) {
			return $cfg['seo_desc'];
		}
	}
	return $desc;
}, 15 );
add_filter( 'wpseo_opengraph_title', function ( $title ) {
	return ( function_exists( 'is_product_category' ) && is_product_category() && ! empty( podval_pp_catalog()['seo_title'] ) )
		? podval_pp_catalog()['seo_title'] . ' | ' . podval_brand( 'name' ) : $title;
}, 15 );
add_filter( 'wpseo_opengraph_desc', function ( $desc ) {
	return ( function_exists( 'is_product_category' ) && is_product_category() && ! empty( podval_pp_catalog()['seo_desc'] ) )
		? podval_pp_catalog()['seo_desc'] : $desc;
}, 15 );

/**
 * Блок «короткий ответ» (ShortAnswer): абзац + факты. Пустой — ничего.
 *
 * @param array $answer array( 'text' => …, 'facts' => array( array( подпись, значение ), … ) ).
 * @param string $tag   Подпись бейджа.
 */
function podval_pp_answer( array $answer, string $tag ): string {
	if ( empty( $answer['text'] ) ) {
		return '';
	}
	$out = '<aside class="pp-answer" aria-label="' . esc_attr( $tag ) . '"><span class="pp-badge pp-badge--new pp-answer__tag">' . esc_html( $tag ) . '</span>';
	$out .= '<p>' . podval_pp_text( (string) $answer['text'] ) . '</p>';
	if ( ! empty( $answer['facts'] ) ) {
		$out .= '<dl>';
		foreach ( (array) $answer['facts'] as $fact ) {
			$value = podval_pp_text( (string) ( $fact[1] ?? '' ) );
			if ( '' === trim( wp_strip_all_tags( $value ) ) ) {
				continue;
			}
			$out .= '<div><dt>' . esc_html( (string) ( $fact[0] ?? '' ) ) . '</dt><dd>' . $value . '</dd></div>';
		}
		$out .= '</dl>';
	}
	return $out . '</aside>';
}

/**
 * SEO-текст и FAQ раздела в разметке системы (формат блока — как у podval_copy_render()).
 *
 * @param array $hub    Блок из copy-data: title, sections, benefits, faq.
 * @param array $labels array( 'faq_label' => …, 'faq_title' => … ).
 */
function podval_pp_hub( array $hub, array $labels ): void {
	if ( ! empty( $hub['sections'] ) || ! empty( $hub['benefits'] ) ) {
		echo '<section class="pp-wrap pp-sec pp-split"><div class="pp-split__aside">';
		if ( ! empty( $hub['title'] ) ) {
			echo '<h2 class="pp-h pp-h--2">' . esc_html( $hub['title'] ) . '</h2>';
		}
		echo '</div><div class="pp-split__main pp-prose">';
		foreach ( (array) ( $hub['sections'] ?? array() ) as $s ) {
			if ( ! empty( $s['title'] ) ) {
				echo '<h3>' . esc_html( $s['title'] ) . '</h3>';
			}
			if ( ! empty( $s['text'] ) ) {
				echo '<p>' . podval_pp_text( (string) $s['text'] ) . '</p>'; // phpcs:ignore
			}
		}
		if ( ! empty( $hub['benefits'] ) ) {
			echo '<ul class="pp-checks">';
			foreach ( (array) $hub['benefits'] as $b ) {
				echo '<li>' . podval_pp_icon( 'check', 's' ) . esc_html( $b ) . '</li>'; // phpcs:ignore
			}
			echo '</ul>';
		}
		echo '</div></section>';
	}

	if ( ! empty( $hub['faq'] ) ) {
		echo '<section class="pp-wrap pp-sec pp-split"><div class="pp-split__aside">';
		if ( ! empty( $labels['faq_label'] ) ) {
			echo '<span class="pp-label pp-muted">' . esc_html( $labels['faq_label'] ) . '</span>';
		}
		echo '<h2 class="pp-h pp-h--2">' . esc_html( $labels['faq_title'] ?? '' ) . '</h2></div><div class="pp-split__main pp-faq">';
		foreach ( (array) $hub['faq'] as $n => $item ) {
			echo '<details' . ( 0 === $n ? ' open' : '' ) . '><summary>' . esc_html( $item['q'] ) . '</summary><div class="pp-faq__a">' . podval_pp_text( (string) $item['a'] ) . '</div></details>'; // phpcs:ignore
		}
		echo '</div></section>';
		if ( function_exists( 'podval_seo_faq_schema' ) ) {
			podval_seo_faq_schema( $hub['faq'] );
		}
	}
}
