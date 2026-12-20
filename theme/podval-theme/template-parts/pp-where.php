<?php
/**
 * Блок «Где мы»: адрес, часы, самовывоз, телефон и карта по кнопке.
 * Главная, «О нас» и «Контакты». Реквизиты — из бренда, подписи — из copy.
 *
 * Аргументы: sec — подписи блока (home.where); phone — false, чтобы не повторять
 * телефон, когда он уже есть на странице.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

$sec     = (array) ( $args['sec'] ?? array() );
$address = (string) podval_brand( 'address' );
$hours   = (array) podval_brand( 'hours', array() );
$phone   = false === ( $args['phone'] ?? true ) ? '' : (string) podval_brand( 'phone' );
$map     = (string) podval_brand( 'map_embed_url' );
if ( ! empty( $sec['title'] ) && ( $address || $phone || $hours ) ) :
	$labels = (array) ( $sec['labels'] ?? array() );
	?>
	<section class="pp-wrap pp-sec pp-split pp-where">
		<div class="pp-split__aside" style="gap:20px">
			<span class="pp-label pp-muted"><?php echo esc_html( $sec['label'] ?? '' ); ?></span>
			<h2 class="pp-h pp-h--2"><?php echo esc_html( $sec['title'] ); ?></h2>
			<dl>
				<?php if ( $address ) : ?><div><dt class="pp-label pp-muted"><?php echo esc_html( $labels['address'] ?? '' ); ?></dt><dd><?php echo esc_html( $address ); ?></dd></div><?php endif; ?>
				<?php if ( $hours ) : ?><div><dt class="pp-label pp-muted"><?php echo esc_html( $labels['hours'] ?? '' ); ?></dt><dd><?php echo esc_html( implode( ' · ', array_map( function ( $l ) { return is_array( $l ) ? implode( ' ', $l ) : (string) $l; }, $hours ) ) ); ?></dd></div><?php endif; ?>
				<?php if ( $address && ! empty( $sec['pickup'] ) ) : ?><div><dt class="pp-label pp-muted"><?php echo esc_html( $labels['pickup'] ?? '' ); ?></dt><dd><?php echo esc_html( $sec['pickup'] ); ?></dd></div><?php endif; ?>
				<?php if ( $phone ) : ?><div><dt class="pp-label pp-muted"><?php echo esc_html( $labels['phone'] ?? '' ); ?></dt><dd><a class="pp-link" href="tel:<?php echo esc_attr( podval_brand_tel( $phone ) ); ?>"><?php echo esc_html( $phone ); ?></a></dd></div><?php endif; ?>
			</dl>
		</div>
		<div class="pp-tex-concrete pp-corners pp-map">
			<?php echo podval_pp_svg( 'map-grid' ); // phpcs:ignore ?>
			<?php if ( $map ) : ?>
				<button type="button" class="pp-map__btn js-pp-map" data-src="<?php echo esc_url( $map ); ?>" data-title="<?php echo esc_attr( $sec['title'] ); ?>">
					<span class="pp-map__pin"><?php echo podval_pp_icon( 'pin' ); // phpcs:ignore ?></span>
					<span class="pp-label"><?php echo esc_html( $sec['map'] ?? '' ); ?></span>
				</button>
			<?php else : ?>
				<span class="pp-map__btn"><span class="pp-map__pin"><?php echo podval_pp_icon( 'pin' ); // phpcs:ignore ?></span></span>
			<?php endif; ?>
		</div>
	</section>
<?php endif; ?>
