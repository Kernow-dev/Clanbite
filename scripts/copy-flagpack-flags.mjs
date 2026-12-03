/* eslint-disable no-console -- A command line script: console is its output. */
/**
 * Copy Flagpack medium SVGs into assets/flags (lowercase filenames).
 * Run after `npm install`. See assets/flags/ATTRIBUTION.txt for license.
 *
 * Codes listed in inc/data/flag-aliases.php are not copied (and a copy already there is removed): they are the alpha-3 and numeric
 * forms of a country, served by that country's alpha-2 file. Without this every build would put hundreds of duplicates back,
 * including Flagpack files that hold another country's flag.
 */
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname( fileURLToPath( import.meta.url ) );
const root = path.resolve( __dirname, '..' );
const srcDir = path.join(
	root,
	'node_modules',
	'flagpack-core',
	'lib',
	'flags',
	'm'
);
const destDir = path.join( root, 'assets', 'flags' );
const aliased = new Set(
	[
		...fs
			.readFileSync(
				path.join( root, 'inc', 'data', 'flag-aliases.php' ),
				'utf8'
			)
			.matchAll( /'([a-z0-9-]+)'\s*=>\s*'[a-z0-9-]+'/g ),
	].map( ( match ) => match[ 1 ] )
);

if ( ! fs.existsSync( srcDir ) ) {
	console.error(
		'copy-flagpack-flags: missing node_modules/flagpack-core. Run npm install.'
	);
	process.exit( 1 );
}

fs.mkdirSync( destDir, { recursive: true } );

const files = fs.readdirSync( srcDir ).filter( ( f ) => f.endsWith( '.svg' ) );
// Remove any previously copied badly named files (e.g. "mco .svg" from Flagpack sources).
for ( const name of fs.readdirSync( destDir ) ) {
	if (
		name.endsWith( '.svg' ) &&
		( /\s/.test( name ) || aliased.has( name.slice( 0, -4 ) ) )
	) {
		fs.unlinkSync( path.join( destDir, name ) );
	}
}
let n = 0;
for ( const f of files ) {
	const base = f.replace( /\.svg$/i, '' );
	// Flagpack ships some codes with spaces (e.g. "MCO .svg"); normalize for Plugin Check.
	const code = base.replace( /\s+/g, '' ).toLowerCase();
	if ( aliased.has( code ) ) {
		continue;
	}
	const destName = `${ code }.svg`;
	fs.copyFileSync( path.join( srcDir, f ), path.join( destDir, destName ) );
	n++;
}

const attribution = `Flag SVGs are from Flagpack (https://flagpack.xyz / https://github.com/Yummygum/flagpack-core), used under the MIT License.
`;

fs.writeFileSync(
	path.join( destDir, 'ATTRIBUTION.txt' ),
	attribution,
	'utf8'
);
console.log( `copy-flagpack-flags: copied ${ n } SVGs to assets/flags/` );
