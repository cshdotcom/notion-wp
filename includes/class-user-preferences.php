<?php
/**
 * 用户偏好：在“用户管理”个人资料里注册插件相关设置。
 *
 * 每个用户可单独覆盖：
 * - 默认视图密度（紧凑/舒适）
 * - 分片大小（受站点上限约束）
 * - 断点续传有效期
 * - 秒传（同文件去重）
 * - 编辑器侧栏默认开启
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_User_Preferences {

	/**
	 * 字段定义。
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			'nwp_view_density'    => array(
				'label'   => __( '默认视图密度', 'notion-wp' ),
				'type'    => 'select',
				'options' => array( 'comfortable' => __( '舒适', 'notion-wp' ), 'compact' => __( '紧凑', 'notion-wp' ) ),
				'default' => 'comfortable',
			),
			'nwp_upload_chunk'    => array(
				'label'   => __( '分片大小（MB）', 'notion-wp' ),
				'type'    => 'number',
				'default' => 2,
				'min'     => 0,
				'max'     => 8,
			),
			'nwp_upload_ttl'      => array(
				'label'   => __( '断点续传有效期（小时）', 'notion-wp' ),
				'type'    => 'number',
				'default' => 24,
				'min'     => 1,
				'max'     => 168,
			),
			'nwp_upload_dedup'    => array(
				'label'   => __( '同文件秒传（去重索引）', 'notion-wp' ),
				'type'    => 'checkbox',
				'default' => 1,
			),
			'nwp_editor_sidebar'  => array(
				'label'   => __( '打开编辑器时显示内容属性侧栏', 'notion-wp' ),
				'type'    => 'checkbox',
				'default' => 1,
			),
			'nwp_ics_reminders'   => array(
				'label'   => __( '日历订阅包含提醒', 'notion-wp' ),
				'type'    => 'checkbox',
				'default' => 0,
			),
		);
	}

	/**
	 * 挂载。
	 */
	public function register() {
		add_action( 'show_user_profile', array( $this, 'render_profile' ) );
		add_action( 'edit_user_profile', array( $this, 'render_profile' ) );
		add_action( 'personal_options_update', array( $this, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_profile' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * 读取用户偏好（合并默认值）。
	 *
	 * @param int $user_id 用户。
	 * @return array
	 */
	public static function get( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$out     = array();
		foreach ( self::fields() as $key => $field ) {
			$value = $user_id ? get_user_meta( $user_id, $key, true ) : '';
			$out[ $key ] = '' === $value || null === $value ? $field['default'] : $value;
		}
		return $out;
	}

	/**
	 * 写入用户偏好（白名单 + 归一）。
	 *
	 * @param int   $user_id 用户。
	 * @param array $input   输入。
	 * @return array|WP_Error
	 */
	public static function set( $user_id, $input ) {
		if ( ! $user_id || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'nwp_not_found', __( '用户不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( $user_id !== get_current_user_id() && ! current_user_can( 'edit_users' ) ) {
			return new WP_Error( 'nwp_forbidden', __( '你没有权限修改他人偏好。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		$saved = array();
		foreach ( self::fields() as $key => $field ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = $input[ $key ];
			switch ( $field['type'] ) {
				case 'number':
					$value = max( $field['min'], min( $field['max'], (int) $value ) );
					break;
				case 'select':
					$value = isset( $field['options'][ $value ] ) ? $value : $field['default'];
					break;
				case 'checkbox':
					$value = $value ? 1 : 0;
					break;
				default:
					$value = sanitize_text_field( (string) $value );
			}
			update_user_meta( $user_id, $key, $value );
			$saved[ $key ] = $value;
		}
		return $saved;
	}

	/**
	 * 个人资料字段。
	 *
	 * @param WP_User $user 用户。
	 */
	public function render_profile( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$prefs = self::get( $user->ID );
		?>
		<h2><?php esc_html_e( 'Notion WP 偏好', 'notion-wp' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( self::fields() as $key => $field ) : ?>
				<tr>
					<th><label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
					<td>
						<?php if ( 'select' === $field['type'] ) : ?>
							<select name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>">
								<?php foreach ( $field['options'] as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $prefs[ $key ], $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php elseif ( 'number' === $field['type'] ) : ?>
							<input type="number" name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $prefs[ $key ] ); ?>" min="<?php echo esc_attr( $field['min'] ); ?>" max="<?php echo esc_attr( $field['max'] ); ?>" />
						<?php else : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( (int) $prefs[ $key ], 1 ); ?> /> <?php esc_html_e( '启用', 'notion-wp' ); ?></label>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php wp_nonce_field( 'nwp_user_prefs_' . $user->ID, 'nwp_user_prefs_nonce' ); ?>
		<?php
	}

	/**
	 * 保存个人资料字段。
	 *
	 * @param int $user_id 用户。
	 */
	public function save_profile( $user_id ) {
		if ( ! isset( $_POST['nwp_user_prefs_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nwp_user_prefs_nonce'] ) ), 'nwp_user_prefs_' . $user_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$input = array();
		foreach ( array_keys( self::fields() ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$input[ $key ] = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- set() 内逐类型归一。
			} elseif ( 'checkbox' === self::fields()[ $key ]['type'] ) {
				$input[ $key ] = 0;
			}
		}
		self::set( $user_id, $input );
	}

	/**
	 * REST：/users/me/preferences。
	 */
	public function register_routes() {
		register_rest_route(
			NOTION_WP_REST_NS,
			'/users/me/preferences',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rest_get' ),
					'permission_callback' => static function () {
						return is_user_logged_in() ? true : new WP_Error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), array( 'status' => 401 ) );
					},
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rest_set' ),
					'permission_callback' => static function () {
						return is_user_logged_in() ? true : new WP_Error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), array( 'status' => 401 ) );
					},
					'args'                => array(
						'preferences' => array( 'required' => true, 'type' => 'object' ),
					),
				),
			)
		);
	}

	/**
	 * REST 读取。
	 *
	 * @return WP_REST_Response
	 */
	public function rest_get() {
		return new WP_REST_Response(
			array(
				'preferences' => self::get(),
				'fields'      => self::fields(),
			)
		);
	}

	/**
	 * REST 写入。
	 *
	 * @param WP_REST_Request $request 请求。
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_set( $request ) {
		$result = self::set( get_current_user_id(), (array) $request['preferences'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( array( 'ok' => true, 'preferences' => $result ) );
	}
}
