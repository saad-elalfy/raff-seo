( function ( blocks, element, i18n, blockEditor ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;

	blocks.registerBlockType( 'wc-pseo/breadcrumbs', {
		edit: function () {
			return el(
				'div',
				useBlockProps( { className: 'wc-pseo-breadcrumbs-editor' } ),
				el(
					'p',
					null,
					__(
						'Product breadcrumbs are rendered on single product pages.',
						'woocommerce-product-seo'
					)
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.i18n,
	window.wp.blockEditor
);
