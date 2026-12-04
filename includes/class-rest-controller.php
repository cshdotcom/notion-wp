<?php
/**
 * REST 基类：统一命名空间、错误结构、权限与限速助手（文档 §8 / §S）。
 *
 * 错误码约定（§8.4）：
 * nwp_bad_request 400 / nwp_unauthorized 401 / nwp_forbidden 403 /
 * nwp_not_found 404 / nwp_conflict 409 / nwp_unprocessable 422 /
 * nwp_rate_limited 429 / nwp_server_error 500。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

abstract class Notion_WP_REST_Controller {

	/**
	 * 命名空间。
	 */
	protected $namespace = NOTION_WP_REST_NS;

	/**
	 * 构造错误响应（统一结构 + HTTP 状态）。
	 *
	 * @param string $code    错误码。
	 * @param string $message 人话消息。
	 * @param int    $status  HTTP 状态。
	 * @param array  $data    附加调试数据。
	 * @return WP_Error
	 */
	protected function error( $code, $message, $status = 400, $data = array() ) {
		$data['status'] = $status;
		return new WP_Error( $code, $message, $data );
	}

	/**
	 * 能力校验（permission_callback 共用；登录 + cap，不裸验登录，§F6 之 6）。
	 *
	 * @param string $cap 能力。
	 * @return callable
	 */
	protected function require_cap( $cap ) {
		// H15：写接口门控 api.enabled + api.write（统一 404，不暴露功能存在与否）。
		if ( ! nwp_feature_enabled( 'api.enabled' ) || ! nwp_feature_enabled( 'api.write' ) ) {
			return static function () {
				return new WP_Error( 'nwp_not_found', __( '接口不存在。', 'notion-wp' ), array( 'status' => 404 ) );
			};
		}
		return static function () use ( $cap ) {
			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), array( 'status' => 401 ) );
			}
			if ( ! current_user_can( $cap ) ) {
				return new WP_Error(
					'nwp_forbidden',
					__( '你没有权限执行这个操作。', 'notion-wp' ),
					array( 'status' => 403, 'required_cap' => $cap )
				);
			}
			return true;
		};
	}

	/**
	 * 读权限：登录用户或有效分享令牌（§9.2 第 1 步）。
	 *
	 * @return callable
	 */
	protected function require_read() {
		// H15：读接口门控 api.enabled + api.read。
		if ( ! nwp_feature_enabled( 'api.enabled' ) || ! nwp_feature_enabled( 'api.read' ) ) {
			return static function () {
				return new WP_Error( 'nwp_not_found', __( '接口不存在。', 'notion-wp' ), array( 'status' => 404 ) );
			};
		}
		return static function ( WP_REST_Request $request ) {
			if ( is_user_logged_in() ) {
				return true;
			}
			$token = $request->get_param( 'nwp_share' );
			if ( $token && Notion_WP_Permissions::validate_share_token( (string) $token ) ) {
				return true; // 令牌权限不超过只读（§F5 说明）。
			}
			return new WP_Error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), array( 'status' => 401 ) );
		};
	}

	/**
	 * 简易限速：每用户每分钟 60 次（写操作，F-0888）。
	 *
	 * @param string $bucket 限速桶（端点名）。
	 * @return true|WP_Error
	 */
	protected function check_rate_limit( $bucket ) {
		$user_id = get_current_user_id();
		$key     = 'nwp_rl_' . md5( $bucket . '|' . $user_id . '|' . (int) ceil( time() / MINUTE_IN_SECONDS ) );
		$count   = (int) get_transient( $key );
		if ( $count >= 60 ) {
			return $this->error(
				'nwp_rate_limited',
				__( '操作太频繁，请稍等一分钟再试。', 'notion-wp' ),
				429,
				array( 'retry_after' => 60 )
			);
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * 从请求中解析视图（view_id 或默认视图），合并临时筛选覆盖。
	 *
	 * @param WP_REST_Request $request 请求。
	 * @param int             $database_id 库 ID。
	 * @return array {view: array, config: array}|WP_Error
	 */
	protected function resolve_view( $request, $database_id ) {
		$view_id = (int) $request->get_param( 'view_id' );
		$view    = null;

		if ( $view_id ) {
			$view = Notion_WP_Views::get( $view_id );
			if ( ! $view || (int) $view['database_id'] !== (int) $database_id ) {
				return $this->error( 'nwp_not_found', __( '视图不存在。', 'notion-wp' ), 404 );
			}
		} else {
			$view = Notion_WP_Views::default_view( $database_id );
		}

		if ( ! $view ) {
			return $this->error( 'nwp_not_found', __( '这个数据库还没有视图。', 'notion-wp' ), 404 );
		}

		$config = $view['config'];

		// 临时筛选：URL 参数覆盖视图配置（不保存，F-0575）。
		$filters = $request->get_param( 'filters' );
		if ( is_string( $filters ) && '' !== $filters ) {
			$decoded = json_decode( wp_unslash( $filters ), true );
			if ( is_array( $decoded ) ) {
				$config['filters'] = $decoded;
			}
		}
		$sorts = $request->get_param( 'sorts' );
		if ( is_string( $sorts ) && '' !== $sorts ) {
			$decoded = json_decode( wp_unslash( $sorts ), true );
			if ( is_array( $decoded ) ) {
				$config['sorts'] = $decoded;
			}
		}

		return array(
			'view'   => $view,
			'config' => Notion_WP_Views::validate_config( $config ),
		);
	}

	/**
	 * 输出带版本头的响应（§8.5）。
	 *
	 * @param mixed $data 数据。
	 * @param int   $status 状态码。
	 * @return WP_REST_Response
	 */
	protected function respond( $data, $status = 200 ) {
		$response = rest_ensure_response( $data );
		$response->set_status( $status );
		return $response;
	}
}
