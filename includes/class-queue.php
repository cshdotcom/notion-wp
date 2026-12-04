<?php
/**
 * 后台任务队列（长任务不阻塞请求）。
 *
 * 队列表 nwp_job_queue；每 5 分钟由 WP-Cron 跑一批（单次最多 10 个）。
 * 支持类型：import / export / index_rebuild / webhook_retry / cleanup。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Queue {

	/**
	 * 挂载。
	 */
	public function register() {
		add_action( 'nwp_queue_run', array( $this, 'cron_run' ) );
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( 'nwp_queue_cleanup', array( $this, 'cleanup' ) );
	}

	/**
	 * 安排 cron。
	 */
	public function schedule() {
		if ( ! wp_next_scheduled( 'nwp_queue_run' ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'nwp_5min', 'nwp_queue_run' );
		}
		if ( ! wp_next_scheduled( 'nwp_queue_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'nwp_queue_cleanup' );
		}
	}

	/**
	 * 入队。
	 *
	 * @param string $type    类型。
	 * @param array  $payload 负载。
	 * @param int    $delay   延迟秒数。
	 * @return int 任务 ID。
	 */
	public static function enqueue( $type, $payload = array(), $delay = 0 ) {
		global $wpdb;
		$wpdb->insert(
			Notion_WP_Install::table( 'nwp_job_queue' ),
			array(
				'type'         => sanitize_key( $type ),
				'payload'      => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ),
				'status'       => 'pending',
				'attempts'     => 0,
				'max_attempts' => 3,
				'scheduled_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Cron 执行一批。
	 *
	 * @param int $limit 数量。
	 * @return array {processed, failed}
	 */
	public function cron_run( $limit = 10 ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_job_queue' );
		$jobs  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = 'pending' AND scheduled_at <= %s ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				current_time( 'mysql' ),
				(int) $limit
			),
			ARRAY_A
		);
		$processed = 0;
		$failed    = 0;
		foreach ( (array) $jobs as $job ) {
			$wpdb->update(
				$table,
				array(
					'status'     => 'running',
					'started_at' => current_time( 'mysql' ),
					'attempts'   => (int) $job['attempts'] + 1,
				),
				array( 'id' => (int) $job['id'] ),
				array( '%s', '%s', '%d' ),
				array( '%d' )
			);
			$result = self::run_job( $job );
			if ( is_wp_error( $result ) ) {
				++$failed;
				$status = (int) $job['attempts'] + 1 >= (int) $job['max_attempts'] ? 'failed' : 'pending';
				$wpdb->update(
					$table,
					array(
						'status'      => $status,
						'finished_at' => current_time( 'mysql' ),
						'result'      => wp_json_encode( array( 'error' => $result->get_error_message() ), JSON_UNESCAPED_UNICODE ),
					),
					array( 'id' => (int) $job['id'] ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);
			} else {
				++$processed;
				$wpdb->update(
					$table,
					array(
						'status'      => 'done',
						'finished_at' => current_time( 'mysql' ),
						'result'      => wp_json_encode( $result, JSON_UNESCAPED_UNICODE ),
					),
					array( 'id' => (int) $job['id'] ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);
			}
		}
		return array( 'processed' => $processed, 'failed' => $failed );
	}

	/**
	 * 执行单个任务。
	 *
	 * @param array $job 任务。
	 * @return array|WP_Error
	 */
	protected static function run_job( $job ) {
		$payload = isset( $job['payload'] ) ? json_decode( (string) $job['payload'], true ) : array();
		$payload = is_array( $payload ) ? $payload : array();
		switch ( $job['type'] ) {
			case 'index_rebuild':
				$report = Notion_WP_Index_Table::rebuild( false, isset( $payload['limit'] ) ? (int) $payload['limit'] : 100, 0 );
				return $report;
			case 'cleanup':
				$uploads = new Notion_WP_Upload_Sessions();
				$uploads->cron_cleanup();
				return array( 'cleaned' => true );
			case 'webhook_retry':
				$webhooks = new Notion_WP_Webhooks();
				$webhooks->dispatch_entry_webhook( isset( $payload['post_id'] ) ? (int) $payload['post_id'] : 0, 'update' );
				return array( 'dispatched' => true );
			case 'import':
			case 'export':
				return new WP_Error( 'nwp_not_implemented', __( '该任务类型需要在前端触发。', 'notion-wp' ) );
			default:
				/**
				 * 自定义队列任务处理器。
				 *
				 * @param array $payload 负载。
				 * @param array $job    任务。
				 */
				$result = apply_filters( 'nwp_queue_job', null, $payload, $job );
				if ( null === $result ) {
					return new WP_Error( 'nwp_unknown_job', __( '未知任务类型。', 'notion-wp' ) );
				}
				return $result;
		}
	}

	/**
	 * 清理 30 天前的已完成任务。
	 */
	public function cleanup() {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_job_queue' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE status IN ('done','failed') AND finished_at < %s", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
