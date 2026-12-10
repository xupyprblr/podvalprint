<?php
/**
 * Обычная страница WordPress: заголовок и текст из редактора.
 *
 * Без этого файла страница без своего шаблона попадала в index.php — старую главную.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

get_header();
get_template_part( 'template-parts/legal-page', null, array( 'requisites' => false ) );
get_footer();
