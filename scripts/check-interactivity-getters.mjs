/* eslint-disable no-console -- a command-line check, its output is the point. */
/**
 * Fails when an Interactivity store defines derived state as a plain function.
 *
 * WordPress 7.2 no longer calls a function inside `state` for you: `data-wp-bind--hidden="!state.isOpen"` then sees the function
 * itself (truthy) and every panel, popup and menu shows. Derived state must be a getter (`get isOpen() {}`). A function that is only
 * ever called in code (`state.maxStep()`) is fine, so name those on the allow list below.
 *
 * Run: `npm run check:interactivity`.
 */
import fs from 'fs';
import path from 'path';
import { createRequire } from 'module';
import { fileURLToPath } from 'url';

const require = createRequire( import.meta.url );
const parser = require( '@babel/parser' );
const traverse = require( '@babel/traverse' ).default;
const root = path.resolve(
	path.dirname( fileURLToPath( import.meta.url ) ),
	'..',
	'src'
);
// Functions that are only ever called as `state.name()` in script and never bound in markup.
const CALLED_ONLY = new Set( [ 'maxStep' ] );

const walk = ( dir ) =>
	fs.readdirSync( dir, { withFileTypes: true } ).flatMap( ( entry ) => {
		const full = path.join( dir, entry.name );
		if ( entry.isDirectory() ) {
			return walk( full );
		}
		return entry.name.endsWith( '.js' ) ? [ full ] : [];
	} );

let failed = 0;
for ( const file of walk( root ) ) {
	const code = fs.readFileSync( file, 'utf8' );
	if ( ! code.includes( 'store(' ) ) {
		continue;
	}
	let ast;
	try {
		ast = parser.parse( code, {
			sourceType: 'module',
			plugins: [ 'jsx' ],
		} );
	} catch {
		continue;
	}
	traverse( ast, {
		CallExpression( nodePath ) {
			if ( nodePath.node.callee.name !== 'store' ) {
				return;
			}
			const config = nodePath.node.arguments[ 1 ];
			const state = config?.properties?.find(
				( p ) => ( p.key?.name || p.key?.value ) === 'state'
			);
			if ( state?.value?.type !== 'ObjectExpression' ) {
				return;
			}
			for ( const member of state.value.properties ) {
				const name = member.key?.name || member.key?.value;
				const isFunction =
					member.type === 'ObjectMethod'
						? member.kind === 'method'
						: /Function/.test( member.value?.type || '' );
				if ( isFunction && ! CALLED_ONLY.has( name ) ) {
					console.error(
						`${ path.relative( root, file ) }: state.${ name } is a function; make it a getter (get ${ name }() {})`
					);
					failed++;
				}
			}
		},
	} );
}
process.exit( failed ? 1 : 0 );
