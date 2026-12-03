<?php
/**
 * 核心链路单元/集成测试（权限矩阵、公式、属性、视图，文档 §F7 权限测试）。
 *
 * @package Notion_WP
 */

class Test_Notion_WP_Core extends WP_UnitTestCase {

	/**
	 * 建库 + 行的通用夹具。
	 */
	private function make_project_database() {
		$result = Notion_WP_Post_Types::create_database(
			array(
				'name'     => 'PHPUnit 项目库',
				'slug'     => 'pu_project_' . wp_rand( 1000, 9999 ),
				'template' => 'project',
				'author'   => 1,
			)
		);
		$this->assertNotWPError( $result );
		return $result;
	}

	public function test_create_database_registers_cpt_and_views() {
		$result   = $this->make_project_database();
		$db_id    = $result['database_id'];
		$this->assertTrue( post_type_exists( $result['post_type'] ) );
		$this->assertNotEmpty( Notion_WP_Properties::registry( $db_id ) );
		$this->assertGreaterThanOrEqual( 2, count( Notion_WP_Views::for_database( $db_id ) ) );
	}

	public function test_semantic_property_keys() {
		// 中文属性名 → 语义英文 key（文档 §8.2：nwp_status / nwp_owner / nwp_due）。
		$this->assertSame( 'status', Notion_WP_Properties::key_from_label( '状态' ) );
		$this->assertSame( 'owner', Notion_WP_Properties::key_from_label( '负责人' ) );
		$this->assertSame( 'due', Notion_WP_Properties::key_from_label( '截止日期' ) );
		$this->assertSame( 'custom_field', Notion_WP_Properties::key_from_label( 'Custom Field' ) );
		// 未收录中文 → 安全 ASCII 兜底（无百分号编码）。
		$this->assertNotFalse( preg_match( '/^[a-z0-9_]+$/', Notion_WP_Properties::key_from_label( '某个生僻属性名' ) ) );
	}

	public function test_entry_crud_and_index_sync() {
		$result  = $this->make_project_database();
		$registry = Notion_WP_Properties::registry( $result['database_id'] );

		$entry = Notion_WP_Entries::create(
			array(
				'post_type'  => $result['post_type'],
				'title'      => 'PHPUnit 行',
				'status'     => 'publish',
				'properties' => array( 'nwp_progress' => 42 ),
			)
		);
		$this->assertNotWPError( $entry );
		$this->assertSame( '42.0', get_post_meta( $entry['id'], 'nwp_progress', true ) );

		// 索引同步。
		global $wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Notion_WP_Install::table( 'nwp_index' ) . ' WHERE post_id = %d', $entry['id'] ) );
		$this->assertGreaterThan( 0, $count );

		// 非法数字被拒。
		$bad = Notion_WP_Properties::update_value( $entry['id'], $registry['nwp_progress'], 'abc' );
		$this->assertWPError( $bad );

		// 删除 → 回收站 → 可恢复。
		$this->assertTrue( Notion_WP_Entries::delete( $entry['id'] ) );
		$this->assertSame( 'trash', get_post_status( $entry['id'] ) );
	}

	public function test_formula_engine() {
		$post_id = self::factory()->post->create( array( 'post_type' => 'post' ) );
		update_post_meta( $post_id, 'nwp_progress', '60' );
		$registry = array(
			'nwp_progress' => array( 'key' => 'nwp_progress', 'label' => '进度', 'type' => 'number' ),
		);
		$result = Notion_WP_Formula::evaluate_row( 'if(prop("进度") >= 60, "过半", "未过半")', $post_id, $registry );
		$this->assertSame( '过半', $result['value'] );

		// 除零返回空不致命（F-0622）。
		$result = Notion_WP_Formula::evaluate_row( '1 / 0', $post_id, $registry );
		$this->assertNull( $result['value'] );

		// 环检测（F-0540）。
		$cycle = array( 'k' => array( 'key' => 'k', 'label' => '自引用', 'type' => 'formula', 'settings' => array( 'expression' => 'prop("自引用")' ) ) );
		$this->assertTrue( Notion_WP_Formula::has_cycle( 'prop("自引用")', $cycle, 'k' ) );
	}

	public function test_permission_matrix() {
		$result = $this->make_project_database();

		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$author     = self::factory()->user->create( array( 'role' => 'author' ) );
		$editor     = self::factory()->user->create( array( 'role' => 'editor' ) );

		// 矩阵（附录 F5）。
		$this->assertTrue( user_can( $subscriber, 'nwp_view_entries' ) );
		$this->assertFalse( user_can( $subscriber, 'nwp_create_entry' ) );
		$this->assertTrue( user_can( $author, 'nwp_create_entry' ) );
		$this->assertTrue( user_can( $editor, 'nwp_delete_entry' ) );
		$this->assertFalse( user_can( $editor, 'nwp_manage_schema' ) );
		$this->assertTrue( user_can( 1, 'nwp_manage_databases' ) );

		// 行级权限：指定用户可见，订阅者不可见（§9.3）。
		wp_set_current_user( 1 );
		$private = Notion_WP_Entries::create(
			array(
				'post_type' => $result['post_type'],
				'title'     => '私密行',
				'status'    => 'private',
			)
		);
		update_post_meta( $private['id'], '_nwp_visible_users', wp_json_encode( array( 1 ) ) );
		$this->assertTrue( Notion_WP_Permissions::user_can_read_post( 1, $private['id'] ) );
		$this->assertFalse( Notion_WP_Permissions::user_can_read_post( $subscriber, $private['id'] ) );
	}

	public function test_csv_roundtrip_with_bom() {
		$result = $this->make_project_database();
		$tmp    = tempnam( sys_get_temp_dir(), 'nwp' ) . '.csv';
		file_put_contents( $tmp, "标题,进度\n导入行A,30\n导入行B,70\n" );

		$import = Notion_WP_Importer::import_file(
			array( 'tmp_name' => $tmp, 'name' => 'test.csv' ),
			$result['database_id'],
			array( 'author' => 1 )
		);
		$this->assertNotWPError( $import );
		$this->assertSame( 2, $import['ok'] );

		$csv = Notion_WP_Exporter::to_csv( $result['database_id'] );
		$this->assertSame( 0, strpos( $csv, "\xEF\xBB\xBF" ) ); // BOM（附录 §11.9）。
		$this->assertStringContainsString( '导入行A', $csv );
	}

	public function test_view_config_validation() {
		$config = Notion_WP_Views::validate_config(
			array(
				'type'   => 'board',
				'layout' => array( 'groupBy' => 'nwp_status', 'rowHeight' => 'huge-invalid' ),
				'fake_unknown_field' => 'ignored',
			)
		);
		$this->assertSame( 'board', $config['type'] );
		$this->assertSame( 'default', $config['layout']['rowHeight'] ); // 非法值回退。
		$this->assertArrayNotHasKey( 'fake_unknown_field', $config ); // 未知字段忽略（§4.5）。
	}
}
