<?php
/**
 * Каталог, категории и метки — по макету design/screens/Templates.html.
 *
 * Тексты — inc/copy-data.php → 'catalog' (общие подписи и разделы по слагу категории),
 * SEO-текст и FAQ под сеткой — блок copy-data, указанный в разделе как 'hub'.
 * Раздел с theme = dark (Deadlock) открывается в тёмной теме, карточки — тёмные.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

$cfg  = podval_pp_catalog();
$term = $cfg['term'];
if ( is_product_tag() ) {
	$tag          = get_queried_object();
	$cfg['title'] = $tag->name;
	$cfg['lead']  = wp_strip_all_tags( (string) term_description( $tag ) );
}
$dark     = 'dark' === ( $cfg['theme'] ?? '' );
$shop_url = podval_pp_link( 'catalog' );

// Разделы верхнего уровня — чипами над сеткой.
$cats = get_terms( array(
	'taxonomy'   => 'product_cat',
	'parent'     => 0,
	'hide_empty' => true,
	'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
	'orderby'    => 'term_order',
) );
$cats = is_wp_error( $cats ) ? array() : $cats;

get_header();
?>

<div class="pp-catalog">
	<div class="pp-wrap" style="padding-top:16px">
		<nav aria-label="<?php esc_attr_e( 'Хлебные крошки', 'podval-print' ); ?>">
			<ol class="pp-crumbs">
				<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( $cfg['home'] ?? '' ); ?></a></li>
				<?php if ( $term || is_product_tag() ) : ?>
					<?php if ( $shop_url ) : ?><li><a href="<?php echo esc_url( $shop_url ); ?>"><?php echo esc_html( $cfg['shop_title'] ?? '' ); ?></a></li><?php endif; ?>
					<?php
					if ( $term ) {
						foreach ( array_reverse( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) ) as $anc_id ) {
							$anc = get_term( $anc_id, 'product_cat' );
							if ( $anc && ! is_wp_error( $anc ) ) {
								echo '<li><a href="' . esc_url( get_term_link( $anc ) ) . '">' . esc_html( $anc->name ) . '</a></li>';
							}
						}
					}
					?>
				<?php endif; ?>
				<li><span aria-current="page"><?php echo esc_html( $cfg['title'] ?? '' ); ?></span></li>
			</ol>
		</nav>
	</div>

	<section class="pp-wrap pp-catalog__head">
		<div class="pp-stack pp-gap-16" style="max-width:760px">
			<h1 class="pp-h pp-h--1"><?php echo esc_html( $cfg['title'] ?? '' ); ?></h1>
			<?php if ( ! empty( $cfg['lead'] ) ) : ?><p class="pp-lead pp-muted"><?php echo esc_html( $cfg['lead'] ); ?></p><?php endif; ?>
		</div>
		<?php echo podval_pp_answer( (array) ( $cfg['answer'] ?? array() ), (string) ( $cfg['answer_tag'] ?? '' ) ); // phpcs:ignore ?>
	</section>

	<?php if ( count( $cats ) > 1 ) : ?>
		<nav class="pp-wrap pp-catalog__chips" aria-label="<?php esc_attr_e( 'Разделы', 'podval-print' ); ?>">
			<?php if ( $shop_url ) : ?>
				<a class="pp-chip" aria-pressed="<?php echo ( $term || is_product_tag() ) ? 'false' : 'true'; ?>" href="<?php echo esc_url( $shop_url ); ?>"><?php echo esc_html( $cfg['all'] ?? '' ); ?></a>
			<?php endif; ?>
			<?php foreach ( $cats as $cat ) : ?>
				<a class="pp-chip" aria-pressed="<?php echo ( $term && $term->term_id === $cat->term_id ) ? 'true' : 'false'; ?>" href="<?php echo esc_url( get_term_link( $cat ) ); ?>"><?php echo esc_html( $cat->name ); ?> <span class="pp-chip__count"><?php echo (int) $cat->count; ?></span></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<section class="pp-wrap pp-catalog__grid">
		<?php if ( function_exists( 'woocommerce_output_all_notices' ) ) { woocommerce_output_all_notices(); } ?>
		<?php if ( have_posts() ) : ?>
			<div class="pp-cards pp-cards--4">
				<?php
				while ( have_posts() ) {
					the_post();
					$product = wc_get_product( get_the_ID() );
					if ( $product ) {
						echo podval_pp_product_card( $product, (string) ( $cfg['button'] ?? '' ), $dark ); // phpcs:ignore
					}
				}
				?>
			</div>
			<?php
			$pages = paginate_links( array( 'type' => 'array', 'prev_text' => podval_pp_icon( 'chevron-left' ), 'next_text' => podval_pp_icon( 'chevron-right' ) ) );
			if ( $pages ) {
				echo '<nav class="pp-pager" aria-label="' . esc_attr__( 'Страницы', 'podval-print' ) . '">' . implode( '', $pages ) . '</nav>'; // phpcs:ignore
			}
			?>
		<?php else : ?>
			<p class="pp-text pp-muted"><?php echo esc_html( $cfg['empty'] ?? '' ); ?></p>
		<?php endif; ?>
	</section>

	<?php
	if ( ! empty( $cfg['hub'] ) ) {
		podval_pp_hub( (array) podval_copy( (string) $cfg['hub'], array() ), $cfg );
	}
	?>
</div>

<?php
get_footer();
