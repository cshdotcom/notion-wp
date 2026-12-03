<?php
/**
 * 数据库整页模板（F-0248）：主题可放在 theme/notion-wp/database.php 覆盖。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();

	$database_id = get_the_ID();
	$requested_view = isset( $_GET['nwp_view'] ) ? (int) wp_unslash( $_GET['nwp_view'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 只读导航。
	?>
	<main id="nwp-primary" class="nwp-site-main">
		<?php
		// 深链接直达某视图（F-0477 / F-0749）。
		echo Notion_WP_Frontend::render_database( $database_id, $requested_view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 渲染器内部已转义。
		?>
	</main>
	<?php
endwhile;

get_footer();
