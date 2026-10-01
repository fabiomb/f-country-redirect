/* global wp */
/*
 * "Contenido por país" block editor (no build step: plain JS on the wp.* globals).
 * The block is dynamic: the server decides what each visitor sees (FCR_Content::render),
 * the editor only stores the inner blocks and the include / exclude / unknown attributes.
 */
( function ( blocks, blockEditor, element, components, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var InnerBlocks = blockEditor.InnerBlocks;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;

	/**
	 * Short summary of the visibility for the editor label.
	 *
	 * @param {Object} attributes Block attributes.
	 * @return {string} Summary.
	 */
	function summary( attributes ) {
		var parts = [];
		if ( attributes.include ) {
			parts.push( __( 'solo', 'f-country-redirect' ) + ' ' + attributes.include );
		}
		if ( attributes.exclude ) {
			parts.push( __( 'excepto', 'f-country-redirect' ) + ' ' + attributes.exclude );
		}
		if ( ! parts.length ) {
			parts.push( __( 'todos los países', 'f-country-redirect' ) );
		}
		parts.push(
			'show' === attributes.unknown
				? __( 'se muestra si no se detecta el país', 'f-country-redirect' )
				: __( 'se oculta si no se detecta el país', 'f-country-redirect' )
		);
		return parts.join( ' · ' );
	}

	blocks.registerBlockType( 'f-country-redirect/country-content', {
		apiVersion: 2,
		title: __( 'Contenido por país', 'f-country-redirect' ),
		category: 'design',
		icon: 'admin-site-alt3',
		attributes: {
			include: { type: 'string', default: '' },
			exclude: { type: 'string', default: '' },
			unknown: { type: 'string', default: 'hide' },
		},
		supports: { html: false },

		edit: function ( props ) {
			var attributes = props.attributes;
			var wrapper = useBlockProps ? useBlockProps( { className: 'fcr-country-block' } ) : { className: 'fcr-country-block' };

			return el(
				'div',
				wrapper,
				el(
					InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Países', 'f-country-redirect' ), initialOpen: true },
						el( components.TextControl, {
							label: __( 'Mostrar solo a (incluir)', 'f-country-redirect' ),
							help: __( 'Códigos ISO o regiones separados por coma: AR, UY, @LATAM. Vacío: todos.', 'f-country-redirect' ),
							value: attributes.include,
							onChange: function ( value ) {
								props.setAttributes( { include: value } );
							},
						} ),
						el( components.TextControl, {
							label: __( 'Ocultar a (excluir)', 'f-country-redirect' ),
							value: attributes.exclude,
							onChange: function ( value ) {
								props.setAttributes( { exclude: value } );
							},
						} ),
						el( components.SelectControl, {
							label: __( 'Si no se detecta el país', 'f-country-redirect' ),
							value: attributes.unknown,
							options: [
								{ label: __( 'Ocultar', 'f-country-redirect' ), value: 'hide' },
								{ label: __( 'Mostrar', 'f-country-redirect' ), value: 'show' },
							],
							onChange: function ( value ) {
								props.setAttributes( { unknown: value } );
							},
						} )
					)
				),
				el(
					'div',
					{ className: 'fcr-country-block__label', style: { fontSize: '12px', opacity: 0.75, borderBottom: '1px dashed currentColor', marginBottom: '8px' } },
					__( 'Contenido por país', 'f-country-redirect' ) + ': ' + summary( attributes )
				),
				el( InnerBlocks )
			);
		},

		save: function () {
			return el( InnerBlocks.Content );
		},
	} );
} )( wp.blocks, wp.blockEditor, wp.element, wp.components, wp.i18n );
