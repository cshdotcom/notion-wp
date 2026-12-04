/**
 * Notion WP 扩展区块编辑器（无构建）。
 *
 * 由 includes/data/block-catalog.php 驱动：
 * - 每个区块自动获得 InspectorControls（按 fields 生成）。
 * - inner 区块使用 InnerBlocks；rich 区块使用 RichText；其余用 ServerSideRender 预览。
 * - 统一使用 useBlockProps，支持对齐、锚点、间距。
 */
/* global wp, NWP_EXTENDED_BLOCKS */
( function () {
	'use strict';

	if ( ! window.wp || ! window.NWP_EXTENDED_BLOCKS ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useCallback = wp.element.useCallback;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var useInnerBlocksProps = wp.blockEditor.useInnerBlocksProps;
	var InnerBlocks = wp.blockEditor.InnerBlocks;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var BlockControls = wp.blockEditor.BlockControls;
	var AlignmentToolbar = wp.blockEditor.AlignmentToolbar;
	var RichText = wp.blockEditor.RichText;
	var MediaUpload = wp.blockEditor.MediaUpload;
	var ServerSideRender = wp.serverSideRender;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var ToggleControl = wp.components.ToggleControl;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var Button = wp.components.Button;
	var Placeholder = wp.components.Placeholder;
	var Spinner = wp.components.Spinner;
	var registerBlockType = wp.blocks.registerBlockType;
	var __ = wp.i18n.__;

	var catalog = NWP_EXTENDED_BLOCKS.catalog || {};
	var i18n = NWP_EXTENDED_BLOCKS.i18n || {};

	/**
	 * 生成单个字段的控件。
	 */
	function fieldControl( field, attributes, setAttributes ) {
		var value = attributes[ field.key ];
		var label = field.label || field.key;
		var onChange = function ( next ) {
			var nextAttributes = {};
			nextAttributes[ field.key ] = next;
			setAttributes( nextAttributes );
		};

		switch ( field.type ) {
			case 'textarea':
				return el( TextareaControl, {
					key: field.key,
					label: label,
					value: value || '',
					onChange: onChange,
					help: field.help,
				} );
			case 'toggle':
				return el( ToggleControl, {
					key: field.key,
					label: label,
					checked: !! value,
					onChange: onChange,
					help: field.help,
				} );
			case 'number':
				return el( RangeControl, {
					key: field.key,
					label: label,
					value: undefined === value ? 0 : parseInt( value, 10 ),
					onChange: function ( next ) {
						onChange( undefined === next ? 0 : next );
					},
					min: field.min !== undefined ? field.min : 0,
					max: field.max !== undefined ? field.max : 600,
					help: field.help,
				} );
			case 'select':
				var options = ( field.options || [] ).map( function ( option ) {
					return { label: String( option ), value: option };
				} );
				return el( SelectControl, {
					key: field.key,
					label: label,
					value: value,
					options: options,
					onChange: onChange,
					help: field.help,
				} );
			case 'url':
				return el( TextControl, {
					key: field.key,
					label: label,
					type: 'url',
					value: value || '',
					onChange: onChange,
					help: field.help,
				} );
			case 'image':
				return el( 'div', { key: field.key, className: 'nwp-image-field' },
					el( 'p', null, label ),
					el( MediaUpload, {
						allowedTypes: [ 'image' ],
						onSelect: function ( media ) {
							onChange( media.url );
						},
						render: function ( obj ) {
							return el( Button, {
								variant: 'secondary',
								onClick: obj.open,
							}, value ? i18n.selectImage : i18n.selectImage );
						},
					} ),
					value ? el( 'div', { className: 'nwp-image-preview' },
						el( 'img', { src: value, alt: '', style: { maxHeight: '80px' } } ),
						el( Button, {
							variant: 'link',
							isDestructive: true,
							onClick: function () { onChange( '' ); },
						}, i18n.removeImage )
					) : null
				);
			default:
				return el( TextControl, {
					key: field.key,
					label: label,
					value: value || '',
					onChange: onChange,
					help: field.help,
				} );
		}
	}

	/**
	 * 生成 InspectorControls。
	 */
	function inspector( def, attributes, setAttributes ) {
		var fields = def.fields || [];
		if ( ! fields.length ) {
			return null;
		}
		return el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{ title: i18n.settings || '区块设置', initialOpen: true },
				fields.map( function ( field ) {
					return fieldControl( field, attributes, setAttributes );
				} )
			)
		);
	}

	/**
	 * 通用编辑组件。
	 */
	function makeEdit( name, def ) {
		return function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps( { className: 'nwp-ext-block nwp-ext-' + name } );

			if ( def.inner ) {
				var innerProps = useInnerBlocksProps(
					{ className: 'nwp-ext-inner' },
					{
						template: ( def.template || [] ).map( function ( item ) {
							return [ item[ 0 ], item[ 1 ] || {} ];
						} ),
						templateLock: false,
					}
				);
				return el(
					Fragment,
					null,
					inspector( def, attributes, setAttributes ),
					el( 'div', blockProps, el( 'div', innerProps ) )
				);
			}

			if ( def.rich === 'text' ) {
				var tag = 'span';
				return el(
					Fragment,
					null,
					el( BlockControls, null, el( AlignmentToolbar, {
						value: attributes.align || 'none',
						onChange: function ( next ) { setAttributes( { align: next || '' } ); },
					} ) ),
					inspector( def, attributes, setAttributes ),
					el( RichText, Object.assign( {}, blockProps, {
						tagName: tag,
						value: attributes.text || '',
						onChange: function ( next ) { setAttributes( { text: next } ); },
						placeholder: i18n.placeholder || '输入内容…',
						allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
					} ) )
				);
			}

			return el(
				Fragment,
				null,
				el( BlockControls, null, el( AlignmentToolbar, {
					value: attributes.align || 'none',
					onChange: function ( next ) { setAttributes( { align: next || '' } ); },
				} ) ),
				inspector( def, attributes, setAttributes ),
				el( 'div', blockProps,
					el( ServerSideRender, {
						block: 'notion-wp/' + name,
						attributes: attributes,
						EmptyResponsePlaceholder: function () {
							return el( Placeholder, null, i18n.placeholder || '…' );
						},
						LoadingResponsePlaceholder: function () {
							return el( Placeholder, null, el( Spinner, null ) );
						},
						ErrorResponsePlaceholder: function () {
							return el( Placeholder, null, i18n.preview || '预览不可用' );
						},
					} )
				)
			);
		};
	}

	/**
	 * 注册全部扩展区块。
	 */
	Object.keys( catalog ).forEach( function ( name ) {
		var def = catalog[ name ];
		if ( ! def || ! def.title ) {
			return;
		}
		registerBlockType( 'notion-wp/' + name, {
			apiVersion: 2,
			title: def.title,
			description: def.description || '',
			category: 'notion-wp',
			icon: def.icon || 'block-default',
			keywords: def.keywords || [],
			attributes: def.attributes || {},
			supports: {
				html: false,
				anchor: true,
				align: [ 'wide', 'full' ],
				spacing: true,
			},
			edit: makeEdit( name, def ),
			save: function () {
				return null; // 动态区块：服务端渲染。
			},
		} );
	} );
}() );
