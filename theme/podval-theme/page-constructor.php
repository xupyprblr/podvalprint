<?php
/**
 * Конструктор своего дизайна — полноэкранное приложение.
 *
 * Открывается на URL товара раздела «Свой дизайн» с ?builder=1 (inc/constructor.php).
 * Вёрстка — design/screens/Constructor.html и ConstructorStates.html:
 * строка сверху, рейка инструментов, панель, холст с зонами печати, низ с ценой.
 * Здесь только каркас; панели, холст и цену собирает assets/js/constructor.js
 * из window.PodvalCtor.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

$product_id = get_queried_object_id();
$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
if ( ! $product ) {
	wp_safe_redirect( home_url( '/' ) );
	exit;
}

$c    = (array) podval_copy( 'constructor' );
$rail = (array) ( $c['rail'] ?? array() );
$back = get_permalink( $product_id );

$tools = array(
	'product'   => 'shirt',
	'upload'    => 'upload',
	'text'      => 'text',
	'templates' => 'template',
	'layers'    => 'layers',
);
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'ctor-body' ); ?> data-theme="light">
<?php wp_body_open(); ?>

<main class="ctor" id="ctor">

	<header class="ctor-bar">
		<a class="pp-btn pp-btn--text pp-btn--s" href="<?php echo esc_url( $back ); ?>"><?php echo podval_pp_icon( 'chevron-left', 's' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span id="ctor-back"><?php echo esc_html( $product->get_name() ); ?></span></a>
		<span class="ctor-bar__sep" aria-hidden="true"></span>
		<h1 class="ctor-bar__title" id="ctor-title"><?php echo esc_html( $product->get_name() ); ?></h1>
		<span class="pp-small ctor-bar__saved"><?php echo esc_html( $c['saved'] ?? '' ); ?></span>
		<div class="ctor-bar__tools">
			<button type="button" class="pp-btn pp-btn--icon pp-btn--ghost pp-btn--s" id="ctor-undo" aria-label="<?php echo esc_attr( $c['undo'] ?? '' ); ?>" title="<?php echo esc_attr( ( $c['undo'] ?? '' ) . ' · Ctrl+Z' ); ?>" disabled><?php echo podval_pp_icon( 'undo', 's' ); // phpcs:ignore ?></button>
			<button type="button" class="pp-btn pp-btn--icon pp-btn--ghost pp-btn--s" id="ctor-redo" aria-label="<?php echo esc_attr( $c['redo'] ?? '' ); ?>" title="<?php echo esc_attr( ( $c['redo'] ?? '' ) . ' · Ctrl+Shift+Z' ); ?>" disabled><?php echo podval_pp_icon( 'redo', 's' ); // phpcs:ignore ?></button>
			<button type="button" class="pp-btn pp-btn--icon pp-btn--ghost pp-btn--s ctor-m" data-panel="help" data-msheet aria-label="<?php echo esc_attr( $rail['help'] ?? '' ); ?>"><?php echo podval_pp_icon( 'help', 's' ); // phpcs:ignore ?></button>
			<span class="ctor-bar__sep ctor-d" aria-hidden="true"></span>
			<a class="pp-btn pp-btn--icon pp-btn--ghost pp-btn--s ctor-d" href="<?php echo esc_url( $back ); ?>" aria-label="<?php echo esc_attr( $c['close'] ?? '' ); ?>"><?php echo podval_pp_icon( 'close', 's' ); // phpcs:ignore ?></a>
		</div>
	</header>

	<noscript><div class="ctor-noscript"><?php echo esc_html( $c['noscript'] ?? '' ); ?></div></noscript>

	<div class="ctor-main">
		<button type="button" class="ctor-scrim ctor-m" data-sheet-close tabindex="-1" aria-hidden="true"></button>
		<?php /* Рейка и панель. На десктопе блок не влияет на раскладку (display: contents),
		         на телефоне это шторка снизу: вкладки инструментов сверху, панель под ними. */ ?>
		<div class="ctor-dock" id="ctor-dock">
		<div class="ctor-dock__head ctor-m" id="ctor-dock-head">
			<button type="button" class="pp-btn pp-btn--text pp-btn--s ctor-dock__back" data-panel="design" aria-label="<?php echo esc_attr( $c['m_back'] ?? '' ); ?>"><?php echo podval_pp_icon( 'chevron-left', 's' ); // phpcs:ignore ?><?php echo esc_html( $c['m_design'] ?? '' ); ?></button>
			<button type="button" class="ctor-dock__grab" aria-label="<?php echo esc_attr( $c['sheet_grow'] ?? '' ); ?>"><span class="pp-sheet__grab"></span></button>
			<button type="button" class="pp-btn pp-btn--icon pp-btn--ghost pp-btn--s ctor-dock__close" data-sheet-close aria-label="<?php echo esc_attr( $c['sheet_close'] ?? '' ); ?>"><?php echo podval_pp_icon( 'chevron-down', 's' ); // phpcs:ignore ?></button>
		</div>
		<nav class="pp-rail ctor-rail" aria-label="Инструменты">
			<?php foreach ( $tools as $key => $icon ) : ?>
				<button type="button" class="pp-rail__item" data-panel="<?php echo esc_attr( $key ); ?>"<?php echo 'upload' === $key ? ' aria-current="true"' : ''; ?>><?php echo podval_pp_icon( $icon ); // phpcs:ignore ?><?php echo esc_html( $rail[ $key ] ?? $key ); ?></button>
			<?php endforeach; ?>
			<span class="ctor-rail__gap" aria-hidden="true"></span>
			<button type="button" class="pp-rail__item" data-panel="help"><?php echo podval_pp_icon( 'help' ); // phpcs:ignore ?><?php echo esc_html( $rail['help'] ?? '' ); ?></button>
		</nav>

		<aside class="ctor-panel" id="ctor-panel" aria-live="polite">
			<?php foreach ( array_merge( array_keys( $tools ), array( 'help', 'design' ) ) as $key ) : ?>
				<div class="ctor-panel__pane" data-pane="<?php echo esc_attr( $key ); ?>"<?php echo 'upload' === $key ? '' : ' hidden'; ?>></div>
			<?php endforeach; ?>
			<?php
			/* Шаблон: шапка панели — constructor.js, шаги — движок tpl-builder во
			   встроенном режиме (их разметка общая с отдельным редактором). */
			if ( function_exists( 'podval_ctor_tpl_list' ) && podval_ctor_tpl_list() ) :
				?>
				<?php /* tplb-app — режим «шаг за шагом» отдельного редактора: полоса шагов сверху,
				   один шаг на экране, «Дальше» внизу (стили — style-tpl-builder.css). */ ?>
				<div class="ctor-panel__pane ctor-tplpane tplb-app" data-pane="tpl" hidden>
					<div class="ctor-tplpane__head" id="ctor-tpl-head"></div>
					<div class="tplb-progress" id="tplb-progress-box" hidden>
						<div class="pp-steps">
							<div class="pp-steps__head"><span class="pp-label" id="tplb-progress-now"></span><span class="pp-small" id="tplb-progress-next"></span></div>
							<ol class="pp-steps__bar" id="tplb-progress"></ol>
						</div>
					</div>
					<div class="tplb-error" id="tplb-error" role="alert" hidden></div>
					<div class="tplb-steps ctor-tplsteps" id="tplb-steps" hidden>
						<?php get_template_part( 'template-parts/tpl-builder/steps', null, array( 'templates' => array(), 'c' => (array) podval_copy( 'tpl_builder' ) ) ); ?>
					</div>
					<?php /* Телефон: полосы шагов нет — назад ведёт кнопка рядом с «Дальше». */ ?>
					<div class="ctor-tplpane__nav" id="tplb-nav">
						<button type="button" class="pp-btn pp-btn--secondary ctor-m ctor-tplpane__prev" id="tplb-prev" hidden><?php echo podval_pp_icon( 'chevron-left', 's' ); // phpcs:ignore ?><span class="tplb-prev__label"></span></button>
						<button type="button" class="pp-btn pp-btn--primary pp-btn--block tplb-next ctor-tplpane__next" id="tplb-next" hidden><span class="tplb-next__label"></span><?php echo podval_pp_icon( 'arrow-right', 's' ); // phpcs:ignore ?></button>
					</div>
					<?php /* Телефон: выход из полноэкранного кадра буквы. */ ?>
					<button type="button" class="pp-btn pp-btn--primary ctor-m ctor-ltdone" id="ctor-ltdone" hidden><?php echo podval_pp_icon( 'check', 's' ); // phpcs:ignore ?><?php echo esc_html( $c['zone_done'] ?? '' ); ?></button>
				</div>
			<?php endif; ?>
		</aside>
		</div>

		<section class="ctor-stage" id="ctor-stage">
			<div class="ctor-stage__top">
				<div class="pp-zones" role="tablist" aria-label="Зона печати" id="ctor-zones"></div>
				<div class="ctor-stage__status" id="ctor-status" role="status"></div>
			</div>

			<div class="ctor-canvas" id="ctor-canvas">
				<div class="ctor-view" id="ctor-view">
					<img class="ctor-view__img" id="ctor-img" alt="" width="800" height="800" decoding="async" draggable="false">
					<span class="ctor-view__tint" id="ctor-tint" aria-hidden="true"></span>
					<div class="ctor-zone" id="ctor-zone">
						<span class="ctor-zone__label" id="ctor-zone-label"></span>
						<div class="ctor-zone__objs" id="ctor-objs"></div>
						<button type="button" class="ctor-zone__drop" id="ctor-drop"><?php echo podval_pp_icon( 'upload' ); // phpcs:ignore ?><span><?php echo wp_kses( $c['zone_drop'] ?? '', array( 'br' => array() ) ); ?></span></button>
						<div class="ctor-zone__busy" id="ctor-busy" hidden></div>
						<button type="button" class="ctor-zone__rot" id="ctor-zone-rot" data-zone-rot aria-label="<?php echo esc_attr( $c['zone_rotate'] ?? '' ); ?>" title="<?php echo esc_attr( $c['zone_rotate'] ?? '' ); ?>" hidden><?php echo podval_pp_icon( 'rotate', 's' ); // phpcs:ignore ?></button>
						<span class="ctor-guide" id="ctor-guide-v" hidden></span>
						<span class="ctor-guide ctor-guide--h" id="ctor-guide-h" hidden></span>
						<div class="ctor-sel" id="ctor-sel" hidden>
						<span class="ctor-sel__frame"></span>
						<span class="ctor-sel__h" data-h="nw"></span><span class="ctor-sel__h" data-h="ne"></span><span class="ctor-sel__h" data-h="sw"></span><span class="ctor-sel__h" data-h="se"></span>
						<button type="button" class="ctor-sel__rot" data-h="rot" aria-label="<?php echo esc_attr( $c['obj']['handle'] ?? '' ); ?>"><?php echo podval_pp_icon( 'rotate', 's' ); // phpcs:ignore ?></button>
						<span class="pp-printsize ctor-sel__size" id="ctor-sel-size"></span>
						</div>
					</div>
					<div class="ctor-zone-hint" id="ctor-zone-hint" role="note" hidden></div>
				</div>
				<?php
				// Телефон: пустая сторона — три способа начать вместо «перетащите файл».
				$start = (array) ( $c['start'] ?? array() );
				?>
				<div class="ctor-start ctor-m" id="ctor-start" hidden>
					<button type="button" class="pp-btn pp-btn--primary" data-start="upload"><?php echo podval_pp_icon( 'upload', 's' ); // phpcs:ignore ?><?php echo esc_html( $start['upload'] ?? '' ); ?></button>
					<button type="button" class="pp-btn pp-btn--secondary" data-start="text"><?php echo podval_pp_icon( 'text', 's' ); // phpcs:ignore ?><?php echo esc_html( $start['text'] ?? '' ); ?></button>
					<?php if ( function_exists( 'podval_ctor_tpl_list' ) && podval_ctor_tpl_list() ) : ?>
						<button type="button" class="pp-btn pp-btn--secondary" data-start="templates"><?php echo podval_pp_icon( 'template', 's' ); // phpcs:ignore ?><?php echo esc_html( $start['templates'] ?? '' ); ?></button>
					<?php endif; ?>
					<p class="ctor-start__trust"><?php echo esc_html( $start['trust'] ?? '' ); ?></p>
				</div>
				<div class="pp-objbar ctor-objbar" id="ctor-objbar" role="toolbar" aria-label="Действия с объектом" hidden>
					<?php
					$obj = (array) ( $c['obj'] ?? array() );
					/* Телефон: «Изменить», «По центру», «Дублировать», «Удалить», «Ещё» — с подписями;
					   поворот на 90°, вписать в рамку, выше/ниже и настройка рамки — в меню «Ещё».
					   Десктоп: прежний ряд иконок. */
					?>
					<button type="button" class="pp-btn pp-btn--icon pp-btn--s ctor-m ctor-objbar__edit" data-act="edit" aria-label="<?php echo esc_attr( $obj['edit'] ?? '' ); ?>"><?php echo podval_pp_icon( 'edit' ); // phpcs:ignore ?><span class="ctor-objbar__l" aria-hidden="true"><?php echo esc_html( $obj['edit'] ?? '' ); ?></span></button>
					<?php
					$phone_menu = array( 'rotate', 'fit', 'up', 'down' );
					foreach ( array( 'rotate' => 'rotate', 'fit' => 'scale', 'center' => 'center', 'duplicate' => 'duplicate', 'up' => 'forward', 'down' => 'backward', 'delete' => 'trash' ) as $act => $icon ) :
						$cls = ( 'delete' === $act ? ' is-danger' : '' ) . ( in_array( $act, $phone_menu, true ) ? ' ctor-d' : '' );
						?>
						<button type="button" class="pp-btn pp-btn--icon pp-btn--s<?php echo esc_attr( $cls ); ?>" data-act="<?php echo esc_attr( $act ); ?>" aria-label="<?php echo esc_attr( $obj[ $act ] ?? $act ); ?>" title="<?php echo esc_attr( $obj[ $act ] ?? $act ); ?>"><?php echo podval_pp_icon( $icon ); // phpcs:ignore ?><span class="ctor-objbar__l" aria-hidden="true"><?php echo esc_html( $obj[ $act . '_s' ] ?? $obj[ $act ] ?? '' ); ?></span></button>
					<?php endforeach; ?>
					<button type="button" class="pp-btn pp-btn--icon pp-btn--s ctor-m ctor-objbar__more" data-act="more" aria-haspopup="menu" aria-expanded="false" aria-controls="ctor-objmore" aria-label="<?php echo esc_attr( $obj['more'] ?? '' ); ?>"><?php echo podval_pp_icon( 'more' ); // phpcs:ignore ?><span class="ctor-objbar__l" aria-hidden="true"><?php echo esc_html( $obj['more'] ?? '' ); ?></span></button>
					<div class="ctor-objmore ctor-m" id="ctor-objmore" role="menu" hidden>
						<?php foreach ( array( 'rotate' => 'rotate', 'fit' => 'scale', 'up' => 'forward', 'down' => 'backward', 'frame' => 'frame' ) as $act => $icon ) : ?>
							<button type="button" role="menuitem" data-act="<?php echo esc_attr( $act ); ?>"><?php echo podval_pp_icon( $icon, 's' ); // phpcs:ignore ?><?php echo esc_html( $obj[ $act ] ?? '' ); ?></button>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<fieldset class="pp-swatches ctor-colors" id="ctor-colors"><legend class="pp-sr"><?php echo esc_html( $c['colors'] ?? '' ); ?></legend></fieldset>

			<div class="ctor-zoomctl">
				<?php /* Телефон: вместо «+/−» — «Показать всё», пока вид приближен щипком. */ ?>
				<button type="button" class="pp-btn pp-btn--secondary pp-btn--s ctor-m ctor-zoomfit" data-zoom-fit hidden><?php echo podval_pp_icon( 'scale', 's' ); // phpcs:ignore ?><?php echo esc_html( $c['zoom_fit'] ?? '' ); ?></button>
				<button type="button" class="pp-btn pp-btn--icon pp-btn--secondary pp-btn--s" data-zoom="1" aria-label="<?php echo esc_attr( $c['zoom_in'] ?? '' ); ?>"><?php echo podval_pp_icon( 'plus', 's' ); // phpcs:ignore ?></button>
				<button type="button" class="pp-btn pp-btn--icon pp-btn--secondary pp-btn--s" data-zoom="-1" aria-label="<?php echo esc_attr( $c['zoom_out'] ?? '' ); ?>"><?php echo podval_pp_icon( 'minus', 's' ); // phpcs:ignore ?></button>
				<button type="button" class="pp-btn pp-btn--icon pp-btn--secondary pp-btn--s" id="ctor-frame" aria-pressed="true" aria-label="<?php echo esc_attr( $c['frame_hide'] ?? '' ); ?>" title="<?php echo esc_attr( $c['frame_hide'] ?? '' ); ?>"><?php echo podval_pp_icon( 'frame', 's' ); // phpcs:ignore ?></button>
			</div>
			<div class="ctor-toasts" id="ctor-toasts" aria-live="polite"></div>
		</section>
	</div>

	<div class="pp-summary ctor-summary">
		<span class="pp-tex-concrete ctor-summary__thumb" aria-hidden="true"><?php echo podval_pp_icon( 'shirt', 'l' ); // phpcs:ignore ?></span>
		<div class="pp-summary__info"><b id="ctor-sum-title"></b><span class="pp-small" id="ctor-sum-meta"></span></div>
		<div class="ctor-note">
			<button type="button" class="pp-btn pp-btn--text pp-btn--s ctor-note__btn" id="ctor-note-btn" aria-expanded="false" aria-controls="ctor-note"><?php echo podval_pp_icon( 'note', 's' ); // phpcs:ignore ?><span><?php echo esc_html( $c['note']['btn'] ?? '' ); ?></span><i class="ctor-note__dot" aria-hidden="true"></i></button>
			<div class="ctor-note__pop" id="ctor-note" role="dialog" aria-labelledby="ctor-note-l" hidden>
				<label class="pp-field__label" id="ctor-note-l" for="ctor-note-text"><?php echo esc_html( $c['note']['title'] ?? '' ); ?></label>
				<textarea class="pp-textarea" id="ctor-note-text" rows="5" maxlength="1000" placeholder="<?php echo esc_attr( $c['note']['placeholder'] ?? '' ); ?>"></textarea>
				<div class="ctor-row"><span class="pp-small pp-muted"><?php echo esc_html( $c['note']['hint'] ?? '' ); ?></span><button type="button" class="pp-btn pp-btn--secondary pp-btn--s" data-note-done><?php echo esc_html( $c['note']['done'] ?? '' ); ?></button></div>
			</div>
		</div>
		<div class="ctor-summary__price">
			<button type="button" class="pp-small ctor-summary__more" id="ctor-more" aria-expanded="false" aria-controls="ctor-breakdown"><?php echo esc_html( $c['summary']['total'] ?? '' ); ?><?php echo podval_pp_icon( 'info', 's' ); // phpcs:ignore ?></button>
			<span class="pp-price" id="ctor-price"></span>
			<div class="ctor-breakdown" id="ctor-breakdown" hidden></div>
		</div>
		<div class="ctor-summary__acts">
		<?php /* Телефон: плашка изделия (цвет, размер) — открывает «Изделие»; «Добавить» — разводящая «Дизайн». */ ?>
		<button type="button" class="ctor-mnav ctor-mnav--product ctor-m" data-panel="product" data-msheet aria-label="<?php echo esc_attr( $rail['product'] ?? '' ); ?>"><i class="ctor-mnav__sw" aria-hidden="true"></i><span class="ctor-mnav__txt" id="ctor-mprod"><?php echo esc_html( $rail['product'] ?? '' ); ?></span></button>
		<button type="button" class="ctor-mnav ctor-mnav--add ctor-m" data-panel="design" data-msheet><?php echo podval_pp_icon( 'plus', 's' ); // phpcs:ignore ?><?php echo esc_html( $c['m_add'] ?? '' ); ?></button>
		<button type="button" class="pp-btn pp-btn--accent pp-btn--l" id="ctor-cart" disabled><?php echo podval_pp_icon( 'cart' ); // phpcs:ignore ?><span><?php echo esc_html( $c['summary']['cart'] ?? '' ); ?></span></button>
		</div>
	</div>

	<?php if ( function_exists( 'podval_ctor_tpl_list' ) && podval_ctor_tpl_list() ) : ?>
		<?php /* Превью движка шаблона в вёрстке: на экран не выводится (слой на холсте — растр),
		   но живёт в потоке, чтобы подгон кеглей и замеры движка видели настоящие размеры. */ ?>
		<div class="ctor-tplhost" aria-hidden="true" inert>
			<div class="tplb-previewfit" id="tplb-previewfit">
				<div class="tplb-preview" id="tplb-preview" data-color="black">
					<div class="tplb-preview__tee"><div class="tplb-preview__area"><div class="tplb-preview__art" id="tplb-art"><div class="tplb-preview__empty" id="tplb-empty"></div></div></div></div>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<input type="file" id="ctor-file" multiple hidden accept=".png,.jpg,.jpeg,.webp,.pdf,.svg,.tif,.tiff,.psd,.ai,.eps,image/*,application/pdf">

	<?php
	$sc_type = get_post_meta( $product_id, '_podval_size_chart', true );
	if ( $sc_type ) {
		get_template_part( 'template-parts/size-chart-popup', null, array( 'sc_type' => $sc_type, 'sc_id' => 'ctor-size-chart' ) );
	}
	?>
</main>

<?php wp_footer(); ?>
</body>
</html>
