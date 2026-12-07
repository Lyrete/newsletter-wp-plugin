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
			toggleAttachmentSize( $field, 'image' === attachment.type );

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
		toggleAttachmentSize( $field, false );
	} );

	// The picture size row in Event details applies only to images.
	function toggleAttachmentSize( $field, isImage ) {
		$field.closest( 'table' ).find( '.nlwp-attachment-size-row' ).prop( 'hidden', ! isImage );
	}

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
		$list.trigger( 'nlwp:reordered' );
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
		if ( this.checked ) {
			initRichFields( $cell.find( '.nlwp-branding-custom' ) );
		}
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

	// Mail setup notice: remember the dismissal for this user.
	$( document ).on( 'click', '.nlwp-mail-notice .notice-dismiss', function () {
		if ( window.ajaxurl && strings.mailNoticeNonce ) {
			$.post( window.ajaxurl, { action: 'nlwp_dismiss_mail_notice', _wpnonce: strings.mailNoticeNonce } );
		}
	} );

	// Email compose screen: refresh the previews from the unsaved form.
	$( function () {
		var $form = $( '.nlwp-email-form' );
		if ( ! $form.length || ! window.ajaxurl || ! window.FormData ) {
			return;
		}

		var $status = $( '.nlwp-preview-status' );
		var timer = null;
		var latest = 0;

		function refresh() {
			var request = ++latest;
			if ( window.tinymce && window.tinymce.triggerSave ) {
				window.tinymce.triggerSave();
			}
			var data = new FormData( $form.get( 0 ) );
			data.set( 'action', 'nlwp_email_preview' );
			$status.text( strings.previewUpdating || '' );

			$.ajax( {
				url: window.ajaxurl,
				method: 'POST',
				data: data,
				processData: false,
				contentType: false,
				dataType: 'json'
			} ).done( function ( response ) {
				if ( request !== latest ) {
					return;
				}
				if ( ! response || ! response.success ) {
					$status.text( ( response && response.data && response.data.message ) || strings.previewFailed || '' );
					return;
				}
				$( '#nlwp-preview-plain' ).val( response.data.plain );
				$( '#nlwp-preview-html' ).val( response.data.html );
				$( '.nlwp-preview-frame' ).attr( 'srcdoc', response.data.document );
				$( '.nlwp-preview-subject' ).text( response.data.subject );
				$form.find( '.nlwp-attachments-row' ).replaceWith( response.data.attachments );
				$status.text( strings.previewUpdated || '' );
			} ).fail( function () {
				if ( request === latest ) {
					$status.text( strings.previewFailed || '' );
				}
			} );
		}

		function schedule( event ) {
			var name = event && event.target ? event.target.name : '';
			if ( 'recipients' === name || 'test_email' === name ) {
				return;
			}
			clearTimeout( timer );
			timer = setTimeout( refresh, 400 );
		}

		$form.on( 'input change', schedule );
		$form.on( 'nlwp:reordered', '.nlwp-language-order', schedule );
	} );

	// TEMPORARY: legacy event import preview (Settings → Advanced).
	function updateLegacySubmit( $dialog ) {
		$dialog.find( '.nlwp-legacy-submit' ).prop( 'disabled', 0 === $dialog.find( 'input[name="nlwp_legacy_ids[]"]:checked' ).length );
	}

	$( function () {
		$( 'dialog[data-autoopen]' ).each( function () {
			if ( 'function' === typeof this.showModal ) {
				this.showModal();
			}
			updateLegacySubmit( $( this ) );
		} );
	} );

	$( document ).on( 'click', '.nlwp-legacy-all, .nlwp-legacy-none', function () {
		var $dialog = $( this ).closest( 'dialog' );
		$dialog.find( 'input[name="nlwp_legacy_ids[]"]:not(:disabled)' ).prop( 'checked', $( this ).hasClass( 'nlwp-legacy-all' ) );
		updateLegacySubmit( $dialog );
	} );

	$( document ).on( 'change', 'input[name="nlwp_legacy_ids[]"]', function () {
		updateLegacySubmit( $( this ).closest( 'dialog' ) );
	} );

	// Visual / plain switch for the description and introduction fields.
	// The fields are plain textareas; the switch turns them into visual
	// editors and back without reloading, and remembers the choice per user.
	var EDITOR_SETTING = 'nlwp_editor';

	function visualEditorSettings() {
		return {
			tinymce: {
				wpautop: true,
				toolbar1: 'bold,italic,underline,strikethrough,bullist,numlist,blockquote,link,unlink,undo,redo',
				toolbar2: ''
			},
			quicktags: false,
			mediaButtons: false
		};
	}

	function setVisualEditors( $box, visual ) {
		if ( ! window.wp || ! wp.editor || ! wp.editor.initialize ) {
			return false;
		}

		$box.find( 'textarea.nlwp-body-editor' ).each( function () {
			var id = this.id;
			var active = window.tinymce && window.tinymce.get( id );

			if ( visual && ! active ) {
				wp.editor.initialize( id, visualEditorSettings() );
			} else if ( ! visual && active ) {
				// Keep the HTML (paragraphs and <br>), not the editor's
				// blank-line format: the site shows plain fields as HTML.
				var html = active.getContent();
				wp.editor.remove( id );
				this.value = html;
			}
		} );

		$box.find( '.nlwp-plain-note' ).prop( 'hidden', visual );
		$box.find( '.nlwp-rich-note' ).prop( 'hidden', ! visual );
		return true;
	}

	$( document ).on( 'change', '.nlwp-editor-toggle', function () {
		var visual = this.checked;
		if ( ! setVisualEditors( $( this ).closest( '.inside' ), visual ) ) {
			this.checked = false;
			return;
		}
		if ( 'function' === typeof window.setUserSetting ) {
			window.setUserSetting( EDITOR_SETTING, visual ? 'rich' : 'plain' );
		}
	} );

	$( function () {
		$( '.nlwp-editor-toggle' ).each( function () {
			if ( this.checked && ! setVisualEditors( $( this ).closest( '.inside' ), true ) ) {
				// No editor scripts: stay on the plain textarea.
				this.checked = false;
				$( this ).closest( '.inside' ).find( '.nlwp-plain-note' ).prop( 'hidden', false );
				$( this ).closest( '.inside' ).find( '.nlwp-rich-note' ).prop( 'hidden', true );
			}
		} );
	} );

	// Branding header: visual text editor and colour pickers. Both report
	// edits as input/change events so the live previews follow them.
	function initRichFields( $scope ) {
		if ( ! window.wp || ! wp.editor || ! wp.editor.initialize ) {
			return;
		}
		$scope.find( 'textarea.nlwp-rich-field' ).each( function () {
			// TinyMCE misbehaves in hidden containers: start it once shown.
			if ( ! $( this ).is( ':visible' ) || ( window.tinymce && window.tinymce.get( this.id ) ) ) {
				return;
			}
			wp.editor.initialize( this.id, headerEditorSettings() );
		} );
	}

	// The header editor adds a font size list to the description toolbar.
	function headerEditorSettings() {
		var settings = visualEditorSettings();
		settings.tinymce.toolbar1 = 'fontsizeselect,bold,italic,underline,link,unlink,undo,redo';
		settings.tinymce.fontsize_formats = '12px 14px 16px 18px 20px 24px 28px 32px 40px';
		return settings;
	}

	$( document ).on( 'change', '.nlwp-width-preset', function () {
		var $custom = $( this ).siblings( '.nlwp-width-custom' );
		$custom.prop( 'hidden', 'custom' !== this.value );
		if ( 'custom' === this.value ) {
			$custom.find( 'input' ).trigger( 'focus' );
		}
	} );

	$( document ).on( 'tinymce-editor-init', function ( event, editor ) {
		var textarea = document.getElementById( editor.id );
		if ( ! textarea || ! $( textarea ).hasClass( 'nlwp-rich-field' ) ) {
			return;
		}
		editor.on( 'change keyup undo redo', function () {
			editor.save();
			$( textarea ).trigger( 'input' );
		} );
	} );

	$( function () {
		initRichFields( $( document.body ) );

		if ( $.fn.wpColorPicker ) {
			$( '.nlwp-color-field' ).each( function () {
				var $input = $( this );
				var notify = function () {
					// The picker sets the value after its callback runs.
					setTimeout( function () {
						$input.trigger( 'change' );
					}, 0 );
				};
				$input.wpColorPicker( { change: notify, clear: notify } );
				// The picker button says "Select Color" for every picker: name it.
				if ( $input.data( 'label' ) ) {
					$input.closest( '.wp-picker-container' ).find( '.wp-color-result-text' ).text( $input.data( 'label' ) );
				}
			} );
		}
	} );

	// Settings → Email: collapsible preview of the branding header.
	$( function () {
		$( '.nlwp-header-preview' ).each( function () {
			var details = this;
			var $cell = $( details ).closest( 'td' );
			var $frame = $( details ).find( '.nlwp-header-preview-frame' );
			var $status = $( details ).find( '.nlwp-header-preview-status' );
			var timer = null;
			var latest = 0;

			function refresh() {
				if ( ! details.open || ! window.ajaxurl ) {
					return;
				}
				if ( window.tinymce && window.tinymce.triggerSave ) {
					window.tinymce.triggerSave();
				}
				var request = ++latest;
				var data = $cell.find( '.nlwp-header-fields :input' ).serializeArray();
				data.push( { name: 'action', value: 'nlwp_header_preview' } );
				data.push( { name: '_ajax_nonce', value: $( details ).data( 'nonce' ) } );
				$status.text( strings.headerPreviewUpdating || '' );

				$.post( window.ajaxurl, $.param( data ), null, 'json' ).done( function ( response ) {
					if ( request !== latest ) {
						return;
					}
					if ( ! response || ! response.success ) {
						$status.text( ( response && response.data && response.data.message ) || strings.previewFailed || '' );
						return;
					}
					$frame.attr( 'srcdoc', response.data.document );
					$status.text( '' );
				} ).fail( function () {
					if ( request === latest ) {
						$status.text( strings.previewFailed || '' );
					}
				} );
			}

			function schedule() {
				clearTimeout( timer );
				timer = setTimeout( refresh, 400 );
			}

			$( details ).on( 'toggle', refresh );
			$cell.on( 'input change', '.nlwp-header-fields', schedule );
		} );
	} );
}( jQuery ) );
