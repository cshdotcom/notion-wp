<?php
/**
 * AI 可选模块（文档 §Q）：BYOK、服务端持有 Key、未配置时优雅降级。
 *
 * 仅实现文本类动作（总结/改写/翻译/标签建议），通过 OpenAI 兼容端点调用；
 * Key 不出现在前端 JS、日志、导出文件里（F-0824）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_AI {

	/**
	 * 挂载钩子。
	 */
	public function register() {
	}

	/**
	 * 是否已配置。
	 */
	public static function is_configured() {
		// H15：ai.enabled 总开关（默认关）。关闭时所有入口按未配置降级 → 503 引导。
		if ( ! nwp_feature_enabled( 'ai.enabled' ) ) {
			return false;
		}
		return (bool) Notion_WP_Plugin::get_setting( 'ai_endpoint' ) && (bool) Notion_WP_Plugin::get_setting( 'ai_api_key' );
	}

	/**
	 * 执行 AI 动作。
	 *
	 * @param string $action summarize|improve|translate|suggest_tags。
	 * @param array  $args   {content, language?}。
	 * @return array|WP_Error
	 */
	public static function run( $action, $args = array() ) {
		if ( ! self::is_configured() ) {
			// 未配置：显示配置引导，不显示空按钮（F-0811）。
			return new WP_Error(
				'nwp_ai_not_configured',
				__( '尚未配置 AI 服务。请到 Notion WP 设置里填写接口地址与密钥。', 'notion-wp' ),
				array( 'status' => 503 )
			);
		}

		$content = isset( $args['content'] ) ? trim( (string) $args['content'] ) : '';
		if ( '' === $content ) {
			return new WP_Error( 'nwp_bad_request', __( '请提供要处理的内容。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		// 只发送用户显式提供的内容（F-0827 / F-0828）。
		$content = wp_strip_all_tags( $content );
		if ( mb_strlen( $content ) > 8000 ) {
			$content = mb_substr( $content, 0, 8000 );
		}

		$prompts = array(
			'summarize'    => __( '把下面的内容总结为 1~3 句话，用中文回答：', 'notion-wp' ),
			'improve'      => __( '把下面的内容改写得更清晰、更简洁，保留原意，用中文回答：', 'notion-wp' ),
			'translate'    => __( '把下面的内容翻译成英文：', 'notion-wp' ),
			'suggest_tags' => __( '为下面的内容建议 3~5 个标签，只输出标签，用逗号分隔：', 'notion-wp' ),
		);
		if ( ! isset( $prompts[ $action ] ) ) {
			return new WP_Error( 'nwp_bad_request', __( '未知的 AI 动作。', 'notion-wp' ), array( 'status' => 400 ) );
		}

		$endpoint = esc_url_raw( (string) Notion_WP_Plugin::get_setting( 'ai_endpoint' ) );
		$model    = sanitize_text_field( (string) Notion_WP_Plugin::get_setting( 'ai_model', 'gpt-4o-mini' ) );

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . Notion_WP_Plugin::get_setting( 'ai_api_key' ), // 仅服务端使用。
				),
				'body'    => wp_json_encode(
					array(
						'model'      => $model,
						'messages'   => array(
							array(
								'role'    => 'user',
								'content' => $prompts[ $action ] . "\n\n" . $content,
							),
						),
						'max_tokens' => 600,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			// 不显示原始 API 错误（F-0830）。
			return new WP_Error( 'nwp_ai_unavailable', __( 'AI 暂时不可用：网络连接失败。你可以手动填写，或稍后重试。', 'notion-wp' ), array( 'status' => 502 ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 ) {
			$reason = 429 === $code ? __( '请求太频繁' ) : ( 401 === $code ? __( '密钥无效' ) : __( '服务出错' ) );
			return new WP_Error(
				'nwp_ai_unavailable',
				sprintf( /* translators: %s: 原因 */ __( 'AI 暂时不可用：%1$s。你可以手动填写，或稍后重试。', 'notion-wp' ), $reason ),
				array( 'status' => 502 )
			);
		}

		$text = '';
		if ( is_array( $body ) && isset( $body['choices'][0]['message']['content'] ) ) {
			$text = trim( (string) $body['choices'][0]['message']['content'] );
		}
		if ( '' === $text ) {
			return new WP_Error( 'nwp_ai_unavailable', __( 'AI 没有返回有效结果，请重试。', 'notion-wp' ), array( 'status' => 502 ) );
		}

		return array(
			'action'  => $action,
			'result'  => $text,
			'notice'  => __( '以上内容由 AI 生成，请确认后再使用。', 'notion-wp' ), // AI 标识（F-0834）。
		);
	}
}
