( function ( $ ) {
	'use strict';

	var strings = window.nlwpAdmin || {};

	function emptyPreview() {
		return $( '<span class="nlwp-media-empty">' ).text( strings.noFile || 'No file selected' );
	}

	$( document ).on( 'click', '.nlwp-media-select', function ( event ) {
		event.preventDefault();

		if ( ! window.wp || ! wp.media ) {
			return;
		}

		var $field = $( this ).closest( '.nlwp-media-field' );
		var frame = wp.media( {
			title: strings.selectFile || 'Select file',
			button: { text: strings.useFile || 'Use this file' },
			multiple: false
		} );

		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			var previewUrl = attachment.url;

			if ( attachment.sizes && attachment.sizes.thumbnail ) {
				previewUrl = attachment.sizes.thumbnail.url;
			}

			$field.find( '.nlwp-media-id' ).val( attachment.id ).trigger( 'change' );

			var $preview = $field.find( '.nlwp-media-preview' ).empty();

			if ( 'image' === attachment.type ) {
				$( '<img class="nlwp-media-thumb" alt="">' )
					.attr( 'src', previewUrl )
					.attr( 'alt', attachment.alt || attachment.title || '' )
					.appendTo( $preview );
			} else {
				$( '<span class="nlwp-media-filename">' )
					.text( attachment.filename || attachment.url )
					.appendTo( $preview );
			}
		} );

		frame.open();
	} );

	$( document ).on( 'click', '.nlwp-media-remove', function ( event ) {
		event.preventDefault();

		var $field = $( this ).closest( '.nlwp-media-field' );
		$field.find( '.nlwp-media-id' ).val( '' ).trigger( 'change' );
		$field.find( '.nlwp-media-preview' ).empty().append( emptyPreview() );
	} );

	function toggleManualEvents() {
		var value = $( 'input[name="nlwp_selection_mode"]:checked' ).val();
		$( '.nlwp-manual-events' ).toggleClass( 'is-disabled', 'manual' !== value );
	}

	$( toggleManualEvents );
	$( document ).on( 'change', 'input[name="nlwp_selection_mode"]', toggleManualEvents );

	function copyText( text ) {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			return navigator.clipboard.writeText( text );
		}

		return new Promise( function ( resolve, reject ) {
			var $temp = $( '<textarea>' ).val( text ).css( {
				position: 'fixed',
				top: '-1000px',
				opacity: '0'
			} ).appendTo( 'body' );

			$temp[ 0 ].select();

			try {
				var ok = document.execCommand( 'copy' );
				$temp.remove();
				ok ? resolve() : reject( new Error( 'copy failed' ) );
			} catch ( error ) {
				$temp.remove();
				reject( error );
			}
		} );
	}

	$( document ).on( 'click', '.nlwp-copy', function ( event ) {
		event.preventDefault();

		var $button = $( this );
		var target = $button.data( 'target' );
		var $field = target ? $( target ) : $button.closest( '.nlwp-email-preview' ).find( '.nlwp-preview-text' );

		if ( ! $field.length ) {
			return;
		}

		var original = $button.text();

		copyText( $field.val() ).then( function () {
			$button.text( strings.copied || 'Copied' );
			window.setTimeout( function () {
				$button.text( original );
			}, 1500 );
		} ).catch( function () {
			window.alert( strings.copyFailed || 'Copy failed.' );
		} );
	} );

	$( document ).on( 'click', '.nlwp-download', function ( event ) {
		event.preventDefault();

		var $button = $( this );
		var target = $button.data( 'target' );
		var $field = target ? $( target ) : $button.closest( '.nlwp-email-preview' ).find( '.nlwp-preview-text' );

		if ( ! $field.length ) {
			return;
		}

		try {
			var blob = new Blob( [ $field.val() ], {
				type: $button.data( 'mime' ) || 'text/plain;charset=utf-8'
			} );
			var url = URL.createObjectURL( blob );
			var $link = $( '<a>' ).attr( {
				href: url,
				download: $button.data( 'filename' ) || 'newsletter.txt'
			} ).appendTo( 'body' );

			$link[ 0 ].click();
			$link.remove();
			URL.revokeObjectURL( url );
		} catch ( error ) {
			window.alert( strings.downloadFailed || 'Download failed.' );
		}
	} );

	$( document ).on( 'click', '.nlwp-send-email', function ( event ) {
		if ( ! window.confirm( strings.confirmSend || strings.confirm || 'Send this newsletter?' ) ) {
			event.preventDefault();
		}
	} );

	/**
	 * Make a list sortable by its drag handles, with mouse drag (jQuery UI)
	 * and ArrowUp/ArrowDown on a focused handle. onChange runs after a move.
	 */
	function initSortableList( $container, itemSelector, onChange ) {
		if ( ! $container.length ) {
			return;
		}

		function moveItem( $item, direction ) {
			var $sibling = direction < 0 ? $item.prev( itemSelector ) : $item.next( itemSelector );
			if ( ! $sibling.length ) {
				return;
			}
			if ( direction < 0 ) {
				$item.insertBefore( $sibling );
			} else {
				$item.insertAfter( $sibling );
			}
			onChange( $container );
			$item.find( '.nlwp-drag-handle' ).trigger( 'focus' );
		}

		if ( $.fn.sortable ) {
			$container.sortable( {
				axis: 'y',
				cursor: 'move',
				forcePlaceholderSize: true,
				handle: '.nlwp-drag-handle',
				items: '> ' + itemSelector,
				placeholder: 'nlwp-sortable-placeholder',
				tolerance: 'pointer',
				helper: function ( event, $item ) {
					var $helper = $item.clone();

					$helper.find( 'input, select, textarea, button' ).prop( 'disabled', true );
					$item.children( 'td, th' ).each( function ( index ) {
						$helper.children( 'td, th' ).eq( index ).width( $( this ).width() );
					} );

					return $helper;
				},
				update: function () {
					onChange( $container );
				}
			} );
		}

		$container.on( 'keydown', '.nlwp-drag-handle', function ( event ) {
			if ( 'ArrowUp' === event.key ) {
				event.preventDefault();
				moveItem( $( this ).closest( itemSelector ), -1 );
			} else if ( 'ArrowDown' === event.key ) {
				event.preventDefault();
				moveItem( $( this ).closest( itemSelector ), 1 );
			}
		} );
	}

	function renumberCategoryRows( $tbody ) {
		$tbody.children( 'tr' ).each( function ( index ) {
			$( this ).find( '.nlwp-order-input' ).val( index );
		} );
	}

	/**
	 * Renumber languages[i] field names to match the row order. The new-row
	 * template stays last.
	 */
	function renumberLanguageRows( $tbody ) {
		$tbody.children( 'tr' ).each( function ( index ) {
			$( this ).find( '[name]' ).each( function () {
				this.name = this.name.replace( /\[languages\]\[\d+\]/, '[languages][' + index + ']' );
			} );
		} );
	}

	function markPrimaryLanguage( $list ) {
		var $items = $list.children( '.nlwp-language-order-item' );
		var $first = $items.filter( function () {
			return $( this ).find( 'input[type="checkbox"]' ).prop( 'checked' );
		} ).first();

		$items.find( '.nlwp-primary-badge' ).prop( 'hidden', true );
		$first.find( '.nlwp-primary-badge' ).prop( 'hidden', false );
	}

	$( function () {
		initSortableList( $( '.nlwp-category-table tbody' ), 'tr', renumberCategoryRows );
		initSortableList( $( '.nlwp-language-table tbody' ), 'tr.nlwp-language-row', function ( $tbody ) {
			$tbody.children( '.nlwp-language-new' ).appendTo( $tbody );
			renumberLanguageRows( $tbody );
		} );

		$( '.nlwp-language-order' ).each( function () {
			var $list = $( this );
			initSortableList( $list, '.nlwp-language-order-item', markPrimaryLanguage );
			$list.on( 'change', 'input[type="checkbox"]', function () {
				markPrimaryLanguage( $list );
			} );
		} );
	} );

	$( document ).on( 'change', '.nlwp-branding-toggle input', function () {
		var $cell = $( this ).closest( 'td' );
		$cell.find( '.nlwp-branding-default' ).prop( 'hidden', this.checked );
		$cell.find( '.nlwp-branding-custom' ).prop( 'hidden', ! this.checked );
	} );

	function formatMessage( template, values ) {
		var index = 0;
		return String( template || '' ).replace( /%(?:(\d+)\$)?s/g, function ( match, position ) {
			var key = position ? parseInt( position, 10 ) - 1 : index++;
			return undefined !== values[ key ] ? values[ key ] : '';
		} );
	}

	$( document ).on( 'click', '.nlwp-category-delete', function () {
		var dialog = document.getElementById( 'nlwp-category-delete-dialog' );
		if ( ! dialog || 'function' !== typeof dialog.showModal ) {
			return;
		}

		var $dialog = $( dialog );
		var $button = $( this );
		var termId = String( $button.data( 'term-id' ) );
		var name = String( $button.data( 'name' ) );
		var count = parseInt( $button.data( 'count' ), 10 ) || 0;
		var $select = $dialog.find( 'select[name="target"]' );
		var message;

		$dialog.find( 'input[name="term_id"]' ).val( termId );
		$select.find( 'option' ).each( function () {
			var hide = this.value === termId;
			$( this ).prop( { hidden: hide, disabled: hide } );
		} );
		$select.val( $select.find( 'option:not(:disabled)' ).first().val() );

		if ( count > 0 ) {
			message = formatMessage( $dialog.data( 1 === count ? 'msg-one' : 'msg-many' ), [ name, count.toLocaleString() ] );
		} else {
			message = formatMessage( $dialog.data( 'msg-empty' ), [ name ] );
		}
		$dialog.find( '.nlwp-dialog-message' ).text( message );
		$dialog.find( '.nlwp-dialog-target' ).prop( 'hidden', 0 === count );
		$select.prop( 'disabled', 0 === count );

		dialog.showModal();
		( count > 0 ? $select : $dialog.find( '.nlwp-dialog-cancel' ) ).trigger( 'focus' );
	} );

	$( document ).on( 'click', '.nlwp-dialog-cancel', function () {
		var dialog = $( this ).closest( 'dialog' ).get( 0 );
		if ( dialog ) {
			dialog.close();
		}
	} );
}( jQuery ) );
