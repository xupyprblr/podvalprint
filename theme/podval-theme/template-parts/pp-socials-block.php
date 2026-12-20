<?php
/**
 * Блок «Соцсети»: карточка на каждую сеть бренда с заполненной ссылкой.
 * Главная и «О нас». Ссылки — podval_socials() (Кастомайзер), подписи — copy 'socials'.
 * Ни одной ссылки — блок не выводится.
 *
 * Аргументы: place — где стоит блок, для аналитики (home, about).
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

$socials = podval_socials();
$sec     = (array) podval_copy( 'socials', array() );
if ( ! $socials || empty( $sec['title'] ) ) {
	return;
}
$place = (string) ( $args['place'] ?? '' );
$hints = (array) ( $sec['hints'] ?? array() );
?>
<section class="pp-sec--surface pp-socials-sec">
	<div class="pp-wrap pp-stack pp-gap-32">
		<div class="pp-sec__title">
			<span class="pp-label pp-muted"><?php echo esc_html( $sec['label'] ?? '' ); ?></span>
			<h2 class="pp-h pp-h--2"><?php echo esc_html( $sec['title'] ); ?></h2>
			<?php if ( ! empty( $sec['text'] ) ) : ?><p class="pp-text pp-muted" style="max-width:640px;margin:8px 0 0"><?php echo esc_html( $sec['text'] ); ?></p><?php endif; ?>
		</div>
		<ul class="pp-ways pp-socials-cards" data-count="<?php echo (int) count( $socials ); ?>">
			<?php foreach ( $socials as $key => $s ) : ?>
				<li class="pp-way is-link pp-social-card pp-social-card--<?php echo esc_attr( $key ); ?>">
					<span class="pp-way__icon"><?php echo podval_pp_icon( $key, 'l' ); // phpcs:ignore ?></span>
					<h3 class="pp-h pp-h--3"><a href="<?php echo esc_url( $s['url'] ); ?>" target="_blank" rel="noopener me" data-social="<?php echo esc_attr( $key ); ?>"<?php echo $place ? ' data-social-source="' . esc_attr( $place ) . '"' : ''; ?>><?php echo esc_html( $s['label'] ); ?></a></h3>
					<?php if ( ! empty( $hints[ $key ] ) ) : ?><p class="pp-text pp-muted"><?php echo esc_html( $hints[ $key ] ); ?></p><?php endif; ?>
					<?php if ( ! empty( $sec['more'] ) ) : ?>
						<span class="pp-way__more" aria-hidden="true"><?php echo esc_html( $sec['more'] ); ?><?php echo podval_pp_icon( 'external', 's' ); // phpcs:ignore ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
