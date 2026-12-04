<?php
/**
 * PHPUnit 引导（WordPress 测试套件约定）。
 *
 * 用法（需要 wordpress-develop 测试库与 MySQL 测试库）：
 *   bash bin/install-wp-tests.sh wordpress_test root '' localhost latest
 *   vendor/bin/phpunit -c tests/phpunit/phpunit.xml.dist
 *
 * 无测试库环境时可用 wp-cli 跑集成脚本：
 *   wp eval-file tests/integration/run-tests.php
 *   wp eval-file tests/integration/run-tests-rest.php
 *
 * @package Notion_WP
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	echo "WordPress 测试库未找到：{$_tests_dir}\n";
	echo "请先运行 bash bin/install-wp-tests.sh，或用 wp eval-file tests/integration/run-tests.php 跑集成测试。\n";
	exit( 1 );
}

require_once $_tests_dir . '/includes/functions.php';

// 加载插件。
tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/notion-wp.php';
	}
);

require $_tests_dir . '/includes/bootstrap.php';
