<?php
/**
 * Кастомайзер темы: панель «Подвальный Принт» и настройки, которых нет в других модулях.
 *
 * Остальные разделы панели регистрируют свои модули:
 *   Контакты и реквизиты — inc/brand-customizer.php (единственный источник контактов);
 *   Главная: первый экран — inc/design.php;
 *   Валюта — inc/currency.php; аналитика — inc/analytics.php.
 * Тексты страниц здесь не хранятся: они в inc/copy-data.php и редакторе WordPress.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

add_action( 'customize_register', function( WP_Customize_Manager $wp_customize ) {

  $wp_customize->add_panel( 'podval_panel', [
    'title'    => 'Подвальный Принт',
    'priority' => 30,
  ] );

  /* ════════════════════════════════════════
     Наборы: публичность раздела и первый экран страницы наборов.
     Поля первого экрана видны, только когда раздел включён.
  ════════════════════════════════════════ */
  $wp_customize->add_section( 'podval_bundles_hero', [
    'title'    => 'Наборы',
    'panel'    => 'podval_panel',
    'priority' => 75,
  ] );
  $bundles_on = function () {
    return (bool) get_theme_mod( 'podval_bundles_public', false );
  };

  // Публичность раздела «Бандлы»
  $wp_customize->add_setting( 'podval_bundles_public', [
    'default'           => false,
    'sanitize_callback' => 'wp_validate_boolean',
  ] );
  $wp_customize->add_control( 'podval_bundles_public', [
    'label'       => 'Показывать раздел «Бандлы»',
    'description' => 'OFF: бандлы скрыты от посетителей (нет в меню, /bundles/ отдаёт 404, single-страницы получают noindex, но открываются по прямой ссылке — для проверки админом). ON: раздел публичен.',
    'section'     => 'podval_bundles_hero',
    'type'        => 'checkbox',
  ] );

  // Лейбл-стрелка над заголовком
  $wp_customize->add_setting( 'podval_bundles_hero_label', [
    'default'           => '→ Новый раздел',
    'sanitize_callback' => 'sanitize_text_field',
  ] );
  $wp_customize->add_control( 'podval_bundles_hero_label', [
    'label'       => 'Лейбл над заголовком',
    'description' => 'Например: «→ Новый раздел». Оставьте пустым — лейбл скроется.',
    'section'     => 'podval_bundles_hero',
    'active_callback' => $bundles_on,
    'type'        => 'text',
  ] );

  // Заголовок (с поддержкой <br>)
  $wp_customize->add_setting( 'podval_bundles_hero_title', [
    'default'           => 'Наборы<br>футболок',
    'sanitize_callback' => 'wp_kses_post',
  ] );
  $wp_customize->add_control( 'podval_bundles_hero_title', [
    'label'       => 'Заголовок',
    'description' => 'Можно использовать &lt;br&gt; для переноса строки.',
    'section'     => 'podval_bundles_hero',
    'active_callback' => $bundles_on,
    'type'        => 'textarea',
  ] );

  // Подзаголовок
  $wp_customize->add_setting( 'podval_bundles_hero_sub', [
    'default'           => 'Собери коллекцию любимых принтов и&nbsp;получи выгоду до&nbsp;20% за&nbsp;комплект.',
    'sanitize_callback' => 'wp_kses_post',
  ] );
  $wp_customize->add_control( 'podval_bundles_hero_sub', [
    'label'       => 'Подзаголовок',
    'description' => 'Можно использовать &amp;nbsp; для неразрывных пробелов.',
    'section'     => 'podval_bundles_hero',
    'active_callback' => $bundles_on,
    'type'        => 'textarea',
  ] );

  // CTA: текст кнопки
  $wp_customize->add_setting( 'podval_bundles_hero_cta_text', [
    'default'           => 'Смотреть наборы',
    'sanitize_callback' => 'sanitize_text_field',
  ] );
  $wp_customize->add_control( 'podval_bundles_hero_cta_text', [
    'label'   => 'Текст кнопки',
    'section' => 'podval_bundles_hero',
    'active_callback' => $bundles_on,
    'type'    => 'text',
  ] );

  // CTA: ссылка (может быть якорь или URL)
  $wp_customize->add_setting( 'podval_bundles_hero_cta_url', [
    'default'           => '#bundles-grid',
    'sanitize_callback' => 'sanitize_text_field',
  ] );
  $wp_customize->add_control( 'podval_bundles_hero_cta_url', [
    'label'       => 'Ссылка кнопки',
    'description' => 'Якорь (#bundles-grid) или полный URL. По умолчанию — скролл к сетке бандлов.',
    'section'     => 'podval_bundles_hero',
    'active_callback' => $bundles_on,
    'type'        => 'text',
  ] );

  // Бейдж скидки — число
  $wp_customize->add_setting( 'podval_bundles_hero_badge_num', [
    'default'           => '−15%',
    'sanitize_callback' => 'sanitize_text_field',
  ] );
  $wp_customize->add_control( 'podval_bundles_hero_badge_num', [
    'label'       => 'Бейдж — число',
    'description' => 'Например: «−15%». Оставьте пустым — бейдж скроется полностью.',
    'section'     => 'podval_bundles_hero',
    'active_callback' => $bundles_on,
    'type'        => 'text',
  ] );

  // Бейдж скидки — подпись
  $wp_customize->add_setting( 'podval_bundles_hero_badge_sub', [
    'default'           => 'за комплект',
    'sanitize_callback' => 'sanitize_text_field',
  ] );
  $wp_customize->add_control( 'podval_bundles_hero_badge_sub', [
    'label'   => 'Бейдж — подпись',
    'section' => 'podval_bundles_hero',
    'active_callback' => $bundles_on,
    'type'    => 'text',
  ] );

  // Опциональная картинка Hero (заменяет SVG-композицию из 4 футболок)
  $wp_customize->add_setting( 'podval_bundles_hero_image', [
    'default'           => '',
    'sanitize_callback' => 'absint',
  ] );
  $wp_customize->add_control( new WP_Customize_Media_Control( $wp_customize, 'podval_bundles_hero_image', [
    'label'       => 'Картинка Hero (опционально)',
    'description' => 'Если загружено — заменит SVG-композицию из 4 футболок. Рекомендуемое соотношение 16:9, минимум 1920×1080. Оставьте пустым — будет показана SVG-композиция по умолчанию.',
    'section'     => 'podval_bundles_hero',
    'active_callback' => $bundles_on,
    'mime_type'   => 'image',
  ] ) );

  /* ════════════════════════════════════════
     Цены DTF-печати: таблицы реестра цен (inc/prices.php) —
     калькулятор и таблицы на лендинге DTF-печати.
  ════════════════════════════════════════ */
  $wp_customize->add_section( 'podval_dtf_prices', [
    'title'       => 'Цены DTF-печати',
    'panel'       => 'podval_panel',
    'priority'    => 80,
    'description' => 'Цены за печать трансферов и за печать с нанесением. Их читает реестр цен: калькулятор и таблицы лендинга DTF-печати.',
  ] );

  // Таблица 1: Печать трансферов (в рулон)
  $wp_customize->add_setting( 'podval_dtf_table1', [
    'default'           => '40|35|32|30|25',
    'sanitize_callback' => 'sanitize_text_field',
  ] );
  $wp_customize->add_control( 'podval_dtf_table1', [
    'label'       => 'Печать трансферов (цены через |)',
    'description' => 'Формат: до1м|1-5м|5-10м|10-50м|50м+. Пример: 40|35|32|30|25',
    'section'     => 'podval_dtf_prices',
    'type'        => 'text',
  ] );

  // Таблица 2: Печать + нанесение
  $wp_customize->add_setting( 'podval_dtf_table2', [
    'default'           => "10|9|8|7|Договорная\n12|11|10|9|Договорная\n15|13|11|10|Договорная\n20|18|16|14|Договорная",
    'sanitize_callback' => 'sanitize_textarea_field',
  ] );
  $wp_customize->add_control( 'podval_dtf_table2', [
    'label'       => 'Печать + нанесение (строки)',
    'description' => 'Каждая строка = размер (A6, A5, A4, A3). Цены через |: 1-4шт|5-10|11-20|21-50|50+',
    'section'     => 'podval_dtf_prices',
    'type'        => 'textarea',
  ] );

} );
