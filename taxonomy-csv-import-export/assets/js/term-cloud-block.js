( function ( wp, data ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var TextControl = wp.components.TextControl;
	var ServerSideRender = wp.serverSideRender;

	var taxonomies = ( data && data.taxonomies ) || [ { value: 'post_tag', label: __( 'Tags', 'taxonomy-csv-import-export' ) } ];

	wp.blocks.registerBlockType( 'taxocsie/term-cloud', {
		apiVersion: 2,
		title: __( 'Term Cloud', 'taxonomy-csv-import-export' ),
		description: __( 'Show the most used terms of a taxonomy as a cloud or a list.', 'taxonomy-csv-import-export' ),
		category: 'widgets',
		icon: 'tag',
		attributes: {
			taxonomy: { type: 'string', default: 'post_tag' },
			number: { type: 'number', default: 45 },
			orderby: { type: 'string', default: 'name' },
			order: { type: 'string', default: 'ASC' },
			smallest: { type: 'number', default: 12 },
			largest: { type: 'number', default: 28 },
			format: { type: 'string', default: 'flat' },
			showCount: { type: 'boolean', default: false },
			minUsage: { type: 'number', default: 0 },
			limitDays: { type: 'number', default: 0 },
			currentPost: { type: 'boolean', default: false },
			display: { type: 'string', default: 'all' },
			postType: { type: 'string', default: '' },
			include: { type: 'string', default: '' },
			exclude: { type: 'string', default: '' },
			minColor: { type: 'string', default: '' },
			maxColor: { type: 'string', default: '' },
			title: { type: 'string', default: '' },
			emptyText: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			var attrs = props.attributes;
			var set = props.setAttributes;
			function field( key ) {
				return function ( value ) {
					var next = {};
					next[ key ] = value;
					set( next );
				};
			}
			function text( label, key, help, placeholder ) {
				return el( TextControl, { label: label, help: help, placeholder: placeholder, value: attrs[ key ] || '', onChange: field( key ) } );
			}
			function select( label, key, options ) {
				return el( SelectControl, { label: label, value: attrs[ key ], options: options, onChange: field( key ) } );
			}
			function range( label, key, min, max, help ) {
				return el( RangeControl, { label: label, help: help, value: attrs[ key ], min: min, max: max, onChange: field( key ) } );
			}

			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{ title: __( 'Terms', 'taxonomy-csv-import-export' ) },
						select( __( 'Taxonomy', 'taxonomy-csv-import-export' ), 'taxonomy', taxonomies ),
						el( ToggleControl, {
							label: __( 'Only terms of the current post', 'taxonomy-csv-import-export' ),
							help: __( 'Show just the terms the post being read has. Shows nothing outside a post.', 'taxonomy-csv-import-export' ),
							checked: !! attrs.currentPost,
							onChange: field( 'currentPost' )
						} ),
						select( __( 'Layout', 'taxonomy-csv-import-export' ), 'format', [
							{ value: 'flat', label: __( 'Cloud', 'taxonomy-csv-import-export' ) },
							{ value: 'list', label: __( 'List', 'taxonomy-csv-import-export' ) }
						] ),
						range( __( 'Number of terms', 'taxonomy-csv-import-export' ), 'number', 1, 200 ),
						range( __( 'Minimum posts per term', 'taxonomy-csv-import-export' ), 'minUsage', 0, 50 ),
						select( __( 'Levels', 'taxonomy-csv-import-export' ), 'display', [
							{ value: 'all', label: __( 'All terms', 'taxonomy-csv-import-export' ) },
							{ value: 'parents_only', label: __( 'Top-level terms only', 'taxonomy-csv-import-export' ) },
							{ value: 'children_only', label: __( 'Child terms only', 'taxonomy-csv-import-export' ) }
						] ),
						text( __( 'Only count these post types', 'taxonomy-csv-import-export' ), 'postType', __( 'For example post, product. Leave empty for all.', 'taxonomy-csv-import-export' ) ),
						range( __( 'Only posts from the last days', 'taxonomy-csv-import-export' ), 'limitDays', 0, 365, __( '0 means all time.', 'taxonomy-csv-import-export' ) ),
						text( __( 'Only these terms', 'taxonomy-csv-import-export' ), 'include', __( 'IDs, slugs or names, separated by commas.', 'taxonomy-csv-import-export' ) ),
						text( __( 'Leave out these terms', 'taxonomy-csv-import-export' ), 'exclude', __( 'IDs, slugs or names, separated by commas.', 'taxonomy-csv-import-export' ) )
					),
					el(
						PanelBody,
						{ title: __( 'Look', 'taxonomy-csv-import-export' ), initialOpen: false },
						text( __( 'Title', 'taxonomy-csv-import-export' ), 'title' ),
						select( __( 'Sort by', 'taxonomy-csv-import-export' ), 'orderby', [
							{ value: 'name', label: __( 'Name', 'taxonomy-csv-import-export' ) },
							{ value: 'count', label: __( 'Number of posts', 'taxonomy-csv-import-export' ) },
							{ value: 'slug', label: __( 'Slug', 'taxonomy-csv-import-export' ) },
							{ value: 'custom', label: __( 'Saved drag-and-drop order', 'taxonomy-csv-import-export' ) }
						] ),
						select( __( 'Order', 'taxonomy-csv-import-export' ), 'order', [
							{ value: 'ASC', label: __( 'Ascending', 'taxonomy-csv-import-export' ) },
							{ value: 'DESC', label: __( 'Descending', 'taxonomy-csv-import-export' ) },
							{ value: 'RAND', label: __( 'Random', 'taxonomy-csv-import-export' ) }
						] ),
						range( __( 'Smallest font size (px)', 'taxonomy-csv-import-export' ), 'smallest', 8, 40 ),
						range( __( 'Largest font size (px)', 'taxonomy-csv-import-export' ), 'largest', 8, 80 ),
						text( __( 'Colour for the least used terms', 'taxonomy-csv-import-export' ), 'minColor', __( 'A hex colour such as #999999. Set both colours for a gradient.', 'taxonomy-csv-import-export' ), '#999999' ),
						text( __( 'Colour for the most used terms', 'taxonomy-csv-import-export' ), 'maxColor', '', '#c0392b' ),
						el( ToggleControl, { label: __( 'Show post counts', 'taxonomy-csv-import-export' ), checked: !! attrs.showCount, onChange: field( 'showCount' ) } ),
						text( __( 'Text when there are no terms', 'taxonomy-csv-import-export' ), 'emptyText' )
					)
				),
				el( ServerSideRender, {
					block: 'taxocsie/term-cloud',
					attributes: attrs,
					EmptyResponsePlaceholder: function () {
						return el( 'p', {}, __( 'No terms to show yet. Turn on the Auto Links add-on and check that the taxonomy has terms in use.', 'taxonomy-csv-import-export' ) );
					}
				} )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp, window.taxocsieTermCloud );
