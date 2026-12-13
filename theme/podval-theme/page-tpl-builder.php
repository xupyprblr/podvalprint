<?php
/**
 * Template Name: Конструктор шаблона (Tpl Builder)
 *
 * Страница товара с метой `_podval_tpl_group` роутится сюда через
 * template_include (см. inc/tpl-builder.php). Шаблон полноэкранный —
 * с header/footer, как page-cart.php.
 *
 * Структура собирается на клиенте (assets/js/tpl-builder.js) из конфига
 * PodvalTpl. Здесь — только каркас, SEO-контент и no-JS фолбэк.
 *
 * @package Podval Print
 *
 */

defined( 'ABSPATH' ) || exit;

$product_id = get_queried_object_id();
$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

if ( ! $product ) {
	wp_safe_redirect( home_url( '/' ) );
	exit;
}

$group      = podval_tpl_product_group( $product_id );
$templates  = podval_tpl_by_group( $group );
$base_price = (float) $product->get_price();

$c        = (array) podval_copy( 'tpl_builder' );
$back_url = '';
$back     = get_term_by( 'slug', (string) ( podval_copy( 'home' )['templates']['category'] ?? 'custom-design' ), 'product_cat' );
if ( $back && ! is_wp_error( $back ) ) {
	$back_link = get_term_link( $back );
	$back_url  = is_wp_error( $back_link ) ? '' : $back_link;
}
$alt_url = podval_pp_link( 'product:pechat-na-futbolke|catalog' );

// Формат печати для метки над превью: шаблоны печатаются в A4 (реестр цен, sizes).
$print_size = null;
$pp_sizes   = function_exists( 'podval_prices' ) ? ( podval_prices()['sizes'] ?? array() ) : array();
if ( ! empty( $pp_sizes['A4']['label'] ) ) {
	$print_size = array( 'name' => 'A4', 'label' => (string) $pp_sizes['A4']['label'] );
}

/* Конструктор — полноэкранное приложение по макету design/screens/TemplateEditor.html:
   своя строка сверху вместо шапки сайта, слева живое превью, справа шаги по одному. */
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'tplb-body' ); ?> data-theme="light">
<?php wp_body_open(); ?>

<main class="tplb-page tplb-app" id="tplb-page">

	<header class="tplb-bar">
		<a class="pp-btn pp-btn--text pp-btn--s tplb-bar__back" href="<?php echo esc_url( $back_url ? $back_url : home_url( '/' ) ); ?>"><?php echo podval_pp_icon( 'chevron-left', 's' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html( $c['back'] ?? '' ); ?></a>
		<span class="tplb-bar__sep" aria-hidden="true"></span>
		<h1 class="tplb-bar__title"><?php echo esc_html( $product->get_name() ); ?></h1>
		<?php if ( $alt_url ) : ?>
			<a class="pp-btn pp-btn--text pp-btn--s tplb-bar__alt" href="<?php echo esc_url( $alt_url ); ?>"><?php echo podval_pp_icon( 'layers', 's' ); // phpcs:ignore ?><span><?php echo esc_html( $c['alt'] ?? '' ); ?></span></a>
		<?php endif; ?>
	</header>

	<noscript>
		<div class="tplb-noscript"><?php echo esc_html( $c['noscript'] ?? '' ); ?></div>
	</noscript>

	<div class="tplb-layout">

		<!-- ═══ СЛЕВА: живое превью ═══ -->
		<aside class="tplb-side tplb-stage pp-tex-concrete" id="tplb-side">
			<div class="tplb-side__inner">
				<div class="tplb-stage__top">
					<span class="pp-label pp-muted"><?php echo esc_html( $c['live'] ?? '' ); ?></span>
					<?php if ( $print_size ) : ?>
						<span class="pp-printsize"><b><?php echo esc_html( $print_size['name'] ); ?></b><?php echo esc_html( $print_size['label'] ); ?></span>
					<?php endif; ?>
				</div>

				<?php
				/* Футболка-подложка и зона печати. Картинки — заглушки из
				   assets/img/pp/tpl/tee-<цвет>.webp (800×800, прозрачный фон),
				   финальные кладутся под теми же именами. Какая видна — решает цвет
				   превью (data-color на #tplb-preview, его ставит tpl-builder.js). */
				?>
				<div class="tplb-stage__tee">
					<img class="tplb-stage__img tplb-stage__img--white" src="<?php echo esc_url( get_template_directory_uri() . '/assets/img/pp/tpl/tee-white.webp' ); ?>" alt="" width="800" height="800" decoding="async">
					<img class="tplb-stage__img tplb-stage__img--black" src="<?php echo esc_url( get_template_directory_uri() . '/assets/img/pp/tpl/tee-black.webp' ); ?>" alt="" width="800" height="800" decoding="async">

					<!-- Обёртка-масштабатор: на мобильных превью уменьшается transform-ом,
					     подгон кеглей (fitPreviewText) меряет фактические размеры. -->
					<div class="tplb-previewfit" id="tplb-previewfit">
						<div class="tplb-preview" id="tplb-preview" data-color="black">
							<div class="tplb-preview__tee">
								<div class="tplb-preview__area">
								<div class="tplb-preview__art" id="tplb-art">
									<div class="tplb-preview__empty" id="tplb-empty"><?php echo esc_html( $c['empty'] ?? '' ); ?></div>
								</div>
								</div>
							</div>
						</div>
					</div>
				</div>

				<button type="button" class="tplb-crophint" id="tplb-crophint" hidden>
					<span class="tplb-crophint__ico" aria-hidden="true"></span>
					<span><?php echo esc_html( $c['crop_hint'] ?? '' ); ?></span>
				</button>

				<button type="button" class="tplb-zoom" id="tplb-zoom" aria-expanded="false">
					<span class="tplb-zoom__open"><?php echo esc_html( $c['zoom_open'] ?? '' ); ?></span>
					<span class="tplb-zoom__close"><?php echo esc_html( $c['zoom_close'] ?? '' ); ?></span>
				</button>

				<div class="tplb-stage__foot">
					<div class="pp-zones tplb-modes" role="tablist" aria-label="<?php echo esc_attr( $c['live'] ?? '' ); ?>">
						<button type="button" class="pp-zone tplb-modes__btn" role="tab" data-mode="tee" aria-selected="true"><?php echo esc_html( $c['mode_tee'] ?? '' ); ?></button>
						<button type="button" class="pp-zone tplb-modes__btn" role="tab" data-mode="print" aria-selected="false"><?php echo esc_html( $c['mode_print'] ?? '' ); ?></button>
					</div>
					<p class="pp-small tplb-side__note" id="tplb-note"><?php echo esc_html( $c['note'] ?? '' ); ?></p>
				</div>
			</div>
		</aside>

		<!-- ═══ СПРАВА: шаги по одному ═══ -->
		<div class="tplb-panel">
			<div class="tplb-progress" id="tplb-progress-box" hidden>
				<div class="pp-steps">
					<div class="pp-steps__head">
						<span class="pp-label" id="tplb-progress-now"></span>
						<span class="pp-small" id="tplb-progress-next"></span>
					</div>
					<ol class="pp-steps__bar" id="tplb-progress"></ol>
				</div>
			</div>

			<div class="tplb-panel__body" id="tplb-panel-body">
			<div class="tplb-steps" id="tplb-steps">

				<?php get_template_part( 'template-parts/tpl-builder/steps', null, array( 'templates' => $templates, 'c' => $c ) ); ?>

				<?php
				/* Комментарий менеджеру. Жил внутри шага «Футболка», под размерами
				   и надбавками — и его не замечали: к моменту, когда человек
				   доходит до макета, шаг уже свёрнут, а само поле читалось как ещё
				   одна настройка изделия, а не как способ что-то сказать дизайнеру.
				
				   Стоит отдельной карточкой в конце колонки и НЕ является
				   `.tplb-step`: нумерацию, галочки «готово» и цепочку «Далее» JS
				   строит перебором `.tplb-step`, и необязательное поле получило бы
				   там свой номер — флоу выглядел бы длиннее, чем он есть.
				   Карточка всегда раскрыта, поэтому после сворачивания последнего
				   шага остаётся единственным открытым блоком внизу. */
				?>
				<section class="tplb-comment" id="tplb-comment" aria-labelledby="tplb-comment-title">
					<h2 class="tplb-comment__title" id="tplb-comment-title">
						Комментарий менеджеру
						<span>необязательно</span>
					</h2>
					<p class="tplb-comment__hint">
						Что важно учесть по макету: пожелания по цветам, что оставить, что убрать.
						Прочитаем до того, как отрисуем финальный вариант.
					</p>
					<label class="screen-reader-text" for="tplb-comment-field">Комментарий менеджеру</label>
					<textarea id="tplb-comment-field" rows="4" maxlength="1000" placeholder="Например: Катя слева, фон оставьте как есть, дату не печатайте"></textarea>
				</section>

			</div><!-- /.tplb-steps -->

				<div class="tplb-summary" id="tplb-summary" hidden></div>
			</div><!-- /.tplb-panel__body -->

			<div class="tplb-panel__foot tplb-total">
				<div class="tplb-total__row">
					<span class="pp-small" id="tplb-foot-meta"><?php echo esc_html( $c['total'] ?? '' ); ?></span>
					<strong class="pp-price" id="tplb-total-price"><?php echo esc_html( number_format( $base_price, 2, ',', ' ' ) ); ?> Br</strong>
				</div>
				<div class="tplb-total__actions">
					<button type="button" class="pp-btn pp-btn--primary pp-btn--l tplb-next" id="tplb-next" hidden><span class="tplb-next__label"></span><?php echo podval_pp_icon( 'arrow-right', 'l' ); // phpcs:ignore ?></button>
					<button type="button" class="pp-btn pp-btn--accent pp-btn--l tplb-submit" id="tplb-submit" disabled><?php echo podval_pp_icon( 'cart' ); // phpcs:ignore ?><?php echo esc_html( $c['submit'] ?? '' ); ?></button>
				</div>
				<div class="tplb-error" id="tplb-error" hidden></div>
			</div>
		</div><!-- /.tplb-panel -->

	</div><!-- /.tplb-layout -->

	<?php /* Старая мобильная панель: цену и кнопку теперь держит низ правой колонки. Узлы оставлены для tpl-builder.js. */ ?>
	<div class="tplb-sticky" id="tplb-sticky" hidden>
		<strong id="tplb-sticky-price"></strong>
		<button type="button" id="tplb-sticky-btn" disabled></button>
	</div>

	<script>
	/* Страховка. Колонка шагов скрыта до тех пор, пока init() в
	   tpl-builder.js не поставит is-ready. Если скрипт не выполнится —
	   ошибка, блокировщик, оборванная загрузка — человек остался бы перед
	   вечным скелетоном. Через 5 секунд показываем что есть: конструктор
	   без JS всё равно нерабочий, но пустой экран хуже видимой поломки. */
	setTimeout(function () {
		var box = document.getElementById('tplb-steps');
		if (box) box.classList.add('is-ready');
	}, 5000);
	</script>

	<?php
	// Попап таблицы размеров. Разметка статична: обработчики закрытия
	// навешиваются в main.js на DOMContentLoaded, динамический узел они
	// бы не поймали. Открытие вешает сам конструктор — ссылка рисуется
	// вместе с опциями изделия.
	$sc_type = get_post_meta( $product_id, '_podval_size_chart', true );
	if ( $sc_type ) {
		get_template_part( 'template-parts/size-chart-popup', null, array(
			'sc_type' => $sc_type,
			'sc_id'   => 'tplb-size-chart',
		) );
	}
	?>

</main>

<?php wp_footer(); ?>
</body>
</html>
