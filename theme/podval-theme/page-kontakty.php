<?php
/**
 * Страница «Контакты».
 *
 * Телефон, e-mail, мессенджеры, адрес, часы, карта и реквизиты — из podval_brand()
 * (Кастомайзер → «Контакты и реквизиты»), подписи блоков — copy 'contacts_page'.
 * Карточка или блок без значения в бренде не выводится. Текст из редактора
 * страницы, если заполнен, выводится отдельным блоком перед реквизитами.
 * Разметка LocalBusiness — inc/seo.php.
 *
 * Слаг страницы — маршрут 'contacts' в inc/brand.php.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

get_header();

$c = (array) podval_copy( 'contacts_page', array() );
if ( ! $c ) {
	get_template_part( 'template-parts/legal-page', null, array( 'requisites' => true, 'contacts' => true ) );
	get_footer();
	return;
}

$phone  = (string) podval_brand( 'phone' );
$email  = (string) podval_brand( 'email' );
$social = array_filter(
	array(
		'Telegram'  => (string) podval_brand( 'telegram' ),
		'Instagram' => (string) podval_brand( 'instagram' ),
	)
);
$labels = (array) ( $c['cards'] ?? array() );

/* Карточки связи: { key, icon, label, title, url, hint, external, links } */
$cards = array();
if ( $phone ) {
	$cards[] = array( 'key' => 'phone', 'icon' => 'phone', 'title' => $phone, 'url' => 'tel:' . podval_brand_tel( $phone ) );
}
if ( $email ) {
	$cards[] = array( 'key' => 'email', 'icon' => 'mail', 'title' => $email, 'url' => 'mailto:' . $email );
}
if ( $social ) {
	$cards[] = array( 'key' => 'social', 'icon' => 'send', 'links' => $social );
}
$online_url = podval_pp_link( (string) ( $labels['online']['link'] ?? '' ) );
if ( $online_url && ! empty( $labels['online']['title'] ) ) {
	$cards[] = array( 'key' => 'online', 'icon' => 'cart', 'title' => (string) $labels['online']['title'], 'url' => $online_url );
}

$help  = (array) ( $c['help'] ?? array() );
$b2b   = (array) ( $c['b2b'] ?? array() );
$req   = (array) ( $c['requisites'] ?? array() );
$rows  = array();
foreach ( (array) ( $req['labels'] ?? array() ) as $key => $label ) {
	$value = (string) podval_brand( $key );
	if ( '' !== $value ) {
		$rows[ $label ] = $value;
	}
}
if ( '' === (string) podval_brand( 'legal_name' ) ) {
	$rows = array();
}

while ( have_posts() ) :
	the_post();
	$content = trim( (string) apply_filters( 'the_content', get_the_content() ) );
	?>
<div class="pp-info pp-contacts-page">

	<div class="pp-wrap" style="padding-top:16px">
		<nav aria-label="<?php esc_attr_e( 'Хлебные крошки', 'podval-print' ); ?>">
			<ol class="pp-crumbs">
				<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Главная', 'podval-print' ); ?></a></li>
				<li><span aria-current="page"><?php the_title(); ?></span></li>
			</ol>
		</nav>
	</div>

	<?php /* ---------- Первый экран: заголовок и карточки связи ---------- */ ?>
	<section class="pp-wrap pp-info__hero is-text">
		<div class="pp-info__hero-text">
			<?php if ( ! empty( $c['label'] ) ) : ?><span class="pp-label pp-muted"><?php echo esc_html( $c['label'] ); ?></span><?php endif; ?>
			<h1 class="pp-h pp-h--display pp-info__title"><?php the_title(); ?></h1>
			<?php if ( ! empty( $c['lead'] ) ) : ?><p class="pp-lead"><?php echo esc_html( $c['lead'] ); ?></p><?php endif; ?>
		</div>
	</section>

	<?php if ( $cards ) : ?>
		<section class="pp-wrap pp-contacts__cards">
			<ul class="pp-ways pp-contacts">
				<?php foreach ( $cards as $card ) : $l = (array) ( $labels[ $card['key'] ] ?? array() ); ?>
					<li class="pp-way pp-contact<?php echo empty( $card['links'] ) ? ' is-link' : ''; ?><?php echo 'online' === $card['key'] ? ' is-accent' : ''; ?>">
						<span class="pp-way__icon"><?php echo podval_pp_icon( $card['icon'], 'l' ); // phpcs:ignore ?></span>
						<?php if ( ! empty( $l['label'] ) ) : ?><span class="pp-label pp-muted"><?php echo esc_html( $l['label'] ); ?></span><?php endif; ?>
						<?php if ( ! empty( $card['links'] ) ) : ?>
							<p class="pp-contact__links">
								<?php foreach ( $card['links'] as $name => $url ) : ?>
									<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $name ); ?></a>
								<?php endforeach; ?>
							</p>
						<?php else : ?>
							<h2 class="pp-h pp-h--3 pp-contact__value"><a href="<?php echo esc_url( $card['url'], array( 'tel', 'mailto', 'http', 'https' ) ); ?>"><?php echo esc_html( $card['title'] ); ?></a></h2>
						<?php endif; ?>
						<?php if ( ! empty( $l['hint'] ) ) : ?><p class="pp-text pp-muted"><?php echo esc_html( $l['hint'] ); ?></p><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<div class="pp-hazard" style="margin-top:64px"></div>

	<?php /* ---------- Как нас найти ---------- */ ?>
	<?php get_template_part( 'template-parts/pp-where', null, array( 'sec' => (array) ( $c['where'] ?? array() ), 'phone' => false ) ); ?>

	<?php /* ---------- С чем поможем ---------- */ ?>
	<?php if ( ! empty( $help['items'] ) ) : ?>
		<section class="pp-sec--surface">
			<div class="pp-wrap pp-stack pp-gap-40">
				<div class="pp-sec__title">
					<span class="pp-label pp-muted"><?php echo esc_html( $help['label'] ?? '' ); ?></span>
					<h2 class="pp-h pp-h--2"><?php echo esc_html( $help['title'] ?? '' ); ?></h2>
				</div>
				<ol class="pp-steps pp-steps--4">
					<?php foreach ( $help['items'] as $n => $step ) : ?>
						<li>
							<div class="pp-steps__n"><span><?php echo esc_html( sprintf( '%02d', $n + 1 ) ); ?></span><?php echo podval_pp_icon( (string) ( $step['icon'] ?? '' ), 'l' ); // phpcs:ignore ?></div>
							<h3 class="pp-h pp-h--3"><?php echo esc_html( $step['title'] ); ?></h3>
							<p class="pp-text pp-muted"><?php echo esc_html( $step['text'] ); ?></p>
						</li>
					<?php endforeach; ?>
				</ol>
				<?php
				$answers = array();
				foreach ( (array) ( $help['answers']['links'] ?? array() ) as $a ) {
					$url = podval_pp_link( (string) ( $a['link'] ?? '' ) );
					if ( $url && ! empty( $a['label'] ) ) {
						$answers[] = '<a class="pp-contacts__answer" href="' . esc_url( $url ) . '"><span>' . esc_html( $a['label'] ) . '</span>' . podval_pp_icon( 'arrow-right', 's' ) . '</a>';
					}
				}
				?>
				<?php if ( $answers ) : ?>
					<nav class="pp-contacts__answers" aria-label="<?php echo esc_attr( $help['answers']['title'] ?? '' ); ?>">
						<span class="pp-label pp-muted"><?php echo esc_html( $help['answers']['title'] ?? '' ); ?></span>
						<?php echo implode( '', $answers ); // phpcs:ignore ?>
					</nav>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php /* ---------- Текст из редактора ---------- */ ?>
	<?php if ( '' !== wp_strip_all_tags( $content ) ) : ?>
		<section class="pp-wrap pp-sec">
			<div class="pp-prose"><?php echo $content; // phpcs:ignore -- the_content ?></div>
		</section>
	<?php endif; ?>

	<?php /* ---------- Для организаций ---------- */ ?>
	<?php if ( ! empty( $b2b['title'] ) && $email ) : ?>
		<?php $mailto = 'mailto:' . $email . ( ! empty( $b2b['subject'] ) ? '?subject=' . rawurlencode( (string) $b2b['subject'] ) : '' ); ?>
		<section class="pp-wrap pp-sec">
			<div class="pp-cta pp-contacts__b2b">
				<div class="pp-stack pp-gap-12">
					<span class="pp-contacts__b2b-icon"><?php echo podval_pp_icon( 'briefcase', 'l' ); // phpcs:ignore ?></span>
					<h2 class="pp-h pp-h--2"><?php echo esc_html( $b2b['title'] ); ?></h2>
					<?php if ( ! empty( $b2b['text'] ) ) : ?><p class="pp-text"><?php echo esc_html( $b2b['text'] ); ?></p><?php endif; ?>
					<?php if ( ! empty( $b2b['points'] ) ) : ?>
						<ul class="pp-contacts__chips">
							<?php foreach ( (array) $b2b['points'] as $point ) : ?>
								<li><?php echo podval_pp_icon( 'check', 's' ); // phpcs:ignore ?><?php echo esc_html( $point ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
				<?php if ( ! empty( $b2b['button'] ) ) : ?>
					<div class="pp-actions"><a class="pp-btn pp-btn--accent pp-btn--l" href="<?php echo esc_url( $mailto, array( 'mailto' ) ); ?>"><?php echo podval_pp_icon( 'mail' ); // phpcs:ignore ?><?php echo esc_html( $b2b['button'] ); ?></a></div>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php /* ---------- Реквизиты ---------- */ ?>
	<?php if ( $rows ) : ?>
		<section class="pp-wrap" style="padding-bottom:96px">
			<div class="pp-req pp-corners">
				<div class="pp-stack pp-gap-12">
					<span class="pp-label pp-muted"><?php echo esc_html( $req['label'] ?? '' ); ?></span>
					<h2 class="pp-h pp-h--3"><?php echo esc_html( $req['title'] ?? '' ); ?></h2>
				</div>
				<dl class="pp-req__list">
					<?php foreach ( $rows as $label => $value ) : ?>
						<div><dt class="pp-label pp-muted"><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
					<?php endforeach; ?>
				</dl>
			</div>
		</section>
	<?php else : ?>
		<div style="padding-bottom:64px"></div>
	<?php endif; ?>

</div>
	<?php
endwhile;

get_footer();
