<?php
/**
 * Бренд, реквизиты и адреса страниц — единственное место, где они заданы.
 *
 * Правила:
 *  - пустое значение означает «не выводить»: шаблоны сами прячут пустые блоки;
 *  - в шаблонах и модулях бренд и контакты берутся только через podval_brand()
 *    и podval_url(), строкой в коде их писать нельзя (scripts/audit.sh это ловит);
 *  - значения можно переопределить фильтром podval_brand из mu-плагина окружения.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

/** Значения по умолчанию. Заполняются перед запуском (docs/launch-checklist.md). */
function podval_brand_defaults(): array {
	return array(
		// Название
		'name'           => 'Подвальный Принт',
		'name_latin'     => 'Podval Print',
		'logo_word_1'    => 'Подвальный',
		'logo_word_2'    => 'Принт',
		'tagline'        => '',
		'description'    => '', // одно-два предложения для разметки LocalBusiness

		// Юридические данные (оферта, политика, подвал, письма)
		'legal_name'     => '',
		'unp'            => '',
		'legal_address'  => '',
		'postal_address' => '',
		'trade_register' => '',
		'bank_details'   => '',

		// Контакты и точка выдачи
		'phone'          => '',
		'email'          => '',
		'telegram'       => '',
		'instagram'      => '',
		'tiktok'         => '',
		'youtube'        => '', // он же канал в разделе Deadlock
		// Соцсети — список podval_social_networks(), выводятся через podval_socials().
		'city'           => 'Минск',
		'country'        => 'BY',
		'street_address' => '',
		'address'        => '',
		'hours'          => array(),
		'map_embed_url'  => '',
		'geo_lat'        => '',
		'geo_lng'        => '',

		// Хосты разработки: закрыты от индексации, цены-заглушки видны.
		'dev_hosts'      => array(),

		// Адреса служебных страниц (слаги страниц WordPress).
		'routes'         => array(
			'about'    => '/o-nas/',
			'contacts' => '/kontakty/',
			'delivery' => '/dostavka-i-oplata/',
			'returns'  => '/garantiya-i-vozvrat/',
			'oferta'   => '/oferta/',
			'privacy'  => '/politika-konfidencialnosti/',
			'bundles'  => '/nabory/',
		),
	);
}

/**
 * Значение бренда по ключу.
 *
 * @param string $key     Ключ из podval_brand_defaults().
 * @param mixed  $default Что вернуть, если значение пустое.
 * @return mixed
 */
function podval_brand( string $key, $default = '' ) {
	static $cached = null;
	$brand = $cached;
	if ( null === $brand ) {
		$brand = podval_brand_defaults();
		if ( function_exists( 'apply_filters' ) ) {
			$brand = (array) apply_filters( 'podval_brand', $brand );
		}
		// Запоминаем только после wp_loaded: там Кастомайзер подменяет theme_mod
		// значениями предпросмотра. Раньше — считаем заново при каждом вызове.
		if ( ! function_exists( 'did_action' ) || ( did_action( 'wp_loaded' ) && ! doing_action( 'wp_loaded' ) ) ) {
			$cached = $brand;
		}
	}
	if ( ! isset( $brand[ $key ] ) || '' === $brand[ $key ] || array() === $brand[ $key ] ) {
		return $default;
	}
	return $brand[ $key ];
}

/**
 * Соцсети бренда в порядке вывода: ключ podval_brand() => название.
 * Новая сеть: ключ в podval_brand_defaults(), поле в Кастомайзере
 * (inc/brand-customizer.php) и иконка assets/icons/<ключ>.svg.
 */
function podval_social_networks(): array {
	return array(
		'telegram'  => 'Telegram',
		'instagram' => 'Instagram',
		'tiktok'    => 'TikTok',
		'youtube'   => 'YouTube',
	);
}

/**
 * Заполненные соцсети: ключ => [ 'label' => название, 'url' => ссылка ].
 * Пустая ссылка в Кастомайзере — сети нет нигде на сайте.
 *
 * @param string[] $only Только эти ключи (пусто — все).
 */
function podval_socials( array $only = array() ): array {
	$out = array();
	foreach ( podval_social_networks() as $key => $label ) {
		if ( $only && ! in_array( $key, $only, true ) ) {
			continue;
		}
		$url = (string) podval_brand( $key );
		if ( '' !== $url ) {
			$out[ $key ] = array( 'label' => $label, 'url' => $url );
		}
	}
	return $out;
}

/** Телефон в формате для tel: — только цифры и плюс. */
function podval_brand_tel( string $phone = '' ): string {
	$phone = '' !== $phone ? $phone : (string) podval_brand( 'phone' );
	return (string) preg_replace( '/[^\d+]/', '', $phone );
}

/**
 * URL служебной страницы по ключу маршрута.
 *
 * @param string $route  Ключ из 'routes'.
 * @param string $anchor Якорь без решётки.
 */
function podval_url( string $route, string $anchor = '' ): string {
	$routes = (array) podval_brand( 'routes', array() );
	$path   = isset( $routes[ $route ] ) ? (string) $routes[ $route ] : '/';
	$url    = home_url( $path );
	return '' !== $anchor ? $url . '#' . $anchor : $url;
}

/** Слаг служебной страницы (без слэшей) — для регистрации CPT и поиска страниц. */
function podval_route_slug( string $route ): string {
	$routes = (array) podval_brand( 'routes', array() );
	return isset( $routes[ $route ] ) ? trim( (string) $routes[ $route ], '/' ) : '';
}
