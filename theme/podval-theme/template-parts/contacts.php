<?php
/**
 * Блок контактов: телефон, e-mail, мессенджеры, адрес, часы, карта.
 * Всё из podval_brand(); пустые строки не выводятся, пустой блок — тоже.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

$podval_c = array(
	'phone'     => (string) podval_brand( 'phone' ),
	'email'     => (string) podval_brand( 'email' ),
	'telegram'  => (string) podval_brand( 'telegram' ),
	'instagram' => (string) podval_brand( 'instagram' ),
	'address'   => (string) podval_brand( 'address' ),
	'map'       => (string) podval_brand( 'map_embed_url' ),
);
$podval_hours = (array) podval_brand( 'hours', array() );

if ( ! array_filter( $podval_c ) && ! $podval_hours ) {
	return;
}
?>
<div class="podval-legal__contacts" itemscope itemtype="https://schema.org/LocalBusiness">
	<meta itemprop="name" content="<?php echo esc_attr( podval_brand( 'name' ) ); ?>">
	<dl class="podval-contacts">
		<?php if ( $podval_c['phone'] ) : ?>
			<div><dt>Телефон</dt><dd><a href="tel:<?php echo esc_attr( podval_brand_tel( $podval_c['phone'] ) ); ?>" itemprop="telephone"><?php echo esc_html( $podval_c['phone'] ); ?></a></dd></div>
		<?php endif; ?>
		<?php if ( $podval_c['email'] ) : ?>
			<div><dt>E-mail</dt><dd><a href="mailto:<?php echo esc_attr( $podval_c['email'] ); ?>" itemprop="email"><?php echo esc_html( $podval_c['email'] ); ?></a></dd></div>
		<?php endif; ?>
		<?php if ( $podval_c['telegram'] || $podval_c['instagram'] ) : ?>
			<div><dt>Мессенджеры и соцсети</dt><dd>
				<?php if ( $podval_c['telegram'] ) : ?><a href="<?php echo esc_url( $podval_c['telegram'] ); ?>" target="_blank" rel="noopener">Telegram</a><?php endif; ?>
				<?php if ( $podval_c['telegram'] && $podval_c['instagram'] ) : ?> · <?php endif; ?>
				<?php if ( $podval_c['instagram'] ) : ?><a href="<?php echo esc_url( $podval_c['instagram'] ); ?>" target="_blank" rel="noopener">Instagram</a><?php endif; ?>
			</dd></div>
		<?php endif; ?>
		<?php if ( $podval_c['address'] ) : ?>
			<div><dt>Адрес мастерской</dt><dd itemprop="address"><?php echo esc_html( $podval_c['address'] ); ?></dd></div>
		<?php endif; ?>
		<?php if ( $podval_hours ) : ?>
			<div><dt>Часы работы</dt><dd><?php echo implode( '<br>', array_map( 'esc_html', $podval_hours ) ); ?></dd></div>
		<?php endif; ?>
	</dl>
	<?php if ( $podval_c['map'] ) : ?>
		<div class="podval-contacts__map">
			<iframe src="<?php echo esc_url( $podval_c['map'] ); ?>" title="<?php echo esc_attr( 'Карта: ' . $podval_c['address'] ); ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
		</div>
	<?php endif; ?>
</div>
