/**
 * Draws the default avatars and covers shipped with Clanbite and Social Kit. All artwork is made here from vector
 * shapes: no third-party images or fonts.
 *
 * Run `node scripts/default-art/draw.mjs [folder]`. With a folder the images are written there for review;
 * without one they replace the files in the plugins. Needs Google Chrome (set CHROME to use another binary), and `cwebp`
 * (libwebp: `brew install webp`) for the `.webp` files, which are a fraction of the size of the PNGs they replaced.
 */
import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync, rmSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve, basename } from 'node:path';
import { fileURLToPath } from 'node:url';
import * as avatars from './avatars.mjs';
import * as covers from './covers.mjs';

const core = fileURLToPath( new URL( '../../assets/img/', import.meta.url ) );
const social = fileURLToPath(
	new URL( '../../../clanbite-social-kit/assets/images/', import.meta.url )
);
const review = process.argv[ 2 ] ? resolve( process.argv[ 2 ] ) : '';
const chrome =
	process.env.CHROME ||
	'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const work = mkdtempSync( join( tmpdir(), 'clanbite-default-art-' ) );

const files = [
	[ `${ core }avatars/default-player-avatar.webp`, 512, 512, avatars.player ],
	[ `${ core }avatars/default-team-avatar.webp`, 512, 512, avatars.team ],
	[ `${ social }default-group-avatar.png`, 512, 512, avatars.group ],
	[
		`${ core }covers/default-player-cover-image.webp`,
		1536,
		1024,
		covers.player,
	],
	[
		`${ core }covers/default-team-cover-image.webp`,
		1536,
		1024,
		covers.team,
	],
	[ `${ social }default-group-cover.jpg`, 2560, 1706, covers.group ],
];

if ( review ) {
	mkdirSync( review, { recursive: true } );
}

for ( const [ target, width, height, art ] of files ) {
	const out = review ? join( review, basename( target ) ) : target;
	const jpg = out.endsWith( '.jpg' );
	const webp = out.endsWith( '.webp' );
	const page = join( work, 'art.html' );
	const png = jpg || webp ? join( work, 'art.png' ) : out;
	// Avatars are designed at 1024×1024 and covers at 1536×1024; the viewBox sizes them to the file.
	const box = width === height ? '0 0 1024 1024' : '0 0 1536 1023.6';
	writeFileSync(
		page,
		`<!doctype html><style>html,body{margin:0;overflow:hidden}svg{display:block}</style>` +
			`<svg xmlns="http://www.w3.org/2000/svg" width="${ width }" height="${ height }" viewBox="${ box }">${ art() }</svg>`
	);
	execFileSync(
		chrome,
		[
			'--headless=new',
			'--disable-gpu',
			'--hide-scrollbars',
			'--force-device-scale-factor=1',
			`--window-size=${ width },${ height }`,
			`--screenshot=${ png }`,
			`file://${ page }`,
		],
		{ stdio: 'ignore' }
	);
	if ( webp ) {
		// Quality 84 keeps these illustrations clean at a fifth to a tenth of the PNG's size.
		execFileSync( 'cwebp', [ '-q', '84', '-m', '6', png, '-o', out ], {
			stdio: 'ignore',
		} );
	}
	if ( jpg ) {
		execFileSync(
			'sips',
			[
				'-s',
				'format',
				'jpeg',
				'-s',
				'formatOptions',
				'85',
				png,
				'--out',
				out,
			],
			{ stdio: 'ignore' }
		);
	}
}

rmSync( work, { recursive: true, force: true } );
