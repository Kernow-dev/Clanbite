/* eslint-disable no-console -- a command-line check, its output is the point. */
// Fails when build/ holds a block that has no source any more (an old build left behind would ship in the zip and fatal).
import fs from 'fs';
import path from 'path';

const stale = [];
for ( const group of fs.existsSync( 'build' )
	? fs.readdirSync( 'build' )
	: [] ) {
	const dir = path.join( 'build', group );
	if ( ! fs.statSync( dir ).isDirectory() ) {
		continue;
	}
	for ( const block of fs.readdirSync( dir ) ) {
		const built = path.join( dir, block );
		if (
			fs.existsSync( path.join( built, 'block.json' ) ) &&
			! fs.existsSync( path.join( 'src/blocks', group, block ) )
		) {
			stale.push( built );
		}
	}
}
if ( stale.length ) {
	console.error(
		'Stale build output without a source:\n' + stale.join( '\n' )
	);
	process.exit( 1 );
}
console.log( 'No stale blocks in build/.' );
