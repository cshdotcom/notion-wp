<?php
/**
 * 文件 REST 控制器：上传与受保护下载（文档 §8.1 / F-0872 / F-0873）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Files extends Notion_WP_REST_Controller {

	/**
	 * 注册路由。
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/files',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload' ),
					'permission_callback' => $this->require_cap( 'upload_files' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/files/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'download' ),
					'permission_callback' => array( $this, 'download_permissions' ),
				),
			)
		);
	}

	/**
	 * 下载权限：nwp_view_file 语义 → 能读父内容（§9.5）。
	 */
	public function download_permissions( $request ) {
		if ( ! is_user_logged_in() ) {
			return $this->error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), 401 );
		}
		$attachment_id = (int) $request['id'];
		$attachment    = get_post( $attachment_id );
		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			return $this->error( 'nwp_not_found', __( '文件不存在。', 'notion-wp' ), 404 );
		}
		$parent = get_post_parent( $attachment_id );
		if ( $parent && ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $parent->ID ) ) {
			return $this->error( 'nwp_forbidden', __( '你没有访问权限。', 'notion-wp' ), 403 );
		}
		return true;
	}

	/**
	 * 上传（multipart，返回附件元数据）。
	 */
	public function upload( WP_REST_Request $request ) {
		$limited = $this->check_rate_limit( 'files_upload' );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$files = $request->get_file_params();
		if ( empty( $files['file'] ) ) {
			return $this->error( 'nwp_bad_request', __( '请选择要上传的文件。', 'notion-wp' ), 400 );
		}

		$attachment_id = Notion_WP_Files::handle_upload( $files['file'] );
		if ( is_wp_error( $attachment_id ) ) {
			return $this->error( $attachment_id->get_error_code(), $attachment_id->get_error_message(), 422 );
		}

		return $this->respond(
			array(
				'id'       => (int) $attachment_id,
				'title'    => get_the_title( $attachment_id ),
				'url'      => Notion_WP_Files::attachment_url( (int) $attachment_id ),
				'mime'     => get_post_mime_type( $attachment_id ),
				'filename' => basename( get_attached_file( (int) $attachment_id ) ),
			),
			201
		);
	}

	/**
	 * 下载/预览：返回元数据 + 代理 URL。
	 */
	public function download( WP_REST_Request $request ) {
		$attachment_id = (int) $request['id'];
		return $this->respond(
			array(
				'id'          => $attachment_id,
				'title'       => get_the_title( $attachment_id ),
				'url'         => Notion_WP_Files::attachment_url( $attachment_id ),
				'mime'        => get_post_mime_type( $attachment_id ),
				'protected'   => Notion_WP_Files::is_protected( $attachment_id ),
				'download'    => true,
				'Content-Disposition' => 'attachment',
			)
		);
	}
}
