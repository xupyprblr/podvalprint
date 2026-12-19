<?php
/**
 * Конструктор своего дизайна («индивидуалки» из раздела «Свой дизайн»).
 *
 * Вёрстка — design/screens/Constructor.html и ConstructorStates.html:
 * полноэкранное приложение на URL товара с ?builder=1 — рейка инструментов,
 * панель, холст с зонами печати, низ с ценой и «В корзину».
 *
 * Здесь: маршрут, ассеты, конфиг для assets/js/constructor.js, добавление
 * в корзину (по строке на каждый размер), доплата за второй рукав и
 * сохранение раскладки в заказ. Файлы грузятся общим обработчиком
 * podval_upload_print (functions.php).
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

/* ═══════════════════════════════════════════
   1. КАКОЙ ТОВАР ОТКРЫВАЕТСЯ В КОНСТРУКТОРЕ
   ═══════════════════════════════════════════ */

/**
 * Роли атрибутов вариативного товара: модель, размер, цвет, сторона, рукав.
 * Определяются по названию атрибута — так же, как на карточке товара.
 *
 * @param WC_Product $product Товар.
 * @return array role => [ 'name' => 'Модель', 'key' => sanitize_title, 'options' => [...] ]
 */
function podval_ctor_attr_roles( $product ) {
	$roles = array();
	if ( ! $product || ! $product->is_type( 'variable' ) ) {
		return $roles;
	}
	foreach ( $product->get_attributes() as $key => $attr ) {
		if ( ! $attr instanceof WC_Product_Attribute || ! $attr->get_variation() ) {
			continue;
		}
		$name  = wc_attribute_label( $attr->get_name(), $product );
		$lower = mb_strtolower( $name );
		$role  = '';
		if ( false !== mb_strpos( $lower, 'модел' ) || false !== mb_strpos( $lower, 'крой' ) ) {
			$role = 'model';
		} elseif ( false !== mb_strpos( $lower, 'размер' ) ) {
			$role = 'size';
		} elseif ( false !== mb_strpos( $lower, 'цвет' ) ) {
			$role = 'color';
		} elseif ( false !== mb_strpos( $lower, 'рукав' ) ) {
			$role = 'sleeve';
		} elseif ( false !== mb_strpos( $lower, 'печата' ) || false !== mb_strpos( $lower, 'где' ) || false !== mb_strpos( $lower, 'сторон' ) ) {
			$role = 'side';
		}
		if ( ! $role || isset( $roles[ $role ] ) ) {
			continue;
		}
		$options = $attr->is_taxonomy()
			? wp_list_pluck( $attr->get_terms() ?: array(), 'name' )
			: $attr->get_options();
		$roles[ $role ] = array(
			'name'    => $name,
			'key'     => $key,
			'options' => array_values( array_map( 'strval', (array) $options ) ),
		);
	}
	return $roles;
}

/**
 * Открывается ли товар в конструкторе своего дизайна: товар раздела
 * «Свой дизайн», вариативный, без шаблона и с атрибутами модели и размера.
 */
function podval_ctor_enabled( $product_id ) {
	$product_id = (int) $product_id;
	if ( ! $product_id || ! function_exists( 'wc_get_product' ) ) {
		return false;
	}
	if ( function_exists( 'podval_tpl_product_group' ) && podval_tpl_product_group( $product_id ) ) {
		return false;
	}
	$cat = (string) ( podval_copy( 'home' )['templates']['category'] ?? 'custom-design' );
	if ( ! has_term( $cat ? $cat : 'custom-design', 'product_cat', $product_id ) ) {
		return false;
	}
	$roles = podval_ctor_attr_roles( wc_get_product( $product_id ) );
	return isset( $roles['model'], $roles['size'] );
}

/** Ссылка на конструктор товара. Предвыбор с карточки JS дописывает во фрагмент. */
function podval_ctor_url( $product_id ) {
	return add_query_arg( array( 'builder' => 1 ), get_permalink( $product_id ) );
}

/**
 * Товар, в котором живёт конструктор своего дизайна (раздел «Свой дизайн»):
 * туда же ведут карточки шаблонов на одну футболку.
 *
 * @return int 0, если такого товара нет.
 */
function podval_ctor_main_product() {
	static $id = null;
	if ( null !== $id ) {
		return $id;
	}
	$id  = 0;
	$cat = (string) ( podval_copy( 'home' )['templates']['category'] ?? 'custom-design' );
	$ids = get_posts( array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => 20,
		'fields'         => 'ids',
		'orderby'        => array( 'menu_order' => 'ASC', 'date' => 'ASC' ),
		'tax_query'      => array( array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => $cat ? $cat : 'custom-design' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	foreach ( $ids as $pid ) {
		if ( podval_ctor_enabled( $pid ) ) {
			$id = (int) $pid;
			break;
		}
	}
	return $id;
}

/**
 * Вход в конструктор с карточки шаблона: какой шаблон поставить и с какими
 * стилями (пресет товара). Пустой массив — шаблон в конструктор не встроен
 * (парные) или конструктора нет: тогда остаётся отдельный редактор.
 *
 * @param int $product_id Товар-шаблон.
 * @return array
 */
function podval_ctor_tpl_entry( $product_id ) {
	if ( ! function_exists( 'podval_tpl_product_group' ) || ! podval_ctor_main_product() ) {
		return array();
	}
	$group = podval_tpl_product_group( $product_id );
	$list  = podval_ctor_tpl_list();
	if ( ! $group || ! $list ) {
		return array();
	}
	$preset = function_exists( 'podval_tpl_product_preset' ) ? podval_tpl_product_preset( $product_id, $group ) : array();
	$tpl    = (string) ( $preset['tplId'] ?? '' );
	if ( ! $tpl || ! isset( $list[ $tpl ] ) ) {
		$tpl = '';
		foreach ( array_keys( podval_tpl_by_group( $group ) ) as $id ) {
			if ( isset( $list[ $id ] ) ) {
				$tpl = $id;
				break;
			}
		}
	}
	if ( ! $tpl ) {
		return array();
	}
	return array(
		'tpl'    => $tpl,
		'styles' => is_array( $preset['styles'] ?? null ) ? $preset['styles'] : array(),
	);
}

/**
 * Ссылка «Создать принт» карточки шаблона: конструктор с этим шаблоном.
 * Шаблон и стили — во фрагменте (как предвыбор изделия): страница
 * конструктора остаётся одной для всех и кешируется целиком.
 *
 * @param int   $product_id Товар-шаблон.
 * @param array $garment    Ключи изделия (color / type / size / side).
 * @return string Пусто, если шаблон в конструктор не встроен.
 */
function podval_ctor_tpl_entry_url( $product_id, $garment = array() ) {
	$entry = podval_ctor_tpl_entry( $product_id );
	if ( ! $entry ) {
		return '';
	}
	$frag = array( 'tpl=' . rawurlencode( $entry['tpl'] ) );
	if ( $entry['styles'] ) {
		$pairs = array();
		foreach ( $entry['styles'] as $k => $v ) {
			$pairs[] = sanitize_key( $k ) . ':' . sanitize_key( $v );
		}
		$frag[] = 'st=' . rawurlencode( implode( ',', $pairs ) );
	}
	foreach ( array( 'color', 'type', 'size', 'side' ) as $key ) {
		if ( ! empty( $garment[ $key ] ) ) {
			$frag[] = 'g_' . $key . '=' . rawurlencode( sanitize_key( $garment[ $key ] ) );
		}
	}
	return podval_ctor_url( podval_ctor_main_product() ) . '#' . implode( '&', $frag );
}

/* Старые ссылки на отдельный редактор шаблона (?builder=1 на товаре-шаблоне)
   ведут в конструктор, если шаблон в нём есть. Предвыбор изделия из
   фрагмента сервер не видит — он теряется, шаблон остаётся. */
add_action( 'template_redirect', function () {
	if ( ! function_exists( 'is_product' ) || ! is_product() || ! function_exists( 'podval_tpl_builder_requested' ) || ! podval_tpl_builder_requested() ) {
		return;
	}
	$url = podval_ctor_tpl_entry_url( get_queried_object_id() );
	if ( $url ) {
		wp_safe_redirect( $url, 302 );
		exit;
	}
} );

/* Маршрут: тот же ?builder=1, что у конструктора шаблонов (noindex, кеш
   WP-Optimize и белый список параметра настроены в inc/tpl-builder.php). */
add_filter( 'template_include', function( $template ) {
	if ( ! function_exists( 'is_product' ) || ! is_product() || ! function_exists( 'podval_tpl_builder_requested' ) || ! podval_tpl_builder_requested() ) {
		return $template;
	}
	if ( ! podval_ctor_enabled( get_queried_object_id() ) ) {
		return $template;
	}
	$custom = get_stylesheet_directory() . '/page-constructor.php';
	return file_exists( $custom ) ? $custom : $template;
}, 97 );

/* ═══════════════════════════════════════════
   2. ДАННЫЕ ДЛЯ КЛИЕНТА
   ═══════════════════════════════════════════ */

/** Цвета изделий: название → HEX точки и светлая ли ткань (какой мокап брать). */
function podval_ctor_color_map() {
	return array(
		'белый'      => array( '#ffffff', true ),
		'молочный'   => array( '#f6f0e2', true ),
		'песочный'   => array( '#d8c7a6', true ),
		'бежевый'    => array( '#d4b896', true ),
		'серый'      => array( '#9a9a96', true ),
		'черный'     => array( '#151515', false ),
		'чёрный'     => array( '#151515', false ),
		'графит'     => array( '#4a4a48', false ),
		'графитовый' => array( '#4a4a48', false ),
		'тёмно-синий' => array( '#1f2a44', false ),
		'темно-синий' => array( '#1f2a44', false ),
		'хаки'       => array( '#5d5f45', false ),
		'бордовый'   => array( '#5c1a24', false ),
	);
}

/**
 * Зоны печати. rect — доли квадратного мокапа вида (assets/img/pp/ctor/),
 * cm — размер зоны на изделии. Масштаб «см → пиксели» считается из них же,
 * поэтому формат принта (A6–A3) и разрешение считаются честно.
 * body — где на виде ткань без швов: в его пределах рамку зоны можно двигать,
 * а со скрытой рамкой принт проверяется по нему. Без body рамка неподвижна.
 */
function podval_ctor_zones() {
	$c = (array) podval_copy( 'constructor' );
	$l = (array) ( $c['zones'] ?? array() );

	// Место рамки и ткани на мокапе каждого кроя (замерено по assets/img/pp/ctor/).
	// Масштаб «см → доли вида» у кроя свой: rect.w / cm.w.
	$r = function ( $x, $y, $w, $h ) { return array( 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h ); };
	$sleeve = array(
		'classic'  => array( 'rect' => $r( 0.36, 0.36, 0.342, 0.38 ), 'body' => $r( 0.27, 0.06, 0.6, 0.76 ) ),
		'oversize' => array( 'rect' => $r( 0.358, 0.37, 0.324, 0.36 ), 'body' => $r( 0.2, 0.05, 0.66, 0.8 ) ),
	);
	// Правый рукав — зеркало левого.
	$mirror = function ( $set ) {
		foreach ( $set as $cut => $g ) {
			foreach ( array( 'rect', 'body' ) as $k ) {
				$set[ $cut ][ $k ]['x'] = round( 1 - $g[ $k ]['x'] - $g[ $k ]['w'], 4 );
			}
		}
		return $set;
	};
	$zones = array(
		array(
			'key' => 'front', 'label' => $l['front'] ?? 'Перед', 'view' => 'front', 'mirror' => false,
			'cm'  => array( 'w' => 30, 'h' => 40 ),
			'geo' => array(
				'classic'  => array( 'rect' => $r( 0.327, 0.286, 0.346, 0.46 ), 'body' => $r( 0.215, 0.2, 0.57, 0.71 ) ),
				'oversize' => array( 'rect' => $r( 0.361, 0.235, 0.278, 0.37 ), 'body' => $r( 0.235, 0.17, 0.53, 0.74 ) ),
			),
		),
		array(
			'key' => 'back', 'label' => $l['back'] ?? 'Спина', 'view' => 'back', 'mirror' => false,
			'cm'  => array( 'w' => 30, 'h' => 40 ),
			'geo' => array(
				'classic'  => array( 'rect' => $r( 0.327, 0.22, 0.346, 0.46 ), 'body' => $r( 0.215, 0.16, 0.57, 0.75 ) ),
				'oversize' => array( 'rect' => $r( 0.361, 0.182, 0.278, 0.37 ), 'body' => $r( 0.235, 0.14, 0.53, 0.77 ) ),
			),
		),
		array( 'key' => 'left', 'label' => $l['left'] ?? 'Левый рукав', 'view' => 'sleeve', 'mirror' => false, 'cm' => array( 'w' => 9, 'h' => 10 ), 'geo' => $sleeve ),
		array( 'key' => 'right', 'label' => $l['right'] ?? 'Правый рукав', 'view' => 'sleeve', 'mirror' => true, 'cm' => array( 'w' => 9, 'h' => 10 ), 'geo' => $mirror( $sleeve ) ),
	);
	foreach ( $zones as &$z ) {
		$z['zoom'] = 1;
		$z['rect'] = $z['geo']['classic']['rect'];
		$z['body'] = $z['geo']['classic']['body'];
	}
	unset( $z );
	return $zones;
}

/**
 * Мокапы: assets/img/pp/ctor/tee-<classic|oversize>-<white|black>-<front|back|sleeve>.webp,
 * квадрат с прозрачным фоном. Перед и спина — от 800 px, рукав крупным планом — 1024 px.
 * Цвета, кроме чёрного, получаются умножением по белому мокапу.
 */
function podval_ctor_images() {
	$base = get_template_directory_uri() . '/assets/img/pp/ctor/';
	$out  = array();
	foreach ( array( 'classic', 'oversize' ) as $cut ) {
		foreach ( array( 'white', 'black' ) as $tone ) {
			foreach ( array( 'front', 'back', 'sleeve' ) as $view ) {
				$out[ $cut ][ $tone ][ $view ] = $base . 'tee-' . $cut . '-' . $tone . '-' . $view . '.webp';
			}
		}
	}
	return $out;
}

/** Шрифты надписей: свои файлы темы + рукописные из настроек шаблонов. */
function podval_ctor_fonts() {
	$fonts = array(
		array( 'family' => 'Onest',       'label' => 'Onest',      'weight' => 800, 'cat' => 'sans' ),
		array( 'family' => 'Golos Text',  'label' => 'Golos',      'weight' => 600, 'cat' => 'sans' ),
		array( 'family' => 'Montserrat',  'label' => 'Montserrat', 'weight' => 700, 'cat' => 'sans' ),
		array( 'family' => 'Rubik',       'label' => 'Rubik',      'weight' => 700, 'cat' => 'sans' ),
		array( 'family' => 'Exo 2',       'label' => 'Exo 2',      'weight' => 700, 'cat' => 'sans' ),
		array( 'family' => 'Oswald',      'label' => 'Oswald',     'weight' => 600, 'cat' => 'sans' ),
		array( 'family' => 'Bitter',      'label' => 'Bitter',     'weight' => 800, 'cat' => 'serif' ),
		array( 'family' => 'Playfair Display', 'label' => 'Playfair', 'weight' => 800, 'cat' => 'serif' ),
		array( 'family' => 'Lora',        'label' => 'Lora',       'weight' => 700, 'cat' => 'serif' ),
		array( 'family' => 'Horizon',     'label' => 'Horizon',    'weight' => 700, 'cat' => 'display' ),
		array( 'family' => 'Russo One',   'label' => 'Russo One',  'weight' => 400, 'cat' => 'display' ),
		array( 'family' => 'Unbounded',   'label' => 'Unbounded',  'weight' => 800, 'cat' => 'display' ),
		array( 'family' => 'Rubik Mono One', 'label' => 'Rubik Mono', 'weight' => 400, 'cat' => 'display' ),
		array( 'family' => 'Press Start 2P', 'label' => 'Пиксельный', 'weight' => 400, 'cat' => 'display' ),
		array( 'family' => 'Caveat',      'label' => 'Caveat',     'weight' => 700, 'cat' => 'script' ),
		array( 'family' => 'Lobster',     'label' => 'Lobster',    'weight' => 400, 'cat' => 'script' ),
		array( 'family' => 'Pacifico',    'label' => 'Pacifico',   'weight' => 400, 'cat' => 'script' ),
		array( 'family' => 'Bad Script',  'label' => 'Bad Script', 'weight' => 400, 'cat' => 'script' ),
		array( 'family' => 'Amatic SC',   'label' => 'Amatic',     'weight' => 700, 'cat' => 'script' ),
		array( 'family' => 'JetBrains Mono', 'label' => 'JetBrains Mono', 'weight' => 700, 'cat' => 'mono' ),
	);
	if ( function_exists( 'podval_tpl_script_fonts' ) ) {
		foreach ( podval_tpl_script_fonts() as $f ) {
			$fonts[] = array( 'family' => $f['family'], 'label' => $f['label'], 'weight' => 400, 'url' => $f['url'], 'cat' => 'script' );
		}
	}
	return $fonts;
}

/**
 * Палитра надписей: три ряда — нейтральные и земляные, тёплые, холодные.
 * DTF печатает любой цвет, поэтому рядом с палитрой есть и свой цвет.
 * Флуоресцентных и металлик-тонов нет: плёнка их не передаёт.
 */
function podval_ctor_text_colors() {
	$rows = array(
		'#ffffff' => 'Белый', '#f3ead8' => 'Молочный', '#c9c9c9' => 'Светло-серый', '#8a8a8a' => 'Серый', '#3d3d3d' => 'Графит',
		'#121212' => 'Чёрный', '#d9b98c' => 'Бежевый', '#a8804f' => 'Песочный', '#6b4226' => 'Коричневый', '#6b6b3a' => 'Хаки',
		'#fff07a' => 'Лимонный', '#ffd60a' => 'Жёлтый', '#e8a317' => 'Горчичный', '#ff7a00' => 'Оранжевый', '#ff6b5a' => 'Коралловый',
		'#d7263d' => 'Красный', '#7a1426' => 'Бордовый', '#ff9ebb' => 'Розовый', '#e0218a' => 'Фуксия', '#6a2c91' => 'Фиолетовый',
		'#b9a3e3' => 'Лавандовый', '#9be3c4' => 'Мятный', '#8ccf3f' => 'Салатовый', '#2f6b1c' => 'Зелёный', '#0f8a5f' => 'Изумрудный',
		'#1aa6a6' => 'Бирюзовый', '#8fd3ff' => 'Небесный', '#5b88e6' => 'Голубой', '#1f4fbf' => 'Синий', '#14213d' => 'Тёмно-синий',
	);
	$out = array();
	foreach ( $rows as $hex => $label ) {
		$out[] = array( 'hex' => $hex, 'label' => $label );
	}
	return $out;
}

/** Иконки, которые панели рисуют в JS. */
function podval_ctor_icon_names() {
	return array( 'upload', 'warning', 'check', 'close', 'trash', 'plus', 'minus', 'image', 'text', 'info', 'eye', 'eye-off', 'lock', 'move', 'orient', 'external', 'refresh', 'ruler', 'phone', 'chevron-down', 'chevron-left', 'note', 'frame', 'edit', 'more', 'align-left', 'align-center', 'align-right', 'template', 'layers' );
}

/**
 * Конфиг window.PodvalCtor.
 *
 * @param int $product_id Товар.
 * @return array
 */
function podval_ctor_frontend_config( $product_id ) {
	$product = wc_get_product( $product_id );
	$roles   = podval_ctor_attr_roles( $product );
	$c       = (array) podval_copy( 'constructor' );
	$reg     = podval_prices();

	// Значения стороны и рукава — по смыслу, а не по точному тексту.
	$side_map = array();
	foreach ( (array) ( $roles['side']['options'] ?? array() ) as $opt ) {
		$o = mb_strtolower( $opt );
		if ( false !== mb_strpos( $o, 'обе' ) ) {
			$side_map['both'] = $opt;
		} elseif ( false !== mb_strpos( $o, 'зад' ) || false !== mb_strpos( $o, 'спин' ) ) {
			$side_map['back'] = $opt;
		} else {
			$side_map['front'] = $opt;
		}
	}
	$sleeve_map = array();
	foreach ( (array) ( $roles['sleeve']['options'] ?? array() ) as $opt ) {
		$sleeve_map[ 'нет' === mb_strtolower( $opt ) ? 'no' : 'yes' ] = $opt;
	}

	// Вариации: модель × размер × сторона × рукав → цена. Цвет обычно «любой».
	$variations = array();
	foreach ( $product->get_children() as $vid ) {
		$v = wc_get_product( $vid );
		if ( ! $v || ! $v->is_purchasable() ) {
			continue;
		}
		$a   = $v->get_attributes();
		$row = array(
			'id'    => (int) $vid,
			'price' => (float) $v->get_price(),
			'stock' => $v->is_in_stock(),
		);
		foreach ( array( 'model', 'size', 'color', 'side', 'sleeve' ) as $role ) {
			if ( isset( $roles[ $role ] ) ) {
				$row[ $role ] = (string) ( $a[ $roles[ $role ]['key'] ] ?? '' );
			}
		}
		$variations[] = $row;
	}

	// Модели: подпись и описание из copy-data, «от» — минимальная цена вариаций.
	$model_copy = (array) ( $c['models'] ?? array() );
	$models     = array();
	foreach ( (array) ( $roles['model']['options'] ?? array() ) as $opt ) {
		$min = null;
		foreach ( $variations as $row ) {
			if ( ( $row['model'] ?? '' ) === $opt && ( ! isset( $row['side'], $side_map['front'] ) || $row['side'] === $side_map['front'] ) ) {
				$min = null === $min ? $row['price'] : min( $min, $row['price'] );
			}
		}
		$mk       = mb_strtolower( $opt );
		$models[] = array(
			'value' => $opt,
			'label' => $model_copy[ $mk ]['label'] ?? $opt,
			'desc'  => $model_copy[ $mk ]['desc'] ?? '',
			'from'  => $min,
			'noun'  => $model_copy[ $mk ]['noun'] ?? $opt,
			// Какой мокап и какие зоны: оверсайз — свой крой, остальное — классика.
			'cut'   => false !== mb_strpos( $mk, 'овер' ) ? 'oversize' : 'classic',
		);
	}

	$cmap   = podval_ctor_color_map();
	$colors = array();
	foreach ( (array) ( $roles['color']['options'] ?? array() ) as $opt ) {
		$def      = $cmap[ mb_strtolower( $opt ) ] ?? array( '#cccccc', true );
		$colors[] = array( 'value' => $opt, 'hex' => $def[0], 'light' => (bool) $def[1] );
	}

	$sizes = array();
	foreach ( (array) ( $reg['sizes'] ?? array() ) as $k => $s ) {
		$sizes[] = array( 'key' => $k, 'w' => (float) $s['w'], 'h' => (float) $s['h'] );
	}

	// Шаблоны — пока ссылками в их конструктор; встроим в холст следующим этапом.
	$tpl_links = array();
	$q         = get_posts( array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => 12,
		'meta_key'       => '_podval_tpl_group', // phpcs:ignore WordPress.DB.SlowDBQuery
		'fields'         => 'ids',
	) );
	foreach ( $q as $pid ) {
		$tpl_links[] = array(
			'title' => get_the_title( $pid ),
			'url'   => function_exists( 'podval_tpl_builder_url' ) ? podval_tpl_builder_url( $pid ) : get_permalink( $pid ),
			'img'   => get_the_post_thumbnail_url( $pid, 'woocommerce_thumbnail' ) ?: '',
		);
	}

	$days = 7;
	$pfc  = get_option( 'pfc_settings' );
	if ( is_array( $pfc ) && ! empty( $pfc['orphan_days'] ) ) {
		$days = (int) $pfc['orphan_days'];
	}

	return array(
		'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
		'nonce'       => wp_create_nonce( 'podval_nonce' ),
		'cartUrl'     => wc_get_cart_url(),
		'productId'   => (int) $product_id,
		'productName' => $product->get_name(),
		'roles'       => array_map( function ( $r ) { return $r['name']; }, $roles ),
		'side'        => $side_map,
		'sleeve'      => $sleeve_map,
		'models'      => $models,
		'sizes'       => (array) ( $roles['size']['options'] ?? array() ),
		'colors'      => $colors,
		'variations'  => $variations,
		'sleeveExtra' => (float) ( podval_price_placement( 'sleeve' ) ?? 0 ),
		'zones'       => podval_ctor_zones(),
		'images'      => podval_ctor_images(),
		'printSizes'  => $sizes,
		'dpiGood'     => 150,
		'dpiMin'      => 100,
		'maxMb'       => 25,
		'serverMax'   => (int) wp_max_upload_size(),
		'exts'        => array( 'png', 'jpg', 'jpeg', 'webp', 'pdf', 'svg', 'tif', 'tiff', 'psd', 'ai', 'eps' ),
		'uploadsDays' => $days,
		'fonts'       => podval_ctor_fonts(),
		'textColors'  => podval_ctor_text_colors(),
		// Телефон: ряд частых цветов надписи, остальные — по «Ещё».
		'textQuick'   => array( '#ffffff', '#121212', '#d7263d', '#ffd60a', '#ff7a00', '#1f4fbf', '#2f6b1c', '#e0218a' ),
		'templates'   => $tpl_links,
		'bulkFrom'    => 5,
		'contact'     => array( 'telegram' => (string) podval_brand( 'telegram' ), 'phone' => (string) podval_brand( 'phone' ) ),
		'icons'       => array_combine( podval_ctor_icon_names(), array_map( function ( $n ) { return podval_pp_icon( $n, 's' ); }, podval_ctor_icon_names() ) ),
		'copy'        => $c,
	);
}

/* ═══════════════════════════════════════════
   3. АССЕТЫ
   ═══════════════════════════════════════════ */

add_action( 'wp_enqueue_scripts', function() {
	if ( ! function_exists( 'is_product' ) || ! is_product() || ! function_exists( 'podval_tpl_builder_requested' ) || ! podval_tpl_builder_requested() ) {
		return;
	}
	$product_id = get_queried_object_id();
	if ( ! podval_ctor_enabled( $product_id ) ) {
		return;
	}
	$ver = wp_get_theme()->get( 'Version' );
	$uri = get_template_directory_uri();

	wp_enqueue_style( 'podval-style-constructor', $uri . '/assets/css/style-constructor.css', array( 'podval-pp-bundle' ), $ver );

	// Шаблоны внутри конструктора: движок tpl-builder во встроенном режиме.
	// Грузится раньше конструктора — тот при старте восстанавливает слой шаблона.
	$deps = array();
	$tpl  = podval_ctor_tpl_config( $product_id );
	if ( $tpl ) {
		wp_enqueue_style( 'podval-style-tpl-builder', $uri . '/assets/css/style-tpl-builder.css', array( 'podval-pp-bundle' ), $ver );
		$tjs = function_exists( 'podval_js_file' ) ? podval_js_file( 'tpl-builder.js' ) : $uri . '/assets/js/tpl-builder.js';
		wp_enqueue_script( 'podval-tpl-builder', $tjs, array(), $ver, true );
		wp_localize_script( 'podval-tpl-builder', 'PodvalTpl', $tpl );
		$deps[] = 'podval-tpl-builder';
	}

	$js = function_exists( 'podval_js_file' ) ? podval_js_file( 'constructor.js' ) : $uri . '/assets/js/constructor.js';
	wp_enqueue_script( 'podval-constructor', $js, $deps, $ver, true );
	wp_localize_script( 'podval-constructor', 'PodvalCtor', podval_ctor_frontend_config( $product_id ) );
}, 20 );

/**
 * Шаблоны на одну футболку для конструктора: все группы, кроме парных
 * (пара — две футболки, пока живёт в отдельном редакторе шаблона).
 *
 * @return array id => шаблон из реестра + 'group'.
 */
function podval_ctor_tpl_list() {
	if ( ! function_exists( 'podval_tpl_groups' ) || ! function_exists( 'podval_tpl_by_group' ) ) {
		return array();
	}
	$out = array();
	foreach ( array_keys( podval_tpl_groups() ) as $group ) {
		if ( '' === $group || 'couple' === $group ) {
			continue;
		}
		foreach ( podval_tpl_by_group( $group ) as $id => $tpl ) {
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array_merge( $tpl, array( 'group' => $group ) );
			}
		}
	}
	return $out;
}

/**
 * Конфиг PodvalTpl для встроенного режима: те же поля, что у отдельного
 * редактора, плюс embed и группы для фильтра в панели «Шаблоны».
 *
 * @param int $product_id ID товара конструктора.
 * @return array Пустой, если шаблонов нет.
 */
function podval_ctor_tpl_config( $product_id ) {
	$list = podval_ctor_tpl_list();
	if ( ! $list || ! function_exists( 'podval_tpl_frontend_config' ) || ! function_exists( 'podval_tpl_client_template' ) ) {
		return array();
	}
	$cfg    = podval_tpl_frontend_config( $product_id, '' );
	$groups = podval_tpl_groups();
	$cfg['templates'] = array();
	$cfg['groups']    = array();
	foreach ( $list as $id => $tpl ) {
		$cfg['templates'][ $id ] = array_merge( podval_tpl_client_template( $tpl ), array( 'group' => $tpl['group'] ) );
		$cfg['groups'][ $tpl['group'] ] = (string) ( $groups[ $tpl['group'] ] ?? $tpl['group'] );
	}
	$cfg['preset'] = array( 'tplId' => '', 'styles' => (object) array(), 'lock' => false );
	$cfg['embed']  = true;
	return $cfg;
}

/* ═══════════════════════════════════════════
   4. КОРЗИНА
   ═══════════════════════════════════════════ */

add_action( 'wp_ajax_podval_ctor_add_to_cart', 'podval_ctor_add_to_cart' );
add_action( 'wp_ajax_nopriv_podval_ctor_add_to_cart', 'podval_ctor_add_to_cart' );

/** Число в диапазоне. */
function podval_ctor_num( $v, $min, $max ) {
	$v = (float) $v;
	return round( max( $min, min( $max, $v ) ), 4 );
}

/**
 * Раскладка из конструктора: зоны → объекты (картинка или текст) с
 * координатами в сантиметрах от левого верхнего угла зоны.
 */
function podval_ctor_sanitize_layout( $raw ) {
	$zones = wp_list_pluck( podval_ctor_zones(), 'key' );
	$out   = array();
	if ( ! is_array( $raw ) ) {
		return $out;
	}
	foreach ( $raw as $zone => $objects ) {
		$zone = sanitize_key( $zone );
		if ( ! in_array( $zone, $zones, true ) || ! is_array( $objects ) ) {
			continue;
		}
		$list = array();
		foreach ( array_slice( $objects, 0, 30 ) as $o ) {
			if ( ! is_array( $o ) ) {
				continue;
			}
			$type = ( $o['type'] ?? '' ) === 'text' ? 'text' : 'image';
			$item = array(
				'type'  => $type,
				'x'     => podval_ctor_num( $o['x'] ?? 0, -200, 200 ),
				'y'     => podval_ctor_num( $o['y'] ?? 0, -200, 200 ),
				'w'     => podval_ctor_num( $o['w'] ?? 0, 0, 200 ),
				'h'     => podval_ctor_num( $o['h'] ?? 0, 0, 200 ),
				'rot'   => podval_ctor_num( $o['rot'] ?? 0, -360, 360 ),
				'size'  => sanitize_text_field( (string) ( $o['size'] ?? '' ) ),
			);
			if ( 'image' === $type ) {
				$item['file'] = absint( $o['file'] ?? 0 );
				$item['name'] = sanitize_file_name( (string) ( $o['name'] ?? '' ) );
				$item['dpi']  = absint( $o['dpi'] ?? 0 );
				$item['nobg'] = ! empty( $o['nobg'] );
			} else {
				$item['text']   = mb_substr( sanitize_textarea_field( (string) ( $o['text'] ?? '' ) ), 0, 300 );
				$item['font']   = sanitize_text_field( (string) ( $o['font'] ?? '' ) );
				$item['color']  = sanitize_hex_color( (string) ( $o['color'] ?? '' ) ) ?: '#ffffff';
				$item['stroke'] = ! empty( $o['stroke'] );
				$item['sc']     = $item['stroke'] ? ( sanitize_hex_color( (string) ( $o['sc'] ?? '' ) ) ?: '' ) : '';
				$item['ls']     = max( -0.1, min( 0.6, round( (float) ( $o['ls'] ?? 0 ), 2 ) ) );
				$item['align']  = in_array( ( $o['align'] ?? '' ), array( 'left', 'center', 'right' ), true ) ? $o['align'] : 'center';
			}
			$list[] = $item;
		}
		if ( $list ) {
			$out[ $zone ] = $list;
		}
	}
	return $out;
}

function podval_ctor_add_to_cart() {
	check_ajax_referer( 'podval_nonce', '_wpnonce' );

	$product_id = absint( $_POST['product_id'] ?? 0 );
	if ( ! $product_id || ! podval_ctor_enabled( $product_id ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
		wp_send_json_error( array( 'message' => 'Товар не найден.' ) );
	}
	if ( WC()->session && ! WC()->session->has_session() ) {
		WC()->session->set_customer_session_cookie( true );
	}

	$product = wc_get_product( $product_id );
	$roles   = podval_ctor_attr_roles( $product );
	$cfg     = podval_ctor_frontend_config( $product_id );

	$model = sanitize_text_field( wp_unslash( $_POST['model'] ?? '' ) );
	$color = sanitize_text_field( wp_unslash( $_POST['color'] ?? '' ) );
	$qty   = array();
	foreach ( (array) ( $_POST['qty'] ?? array() ) as $size => $n ) {
		$size = sanitize_text_field( wp_unslash( $size ) );
		$n    = max( 0, min( 500, (int) $n ) );
		if ( $n && in_array( $size, $cfg['sizes'], true ) ) {
			$qty[ $size ] = $n;
		}
	}
	if ( ! $qty ) {
		wp_send_json_error( array( 'message' => 'Выберите размер и количество.' ) );
	}

	$layout = podval_ctor_sanitize_layout( json_decode( wp_unslash( (string) ( $_POST['layout'] ?? '' ) ), true ) );
	if ( ! $layout ) {
		wp_send_json_error( array( 'message' => 'Добавьте принт хотя бы на одну сторону.' ) );
	}

	$front   = isset( $layout['front'] );
	$back    = isset( $layout['back'] );
	$sleeves = (int) isset( $layout['left'] ) + (int) isset( $layout['right'] );
	$side    = $front && $back ? 'both' : ( $back ? 'back' : 'front' );
	if ( ! $front && ! $back ) {
		$side = 'front'; // только рукава: сторона печати — по умолчанию
	}

	// Файлы: первая картинка зоны — основной файл стороны, остальное — доп. файлы.
	$files = array();
	$extra = array();
	$texts = array();
	foreach ( $layout as $zone => $objs ) {
		$slot = in_array( $zone, array( 'left', 'right' ), true ) ? 'sleeve' : $zone;
		foreach ( $objs as $o ) {
			if ( 'image' === $o['type'] && $o['file'] ) {
				if ( ! isset( $files[ $slot ] ) ) {
					$files[ $slot ] = $o['file'];
				} elseif ( ! in_array( $o['file'], $extra, true ) && $files[ $slot ] !== $o['file'] ) {
					$extra[] = $o['file'];
				}
			} elseif ( 'text' === $o['type'] && '' !== $o['text'] ) {
				$texts[ $slot ] = trim( ( $texts[ $slot ] ?? '' ) . ' / ' . str_replace( array( "\r\n", "\n" ), ' ', $o['text'] ), ' /' );
			}
		}
	}
	$preview_id = 0;
	foreach ( (array) json_decode( wp_unslash( (string) ( $_POST['previews'] ?? '' ) ), true ) as $pid ) {
		$pid = absint( $pid );
		if ( $pid && get_post_meta( $pid, '_podval_print_upload', true ) && ! in_array( $pid, $extra, true ) ) {
			$extra[] = $pid;
			// Первое превью (перед, если он есть) — картинка строки в корзине.
			$preview_id = $preview_id ? $preview_id : $pid;
		}
	}
	// Файлы принимаем только свои — загруженные через podval_upload_print.
	$own   = function ( $id ) { return (bool) get_post_meta( (int) $id, '_podval_print_upload', true ); };
	$files = array_filter( $files, $own );
	$extra = array_values( array_filter( $extra, $own ) );

	// Сдвиг рамки от места по умолчанию, см (вправо и вниз — плюс).
	$offsets = array();
	foreach ( (array) json_decode( wp_unslash( (string) ( $_POST['offsets'] ?? '' ) ), true ) as $zone => $off ) {
		$zone = sanitize_key( $zone );
		if ( isset( $layout[ $zone ] ) && is_array( $off ) ) {
			$x    = podval_ctor_num( $off['x'] ?? 0, -60, 60 );
			$y    = podval_ctor_num( $off['y'] ?? 0, -60, 60 );
			$rot  = (int) podval_ctor_num( $off['rot'] ?? 0, -90, 90 );
			$land = ! empty( $off['land'] );
			if ( $x || $y || $rot || $land ) {
				$offsets[ $zone ] = array( 'x' => round( $x, 1 ), 'y' => round( $y, 1 ), 'rot' => $rot, 'land' => $land );
			}
		}
	}
	$frame   = ! empty( $_POST['frame'] );
	$approve = ! empty( $_POST['approve'] );

	$comment = sanitize_textarea_field( wp_unslash( $_POST['comment'] ?? '' ) );
	$key     = 'ctor_' . md5( wp_json_encode( $layout ) . microtime( true ) );
	$added   = 0;

	if ( function_exists( 'wc_clear_notices' ) ) {
		wc_clear_notices();
	}
	foreach ( $qty as $size => $n ) {
		$vid = 0;
		foreach ( $cfg['variations'] as $row ) {
			if ( ( $row['model'] ?? '' ) !== $model || ( $row['size'] ?? '' ) !== $size ) {
				continue;
			}
			if ( isset( $row['side'] ) && '' !== $row['side'] && isset( $cfg['side'][ $side ] ) && $row['side'] !== $cfg['side'][ $side ] ) {
				continue;
			}
			if ( isset( $row['sleeve'] ) && '' !== $row['sleeve'] && $cfg['sleeve'] && $row['sleeve'] !== ( $cfg['sleeve'][ $sleeves ? 'yes' : 'no' ] ?? '' ) ) {
				continue;
			}
			if ( isset( $row['color'] ) && '' !== $row['color'] && $row['color'] !== $color ) {
				continue;
			}
			$vid = $row['id'];
			break;
		}
		if ( ! $vid ) {
			wp_send_json_error( array( 'message' => sprintf( 'Размер %s в этой модели сейчас недоступен.', $size ) ) );
		}
		$attrs = wc_get_product_variation_attributes( $vid );
		foreach ( $attrs as $ak => $av ) {
			if ( '' !== $av ) {
				continue;
			}
			$k = preg_replace( '/^attribute_/', '', $ak );
			foreach ( array( 'model' => $model, 'size' => $size, 'color' => $color ) as $role => $val ) {
				if ( isset( $roles[ $role ] ) && sanitize_title( $roles[ $role ]['key'] ) === sanitize_title( $k ) ) {
					$attrs[ $ak ] = $val;
				}
			}
		}
		$data = array(
			'podval_artwork' => array(
				'files'       => $files,
				'extra_files' => $extra,
				'layout'      => array(),
				'texts'       => $texts,
				'comment'     => $comment,
				'skipped'     => false,
			),
			'podval_ctor'    => array(
				'layout'  => $layout,
				'sleeves' => $sleeves,
				'color'   => $color,
				'key'     => $key,
				'preview_id' => $preview_id,
				'offsets' => $offsets,
				'frame'   => $frame,
				'approve' => $approve,
			),
			'unique_key'     => $key . '_' . sanitize_key( $size ),
		);
		if ( WC()->cart->add_to_cart( $product_id, $n, $vid, $attrs, $data ) ) {
			$added += $n;
		}
	}
	if ( function_exists( 'wc_clear_notices' ) ) {
		wc_clear_notices();
	}
	if ( ! $added ) {
		wp_send_json_error( array( 'message' => 'Не удалось добавить в корзину. Попробуйте ещё раз или напишите нам.' ) );
	}
	WC()->cart->calculate_totals();
	if ( WC()->session ) {
		WC()->session->save_data();
	}
	wp_send_json_success( array( 'cart_count' => WC()->cart->get_cart_contents_count(), 'url' => wc_get_cart_url() ) );
}

add_filter( 'woocommerce_get_cart_item_from_session', function( $item, $values ) {
	if ( isset( $values['podval_ctor'] ) ) {
		$item['podval_ctor'] = $values['podval_ctor'];
	}
	return $item;
}, 10, 2 );

/* Второй рукав: у вариаций есть только «рукав да/нет», цена второго —
   из реестра (placements → sleeve). */
add_action( 'woocommerce_before_calculate_totals', function( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['podval_ctor'] ) || (int) ( $item['podval_ctor']['sleeves'] ?? 0 ) < 2 || empty( $item['variation_id'] ) ) {
			continue;
		}
		$base = wc_get_product( $item['variation_id'] );
		if ( $base ) {
			$item['data']->set_price( (float) $base->get_price() + (float) ( podval_price_placement( 'sleeve' ) ?? 0 ) );
		}
	}
}, 30 );

/* В корзине и оформлении: где печать и в каком формате. */
add_filter( 'woocommerce_get_item_data', function( $data, $item ) {
	if ( empty( $item['podval_ctor']['layout'] ) ) {
		return $data;
	}
	$labels = wp_list_pluck( podval_ctor_zones(), 'label', 'key' );
	$parts  = array();
	foreach ( $item['podval_ctor']['layout'] as $zone => $objs ) {
		$sizes = array_unique( array_filter( wp_list_pluck( $objs, 'size' ) ) );
		$parts[] = ( $labels[ $zone ] ?? $zone ) . ( $sizes ? ' ' . implode( '/', $sizes ) : '' );
	}
	$data[] = array( 'key' => 'Печать', 'value' => implode( ', ', $parts ) );
	$nobg = array();
	foreach ( $item['podval_ctor']['layout'] as $objs ) {
		foreach ( $objs as $o ) {
			if ( ! empty( $o['nobg'] ) ) {
				$nobg[] = $o['name'] ?? '';
			}
		}
	}
	if ( $nobg ) {
		$b      = (array) ( podval_copy( 'constructor' )['bg'] ?? array() );
		$data[] = array( 'key' => $b['cart'] ?? '', 'value' => implode( ', ', array_unique( array_filter( $nobg ) ) ) ?: ( $b['cart_v'] ?? '' ) );
	}
	if ( ! empty( $item['podval_ctor']['approve'] ) ) {
		$s      = (array) ( podval_copy( 'constructor' )['summary'] ?? array() );
		$data[] = array( 'key' => $s['approve'] ?? '', 'value' => $s['approve_v'] ?? '' );
	}
	return $data;
}, 20, 2 );

/* В заказ: полная раскладка — для дизайнера. */
add_action( 'woocommerce_checkout_create_order_line_item', function( $item, $key, $values ) {
	if ( ! empty( $values['podval_ctor']['layout'] ) ) {
		$item->add_meta_data( '_ctor_layout', $values['podval_ctor']['layout'], true );
		$item->add_meta_data( '_ctor_sleeves', (int) ( $values['podval_ctor']['sleeves'] ?? 0 ), true );
		$item->add_meta_data( '_ctor_offsets', (array) ( $values['podval_ctor']['offsets'] ?? array() ), true );
		$item->add_meta_data( '_ctor_approve', empty( $values['podval_ctor']['approve'] ) ? 0 : 1, true );
	}
}, 20, 3 );

/* В админке заказа: раскладка по зонам. */
add_action( 'woocommerce_after_order_itemmeta', function( $item_id, $item ) {
	if ( ! is_admin() || ! ( $item instanceof WC_Order_Item_Product ) ) {
		return;
	}
	$layout = $item->get_meta( '_ctor_layout' );
	if ( empty( $layout ) || ! is_array( $layout ) ) {
		return;
	}
	$labels  = wp_list_pluck( podval_ctor_zones(), 'label', 'key' );
	$offsets = (array) $item->get_meta( '_ctor_offsets' );
	echo '<div style="margin-top:8px"><strong>Конструктор — раскладка (см от левого верхнего угла рамки):</strong></div>';
	if ( $item->get_meta( '_ctor_approve' ) ) {
		echo '<div style="font-size:12px;color:#b45309">Принт выходит за рамку или за край изделия — согласовать возможность печати с клиентом.</div>';
	}
	foreach ( $layout as $zone => $objs ) {
		$off = $offsets[ $zone ] ?? null;
		$moved = '';
		if ( $off ) {
			$bits = array();
			if ( $off['x'] || $off['y'] ) {
				$bits[] = sprintf( 'центр сдвинут на %s см по горизонтали и %s см по вертикали', $off['x'], $off['y'] );
			}
			if ( ! empty( $off['land'] ) ) {
				$bits[] = 'рамка горизонтальная';
			}
			if ( ! empty( $off['rot'] ) ) {
				$bits[] = sprintf( 'повёрнута на %s°', $off['rot'] );
			}
			$moved = ' — ' . implode( ', ', $bits );
		}
		echo '<div style="font-size:12px;margin:4px 0 0"><b>' . esc_html( $labels[ $zone ] ?? $zone ) . '</b>' . esc_html( $moved ) . '</div>';
		foreach ( $objs as $o ) {
			$geo = sprintf( '%s×%s см, x %s, y %s%s', $o['w'], $o['h'], $o['x'], $o['y'], $o['rot'] ? ', поворот ' . $o['rot'] . '°' : '' );
			if ( 'image' === $o['type'] ) {
				$url  = $o['file'] ? wp_get_attachment_url( $o['file'] ) : '';
				$name = $o['name'] ? $o['name'] : 'файл';
				echo '<div style="font-size:12px">' . ( $url ? '<a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( $name ) . '</a>' : esc_html( $name ) ) . ' — ' . esc_html( $geo . ( $o['size'] ? ', ' . $o['size'] : '' ) . ( $o['dpi'] ? ', ' . $o['dpi'] . ' dpi' : '' ) ) . ( ! empty( $o['nobg'] ) ? ' — <b style="color:#b45309">убрать фон по краям</b>' : '' ) . '</div>';
			} else {
				echo '<div style="font-size:12px">«' . esc_html( str_replace( "\n", ' / ', $o['text'] ) ) . '» — ' . esc_html( $o['font'] . ', ' . $o['color'] . ( $o['stroke'] ? ', обводка ' . ( $o['sc'] ?? '' ) : '' ) . ( ! empty( $o['ls'] ) ? ', интервал ' . $o['ls'] . ' em' : '' ) . ( 'center' !== ( $o['align'] ?? 'center' ) ? ', выравнивание ' . $o['align'] : '' ) . ', ' . $geo ) . '</div>';
			}
		}
	}
}, 20, 2 );
