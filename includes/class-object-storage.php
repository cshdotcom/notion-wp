<?php
/**
 * 对象存储直传（可选，默认关闭；规格第三部分 §19）。
 *
 * 支持 S3 兼容端点（AWS S3 / Aliyun OSS / Tencent COS / Cloudflare R2 / MinIO）。
 * 服务端只签发预签名 URL，密钥不下发浏览器；完成后由前端回调登记附件。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Object_Storage {

	/**
	 * 挂载。
	 */
	public function register() {
		add_filter( 'nwp_upload_settings_fields', array( $this, 'settings_fields' ) );
	}

	/**
	 * 是否启用。
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) Notion_WP_Plugin::get_setting( 'object_storage_enabled' ) && nwp_feature_enabled( 'media.directStorage' );
	}

	/**
	 * 配置。
	 *
	 * @return array
	 */
	public static function config() {
		return array(
			'endpoint' => (string) Notion_WP_Plugin::get_setting( 'object_storage_endpoint' ),
			'key'      => (string) Notion_WP_Plugin::get_setting( 'object_storage_key' ),
			'secret'   => (string) Notion_WP_Plugin::get_setting( 'object_storage_secret' ),
			'bucket'   => (string) Notion_WP_Plugin::get_setting( 'object_storage_bucket' ),
			'region'   => (string) Notion_WP_Plugin::get_setting( 'object_storage_region' ),
			'prefix'   => (string) Notion_WP_Plugin::get_setting( 'object_storage_prefix' ),
		);
	}

	/**
	 * 生成预签名 PUT URL（AWS Signature V4，简化查询参数版）。
	 *
	 * @param string $key        对象键。
	 * @param int    $expires    过期秒数（默认 900）。
	 * @param string $content_type 类型。
	 * @return string|WP_Error
	 */
	public static function presign_put( $key, $expires = 900, $content_type = 'application/octet-stream' ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'nwp_not_found', __( '对象存储直传已关闭。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$config = self::config();
		if ( '' === $config['endpoint'] || '' === $config['bucket'] || '' === $config['key'] || '' === $config['secret'] ) {
			return new WP_Error( 'nwp_bad_request', __( '对象存储配置不完整。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$key      = ltrim( (string) $key, '/' );
		$key      = trim( $config['prefix'] . '/' . $key, '/' );
		$host     = wp_parse_url( $config['endpoint'], PHP_URL_HOST );
		$scheme   = wp_parse_url( $config['endpoint'], PHP_URL_SCHEME ) ?: 'https';
		$region   = '' !== $config['region'] ? $config['region'] : 'us-east-1';
		$service  = 's3';
		$now      = current_time( 'timestamp' );
		$amz_date = gmdate( 'Ymd\THis\Z', $now );
		$date     = gmdate( 'Ymd', $now );
		$expires  = max( 60, min( 604800, (int) $expires ) );

		$query = array(
			'X-Amz-Algorithm'     => 'AWS4-HMAC-SHA256',
			'X-Amz-Credential'    => rawurlencode( $config['key'] . '/' . $date . '/' . $region . '/' . $service . '/aws4_request' ),
			'X-Amz-Date'          => $amz_date,
			'X-Amz-Expires'       => (string) $expires,
			'X-Amz-SignedHeaders' => 'host',
		);
		ksort( $query );
		$canonical_query = http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		$canonical_headers = "host:{$host}\n";
		$payload_hash = 'UNSIGNED-PAYLOAD';
		$canonical_request = "PUT\n/{$key}\n{$canonical_query}\n{$canonical_headers}\nhost\n{$payload_hash}";
		$credential_scope = "{$date}/{$region}/{$service}/aws4_request";
		$string_to_sign = "AWS4-HMAC-SHA256\n{$amz_date}\n{$credential_scope}\n" . hash( 'sha256', $canonical_request );

		$k_date    = hash_hmac( 'sha256', $date, 'AWS4' . $config['secret'], true );
		$k_region  = hash_hmac( 'sha256', $region, $k_date, true );
		$k_service = hash_hmac( 'sha256', $service, $k_region, true );
		$k_signing = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
		$signature = hash_hmac( 'sha256', $string_to_sign, $k_signing );

		$query['X-Amz-Signature'] = $signature;
		return sprintf( '%s://%s/%s?%s', $scheme, $host, $key, http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) );
	}

	/**
	 * 登记外部对象为附件。
	 *
	 * @param string $url  外部 URL。
	 * @param array  $args {title, mime, post_id}。
	 * @return int|WP_Error 附件 ID。
	 */
	public static function register_attachment( $url, $args = array() ) {
		if ( ! wp_http_validate_url( (string) $url ) ) {
			return new WP_Error( 'nwp_bad_request', __( '对象地址不合法。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$tmp = download_url( (string) $url, 300 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$name = isset( $args['title'] ) ? sanitize_file_name( (string) $args['title'] ) : basename( wp_parse_url( (string) $url, PHP_URL_PATH ) );
		$file = array(
			'name'     => $name,
			'type'     => isset( $args['mime'] ) ? sanitize_mime_type( (string) $args['mime'] ) : '',
			'tmp_name' => $tmp,
			'error'    => 0,
			'size'     => filesize( $tmp ),
		);
		$id = media_handle_sideload( $file, isset( $args['post_id'] ) ? (int) $args['post_id'] : 0, $name );
		if ( is_wp_error( $id ) ) {
			@unlink( $tmp );
			return $id;
		}
		update_post_meta( (int) $id, '_nwp_object_url', esc_url_raw( (string) $url ) );
		return (int) $id;
	}

	/**
	 * 删除远端对象（最佳努力；失败不阻塞）。
	 *
	 * @param string $url 对象 URL。
	 * @return bool
	 */
	public static function delete_object( $url ) {
		if ( ! self::enabled() ) {
			return false;
		}
		// S3 兼容删除需要签名 DELETE；此处仅发DELETE请求，失败由调用方记录。
		$response = wp_safe_remote_request(
			$url,
			array(
				'method'   => 'DELETE',
				'timeout'  => 10,
				'headers'  => array( 'x-amz-acl' => 'private' ),
			)
		);
		return ! is_wp_error( $response ) && 204 === (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * 设置字段。
	 *
	 * @param array $fields 字段。
	 * @return array
	 */
	public function settings_fields( $fields ) {
		$fields['object_storage'] = array(
			'title'  => __( '对象存储直传', 'notion-wp' ),
			'fields' => array(
				'object_storage_enabled'  => array( 'label' => __( '启用对象存储直传', 'notion-wp' ), 'type' => 'checkbox', 'default' => 0 ),
				'object_storage_endpoint' => array( 'label' => __( 'Endpoint', 'notion-wp' ), 'type' => 'url', 'default' => '' ),
				'object_storage_key'      => array( 'label' => __( 'Access Key', 'notion-wp' ), 'type' => 'text', 'default' => '' ),
				'object_storage_secret'   => array( 'label' => __( 'Secret Key', 'notion-wp' ), 'type' => 'password', 'default' => '' ),
				'object_storage_bucket'   => array( 'label' => __( 'Bucket', 'notion-wp' ), 'type' => 'text', 'default' => '' ),
				'object_storage_region'   => array( 'label' => __( 'Region', 'notion-wp' ), 'type' => 'text', 'default' => 'us-east-1' ),
				'object_storage_prefix'   => array( 'label' => __( '路径前缀', 'notion-wp' ), 'type' => 'text', 'default' => 'notion-wp' ),
			),
		);
		return $fields;
	}
}
