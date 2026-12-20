<?php
/**
 * Template Name: Доставка и оплата
 *
 * Сверху — короткий ответ, способы получения (список и цены — inc/delivery.php
 * и реестр цен, те же, что при оформлении), путь заказа и оплата: подписи из
 * copy 'delivery_page'. Ниже — подробные условия: текст страницы из редактора,
 * каждый подзаголовок h2 — раскрывающийся блок.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

$c = (array) podval_copy( 'delivery_page', array() );
if ( ! $c ) {
	get_header();
	get_template_part( 'template-parts/legal-page', null, array( 'requisites' => false ) );
	get_footer();
	return;
}

get_header();

while ( have_posts() ) :
	the_post();
	$sections = podval_pp_content_sections( (string) apply_filters( 'the_content', get_the_content() ) );
	$answer   = (array) ( $c['answer'] ?? array() );
	$img      = podval_pp_theme_img( (string) ( $c['image']['file'] ?? '' ), (string) ( $c['image']['alt'] ?? '' ), array( 'loading' => 'eager', 'fetchpriority' => 'high' ) );
	$ways     = (array) ( $c['ways'] ?? array() );
	$route    = (array) ( $c['route'] ?? array() );
	$pay      = (array) ( $c['pay'] ?? array() );
	$terms    = (array) ( $c['terms'] ?? array() );
	$phone    = (string) podval_brand( 'phone' );
	$email    = (string) podval_brand( 'email' );
	$tg       = (string) podval_brand( 'telegram' );
	?>
<div class="pp-info">

	<div class="pp-wrap" style="padding-top:16px">
		<nav aria-label="<?php esc_attr_e( 'Хлебные крошки', 'podval-print' ); ?>">
			<ol class="pp-crumbs">
				<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Главная', 'podval-print' ); ?></a></li>
				<li><span aria-current="page"><?php the_title(); ?></span></li>
			</ol>
		</nav>
	</div>

	<?php /* ---------- Заголовок и короткий ответ ---------- */ ?>
	<section class="pp-wrap pp-info__hero<?php echo $img ? '' : ' is-text'; ?>">
		<div class="pp-info__hero-text">
			<?php if ( ! empty( $c['label'] ) ) : ?><span class="pp-label pp-muted"><?php echo esc_html( $c['label'] ); ?></span><?php endif; ?>
			<h1 class="pp-h pp-h--display pp-info__title"><?php the_title(); ?></h1>
			<?php if ( ! empty( $answer['text'] ) ) : ?>
				<aside class="pp-answer">
					<?php if ( ! empty( $answer['tag'] ) ) : ?><span class="pp-badge pp-badge--limit pp-answer__tag"><?php echo esc_html( $answer['tag'] ); ?></span><?php endif; ?>
					<p><?php echo podval_pp_text( $answer['text'] ); // phpcs:ignore ?></p>
					<?php if ( ! empty( $answer['facts'] ) ) : ?>
						<dl>
							<?php foreach ( $answer['facts'] as $fact ) : $value = podval_pp_text( (string) $fact['value'] ); ?>
								<?php if ( '' !== trim( wp_strip_all_tags( $value ), " +\t" ) ) : ?>
									<div><dt><?php echo esc_html( $fact['label'] ); ?></dt><dd><?php echo $value; // phpcs:ignore ?></dd></div>
								<?php endif; ?>
							<?php endforeach; ?>
						</dl>
					<?php endif; ?>
				</aside>
			<?php endif; ?>
		</div>
		<?php if ( $img ) : ?>
			<figure class="pp-info__hero-media pp-corners"><?php echo $img; // phpcs:ignore ?></figure>
		<?php endif; ?>
	</section>

	<?php /* ---------- Способы получения ---------- */ ?>
	<?php $options = function_exists( 'podval_delivery_options' ) ? podval_delivery_options() : array(); ?>
	<?php if ( $options && ! empty( $ways['title'] ) ) : ?>
		<section class="pp-wrap pp-sec pp-stack pp-gap-32" style="padding-top:72px">
			<div class="pp-sec__title">
				<span class="pp-label pp-muted"><?php echo esc_html( $ways['label'] ?? '' ); ?></span>
				<h2 class="pp-h pp-h--2"><?php echo esc_html( $ways['title'] ); ?></h2>
				<?php if ( ! empty( $ways['text'] ) ) : ?><p class="pp-text pp-muted"><?php echo esc_html( $ways['text'] ); ?></p><?php endif; ?>
			</div>
			<ul class="pp-ways">
				<?php
				foreach ( $options as $key => $o ) :
					$extra = (array) ( $ways['items'][ $key ] ?? array() );
					$soon  = ! empty( $o['soon'] );
					?>
					<li class="pp-way<?php echo $soon ? ' is-soon' : ''; ?>">
						<div class="pp-way__top">
							<span class="pp-way__icon"><?php echo podval_pp_icon( (string) ( $extra['icon'] ?? 'truck' ), 'l' ); // phpcs:ignore ?></span>
							<?php if ( ! empty( $o['badge'] ) || $soon ) : ?>
								<span class="pp-badge <?php echo $soon ? 'pp-badge--outline' : 'pp-badge--new'; ?>"><?php echo esc_html( $soon ? (string) $o['side'] : (string) $o['badge'] ); ?></span>
							<?php endif; ?>
						</div>
						<h3 class="pp-h pp-h--3"><?php echo esc_html( $o['title'] ); ?></h3>
						<p class="pp-text pp-muted"><?php echo esc_html( $o['desc'] ); ?></p>
						<?php if ( ! empty( $extra['points'] ) ) : ?>
							<ul class="pp-way__points">
								<?php foreach ( (array) $extra['points'] as $point ) : ?>
									<li><?php echo podval_pp_icon( 'check', 's' ); // phpcs:ignore ?><span><?php echo esc_html( $point ); ?></span></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<?php if ( ! $soon ) : ?>
							<p class="pp-way__price"><?php echo podval_delivery_side_html( $o ); // phpcs:ignore -- экранируется внутри ?></p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php /* ---------- Путь заказа ---------- */ ?>
	<?php if ( ! empty( $route['items'] ) ) : ?>
		<section class="pp-sec--surface">
			<div class="pp-wrap pp-stack pp-gap-32">
				<div class="pp-sec__title">
					<span class="pp-label pp-muted"><?php echo esc_html( $route['label'] ?? '' ); ?></span>
					<h2 class="pp-h pp-h--2"><?php echo esc_html( $route['title'] ?? '' ); ?></h2>
				</div>
				<ol class="pp-track pp-track--route" style="--n:<?php echo (int) count( $route['items'] ); ?>">
					<?php foreach ( $route['items'] as $item ) : ?>
						<li><b><?php echo esc_html( $item['title'] ); ?></b><span><?php echo esc_html( $item['text'] ); ?></span></li>
					<?php endforeach; ?>
				</ol>
			</div>
		</section>
	<?php endif; ?>

	<?php /* ---------- Оплата ---------- */ ?>
	<?php if ( ! empty( $pay['items'] ) ) : ?>
		<section class="pp-wrap pp-sec pp-split">
			<div class="pp-split__aside">
				<span class="pp-label pp-muted"><?php echo esc_html( $pay['label'] ?? '' ); ?></span>
				<h2 class="pp-h pp-h--2"><?php echo esc_html( $pay['title'] ?? '' ); ?></h2>
				<?php if ( ! empty( $pay['text'] ) ) : ?><p class="pp-text pp-muted"><?php echo esc_html( $pay['text'] ); ?></p><?php endif; ?>
			</div>
			<div class="pp-split__main pp-stack pp-gap-20">
				<ul class="pp-pay">
					<?php foreach ( $pay['items'] as $item ) : ?>
						<li class="pp-way">
							<span class="pp-way__icon"><?php echo podval_pp_icon( (string) $item['icon'], 'l' ); // phpcs:ignore ?></span>
							<h3 class="pp-h pp-h--3"><?php echo esc_html( $item['title'] ); ?></h3>
							<p class="pp-text pp-muted"><?php echo esc_html( $item['text'] ); ?></p>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( ! empty( $pay['note'] ) ) : ?>
					<p class="pp-info__note"><?php echo podval_pp_icon( 'info', 's' ); // phpcs:ignore ?><span><?php echo esc_html( $pay['note'] ); ?></span></p>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php /* ---------- Подробные условия (текст из редактора) ---------- */ ?>
	<?php
	// Вводный абзац повторяет короткий ответ — при нём не выводим.
	if ( ! empty( $answer['text'] ) ) {
		$sections = array_values( array_filter( $sections, function ( $s ) { return '' !== $s['title']; } ) );
	}
	?>
	<?php if ( $sections ) : ?>
		<section class="pp-sec--surface">
			<div class="pp-wrap pp-split">
				<div class="pp-split__aside">
					<span class="pp-label pp-muted"><?php echo esc_html( $terms['label'] ?? '' ); ?></span>
					<h2 class="pp-h pp-h--2"><?php echo esc_html( $terms['title'] ?? '' ); ?></h2>
					<?php if ( ! empty( $terms['text'] ) ) : ?><p class="pp-text pp-muted"><?php echo esc_html( $terms['text'] ); ?></p><?php endif; ?>
					<?php $help = (array) ( $terms['help'] ?? array() ); ?>
					<?php if ( ! empty( $help['title'] ) && ( $phone || $email || $tg ) ) : ?>
						<div class="pp-help">
							<h3 class="pp-h pp-h--3"><?php echo esc_html( $help['title'] ); ?></h3>
							<?php if ( ! empty( $help['text'] ) ) : ?><p class="pp-text pp-muted"><?php echo esc_html( $help['text'] ); ?></p><?php endif; ?>
							<?php if ( $phone ) : ?><a class="pp-help__line" href="tel:<?php echo esc_attr( podval_brand_tel( $phone ) ); ?>"><?php echo podval_pp_icon( 'phone' ); // phpcs:ignore ?><span><?php echo esc_html( $phone ); ?></span></a><?php endif; ?>
							<?php if ( $email ) : ?><a class="pp-help__line" href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo podval_pp_icon( 'note' ); // phpcs:ignore ?><span><?php echo esc_html( $email ); ?></span></a><?php endif; ?>
							<?php if ( $tg && ! empty( $help['telegram'] ) ) : ?><a class="pp-btn pp-btn--secondary" href="<?php echo esc_url( $tg ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $help['telegram'] ); ?></a><?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
				<div class="pp-split__main pp-faq pp-terms">
					<?php foreach ( $sections as $n => $s ) : ?>
						<?php if ( '' === $s['title'] ) : ?>
							<div class="pp-prose pp-terms__intro"><?php echo $s['html']; // phpcs:ignore -- the_content ?></div>
						<?php else : ?>
							<details<?php echo 0 === $n ? ' open' : ''; ?>><summary><?php echo esc_html( $s['title'] ); ?></summary><div class="pp-faq__a pp-prose"><?php echo $s['html']; // phpcs:ignore -- the_content ?></div></details>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

</div>
	<?php
endwhile;

get_footer();
