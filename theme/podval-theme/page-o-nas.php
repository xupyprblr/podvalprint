<?php
/**
 * Template Name: О нас
 *
 * Блоки страницы — copy 'about_page' (что печатаем, принципы, почему DTF),
 * контакты, часы и карта — из бренда (блок «Где мы», общий с главной).
 * Текст из редактора страницы, если заполнен, выводится отдельным блоком
 * после принципов. Разметка LocalBusiness — inc/seo.php.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

get_header();

$c    = (array) podval_copy( 'about_page', array() );
$home = (array) podval_copy( 'home', array() );

/** Кнопка-ссылка { label, link, icon }; ссылка не нашлась — пусто. */
$podval_btn = function ( $btn, string $class ) {
	$url = empty( $btn['label'] ) ? '' : podval_pp_link( (string) ( $btn['link'] ?? '' ) );
	if ( '' === $url ) {
		return '';
	}
	$icon = ! empty( $btn['icon'] ) ? podval_pp_icon( (string) $btn['icon'] ) : '';
	return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . $icon . esc_html( $btn['label'] ) . '</a>';
};

while ( have_posts() ) :
	the_post();
	$content = trim( (string) apply_filters( 'the_content', get_the_content() ) );
	$gallery = array();
	foreach ( (array) ( $c['gallery'] ?? array() ) as $g ) {
		$html = podval_pp_theme_img( (string) $g['file'], (string) ( $g['alt'] ?? '' ), $gallery ? array() : array( 'loading' => 'eager', 'fetchpriority' => 'high' ) );
		if ( '' !== $html ) {
			$gallery[] = $html;
		}
	}
	$what = (array) ( $c['what'] ?? array() );
	$how  = (array) ( $c['how'] ?? array() );
	$dtf  = (array) ( $c['dtf'] ?? array() );
	$cta  = (array) ( $c['cta'] ?? array() );
	?>
<div class="pp-info pp-about">

	<div class="pp-wrap" style="padding-top:16px">
		<nav aria-label="<?php esc_attr_e( 'Хлебные крошки', 'podval-print' ); ?>">
			<ol class="pp-crumbs">
				<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Главная', 'podval-print' ); ?></a></li>
				<li><span aria-current="page"><?php the_title(); ?></span></li>
			</ol>
		</nav>
	</div>

	<?php /* ---------- Первый экран ---------- */ ?>
	<section class="pp-wrap pp-info__hero<?php echo $gallery ? '' : ' is-text'; ?>">
		<div class="pp-info__hero-text">
			<?php if ( ! empty( $c['label'] ) ) : ?><span class="pp-label pp-muted"><?php echo esc_html( $c['label'] ); ?></span><?php endif; ?>
			<h1 class="pp-h pp-h--display pp-info__title"><?php echo esc_html( (string) podval_brand( 'name' ) ); ?></h1>
			<?php if ( ! empty( $c['lead'] ) ) : ?><p class="pp-lead"><?php echo esc_html( $c['lead'] ); ?></p><?php endif; ?>
			<?php if ( ! empty( $c['facts'] ) ) : ?>
				<dl class="pp-facts">
					<?php foreach ( $c['facts'] as $fact ) : ?>
						<div><dt class="pp-label pp-muted"><?php echo esc_html( $fact['label'] ); ?></dt><dd><?php echo esc_html( $fact['value'] ); ?></dd></div>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
		</div>
		<?php if ( $gallery ) : ?>
			<div class="pp-about__gallery" data-count="<?php echo (int) count( $gallery ); ?>">
				<?php foreach ( $gallery as $html ) : ?>
					<figure class="pp-corners"><?php echo $html; // phpcs:ignore ?></figure>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</section>
	<div class="pp-hazard" style="margin-top:64px"></div>

	<?php /* ---------- Что печатаем ---------- */ ?>
	<?php if ( ! empty( $what['items'] ) ) : ?>
		<section class="pp-wrap pp-sec pp-stack pp-gap-32">
			<div class="pp-sec__title">
				<span class="pp-label pp-muted"><?php echo esc_html( $what['label'] ?? '' ); ?></span>
				<h2 class="pp-h pp-h--2"><?php echo esc_html( $what['title'] ?? '' ); ?></h2>
			</div>
			<ul class="pp-ways">
				<?php foreach ( $what['items'] as $item ) : $url = podval_pp_link( (string) ( $item['link'] ?? '' ) ); ?>
					<li class="pp-way<?php echo $url ? ' is-link' : ''; ?>">
						<span class="pp-way__icon"><?php echo podval_pp_icon( (string) $item['icon'], 'l' ); // phpcs:ignore ?></span>
						<h3 class="pp-h pp-h--3">
							<?php if ( $url ) : ?><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $item['title'] ); ?></a><?php else : ?><?php echo esc_html( $item['title'] ); ?><?php endif; ?>
						</h3>
						<p class="pp-text pp-muted"><?php echo esc_html( $item['text'] ); ?></p>
						<?php if ( $url && ! empty( $c['more'] ) ) : ?>
							<span class="pp-way__more" aria-hidden="true"><?php echo esc_html( $c['more'] ); ?><?php echo podval_pp_icon( 'arrow-right', 's' ); // phpcs:ignore ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php /* ---------- Как мы работаем ---------- */ ?>
	<?php if ( ! empty( $how['items'] ) ) : ?>
		<section class="pp-sec--surface">
			<div class="pp-wrap pp-stack pp-gap-40">
				<div class="pp-sec__title">
					<span class="pp-label pp-muted"><?php echo esc_html( $how['label'] ?? '' ); ?></span>
					<h2 class="pp-h pp-h--2"><?php echo esc_html( $how['title'] ?? '' ); ?></h2>
				</div>
				<ol class="pp-steps pp-steps--4">
					<?php foreach ( $how['items'] as $n => $step ) : ?>
						<li>
							<div class="pp-steps__n"><span><?php echo esc_html( sprintf( '%02d', $n + 1 ) ); ?></span><?php echo podval_pp_icon( (string) ( $step['icon'] ?? '' ), 'l' ); // phpcs:ignore ?></div>
							<h3 class="pp-h pp-h--3"><?php echo esc_html( $step['title'] ); ?></h3>
							<p class="pp-text pp-muted"><?php echo esc_html( $step['text'] ); ?></p>
						</li>
					<?php endforeach; ?>
				</ol>
			</div>
		</section>
	<?php endif; ?>

	<?php /* ---------- Текст из редактора ---------- */ ?>
	<?php if ( '' !== wp_strip_all_tags( $content ) ) : ?>
		<section class="pp-wrap pp-sec">
			<div class="pp-prose"><?php echo $content; // phpcs:ignore -- the_content ?></div>
		</section>
	<?php endif; ?>

	<?php /* ---------- Почему DTF ---------- */ ?>
	<?php if ( ! empty( $dtf['title'] ) ) : $dtf_img = podval_pp_theme_img( (string) ( $dtf['image']['file'] ?? '' ), (string) ( $dtf['image']['alt'] ?? '' ) ); ?>
		<section class="pp-wrap pp-sec pp-about__dtf<?php echo $dtf_img ? '' : ' is-text'; ?>">
			<?php if ( $dtf_img ) : ?><figure class="pp-corners pp-about__dtf-media"><?php echo $dtf_img; // phpcs:ignore ?></figure><?php endif; ?>
			<div class="pp-stack pp-gap-16">
				<span class="pp-label pp-muted"><?php echo esc_html( $dtf['label'] ?? '' ); ?></span>
				<h2 class="pp-h pp-h--2"><?php echo esc_html( $dtf['title'] ); ?></h2>
				<?php if ( ! empty( $dtf['text'] ) ) : ?><p class="pp-text"><?php echo esc_html( $dtf['text'] ); ?></p><?php endif; ?>
				<?php if ( ! empty( $dtf['points'] ) ) : ?>
					<ul class="pp-checks" style="margin-top:4px">
						<?php foreach ( (array) $dtf['points'] as $point ) : ?>
							<li><?php echo podval_pp_icon( 'check', 's' ); // phpcs:ignore ?><span><?php echo esc_html( $point ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<div><?php echo $podval_btn( $dtf['link'] ?? array(), 'pp-btn pp-btn--text' ); // phpcs:ignore ?></div>
			</div>
		</section>
	<?php endif; ?>

	<?php /* ---------- Соцсети: только заполненные в Кастомайзере ---------- */ ?>
	<?php get_template_part( 'template-parts/pp-socials-block', null, array( 'place' => 'about' ) ); ?>

	<?php /* ---------- Где мы ---------- */ ?>
	<?php get_template_part( 'template-parts/pp-where', null, array( 'sec' => (array) ( $home['where'] ?? array() ) ) ); ?>

	<?php /* ---------- Призыв ---------- */ ?>
	<?php
	$primary   = $podval_btn( $cta['primary'] ?? array(), 'pp-btn pp-btn--accent pp-btn--l' );
	$secondary = $podval_btn( $cta['secondary'] ?? array(), 'pp-btn pp-btn--l pp-cta__alt' );
	?>
	<?php if ( ! empty( $cta['title'] ) && ( $primary || $secondary ) ) : ?>
		<section class="pp-wrap" style="padding-bottom:96px">
			<div class="pp-cta">
				<div class="pp-stack pp-gap-12">
					<h2 class="pp-h pp-h--2"><?php echo esc_html( $cta['title'] ); ?></h2>
					<?php if ( ! empty( $cta['text'] ) ) : ?><p class="pp-text"><?php echo esc_html( $cta['text'] ); ?></p><?php endif; ?>
				</div>
				<div class="pp-actions"><?php echo $primary . $secondary; // phpcs:ignore ?></div>
			</div>
		</section>
	<?php endif; ?>

</div>
	<?php
endwhile;

get_footer();
