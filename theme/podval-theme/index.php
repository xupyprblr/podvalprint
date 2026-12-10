<?php
/**
 * Запасной шаблон WordPress: записи и их архивы — всё, для чего нет своего шаблона.
 *
 * Главная — front-page.php, страницы — page.php, магазин — woocommerce/archive-product.php,
 * поиск — search.php. Записей на сайте пока нет; шаблон держит их в разметке системы.
 *
 * @package Podval Print
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>

<div class="pp-wrap pp-page">
	<?php if ( is_singular() ) : ?>
		<?php while ( have_posts() ) : the_post(); ?>
			<article <?php post_class(); ?>>
				<header class="pp-page__head">
					<h1 class="pp-h pp-h--1"><?php the_title(); ?></h1>
					<?php if ( 'post' === get_post_type() ) : ?>
						<time class="pp-small pp-muted" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
					<?php endif; ?>
				</header>
				<div class="pp-prose"><?php the_content(); ?></div>
			</article>
		<?php endwhile; ?>
	<?php else : ?>
		<header class="pp-page__head">
			<h1 class="pp-h pp-h--1"><?php echo esc_html( wp_strip_all_tags( is_home() ? single_post_title( '', false ) : get_the_archive_title() ) ); ?></h1>
		</header>
		<?php if ( have_posts() ) : ?>
			<div class="pp-stack pp-gap-32" style="max-width:760px">
				<?php while ( have_posts() ) : the_post(); ?>
					<article <?php post_class( 'pp-stack pp-gap-12' ); ?>>
						<h2 class="pp-h pp-h--3"><a class="pp-link" href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
						<p class="pp-text pp-muted"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 30 ) ); ?></p>
					</article>
				<?php endwhile; ?>
			</div>
			<?php
			$pages = paginate_links( array( 'type' => 'array', 'prev_text' => podval_pp_icon( 'chevron-left' ), 'next_text' => podval_pp_icon( 'chevron-right' ) ) );
			if ( $pages ) {
				echo '<nav class="pp-pager" style="margin-top:32px" aria-label="' . esc_attr__( 'Страницы', 'podval-print' ) . '">' . implode( '', $pages ) . '</nav>'; // phpcs:ignore
			}
			?>
		<?php endif; ?>
	<?php endif; ?>
</div>

<?php
get_footer();
