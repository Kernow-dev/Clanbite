/**
 * Large image uploads: makes a smaller copy in the browser, sent along with the untouched original.
 *
 * The server keeps the original and uses the copy when it cannot resize the picture itself (inc/large-images.php).
 *
 * - Scripts that build a request: `await window.clanbite.images.append( formData, 'file', file )`.
 *
 * @param {Window}   window   Browser window.
 * @param {Document} document Page.
 *                            - Plain forms: add `data-clanbite-image-upload` to the `<form>`; the copy is attached when a file is chosen.
 */
( function ( window, document ) {
	'use strict';

	const maxEdge = Number( window.clanbiteImageUpload?.maxEdge ?? 2560 );
	// Animated GIFs would lose their animation, so they are never copied.
	const types = [ 'image/jpeg', 'image/png', 'image/webp' ];
	const made = new WeakMap();

	const toBlob = ( canvas, type ) =>
		new Promise( ( resolve ) => canvas.toBlob( resolve, type, 0.92 ) );

	async function make( file ) {
		if (
			! maxEdge ||
			! file ||
			! types.includes( file.type ) ||
			! window.createImageBitmap
		) {
			return null;
		}
		let bitmap;
		try {
			bitmap = await window.createImageBitmap( file, {
				imageOrientation: 'from-image',
			} );
			const longest = Math.max( bitmap.width, bitmap.height );
			if ( longest <= maxEdge ) {
				return null;
			}
			const canvas = document.createElement( 'canvas' );
			canvas.width = Math.max(
				1,
				Math.round( ( bitmap.width * maxEdge ) / longest )
			);
			canvas.height = Math.max(
				1,
				Math.round( ( bitmap.height * maxEdge ) / longest )
			);
			const context = canvas.getContext( '2d' );
			context.imageSmoothingEnabled = true;
			context.imageSmoothingQuality = 'high';
			context.drawImage( bitmap, 0, 0, canvas.width, canvas.height );
			return await toBlob( canvas, file.type );
		} catch {
			// The browser cannot open it: the server then resizes it, or says why it cannot.
			return null;
		} finally {
			bitmap?.close?.();
		}
	}

	/**
	 * The smaller copy of an image, or null when none is needed or the browser cannot make one.
	 *
	 * @param {File} file Chosen file.
	 * @return {Promise<Blob|null>} Copy.
	 */
	function displayCopy( file ) {
		if ( ! made.has( file ) ) {
			made.set( file, make( file ) );
		}
		return made.get( file );
	}

	const copyName = ( file, blob ) =>
		`${ file.name.replace( /\.[^.]*$/, '' ) }-display.${
			{ 'image/png': 'png', 'image/webp': 'webp' }[ blob.type ] || 'jpg'
		}`;

	/**
	 * Add an image's smaller copy to a request, beside the field that holds the original.
	 *
	 * @param {FormData} formData Request body.
	 * @param {string}   field    Field name of the original.
	 * @param {File}     file     The original.
	 * @return {Promise<void>} Done.
	 */
	async function append( formData, field, file ) {
		const blob = await displayCopy( file );
		if ( blob ) {
			formData.set( `${ field }_display`, blob, copyName( file, blob ) );
		}
	}

	// Plain forms: keep a hidden file field with the copy, and hold the form until it is ready.
	const pending = new WeakMap();

	document.addEventListener(
		'change',
		( event ) => {
			const input = event.target;
			if (
				input?.type !== 'file' ||
				! input.name ||
				! input.form?.hasAttribute( 'data-clanbite-image-upload' )
			) {
				return;
			}
			const form = input.form;
			const name = `${ input.name }_display`;
			let companion = form.querySelector( `input[name="${ name }"]` );
			if ( ! companion ) {
				companion = document.createElement( 'input' );
				companion.type = 'file';
				companion.name = name;
				companion.hidden = true;
				form.appendChild( companion );
			}
			companion.value = '';
			const file = input.files?.[ 0 ];
			if ( ! file || ! window.DataTransfer ) {
				return;
			}
			const work = displayCopy( file ).then( ( blob ) => {
				if ( blob && input.files?.[ 0 ] === file ) {
					const transfer = new window.DataTransfer();
					transfer.items.add(
						new window.File( [ blob ], copyName( file, blob ), {
							type: blob.type,
						} )
					);
					companion.files = transfer.files;
				}
			} );
			const all = Promise.all( [ pending.get( form ), work ] );
			pending.set( form, all );
			all.finally( () => {
				if ( pending.get( form ) === all ) {
					pending.delete( form );
				}
			} );
		},
		true
	);

	document.addEventListener(
		'submit',
		( event ) => {
			const form = event.target;
			const work = pending.get( form );
			if ( ! work ) {
				return;
			}
			event.preventDefault();
			event.stopImmediatePropagation();
			const submitter = event.submitter;
			work.finally( () => {
				pending.delete( form );
				form.requestSubmit( submitter || undefined );
			} );
		},
		true
	);

	window.clanbite = window.clanbite || {};
	window.clanbite.images = { displayCopy, append };
} )( window, document );
