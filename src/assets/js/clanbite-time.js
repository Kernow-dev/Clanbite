/**
 * Dates and times drawn in the browser: one place, so they match what the server prints and one filter changes them all.
 *
 * `window.clanbite.time.format( when, args )` takes seconds since 1970, a `Date`, or an ISO string. It writes the date in the site's
 * timezone (the same one the server uses) unless `viewer: true` asks for the visitor's own. The wording passes through the browser
 * filter `clanbite.time.text`.
 *
 * @param {Object} wp WordPress browser packages.
 */
( function ( wp ) {
	'use strict';

	const config = window.clanbiteTime || {};
	const clanbite = ( window.clanbite = window.clanbite || {} );

	const toDate = ( when ) => {
		if ( when instanceof Date ) {
			return when;
		}
		if ( typeof when === 'number' || /^\d+$/.test( String( when ) ) ) {
			const n = Number( when );
			return new Date( n < 1e12 ? n * 1000 : n );
		}
		const text = String( when || '' ).trim();
		if ( ! text ) {
			return null;
		}
		// A database date with no zone is UTC.
		const iso = /[zZ]|[+-]\d\d:?\d\d$/.test( text )
			? text
			: text.replace( ' ', 'T' ) + 'Z';
		return new Date( iso );
	};

	const styles = {
		datetime: { dateStyle: 'medium', timeStyle: 'short' },
		date: { dateStyle: 'medium' },
		time: { timeStyle: 'short' },
	};

	/**
	 * A moment as text.
	 *
	 * @param {number|string|Date} when           Seconds since 1970, a Date, or a date string.
	 * @param {Object}             [args]         Options.
	 * @param {string}             [args.type]    `datetime` (default), `date`, `time` or `relative`.
	 * @param {string}             [args.context] Where it is shown, passed to the filter.
	 * @param {boolean}            [args.viewer]  Use the visitor's own timezone instead of the site's.
	 * @return {string} The text, empty when it is not a date.
	 */
	function format( when, args = {} ) {
		const date = toDate( when );
		if ( ! date || Number.isNaN( date.getTime() ) ) {
			return '';
		}
		const type = args.type || 'datetime';
		let text;
		if ( type === 'relative' ) {
			const seconds = Math.round(
				( date.getTime() - Date.now() ) / 1000
			);
			const units = [
				[ 'year', 31536000 ],
				[ 'month', 2592000 ],
				[ 'day', 86400 ],
				[ 'hour', 3600 ],
				[ 'minute', 60 ],
			];
			const [ unit, size ] = units.find(
				( u ) => Math.abs( seconds ) >= u[ 1 ]
			) || [ 'second', 1 ];
			text = new Intl.RelativeTimeFormat( config.locale || undefined, {
				numeric: 'auto',
			} ).format( Math.round( seconds / size ), unit );
		} else {
			const options = { ...( styles[ type ] || styles.datetime ) };
			if ( config.timezone && ! args.viewer ) {
				options.timeZone = config.timezone;
			}
			try {
				text = new Intl.DateTimeFormat(
					config.locale || undefined,
					options
				).format( date );
			} catch {
				text = date.toLocaleString();
			}
		}
		/**
		 * Filters a date or time drawn in the browser.
		 *
		 * @param {string} text The text.
		 * @param {Date}   date The moment.
		 * @param {Object} args `type`, `context`, `viewer`.
		 */
		return wp.hooks?.applyFilters
			? String(
					wp.hooks.applyFilters(
						'clanbite.time.text',
						text,
						date,
						args
					)
				)
			: text;
	}

	clanbite.time = { format };
} )( window.wp || {} );
