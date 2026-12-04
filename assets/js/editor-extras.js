/**
 * 编辑器增强（2.0）：
 * 1. PluginSidebar「页面工具」：锁定/复制/归档、修订历史、分享链接。
 * 2. PluginSidebar「大纲」：标题结构点击跳转。
 * 3. PluginSidebar「模板」：一键插入模板内容。
 * 4. PluginDocumentSettingPanel「页面工具」：锁定/评论/图标。
 * 5. PluginSidebarMoreMenuItem：三个侧栏入口。
 * 6. 格式工具：行内代码、高亮、下标、上标。
 * 7. 区块样式/变体注册（与 PHP 保持一致）。
 */
/* global wp, NWP_EDITOR */
( function () {
	'use strict';

	if ( ! window.wp ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useCallback = wp.element.useCallback;
	var registerPlugin = wp.plugins.registerPlugin;
	var PluginSidebar = wp.editor.PluginSidebar;
	var PluginSidebarMoreMenuItem = wp.editor.PluginSidebarMoreMenuItem;
	var PluginDocumentSettingPanel = wp.editPost.PluginDocumentSettingPanel || wp.editor.PluginDocumentSettingPanel;
	var PluginPrePublishPanel = wp.editPost.PluginPrePublishPanel || wp.editor.PluginPrePublishPanel;
	var PanelBody = wp.components.PanelBody;
	var PanelRow = wp.components.PanelRow;
	var Button = wp.components.Button;
	var ToggleControl = wp.components.ToggleControl;
	var TextControl = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;
	var Spinner = wp.components.Spinner;
	var Notice = wp.components.Notice;
	var Modal = wp.components.Modal;
	var apiFetch = wp.apiFetch;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var parse = wp.blocks.parse;
	var insertBlocks = wp.data.dispatch( 'core/editor' ).insertBlocks;
	var post_ID = wp.data.select( 'core/editor' ).getCurrentPostId();

	var i18n = ( NWP_EDITOR && NWP_EDITOR.i18n ) || {};
	var restUrl = ( NWP_EDITOR && NWP_EDITOR.restUrl ) || '/wp-json/notion-wp/v1/';

	/**
	 * REST 请求封装。
	 */
	function request( path, options ) {
		return apiFetch( { path: restUrl.replace( /\/$/, '' ) + path, ...( options || {} ) } );
	}

	/**
	 * 错误转文本。
	 */
	function errorMessage( error ) {
		return error && error.message ? error.message : __( '操作失败，请重试。', 'notion-wp' );
	}

	/* ---------------------------------------------------------------------
	 * 1. 页面工具侧栏
	 * ------------------------------------------------------------------- */

	function PageToolsSidebar() {
		var postId = wp.data.select( 'core/editor' ).getCurrentPostId();
		var state = useState( { loading: true, page: null, revisions: [], tokens: [], error: '' } );
		var data = state[ 0 ];
		var setData = state[ 1 ];
		var busy = useState( '' );

		var load = useCallback( function () {
			if ( ! postId ) {
				return;
			}
		setData( { loading: true, page: null, revisions: [], tokens: [], error: '' } );
			Promise.all( [
				request( '/pages/' + postId ).catch( function () { return null; } ),
				request( '/pages/' + postId + '/revisions' ).catch( function () { return { revisions: [] }; } ),
				request( '/share-tokens?object_id=' + postId ).catch( function () { return { tokens: [] }; } ),
			] ).then( function ( results ) {
				setData( {
					loading: false,
					page: results[ 0 ],
					revisions: ( results[ 1 ] && results[ 1 ].revisions ) || [],
					tokens: ( results[ 2 ] && results[ 2 ].tokens ) || [],
					error: '',
				} );
			} ).catch( function ( error ) {
				setData( { loading: false, page: null, revisions: [], tokens: [], error: errorMessage( error ) } );
			} );
		}, [ postId ] );

		useEffect( function () { load(); }, [ load ] );

		function act( action ) {
			busy[ 1 ]( action );
			request( '/pages/' + postId + '/' + action, { method: 'POST' } ).then( function () {
				busy[ 1 ]( '' );
				load();
			} ).catch( function ( error ) {
				busy[ 1 ]( '' );
				setData( Object.assign( {}, data, { error: errorMessage( error ) } ) );
			} );
		}

		function createToken() {
			busy[ 1 ]( 'share' );
			request( '/share-tokens', {
				method: 'POST',
				data: {
					object_id: postId,
					object_type: 'page',
					scope: 'read',
					expires_in: 604800,
				},
			} ).then( function ( result ) {
				busy[ 1 ]( '' );
				if ( window.prompt ) {
					window.prompt( __( '分享链接（只显示一次）：', 'notion-wp' ), result.url );
				}
				load();
			} ).catch( function ( error ) {
				busy[ 1 ]( '' );
				setData( Object.assign( {}, data, { error: errorMessage( error ) } ) );
			} );
		}

		function revokeTokens() {
			busy[ 1 ]( 'revoke' );
			request( '/share-tokens', { method: 'DELETE', data: { object_id: postId } } ).then( function () {
				busy[ 1 ]( '' );
				load();
			} ).catch( function ( error ) {
				busy[ 1 ]( '' );
				setData( Object.assign( {}, data, { error: errorMessage( error ) } ) );
			} );
		}

		if ( ! postId ) {
			return el( PluginSidebar, { name: 'nwp-page-tools', title: __( '页面工具', 'notion-wp' ) },
				el( 'p', null, __( '保存文章后可用。', 'notion-wp' ) )
			);
		}

		return el( PluginSidebar, { name: 'nwp-page-tools', title: __( '页面工具', 'notion-wp' ) },
			data.loading ? el( Spinner, null ) : null,
			data.error ? el( Notice, { status: 'error', isDismissible: false }, data.error ) : null,
			data.page ? el( PanelBody, { title: __( '页面状态', 'notion-wp' ), initialOpen: true },
				el( PanelRow, null, __( '锁定', 'notion-wp' ), data.page.locked ? __( '已锁定', 'notion-wp' ) : __( '未锁定', 'notion-wp' ) ),
				el( PanelRow, null, __( '归档', 'notion-wp' ), data.page.archived ? __( '已归档', 'notion-wp' ) : __( '正常', 'notion-wp' ) ),
				el( PanelRow, null, __( '修订', 'notion-wp' ), String( data.page.revision_count || 0 ) ),
				el( 'div', { className: 'nwp-editor-actions' },
					data.page.can_lock ? el( Button, {
						variant: data.page.locked ? 'secondary' : 'primary',
						isBusy: busy[ 0 ] === 'lock' || busy[ 0 ] === 'unlock',
						onClick: function () { act( data.page.locked ? 'unlock' : 'lock' ); },
					}, data.page.locked ? __( '解锁', 'notion-wp' ) : __( '锁定', 'notion-wp' ) ) : null,
					data.page.can_duplicate ? el( Button, {
						variant: 'secondary',
						isBusy: busy[ 0 ] === 'duplicate',
						onClick: function () {
							act( 'duplicate' );
						},
					}, __( '复制为草稿', 'notion-wp' ) ) : null,
					data.page.can_archive && ! data.page.archived ? el( Button, {
						variant: 'secondary',
						isBusy: busy[ 0 ] === 'archive',
						onClick: function () { act( 'archive' ); },
					}, __( '归档', 'notion-wp' ) ) : null,
					data.page.archived ? el( Button, {
						variant: 'secondary',
						isBusy: busy[ 0 ] === 'unarchive',
						onClick: function () { act( 'unarchive' ); },
					}, __( '取消归档', 'notion-wp' ) ) : null
				)
			) : null,
			el( PanelBody, { title: __( '修订历史', 'notion-wp' ), initialOpen: false },
				data.revisions.length ? data.revisions.slice( 0, 20 ).map( function ( revision ) {
					return el( 'div', { key: revision.id, className: 'nwp-revision-row' },
						el( 'span', null, revision.date + ' · ' + revision.author ),
						el( Button, {
							variant: 'link',
							onClick: function () {
								request( '/pages/' + postId + '/revisions/' + revision.id + '/restore', { method: 'POST' } ).then( load );
							},
						}, __( '恢复', 'notion-wp' ) )
					);
				} ) : el( 'p', null, __( '暂无修订。', 'notion-wp' ) )
			),
			el( PanelBody, { title: __( '分享链接', 'notion-wp' ), initialOpen: false },
				data.tokens.length ? data.tokens.map( function ( token, index ) {
					return el( 'div', { key: index, className: 'nwp-token-row' },
						el( 'span', null, ( token.label || __( '未命名', 'notion-wp' ) ) + ' · ' + ( token.scope === 'comment' ? __( '可评论', 'notion-wp' ) : __( '只读', 'notion-wp' ) ) ),
						token.expires ? el( 'small', null, new Date( token.expires * 1000 ).toLocaleString() ) : null
					);
				} ) : el( 'p', null, __( '还没有分享链接。', 'notion-wp' ) ),
				el( 'div', { className: 'nwp-editor-actions' },
					el( Button, { variant: 'primary', isBusy: busy[ 0 ] === 'share', onClick: createToken }, __( '生成只读链接', 'notion-wp' ) ),
					data.tokens.length ? el( Button, { variant: 'secondary', isDestructive: true, isBusy: busy[ 0 ] === 'revoke', onClick: revokeTokens }, __( '撤销全部', 'notion-wp' ) ) : null
				),
				el( 'p', { className: 'description' }, __( '拿到链接的人都能看，别发到公开群。链接只显示一次。', 'notion-wp' ) )
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * 2. 大纲侧栏
	 * ------------------------------------------------------------------- */

	function collectHeadings( blocks, depth ) {
		var out = [];
		( blocks || [] ).forEach( function ( block ) {
			if ( block.name === 'core/heading' ) {
				out.push( {
					clientId: block.clientId,
					level: block.attributes.level || 2,
					text: wp.richText ? wp.richText.getTextContent( block.attributes.content ) || '' : '',
				} );
			}
			if ( block.innerBlocks && block.innerBlocks.length ) {
				out = out.concat( collectHeadings( block.innerBlocks, depth + 1 ) );
			}
		} );
		return out;
	}

	function OutlineSidebar() {
		var blocks = wp.data.select( 'core/block-editor' ).getBlocks();
		var headings = collectHeadings( blocks, 0 );
		return el( PluginSidebar, { name: 'nwp-outline', title: __( '页面大纲', 'notion-wp' ) },
			headings.length ? headings.map( function ( heading, index ) {
				return el( 'button', {
					key: index,
					className: 'nwp-outline-item nwp-outline-level-' + heading.level,
					onClick: function () {
						wp.data.dispatch( 'core/block-editor' ).selectBlock( heading.clientId );
					},
				}, heading.text || __( '（无标题）', 'notion-wp' ) );
			} ) : el( 'p', null, __( '添加标题后自动生成大纲。', 'notion-wp' ) )
		);
	}

	/* ---------------------------------------------------------------------
	 * 3. 模板侧栏
	 * ------------------------------------------------------------------- */

	function TemplatesSidebar() {
		var templates = ( NWP_EDITOR && NWP_EDITOR.templates ) || [];
		return el( PluginSidebar, { name: 'nwp-templates', title: __( '模板库', 'notion-wp' ) },
			templates.length ? templates.map( function ( template ) {
				return el( 'div', { key: template.id, className: 'nwp-template-item' },
					el( 'strong', null, template.name ),
					template.description ? el( 'p', { className: 'description' }, template.description ) : null,
					el( Button, {
						variant: 'secondary',
						onClick: function () {
							var blocks = parse( template.content || '' );
							if ( blocks && blocks.length ) {
								insertBlocks( blocks );
							}
						},
					}, __( '插入', 'notion-wp' ) )
				);
			} ) : el( 'p', null, __( '还没有模板。', 'notion-wp' ) )
		);
	}

	/* ---------------------------------------------------------------------
	 * 4. 文档设置面板：页面工具
	 * ------------------------------------------------------------------- */

	function PageToolsDocumentPanel() {
		var locked = wp.data.select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		var meta = locked;
		var editPost = wp.data.dispatch( 'core/editor' );
		return el( PluginDocumentSettingPanel, {
			name: 'nwp-page-tools-panel',
			title: __( '页面工具', 'notion-wp' ),
		},
			el( ToggleControl, {
				label: __( '锁定页面（只读）', 'notion-wp' ),
				checked: !! ( meta._nwp_locked && parseInt( meta._nwp_locked, 10 ) === 1 ),
				onChange: function ( value ) {
					editPost.editPost( { meta: Object.assign( {}, meta, { _nwp_locked: value ? 1 : 0 } ) } );
				},
				help: __( '锁定后只有管理员或锁定人能编辑。', 'notion-wp' ),
			} ),
			el( TextControl, {
				label: __( '页面图标（emoji）', 'notion-wp' ),
				value: meta._nwp_icon || '',
				onChange: function ( value ) {
					editPost.editPost( { meta: Object.assign( {}, meta, { _nwp_icon: value } ) } );
				},
			} )
		);
	}

	/* ---------------------------------------------------------------------
	 * 5. 发布前面板：锁定提示
	 * ------------------------------------------------------------------- */

	function PrePublishLockPanel() {
		var meta = wp.data.select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		var locked = meta._nwp_locked && parseInt( meta._nwp_locked, 10 ) === 1;
		if ( ! locked ) {
			return null;
		}
		return el( PluginPrePublishPanel, { title: __( '页面已锁定', 'notion-wp' ), initialOpen: true },
			el( Notice, { status: 'warning', isDismissible: false },
				__( '这个页面处于锁定状态，发布后其他人只能评论不能编辑。', 'notion-wp' )
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * 6. 格式工具：行内代码 / 高亮 / 下标 / 上标
	 * ------------------------------------------------------------------- */

	function registerFormats() {
		if ( ! wp.richText || ! wp.richText.registerFormatType || ! wp.blockEditor.RichTextToolbarButton ) {
			return;
		}
		var registerFormatType = wp.richText.registerFormatType;
		var RichTextToolbarButton = wp.blockEditor.RichTextToolbarButton;
		var RichTextShortcut = wp.blockEditor.RichTextShortcut;
		var toggleFormat = wp.richText.toggleFormat;

		function makeFormat( name, title, tag, className, shortcut ) {
			var formatName = 'notion-wp/' + name;
			registerFormatType( formatName, {
				title: title,
				tagName: tag,
				className: className,
				edit: function ( props ) {
					return el( Fragment, null,
						el( RichTextShortcut, {
							type: 'primary',
							character: shortcut,
							onUse: function () { props.onChange( toggleFormat( props.value, { type: formatName } ) ); },
						} ),
						el( RichTextToolbarButton, {
							icon: 'editor-code' === name ? 'editor-code' : 'admin-customizer',
							title: title,
							onClick: function () { props.onChange( toggleFormat( props.value, { type: formatName } ) ); },
							isActive: props.isActive,
						} )
					);
				},
			} );
		}

		makeFormat( 'inline-code', __( '行内代码', 'notion-wp' ), 'code', 'nwp-inline-code', 'e' );
		makeFormat( 'highlight', __( '高亮', 'notion-wp' ), 'mark', 'nwp-highlight', 'h' );
		makeFormat( 'subscript', __( '下标', 'notion-wp' ), 'sub', 'nwp-subscript', ',' );
		makeFormat( 'superscript', __( '上标', 'notion-wp' ), 'sup', 'nwp-superscript', '.' );
	}

	/* ---------------------------------------------------------------------
	 * 7. 注册侧栏与菜单项
	 * ------------------------------------------------------------------- */

	if ( PluginSidebar ) {
		registerPlugin( 'nwp-page-tools', { render: PageToolsSidebar } );
		registerPlugin( 'nwp-outline', { render: OutlineSidebar } );
		registerPlugin( 'nwp-templates', { render: TemplatesSidebar } );
	}
	if ( PluginSidebarMoreMenuItem ) {
		registerPlugin( 'nwp-page-tools-menu', {
			render: function () {
				return el( PluginSidebarMoreMenuItem, {
					target: 'nwp-page-tools',
					icon: 'lock',
				}, __( '页面工具', 'notion-wp' ) );
			},
		} );
		registerPlugin( 'nwp-outline-menu', {
			render: function () {
				return el( PluginSidebarMoreMenuItem, {
					target: 'nwp-outline',
					icon: 'list-view',
				}, __( '页面大纲', 'notion-wp' ) );
			},
		} );
		registerPlugin( 'nwp-templates-menu', {
			render: function () {
				return el( PluginSidebarMoreMenuItem, {
					target: 'nwp-templates',
					icon: 'block-default',
				}, __( '模板库', 'notion-wp' ) );
			},
		} );
	}
	if ( PluginDocumentSettingPanel ) {
		registerPlugin( 'nwp-page-tools-panel', { render: PageToolsDocumentPanel } );
	}
	if ( PluginPrePublishPanel ) {
		registerPlugin( 'nwp-prepublish-lock', { render: PrePublishLockPanel } );
	}
	registerFormats();
}() );
