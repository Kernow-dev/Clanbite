/** Small SVG helpers for the default artwork. */

/**
 * A repeatable "random" sequence, so the art is the same on every run.
 * @param {number} seed Value.
 */
export const random = ( seed ) => () => {
	seed = ( seed * 1664525 + 1013904223 ) % 4294967296;
	return seed / 4294967296;
};

export const circle = ( x, y, r, fill, extra = '' ) =>
	`<circle cx="${ x }" cy="${ y }" r="${ r }" fill="${ fill }" ${ extra }/>`;

export const path = ( d, fill, extra = '' ) =>
	`<path d="${ d }" fill="${ fill }" ${ extra }/>`;

const stops = ( list ) =>
	list
		.map(
			( [ at, colour, opacity = 1 ] ) =>
				`<stop offset="${ at }" stop-color="${ colour }" stop-opacity="${ opacity }"/>`
		)
		.join( '' );

export const linear = ( id, list, x2 = 0, y2 = 1 ) =>
	`<linearGradient id="${ id }" x1="0" y1="0" x2="${ x2 }" y2="${ y2 }">${ stops( list ) }</linearGradient>`;

export const radial = ( id, cx, cy, r, list ) =>
	`<radialGradient id="${ id }" cx="${ cx }" cy="${ cy }" r="${ r }">${ stops( list ) }</radialGradient>`;
