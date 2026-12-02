/**
 * The default covers: hand-drawn gaming doodles scattered in a pattern that repeats without a seam.
 */
import { random } from './shapes.mjs';

const W = 1536;
const H = 1024;

const line = ( d ) => `<path d="${ d }"/>`;
const ring = ( x, y, r ) => `<circle cx="${ x }" cy="${ y }" r="${ r }"/>`;
const dot = ( x, y, r = 4.5 ) =>
	`<circle cx="${ x }" cy="${ y }" r="${ r }" fill="currentColor" stroke="none"/>`;

/** Each doodle fits a box from -50 to 50. */
const doodles = {
	gamepad:
		line(
			'M-24-22H24C40-22 48 4 48 20C48 36 32 38 22 22L16 14H-16L-22 22C-32 38-48 36-48 20C-48 4-40-22-24-22Z'
		) +
		line( 'M-24-12V6M-33-3H-15' ) +
		dot( 18, -9, 5 ) +
		dot( 31, 2, 5 ),
	sword:
		line( 'M32-42L42-42L42-32L-8 20L-20 8Z' ) +
		line( 'M-32 4L-4 32M-22 22L-40 40' ) +
		dot( -41, 41, 6 ),
	shield:
		line( 'M0-40L36-28V2C36 22 18 36 0 44C-18 36-36 22-36 2V-28Z' ) +
		line( 'M0-22L15 0L0 22L-15 0Z' ),
	potion:
		line(
			'M-12-40H12M-8-40V-14C-26-6-32 8-32 18C-32 34-18 42 0 42C18 42 32 34 32 18C32 8 26-6 8-14V-40'
		) +
		line( 'M-30 14Q-15 4 0 14T30 14' ) +
		dot( -8, 27 ) +
		dot( 12, 30, 3 ),
	die:
		line( 'M0-44L39-22V22L0 44L-39 22V-22Z' ) +
		line(
			'M0-24L23 16H-23ZM0-44V-24M39-22L23 16M-39-22L-23 16M23 16L39 22M-23 16L-39 22M0 44L23 16M0 44L-23 16'
		),
	cube:
		line(
			'M-30-30H30Q36-30 36-24V30Q36 36 30 36H-30Q-36 36-36 30V-24Q-36-30-30-30Z'
		) +
		dot( -17, -11, 6 ) +
		dot( 0, 3, 6 ) +
		dot( 17, 17, 6 ),
	heart: line(
		'M-12-30H-28V-18H-40V4H-28V16H-16V28H-4V40H4V28H16V16H28V4H40V-18H28V-30H12V-18H-12Z'
	),
	bolt: line( 'M8-44L-26 8H0L-8 44L28-10H2Z' ),
	star: line(
		'M0-42L12-14L42-12L19 8L26 38L0 22L-26 38L-19 8L-42-12L-12-14Z'
	),
	crown:
		line( 'M-38 24L-42-24L-18-2L0-34L18-2L42-24L38 24Z' ) +
		line( 'M-38 36H38' ),
	trophy:
		line( 'M-22-38H22V-12C22 6 12 14 0 14C-12 14-22 6-22-12Z' ) +
		line(
			'M-22-30H-38C-38-12-30-4-20-4M22-30H38C38-12 30-4 20-4M0 14V30M-18 40H18L14 30H-14Z'
		),
	key:
		ring( -20, -20, 19 ) +
		line( 'M-6-6L36 36M20 20L32 8M34 34L44 24' ) +
		dot( -20, -20, 5 ),
	coin: ring( 0, 0, 36 ) + ring( 0, 0, 23 ) + line( 'M0-12V12' ),
	headset:
		line( 'M-34 14V-2C-34-24-19-38 0-38C19-38 34-24 34-2V14' ) +
		line(
			'M-34 6H-22V34H-34Q-42 34-42 26V14Q-42 6-34 6ZM34 6H22V34H34Q42 34 42 26V14Q42 6 34 6ZM30 34Q26 44 6 44'
		),
	joystick:
		ring( 0, -26, 15 ) +
		line( 'M0-11V16M-32 16H32L40 38H-40Z' ) +
		dot( 22, 27 ),
	flag: line( 'M-28 44V-42M-28-38Q-10-48 4-36T36-34V6Q18 14 4 4T-28 6' ),
	swords:
		line(
			'M-34-40H-24L26 18L16 28L-34-30ZM34-40H24L-26 18L-16 28L34-30Z'
		) + line( 'M8 36L34 14M-8 36L-34 14M24 28L38 44M-24 28L-38 44' ),
	target:
		ring( 0, 0, 34 ) +
		ring( 0, 0, 16 ) +
		line( 'M0-46V-24M0 24V46M-46 0H-24M24 0H46' ),
	medal:
		ring( 0, 14, 25 ) +
		line( 'M-14-6L-30-42H-8L2-12M14-6L30-42H8L-2-12' ) +
		dot( 0, 14, 8 ),
	campfire:
		line(
			'M0-40C8-18 28-14 22 6C18 18 10 22 0 22C-10 22-20 16-22 6C-24-10-8-14-8-28C0-20 2-14 0-8C8-18 6-28 0-40Z'
		) + line( 'M-34 28L34 44M34 28L-34 44' ),
	tent: line( 'M-44 34L0-32L44 34ZM-8-42L0-32L8-42M0-2L-18 34M0-2L18 34' ),
	chat:
		line(
			'M-38-30H38Q44-30 44-24V16Q44 22 38 22H-6L-28 40V22H-38Q-44 22-44 16V-24Q-44-30-38-30Z'
		) +
		dot( -20, -4 ) +
		dot( 0, -4 ) +
		dot( 20, -4 ),
	scroll:
		line(
			'M-26-36H32Q44-36 42-24H30V26Q30 38 18 38H-30Q-42 38-40 26H-28V-24Q-28-36-16-36'
		) + line( 'M-14-16H16M-14-2H16M-14 12H6' ),
	map: line(
		'M-42-28L-14-38L14-28L42-38V28L14 38L-14 28L-42 38ZM-14-38V28M14-28V38'
	),
	mug: line(
		'M-28-22H18V30Q18 38 10 38H-20Q-28 38-28 30ZM18-10H28Q40-10 40 4T28 18H18M-16-34Q-10-40-16-46M2-34Q8-40 2-46'
	),
	compass: ring( 0, 0, 40 ) + line( 'M18-18L6 8L-18 18L-6-8Z' ) + dot( 0, 0 ),
};

const fillers = [
	() => ring( 0, 0, 13 ),
	() => dot( 0, 0, 9 ),
	() => line( 'M-14 0H14M0-14V14' ),
	() => line( 'M-22 8L-8-8L8 8L22-8' ),
	() => line( 'M-22 0Q-11-16 0 0T22 0' ),
	() => line( 'M-16 14L16-14' ),
	() => line( 'M-11-11H11V11H-11Z' ),
	() => line( 'M-14-8L0 8L14-8' ),
	() => dot( 0, 0, 5 ),
];

/**
 * @param {Object}   o       Pattern settings.
 * @param {string}   o.paper Background colour.
 * @param {string[]} o.inks  Bright colours.
 * @param {string}   o.faint Colour of the quieter marks.
 * @param {string[]} o.set   Doodle names.
 * @param {number}   o.seed  Layout seed.
 */
function pattern( { paper, inks, faint, set, seed } ) {
	const next = random( seed );
	const cols = 10;
	const rows = 7;
	const cw = W / cols;
	const ch = H / rows;
	let marks = '';

	// Anything near an edge is drawn again on the opposite side, so the pattern tiles.
	const place = ( x, y, turn, scale, colour, body, width ) => {
		for ( const dx of [ -W, 0, W ] ) {
			for ( const dy of [ -H, 0, H ] ) {
				const px = x + dx;
				const py = y + dy;
				if ( px > -90 && px < W + 90 && py > -90 && py < H + 90 ) {
					marks += `<g transform="translate(${ px.toFixed( 1 ) } ${ py.toFixed( 1 ) }) rotate(${ turn.toFixed( 1 ) }) scale(${ scale.toFixed( 3 ) })" color="${ colour }" stroke="${ colour }" stroke-width="${ ( width / scale ).toFixed( 2 ) }">${ body }</g>`;
				}
			}
		}
	};

	let order = [];
	for ( let row = 0; row < rows; row++ ) {
		for ( let col = 0; col < cols; col++ ) {
			if ( ! order.length ) {
				order = set
					.map( ( name ) => [ next(), name ] )
					.sort( ( a, b ) => a[ 0 ] - b[ 0 ] )
					.map( ( pair ) => pair[ 1 ] );
			}
			const x =
				( col + 0.5 + ( row % 2 ) * 0.5 ) * cw + ( next() - 0.5 ) * 24;
			const y = ( row + 0.5 ) * ch + ( next() - 0.5 ) * 24;
			const quiet = ( col * 2 + row * 3 ) % 5 === 0;
			place(
				x,
				y,
				( next() - 0.5 ) * 60,
				0.86 + next() * 0.24,
				quiet ? faint : inks[ ( col + row * 2 ) % inks.length ],
				doodles[ order.pop() ],
				7.5
			);

			// Two small marks fill the gaps beside each doodle.
			for ( const [ ox, oy ] of [
				[ 0.5, 0.06 ],
				[ 0.14, 0.52 ],
			] ) {
				const pick = fillers[ Math.floor( next() * fillers.length ) ]();
				const colour =
					next() < 0.5
						? faint
						: inks[ Math.floor( next() * inks.length ) ];
				place(
					x + ox * cw + ( next() - 0.5 ) * 16,
					y + oy * ch + ( next() - 0.5 ) * 16,
					next() * 90 - 45,
					0.7 + next() * 0.35,
					colour,
					pick,
					6.5
				);
			}
		}
	}

	const speckles = Array.from(
		{ length: 520 },
		() =>
			`<circle cx="${ ( next() * W ).toFixed( 1 ) }" cy="${ ( next() * H ).toFixed( 1 ) }" r="${ ( 0.8 + next() * 2.2 ).toFixed( 1 ) }" fill="${ faint }"/>`
	).join( '' );

	// A slight wobble makes the lines look drawn by hand.
	return `<defs><filter id="hand" filterUnits="userSpaceOnUse" x="0" y="0" width="${ W }" height="${ H }" color-interpolation-filters="sRGB">
		<feTurbulence type="fractalNoise" baseFrequency="0.032" numOctaves="2" seed="${ seed }" stitchTiles="stitch" result="n"/>
		<feDisplacementMap in="SourceGraphic" in2="n" scale="4.5" xChannelSelector="R" yChannelSelector="G"/>
	</filter></defs>
	<rect width="${ W }" height="${ H }" fill="${ paper }"/>${ speckles }
	<g filter="url(#hand)" fill="none" stroke-linecap="round" stroke-linejoin="round">${ marks }</g>`;
}

export const player = () =>
	pattern( {
		paper: '#0c2c62',
		inks: [ '#ffffff', '#3cc6ff', '#ef3148' ],
		faint: '#23549c',
		set: [
			'gamepad',
			'sword',
			'shield',
			'potion',
			'die',
			'heart',
			'bolt',
			'star',
			'key',
			'coin',
			'headset',
			'joystick',
			'cube',
		],
		seed: 11,
	} );

export const team = () =>
	pattern( {
		paper: '#6f78da',
		inks: [ '#ffffff', '#ff9bd2', '#ffe872', '#72efe4' ],
		faint: '#929af0',
		set: [
			'trophy',
			'swords',
			'shield',
			'crown',
			'flag',
			'medal',
			'target',
			'star',
			'bolt',
			'gamepad',
			'headset',
		],
		seed: 29,
	} );

export const group = () =>
	pattern( {
		paper: '#0f4a50',
		inks: [ '#fff3df', '#ff7a66', '#5fe0cf', '#ffc65c' ],
		faint: '#247078',
		set: [
			'campfire',
			'tent',
			'chat',
			'scroll',
			'map',
			'mug',
			'compass',
			'die',
			'potion',
			'headset',
			'key',
			'heart',
		],
		seed: 47,
	} );
