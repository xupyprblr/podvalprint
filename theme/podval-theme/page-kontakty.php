<?php
/**
 * Страница «Контакты»: контакты и адрес из podval_brand() (Кастомайзер → «Контакты и реквизиты»),
 * под ними текст из редактора и реквизиты продавца.
 *
 * Слаг страницы — маршрут 'contacts' в inc/brand.php.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

get_header();
get_template_part( 'template-parts/legal-page', null, array( 'requisites' => true, 'contacts' => true ) );
get_footer();
