/* eslint-disable no-console, no-shadow, no-undef, no-unused-vars, curly, no-nested-ternary */
/**
 * A fresh WordPress, a default theme and only the plugin zips: what a person who has just installed Clanbite sees.
 *
 * Run from the Clanbite folder:   node tests/browser/fresh-install.mjs [scenarios]
 *   scenarios   comma list of `looks`, `seo`, `schema`, `supportdesk`, `supportdesk2`, `supportshop`, `settings`, `sports` (default: all)
 *   THEME       a WordPress.org theme slug (default `twentytwentyfive`; try `twentytwentyone` for a classic theme)
 *   ADDONS      comma list of add-on folders to install beside Clanbite (default `clanbite-forums,clanbite-social-kit`)
 *   SEO_PLUGIN  a WordPress.org SEO plugin to install first (`wordpress-seo`, `seo-by-rank-math`, `all-in-one-seo-pack`), to check the schema merges into its graph
 *   PLUGINS_DIR the folder holding every plugin checkout (default: the folder above this plugin)
 *   CHROME_PATH Chrome or Chromium (default: the macOS location)
 *
 * It needs each plugin's built zip (`npm run plugin-zip`, after `composer install --no-dev`). See tests/browser/README.md.
 */
import { createRequire } from 'module';
import fs from 'fs';
import os from 'os';
import path from 'path';
import { fileURLToPath } from 'url';
const here = path.dirname( fileURLToPath( import.meta.url ) ) + '/';
const base = path.resolve( here, '../..' ) + '/';
const plugins =
	( process.env.PLUGINS_DIR
		? path.resolve( process.env.PLUGINS_DIR )
		: path.resolve( base, '..' ) ) + '/';
const puppeteer = createRequire( base + 'package.json' )( 'puppeteer-core' );
const only = process.argv[ 2 ] ? process.argv[ 2 ].split( ',' ) : null;
const addons = ( process.env.ADDONS || 'clanbite-forums,clanbite-social-kit' )
	.split( ',' )
	.filter( Boolean );
// FIT_OFF=1 switches off Clanbite's block-theme fit, to compare a theme with and without it.
const mu =
	fs.readFileSync( here + 'sandbox-mu.php', 'utf8' ) +
	( process.env.FIT_OFF
		? "\nadd_filter( 'clanbite_theme_fit_enabled', '__return_false' );\n"
		: '' );
// Screenshots go here (not into the repository).
const out =
	( process.env.OUT_DIR
		? path.resolve( process.env.OUT_DIR )
		: path.join( os.tmpdir(), 'clanbite-browser' ) ) + '/';
fs.mkdirSync( out, { recursive: true } );
const theme = process.env.THEME || 'twentytwentyfive';
// A classic theme draws the match page from a PHP template with a plain score, not the match card block.
const classicTheme = theme === 'twentytwentyone';
// A fresh install: stock WordPress, one default theme, nothing from the demo's blueprint (no custom design, no sample content).
const bp = {
	landingPage: '/',
	features: { networking: true },
	preferredVersions: { php: '8.3', wp: 'latest' },
	steps: [
		{ step: 'login', username: 'admin' },
		{
			step: 'setSiteOptions',
			options: {
				blogname: 'Fresh install',
				permalink_structure: '/%postname%/',
			},
		},
		{
			step: 'installTheme',
			themeData: { resource: 'wordpress.org/themes', slug: theme },
			options: { activate: true },
		},
	],
};
if ( process.env.SEO_PLUGIN ) {
	bp.steps.push( {
		step: 'installPlugin',
		pluginData: {
			resource: 'wordpress.org/plugins',
			slug: process.env.SEO_PLUGIN,
		},
		options: { activate: true },
	} );
}
bp.steps.unshift( {
	step: 'defineWpConfigConsts',
	consts: { WP_DEBUG: true, WP_DEBUG_LOG: true, WP_DEBUG_DISPLAY: false },
} );
bp.steps.push(
	{ step: 'mkdir', path: '/wordpress/wp-content/mu-plugins' },
	{
		step: 'writeFile',
		path: '/wordpress/wp-content/mu-plugins/zz.php',
		data: mu,
	}
);
const wait = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );
const b = await puppeteer.launch( {
	executablePath:
		process.env.CHROME_PATH ||
		'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
	protocolTimeout: 500000,
} );
const p = await b.newPage();
await p.setViewport( { width: 1280, height: 900 } );
p.on( 'dialog', ( d ) => d.accept() );
const jsErrors = new Set();
let where = 'boot';
p.on(
	'pageerror',
	( e ) =>
		where !== 'boot' &&
		jsErrors.add( where + ' :: ' + e.message.slice( 0, 200 ) )
);
await p.goto(
	'https://playground.wordpress.net/?mode=seamless#' +
		encodeURIComponent( JSON.stringify( bp ) ),
	{ waitUntil: 'domcontentloaded', timeout: 120000 }
);
let f = null;
for ( let i = 0; i < 110 && ! f; i++ ) {
	await wait( 3000 );
	for ( const x of p.frames() ) {
		if (
			/\/scope:[^/]+\//.test( x.url() ) &&
			( await x
				.evaluate(
					() =>
						document.readyState === 'complete' &&
						( document.body?.innerHTML.length || 0 ) > 500
				)
				.catch( () => false ) )
		)
			f = x;
	}
}
const root = f.url().match( /^(.*?\/scope:[^/]+)/ )[ 1 ];
await wait( 12000 );
async function find() {
	// The preview can take a while to give its frame back after a heavy request such as a plugin upload.
	for ( let i = 0; i < 90; i++ ) {
		for ( const x of p.frames() ) {
			if ( ! x.detached && x.url().startsWith( root ) ) {
				f = x;
				return;
			}
		}
		await wait( 1000 );
	}
	console.log(
		'frames now: ' +
			p
				.frames()
				.filter( ( x ) => ! x.detached )
				.map( ( x ) => x.url().slice( 0, 120 ) )
				.join( ' | ' )
	);
}
async function go( path, settle = 3500 ) {
	if ( f.detached ) await find();
	await f
		.evaluate( ( u ) => {
			window.zzOld = true;
			location.href = u;
		}, root + path )
		.catch( () => {} );
	for ( let i = 0; i < 100; i++ ) {
		await wait( 400 );
		if ( f.detached ) await find();
		if (
			await f
				.evaluate(
					() => ! window.zzOld && document.readyState === 'complete'
				)
				.catch( () => false )
		)
			break;
	}
	await wait( settle );
}
const state = () =>
	f.evaluate(
		async ( u ) => ( await fetch( u ) ).json(),
		root + '/wp-json/zz/v1/state'
	);
const fe = async ( ...a ) => {
	if ( f.detached ) await find();
	return f.evaluate( ...a );
};
const text = ( s = 'main', max = 300 ) =>
	fe(
		( s, max ) =>
			(
				document.querySelector( s )?.innerText ||
				document.body.innerText
			)
				.replace( /\s+/g, ' ' )
				.slice( 0, max ),
		s,
		max
	).catch( ( e ) => e.message );
const shot = ( n ) => p.screenshot( { path: out + n + '.png' } );
const result = ( name, ok, detail = '' ) =>
	console.log(
		( ok ? 'PASS ' : 'FAIL ' ) +
			name +
			( ok ? '' : ' -> ' + String( detail ).slice( 0, 500 ) )
	);
// Type into a field as a person would.
const fill = ( selector, value ) =>
	fe(
		( selector, value ) => {
			const el = document.querySelector( selector );
			if ( ! el ) return false;
			el.value = value;
			el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			return true;
		},
		selector,
		value
	);
const press = ( pattern, scope = 'main' ) =>
	f.evaluate(
		( pattern, scope ) => {
			const el = [
				...document.querySelectorAll(
					`${ scope } button, ${ scope } input[type="submit"], ${ scope } a.wp-element-button`
				),
			].find(
				( x ) =>
					x.offsetParent !== null &&
					! x.disabled &&
					new RegExp( pattern, 'i' ).test(
						( x.innerText || x.value || '' ).trim()
					)
			);
			el?.click();
			return !! el;
		},
		pattern,
		scope
	);
// Step through a multi-step form, then send it.
async function steps( send ) {
	for ( let i = 0; i < 6; i++ ) {
		if ( await press( send ) ) return true;
		if ( ! ( await press( '^Next' ) ) ) return false;
		await wait( 1500 );
	}
	return false;
}

const run = async ( name, work ) => {
	if ( only && ! only.includes( name ) ) return;
	where = name;
	try {
		await work();
	} catch ( e ) {
		result( name, false, 'test step failed: ' + e.message );
		await find();
	}
};

const api = ( path ) =>
	f.evaluate( async ( u ) => {
		const r = await fetch( u );
		const t = await r.text();
		try {
			return JSON.parse( t );
		} catch ( e ) {
			return 'HTTP ' + r.status + ' ' + t.slice( 0, 300 );
		}
	}, root + path );
// Wait for the page a click leads to, however long it takes.
async function arrived( limit = 240 ) {
	for ( let i = 0; i < limit; i++ ) {
		await wait( 1000 );
		if ( f.detached ) await find();
		if (
			await f
				.evaluate(
					() =>
						! window.zzOld &&
						document.readyState === 'complete' &&
						!! document.querySelector( '.wrap' )
				)
				.catch( () => false )
		) {
			await wait( 1500 );
			return true;
		}
	}
	return false;
}
async function upload( name ) {
	await go( '/wp-admin/plugin-install.php?tab=upload', 1000 );
	await (
		await f.$( 'input[name="pluginzip"]' )
	).uploadFile( `${ plugins }${ name }/${ name }.zip` );
	await f.evaluate( () => {
		document.querySelector( '#install-plugin-submit' ).click();
	} );
	await wait( 40000 );
	await find();
	const replaced = await f
		.evaluate( () => {
			const a = document.querySelector(
				'a.update-from-upload-overwrite'
			);
			a?.click();
			return !! a;
		} )
		.catch( () => false );
	if ( replaced ) {
		await wait( 45000 );
		await find();
	}
	const said = await f
		.evaluate(
			() =>
				document
					.querySelector( '.wrap' )
					?.innerText.replace( /\s+/g, ' ' )
					.slice( -160 ) || ''
		)
		.catch( () => '' );
	console.log(
		'uploaded ' + name + ( /success/i.test( said ) ? '' : ' : ' + said )
	);
}
// An SEO plugin redirects the first admin request to its welcome page: let it spend that on a throwaway request.
if ( process.env.SEO_PLUGIN )
	for ( let i = 0; i < 3; i++ ) await go( '/wp-admin/index.php', 4000 );
await upload( 'clanbite' );
for ( const name of addons ) await upload( name );
console.log(
	'activate',
	JSON.stringify(
		await api(
			'/wp-json/zz/v1/activate?plugins=clanbite,' +
				addons.join( ',' ) +
				''
		)
	)
);
await go( '/wp-admin/index.php', 4000 );
await api( '/wp-json/zz/v1/extensions' );
await go( '/wp-admin/index.php', 6000 );
console.log(
	'seed ' +
		JSON.stringify( await api( '/wp-json/zz/v1/seed' ) ).slice( 0, 200 )
);
const forum = await api( '/wp-json/zz/v1/menuseed' );
const feed = await api( '/wp-json/zz/v1/feedmenuseed' );
const grp = await api( '/wp-json/zz/v1/queueseed' );
await go( '/wp-admin/options-permalink.php', 3000 );
await go( '/wp-admin/options-permalink.php', 3000 );
Object.assign( grp, await api( '/wp-json/zz/v1/groupurl' ) );
console.log( 'urls ' + JSON.stringify( { forum, feed, grp } ).slice( 0, 400 ) );

const measure = ( label ) =>
	fe( ( label ) => {
		const alpha = ( c ) => {
			const m =
				c.match( /\/\s*([\d.]+)\s*\)/ ) ||
				c.match( /rgba\([^)]*,\s*([\d.]+)\)/ );
			return m ? parseFloat( m[ 1 ] ) : c === 'transparent' ? 0 : 1;
		};
		const rgb = ( c ) => {
			const el = document.createElement( 'canvas' ).getContext( '2d' );
			el.fillStyle = '#000';
			el.fillStyle = c;
			const h = el.fillStyle;
			const v = h.startsWith( '#' )
				? [ 1, 3, 5 ].map( ( i ) =>
						parseInt( h.slice( i, i + 2 ), 16 )
					)
				: ( h.match( /\d+/g ) || [ 0, 0, 0 ] )
						.slice( 0, 3 )
						.map( Number );
			return v;
		};
		const lum = ( c ) => {
			const [ r, g, b ] = rgb( c ).map( ( v ) => {
				v /= 255;
				return v <= 0.03928
					? v / 12.92
					: Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
			} );
			return +( 0.2126 * r + 0.7152 * g + 0.0722 * b ).toFixed( 2 );
		};
		const main = document.querySelector( 'main' ) || document.body;
		const page = getComputedStyle( document.body ).backgroundColor;
		const panels = [ ...main.querySelectorAll( '*' ) ]
			.filter( ( e ) => {
				const r = e.getBoundingClientRect();
				return (
					r.width * r.height > 30000 &&
					r.height > 60 &&
					alpha( getComputedStyle( e ).backgroundColor ) > 0.4
				);
			} )
			.slice( 0, 6 )
			.map( ( e ) => {
				const s = getComputedStyle( e );
				return {
					cls: ( e.className || '' )
						.toString()
						.split( ' ' )[ 0 ]
						.slice( 0, 38 ),
					lum: lum( s.backgroundColor ),
					radius: s.borderTopLeftRadius,
					border: s.borderTopWidth + ' ' + lum( s.borderTopColor ),
				};
			} );
		const h = main.querySelector( 'h1, h2' );
		const btn = [
			...main.querySelectorAll(
				'.wp-element-button, button:not([hidden])'
			),
		]
			.filter( ( e ) => e.offsetParent && e.innerText.trim() )
			.slice( 0, 3 )
			.map( ( e ) => {
				const s = getComputedStyle( e );
				return {
					text: e.innerText.trim().slice( 0, 14 ),
					radius: s.borderTopLeftRadius,
					bgLum:
						alpha( s.backgroundColor ) > 0.3
							? lum( s.backgroundColor )
							: 'none',
					font: s.fontSize,
				};
			} );
		return {
			label,
			pageLum: lum( page ),
			bodyFont: getComputedStyle( main )
				.fontFamily.split( ',' )[ 0 ]
				.slice( 0, 24 ),
			bodySize: getComputedStyle( main ).fontSize,
			headFont: h
				? getComputedStyle( h )
						.fontFamily.split( ',' )[ 0 ]
						.slice( 0, 24 )
				: '',
			headSize: h ? getComputedStyle( h ).fontSize : '',
			panels,
			btn,
		};
	}, label );
const seo = ( url ) =>
	fe( async ( u ) => {
		const html = await ( await fetch( u, { credentials: 'omit' } ) ).text();
		const d = new DOMParser().parseFromString( html, 'text/html' );
		const meta = ( n ) =>
			d
				.querySelector( `meta[name="${ n }"], meta[property="${ n }"]` )
				?.getAttribute( 'content' ) || '';
		const ld = [
			...d.querySelectorAll( 'script[type="application/ld+json"]' ),
		].map( ( x ) => {
			try {
				const j = JSON.parse( x.textContent );
				return ( j[ '@graph' ] || [ j ] )
					.map( ( n ) => n[ '@type' ] )
					.flat()
					.join( '+' );
			} catch ( e ) {
				return 'badjson';
			}
		} );
		return {
			title: d.title,
			canonical: d.querySelector( 'link[rel="canonical"]' )?.href || '',
			description: meta( 'description' ).slice( 0, 90 ),
			robots: meta( 'robots' ),
			ogTitle: meta( 'og:title' ),
			jsonld: ld,
			h1: [ ...d.querySelectorAll( 'h1' ) ].map( ( h ) =>
				h.textContent.trim().replace( /\s+/g, ' ' ).slice( 0, 50 )
			),
			h1count: d.querySelectorAll( 'h1' ).length,
		};
	}, url );
await run( 'seo', async () => {
	for ( const [ label, path ] of [
		[ 'forums index', '/forums/' ],
		[ 'forum', '/forums/zz-lounge/' ],
		[ 'topic', forum.topic ],
	] ) {
		console.log(
			'SEO ' + label + ' ' + JSON.stringify( await seo( root + path ) )
		);
	}
} );
// Structured data: one graph per page, no duplicated nodes, every reference resolves, and nothing doubled beside an SEO plugin.
await run( 'schema', async () => {
	const pages = {
		home: '/',
		'forum topic': forum.topic,
		forum: '/forums/zz-lounge/',
		'player profile': '/players/zzposter/',
		team: '/teams/zz-alphas/',
		group: grp.groupUrl,
	};
	if (
		addons.includes( 'clanbite-shop' ) ||
		addons.includes( 'clanbite-support-desk' )
	) {
		const more = await api( '/wp-json/zz/v1/schemaseed' );
		await go( '/wp-admin/options-permalink.php', 3000 );
		await go( '/wp-admin/options-permalink.php', 3000 );
		Object.assign( more, await api( '/wp-json/zz/v1/schemaseed' ) );
		console.log( 'schema urls ' + JSON.stringify( more ) );
		Object.assign( pages, {
			product: more.product,
			'product category': more.category,
			shop: more.shop,
			cart: more.cart,
			'help article': more.article,
			'help category': more.articlecat,
		} );
	}
	const expect = {
		home: 'WebSite',
		'forum topic': 'DiscussionForumPosting',
		forum: 'CollectionPage',
		'player profile': 'Person',
		team: 'SportsTeam',
		product: 'Product',
		'product category': 'ItemList',
		shop: 'CollectionPage',
		'help article': 'TechArticle',
		'help category': 'CollectionPage',
	};
	const seoPlugin = process.env.SEO_PLUGIN || 'none';
	for ( const [ label, path ] of Object.entries( pages ) ) {
		if ( ! path ) continue;
		const got = await fe( async ( u ) => {
			const html = await (
				await fetch( u, { credentials: 'omit' } )
			).text();
			const d = new DOMParser().parseFromString( html, 'text/html' );
			const scripts = [
				...d.querySelectorAll( 'script[type="application/ld+json"]' ),
			];
			const nodes = [];
			let bad = 0;
			for ( const x of scripts ) {
				try {
					const j = JSON.parse( x.textContent );
					nodes.push(
						...( Array.isArray( j ) ? j : j[ '@graph' ] || [ j ] )
					);
				} catch ( e ) {
					bad++;
				}
			}
			const ids = {};
			for ( const n of nodes )
				if ( n && n[ '@id' ] )
					ids[ n[ '@id' ] ] = ( ids[ n[ '@id' ] ] || 0 ) + 1;
			const refs = new Set();
			const walk = ( v ) => {
				if ( Array.isArray( v ) ) v.forEach( walk );
				else if ( v && typeof v === 'object' ) {
					const keys = Object.keys( v );
					if ( keys.length === 1 && keys[ 0 ] === '@id' )
						refs.add( v[ '@id' ] );
					else keys.forEach( ( k ) => walk( v[ k ] ) );
				}
			};
			walk( nodes );
			const count = ( sel ) => d.querySelectorAll( sel ).length;
			return {
				scripts: scripts.length,
				bad,
				types: nodes.flatMap( ( n ) => [ n[ '@type' ] ].flat() ),
				dupIds: Object.keys( ids ).filter( ( k ) => ids[ k ] > 1 ),
				unresolved: [ ...refs ].filter( ( r ) => ! ids[ r ] ),
				ogTitle: count( 'meta[property="og:title"]' ),
				description: count( 'meta[name="description"]' ),
				canonical: count( 'link[rel="canonical"]' ),
				robots: d.querySelector( 'meta[name="robots"]' )?.content || '',
				nodeIds: nodes.map( ( n ) => [
					[ n[ '@type' ] ].flat().join( '+' ),
					n[ '@id' ],
				] ),
				ogDesc: count( 'meta[property="og:description"]' ),
				ogImage: count( 'meta[property="og:image"]' ),
				twCard: count( 'meta[name="twitter:card"]' ),
				twTitle: count( 'meta[name="twitter:title"]' ),
				title: d.title.slice( 0, 90 ),
				canonicalUrl:
					d.querySelector( 'link[rel="canonical"]' )?.href || '',
				ogUrl:
					d.querySelector( 'meta[property="og:url"]' )?.content || '',
				ogTitleText: (
					d.querySelector( 'meta[property="og:title"]' )?.content ||
					''
				).slice( 0, 90 ),
				descText: (
					d.querySelector( 'meta[name="description"]' )?.content || ''
				).slice( 0, 70 ),
				ogDescText: (
					d.querySelector( 'meta[property="og:description"]' )
						?.content || ''
				).slice( 0, 70 ),
			};
		}, root + path );
		console.log(
			'SCHEMA ' + seoPlugin + ' ' + label + ' ' + JSON.stringify( got )
		);
		// Every page that has schema has at least one script, and it parses. The cart is kept out of search results and carries none.
		result(
			label + ': has JSON-LD, and it is valid',
			got.bad === 0 && ( label === 'cart' || got.scripts >= 1 ),
			JSON.stringify( [ got.scripts, got.bad ] )
		);
		if ( expect[ label ] )
			result(
				label + ': has ' + expect[ label ],
				got.types.includes( expect[ label ] ),
				got.types.join( ',' )
			);
		result(
			label + ': no node appears twice',
			got.dupIds.length === 0,
			got.dupIds.join( ' ' )
		);
		result(
			label + ': every reference resolves',
			got.unresolved.length === 0,
			got.unresolved.join( ' ' )
		);
		if ( seoPlugin === 'none' )
			result( label + ': one graph', got.scripts <= 1, got.scripts );
		result(
			label + ': one og:title and at most one description and canonical',
			got.ogTitle <= 1 && got.description <= 1 && got.canonical <= 1,
			JSON.stringify( [ got.ogTitle, got.description, got.canonical ] )
		);
		// Without an SEO plugin every shareable page prints the complete preview set, for Facebook and the rest (og:) and for X (twitter:).
		if (
			seoPlugin === 'none' &&
			[
				'forum topic',
				'player profile',
				'team',
				'group',
				'product',
				'help article',
			].includes( label )
		)
			result(
				label +
					': link preview tags (og:title, og:description, X card)',
				got.ogTitle === 1 &&
					got.ogDesc === 1 &&
					got.twCard === 1 &&
					got.twTitle === 1,
				JSON.stringify( [
					got.ogTitle,
					got.ogDesc,
					got.twCard,
					got.twTitle,
				] )
			);
		if ( label === 'player profile' ) {
			// Rank Math and All in One SEO print no social tags at all on this page in a fresh install, so there is nothing to give a picture to.
			const prints = got.ogTitle >= 1;
			result(
				label +
					': has a picture in its link preview' +
					( prints
						? ''
						: ' (not checked: the SEO plugin prints no social tags on this page)' ),
				! prints || got.ogImage >= 1,
				JSON.stringify( [ got.ogImage, got.ogUrl ] )
			);
			result(
				label +
					': has a description in its link preview' +
					( prints
						? ''
						: ' (not checked: the SEO plugin prints no social tags on this page)' ),
				! prints || got.ogDesc >= 1,
				JSON.stringify( [ got.ogDesc, got.ogDescText ] )
			);
		}
		if ( label === 'cart' )
			result(
				'cart: kept out of search results',
				/noindex/.test( got.robots ),
				got.robots
			);
	}
} );
// Support Desk: every screen a customer and staff see, opened as each person, plus a ticket opened, answered and noted through the real forms.
if ( addons.includes( 'clanbite-support-desk' ) ) {
	await run( 'supportdesk', async () => {
		const sd = await api( '/wp-json/zz/v1/sdseed' );
		await go( '/wp-admin/options-permalink.php', 3000 );
		await go( '/wp-admin/options-permalink.php', 3000 );
		Object.assign( sd, await api( '/wp-json/zz/v1/sdseed' ) );
		console.log( 'sd urls ' + JSON.stringify( sd ).slice( 0, 700 ) );
		const as = ( path, user ) =>
			path + ( path.includes( '?' ) ? '&' : '?' ) + 'zz_as=' + user;
		const BAD =
			/Fatal error|critical error|Uncaught|Warning:|Notice:|Deprecated:|Undefined (variable|array key|property|index)|Call to undefined|Stack trace/i;
		// [label, user, path, what the page must say, what it must not say]
		const screens = [
			[
				'customer home',
				'zzreader',
				sd.support,
				/Zz cannot sign in/,
				null,
			],
			[
				'customer solved ticket',
				'zzreader',
				sd.csolved,
				/Zz second ticket body/,
				null,
			],
			[
				'customer new ticket',
				'zzreader',
				sd.new,
				/How can we help/,
				null,
			],
			[
				'customer ticket',
				'zzreader',
				sd.cticket,
				/Zz customer first message[\s\S]*Zz public staff reply[\s\S]*Zz customer follow-up/,
				/Zz PRIVATE staff note/,
			],
			[
				'customer ticket not found',
				'zzreader',
				sd.missing,
				/./,
				/Zz PRIVATE/,
			],
			[
				'customer at the staff desk',
				'zzreader',
				sd.staff,
				/./,
				/Zz PRIVATE|Zz cannot sign in/,
			],
			[
				'staff queue (manager)',
				'admin',
				sd.staff,
				/Zz cannot sign in/,
				null,
			],
			[
				'staff ticket (manager)',
				'admin',
				sd.sticket,
				/Zz customer first message[\s\S]*Zz PRIVATE staff note/,
				null,
			],
			[ 'staff reports (manager)', 'admin', sd.reports, /./, null ],
			[ 'staff canned replies', 'admin', sd.canned, /Zz greeting/, null ],
			[
				'staff queue (agent)',
				'zzagent',
				sd.staff,
				/Zz cannot sign in/,
				null,
			],
			[
				'staff ticket (agent)',
				'zzagent',
				sd.sticket,
				/Zz PRIVATE staff note/,
				null,
			],
			[ 'staff reports (agent)', 'zzagent', sd.reports, /./, null ],
		];
		for ( const [ label, user, path, want, deny ] of screens ) {
			await go( as( path, user ), 6500 );
			const page = await fe( () => ( {
				text: document.body.innerText.replace( /\s+/g, ' ' ),
				main: (
					document.querySelector( 'main' ) || document.body
				).innerText.replace( /\s+/g, ' ' ),
				h1: document.querySelectorAll( 'h1' ).length,
			} ) );
			const file = 'sd-' + label.replace( /[^a-z]+/gi, '-' );
			await shot( file );
			result(
				label + ': no PHP error on the page',
				! BAD.test( page.text ),
				page.text.match( BAD )?.[ 0 ]
			);
			result(
				label + ': shows what it should',
				want.test( page.main ),
				page.main.slice( 0, 220 )
			);
			if ( deny )
				result(
					label + ': hides what it must not show',
					! deny.test( page.text ),
					page.text.match( deny )?.[ 0 ]
				);
		}

		// A signed-out visitor: the support page and the recovery form load, and no ticket is shown.
		const guest = await fe( async ( u ) => {
			const r = await fetch( u, { credentials: 'omit' } );
			const t = await r.text();
			return {
				status: r.status,
				bad: /Fatal error|critical error|Uncaught|Undefined variable/i.test(
					t
				),
				leaked: /Zz cannot sign in|Zz PRIVATE/.test( t ),
				noindex: /noindex/.test( t ),
			};
		}, root + sd.support );
		result(
			'signed-out support page: loads, leaks no ticket, stays out of search results',
			guest.status === 200 &&
				! guest.bad &&
				! guest.leaked &&
				guest.noindex,
			JSON.stringify( guest )
		);

		// Open a ticket through the real form.
		await go( as( sd.new, 'zzreader' ), 6500 );
		await fill( '#sd-subject', 'Zz opened in the browser' );
		await fill( '#sd-field_steps', 'Zz browser step' );
		await fill( '#sd-body', 'Zz message typed into the form.' );
		await press( 'Send ticket' );
		await wait( 9000 );
		await find();
		const created = await text( 'main', 500 );
		result(
			"a ticket sent through the form appears on the customer's ticket page",
			/Zz opened in the browser/.test( created ) &&
				/Zz message typed into the form/.test( created ),
			created
		);
		await shot( 'sd-created' );

		// Reply as the customer.
		await go( as( sd.cticket, 'zzreader' ), 6500 );
		await fill( '#sd-body', 'Zz second follow-up from the form.' );
		await press( 'Send reply' );
		await wait( 8000 );
		await find();
		result(
			'a reply from the customer shows in the thread',
			/Zz second follow-up from the form/.test(
				await text( 'main', 2000 )
			)
		);

		// Answer and add a private note as staff; the customer must see the answer and never the note.
		await go( as( sd.sticket, 'admin' ), 6500 );
		await fill( '#sd-body', 'Zz staff answer from the form.' );
		await press( '^Send$', 'main' );
		await wait( 8000 );
		await find();
		await go( as( sd.sticket, 'admin' ), 6500 );
		await fe( () =>
			document
				.querySelector( 'input[name="kind"][value="note"]' )
				?.click()
		);
		await fill( '#sd-body', 'Zz second PRIVATE note from the form.' );
		await press( '^Send$', 'main' );
		await wait( 8000 );
		await find();
		const staffView = await ( async () => {
			await go( as( sd.sticket, 'admin' ), 6500 );
			return text( 'main', 4000 );
		} )();
		result(
			'staff see their answer and their note',
			/Zz staff answer from the form/.test( staffView ) &&
				/Zz second PRIVATE note from the form/.test( staffView ),
			staffView.slice( 0, 300 )
		);
		await go( as( sd.cticket, 'zzreader' ), 6500 );
		const custView = await text( 'main', 4000 );
		result(
			'the customer sees the answer and not the private note',
			/Zz staff answer from the form/.test( custView ) &&
				! /PRIVATE/.test( custView ),
			custView.slice( 0, 300 )
		);
	} );
}
// Support Desk, the rest: a file attached and who may download it, solving, rating and reopening, staff changes, merging, hiding, blocking,
// the queue's search and bulk actions, canned replies, reports and their export, and a signed-out visitor from first message to recovery.
if ( addons.includes( 'clanbite-support-desk' ) ) {
	await run( 'supportdesk2', async () => {
		const base = await api( '/wp-json/zz/v1/sdseed' );
		await go( '/wp-admin/options-permalink.php', 3000 );
		await go( '/wp-admin/options-permalink.php', 3000 );
		const sd = Object.assign( base, await api( '/wp-json/zz/v1/sdseed' ) );
		const more = await api( '/wp-json/zz/v1/sd2seed?topic=' + sd.topic );
		console.log( 'sd2 urls ' + JSON.stringify( more ).slice( 0, 700 ) );
		await api( '/wp-json/zz/v1/mails?clear=1' );
		const BAD =
			/Fatal error|critical error|Uncaught|Warning:|Notice:|Deprecated:|Undefined (variable|array key|property|index)|Call to undefined|Stack trace/i;
		const as = ( path, user ) =>
			path + ( path.includes( '?' ) ? '&' : '?' ) + 'zz_as=' + user;
		const now = () =>
			fe( () => ( {
				text: document.body.innerText.replace( /\s+/g, ' ' ),
				main: (
					document.querySelector( 'main' ) || document.body
				).innerText.replace( /\s+/g, ' ' ),
				notice:
					document
						.querySelector( '.clanbite-sd__notice' )
						?.innerText.replace( /\s+/g, ' ' ) || '',
				url: location.href,
			} ) );
		const visit = async ( path, user, settle = 6500 ) => {
			await go( as( path, user ), settle );
			return now();
		};
		const clean = ( label, page ) =>
			result(
				label + ': no PHP error on the page',
				! BAD.test( page.text ),
				page.text.match( BAD )?.[ 0 ]
			);
		// Pick an option of a select by its words, as a person would.
		const choose = ( selector, label ) =>
			fe(
				( selector, label ) => {
					const el = document.querySelector( selector );
					const o =
						el &&
						[ ...el.options ].find( ( x ) =>
							new RegExp( label, 'i' ).test( x.textContent )
						);
					if ( ! o ) return false;
					el.value = o.value;
					el.dispatchEvent(
						new Event( 'change', { bubbles: true } )
					);
					return o.textContent.trim();
				},
				selector,
				label
			);
		const submit = async ( pattern ) => {
			const ok = await press( pattern );
			await wait( 8500 );
			await find();
			return ok;
		};
		// Sections of a ticket's side panel are collapsed until a person opens them; a button inside one cannot be pressed before.
		const openAll = () =>
			fe( () =>
				document
					.querySelectorAll( 'details' )
					.forEach( ( d ) => ( d.open = true ) )
			);
		const fetchFile = ( u ) =>
			fe( async ( u ) => {
				try {
					const r = await fetch( u, { credentials: 'include' } );
					return {
						status: r.status,
						type: r.headers.get( 'content-type' ) || '',
						disp: r.headers.get( 'content-disposition' ) || '',
						body: ( await r.text() ).slice( 0, 400 ),
					};
				} catch ( e ) {
					return { status: 0, type: '', disp: '', body: String( e ) };
				}
			}, u );

		// ---- A customer: a file, its download rules, solve, rate, reopen.
		fs.writeFileSync( out + 'zz-attachment.txt', 'zz attachment body' );
		let pg = await visit( more.attach_c, 'zzreader' );
		await fill( '#sd-body', 'Zz reply with a file.' );
		await (
			await f.$( '#sd-files' )
		).uploadFile( out + 'zz-attachment.txt' );
		await submit( '^Send reply$' );
		pg = await now();
		clean( 'ticket after a reply with a file', pg );
		result(
			'a reply with a file shows the reply and the file name',
			/Zz reply with a file/.test( pg.main ) &&
				/zz-attachment\.txt/.test( pg.main ),
			pg.main.slice( 0, 300 )
		);
		await shot( 'sd2-attachment' );
		const link = await fe(
			() =>
				[ ...document.querySelectorAll( 'main a' ) ].find( ( a ) =>
					/zz-attachment\.txt/.test( a.textContent )
				)?.href || ''
		);
		let got = await fetchFile( link );
		result(
			'the customer can download their own file, as a download',
			got.status === 200 &&
				/zz attachment body/.test( got.body ) &&
				/attachment/i.test( got.disp ),
			JSON.stringify( got )
		);
		for ( const [ who, label ] of [
			[ 'zzother', 'another customer' ],
			[ 'nobody', 'a signed-out visitor' ],
		] ) {
			await go( as( '/', who ), 4000 );
			got = await fetchFile( link );
			result(
				label + ' cannot download it',
				! /zz attachment body/.test( got.body ),
				JSON.stringify( got )
			);
		}
		await go( as( '/', 'admin' ), 4000 );
		got = await fetchFile( link );
		result(
			'staff can download it',
			got.status === 200 && /zz attachment body/.test( got.body ),
			JSON.stringify( got )
		);

		pg = await visit( more.attach_c, 'zzreader' );
		await submit( '^Mark as solved$' );
		pg = await now();
		clean( 'solved ticket', pg );
		const rating = await fe(
			() => !! document.querySelector( 'input[name="rating"]' )
		);
		result(
			'marking a ticket solved asks the customer for a rating',
			rating,
			pg.main.slice( 0, 300 )
		);
		await fe( () =>
			document.querySelector( 'input[name="rating"][value="5"]' )?.click()
		);
		await fill( '#sd-comment', 'Zz thanks, it is fixed.' );
		await submit( '^Send rating$' );
		pg = await now();
		result(
			'a rating is thanked',
			/Thank you for your feedback/.test( pg.notice + pg.main ),
			pg.notice + ' | ' + pg.main.slice( 0, 200 )
		);
		await submit( '^Reopen ticket$' );
		pg = await now();
		result(
			'a solved ticket can be reopened',
			await fe( () =>
				[ ...document.querySelectorAll( 'main button' ) ].some( ( b ) =>
					/Mark as solved/.test( b.innerText )
				)
			),
			pg.main.slice( 0, 200 )
		);

		// ---- Staff: change details, status, insert a canned reply, merge, hide.
		pg = await visit( more.actions_s, 'admin' );
		await choose( '#sd-priority', 'High|Urgent' );
		await fill( '#sd-tags', 'zz-tag, zz-second' );
		await choose( '#sd-assignee', 'admin' );
		await submit( '^Save details$' );
		pg = await now();
		clean( 'ticket after saving details', pg );
		const savedTags = await fe(
			() => document.querySelector( '#sd-tags' )?.value || ''
		);
		result(
			'saved details keep their tags and priority',
			/Saved\./.test( pg.notice ) &&
				/zz-tag/.test( savedTags ) &&
				/Urgent|High/.test( pg.main ),
			pg.notice + ' | tags: ' + savedTags
		);
		await choose( '#sd-set-status', 'On hold' );
		await submit( '^Change status$' );
		pg = await now();
		result(
			'a status change shows',
			/Saved\./.test( pg.notice ) && /On hold/i.test( pg.main ),
			pg.notice + ' | ' + pg.main.slice( 0, 250 )
		);
		await choose( '#sd-canned', 'Zz greeting' );
		await press( '^Insert$' );
		await wait( 3500 );
		const inserted = await fe(
			() => document.querySelector( '#sd-body' )?.value || ''
		);
		result(
			'inserting a canned reply fills the message',
			/Hello from Zz support/.test( inserted ),
			inserted
		);

		pg = await visit( more.merge_s, 'admin' );
		await openAll();
		await fill( '#sd-target', String( more.actions ) );
		await submit( '^Merge$' );
		pg = await now();
		clean( 'merged ticket', pg );
		result(
			'merging says so, and the source ticket points to the other',
			/The tickets were merged/.test( pg.notice + pg.main ) ||
				/Merged into another ticket/.test( pg.main ),
			pg.notice + ' | ' + pg.main.slice( 0, 250 )
		);
		pg = await visit( more.actions_s, 'admin' );
		result(
			'the target ticket now holds the merged message',
			/Zz body of merge/.test( pg.main ),
			pg.main.slice( 0, 300 )
		);
		await shot( 'sd2-merged' );
		pg = await visit( more.merge_c, 'zzreader' );
		clean( 'merged ticket as its customer', pg );

		pg = await visit( more.actions_s, 'admin' );
		await openAll();
		const hidden = await choose( '#sd-hide-user', 'zzagent' );
		if ( hidden ) {
			await submit( '^Hide this ticket$' );
			pg = await now();
			result(
				'hiding a ticket from an agent says so',
				/can no longer see this ticket/.test( pg.notice + pg.main ),
				pg.notice + ' | ' + pg.main.slice( 0, 200 )
			);
			pg = await visit( more.actions_s, 'zzagent' );
			clean( 'a hidden ticket as that agent', pg );
			result(
				'the agent can no longer open it',
				! /Zz staff actions ticket/.test( pg.main ),
				pg.main.slice( 0, 200 )
			);
		} else {
			result(
				'the Hide choice lists the agent',
				false,
				'no #sd-hide-user option for zzagent'
			);
		}

		// ---- Blocking a customer.
		pg = await visit( more.blocked_s, 'admin' );
		await submit( 'Block new tickets from this person' );
		pg = await now();
		result(
			'blocking a person is saved',
			/Saved\./.test( pg.notice ) ||
				/Allow new tickets from this person/.test( pg.main ),
			pg.notice + ' | ' + pg.main.slice( -200 )
		);
		await go( as( sd.new, 'zzother' ), 6500 );
		await fill( '#sd-subject', 'Zz should never exist' );
		await fill( '#sd-field_steps', 'Zz x' );
		await fill( '#sd-body', 'Zz blocked person tries to write.' );
		await submit( '^Send ticket$' );
		pg = await now();
		clean( 'a blocked person sending a ticket', pg );
		result(
			'a blocked person cannot open a ticket',
			! /Your ticket was sent/.test( pg.notice + pg.main ),
			pg.notice + ' | ' + pg.main.slice( 0, 200 )
		);
		pg = await visit( more.blocked_s, 'admin' );
		await submit( 'Allow new tickets from this person' );
		pg = await now();
		result(
			'and can be allowed again',
			/Saved\./.test( pg.notice ) ||
				/Block new tickets from this person/.test( pg.main ),
			pg.notice
		);

		// ---- The queue: search and bulk actions.
		await go( as( sd.staff, 'admin' ), 6500 );
		await fill( '#sd-search', 'Zz bulk' );
		await submit( '^Filter$' );
		pg = await now();
		clean( 'a searched queue', pg );
		result(
			'searching the queue finds the matching tickets only',
			/Zz bulk one/.test( pg.main ) &&
				/Zz bulk two/.test( pg.main ) &&
				! /Zz cannot sign in/.test( pg.main ),
			pg.main.slice( 0, 300 )
		);
		await fe( () =>
			document
				.querySelectorAll( 'input[name="tickets[]"]' )
				.forEach( ( c ) => c.click() )
		);
		await choose( '#sd-bulk', 'Mark solved' );
		await submit( '^Apply$' );
		pg = await now();
		result(
			'a bulk action says what it did',
			/selected tickets were updated/.test( pg.notice + pg.main ),
			pg.notice + ' | ' + pg.main.slice( 0, 200 )
		);
		pg = await visit( more.bulk1_c, 'zzreader' );
		result(
			'and the tickets changed',
			/Solved/i.test( pg.main ),
			pg.main.slice( 0, 200 )
		);

		// ---- Canned replies: add one and delete it.
		await go( as( sd.canned, 'admin' ), 6500 );
		await fill( '#sd-title', 'Zz second reply' );
		await fill( '#sd-body', 'Zz second canned body.' );
		await submit( '^Save reply$' );
		pg = await now();
		clean( 'canned replies after saving', pg );
		result(
			'a new canned reply is saved and listed',
			/Canned replies saved/.test( pg.notice ) &&
				/Zz second reply/.test( pg.main ),
			pg.notice + ' | ' + pg.main.slice( 0, 250 )
		);
		await shot( 'sd2-canned' );
		await fe( () =>
			[ ...document.querySelectorAll( 'main button' ) ]
				.find( ( b ) =>
					/Delete Zz second reply/.test(
						b.getAttribute( 'aria-label' ) || ''
					)
				)
				?.click()
		);
		await wait( 8500 );
		await find();
		pg = await now();
		result(
			'and can be deleted',
			! /Zz second reply/.test( pg.main ) &&
				/Zz greeting/.test( pg.main ),
			pg.main.slice( 0, 250 )
		);

		// ---- Reports with data, and the export.
		pg = await visit( sd.reports, 'admin' );
		clean( 'reports with data', pg );
		await shot( 'sd2-reports' );
		const csv = await fe( async () => {
			const a = [ ...document.querySelectorAll( 'main a' ) ].find(
				( x ) => /Download CSV/.test( x.textContent )
			);
			if ( ! a ) return null;
			const r = await fetch( a.href, { credentials: 'include' } );
			return {
				status: r.status,
				type: r.headers.get( 'content-type' ) || '',
				body: ( await r.text() ).slice( 0, 500 ),
			};
		} );
		result(
			'the report export is a CSV of the tickets',
			!! csv &&
				csv.status === 200 &&
				/csv/i.test( csv.type ) &&
				/Ticket/.test( csv.body ) &&
				/Zz cannot sign in/.test( csv.body ),
			JSON.stringify( csv )
		);
		pg = await visit( sd.reports, 'zzagent' );
		clean( 'reports as an agent', pg );

		// ---- A signed-out visitor.
		await go( as( sd.new, 'nobody' ), 6500 );
		await fill( '#sd-name', 'Zz Guest' );
		await fill( '#sd-email', 'zzguest@example.invalid' );
		await fill( '#sd-subject', 'Zz guest ticket' );
		await fill( '#sd-field_steps', 'Zz guest steps' );
		await fill( '#sd-body', 'Zz guest message.' );
		await submit( '^Send ticket$' );
		pg = await now();
		clean( 'a guest sending a ticket', pg );
		result(
			'a guest is told to check their email',
			/Check your email/.test( pg.notice + pg.main ),
			pg.notice + ' | ' + pg.main.slice( 0, 250 )
		);
		await shot( 'sd2-guest-sent' );
		const mails = await api( '/wp-json/zz/v1/mails' );
		const verifyMail = ( Array.isArray( mails ) ? mails : [] ).find(
			( m ) =>
				/zzguest@/.test( JSON.stringify( m.to ) ) &&
				/sd_verify=/.test( m.message )
		);
		const verifyLink =
			verifyMail?.message.match(
				/https?:\/\/[^\s"<>]*sd_verify=[A-Za-z0-9_-]+/
			)?.[ 0 ] || '';
		result(
			'an email with a confirmation link was sent to the guest',
			!! verifyLink,
			JSON.stringify( mails ).slice( 0, 300 )
		);
		if ( verifyLink ) {
			const rel = verifyLink.startsWith( root )
				? verifyLink.slice( root.length )
				: new URL( verifyLink ).pathname.replace(
						/^\/scope:[^/]+/,
						''
					) + new URL( verifyLink ).search;
			await go( rel, 6500 );
			pg = await now();
			clean( 'the confirmation page', pg );
			result(
				'the link asks the guest to confirm (opening it changes nothing)',
				/Confirm and send/.test( pg.main ),
				pg.main.slice( 0, 200 )
			);
			await submit( '^Confirm and send$' );
			pg = await now();
			clean( 'a confirmed guest ticket', pg );
			result(
				'confirming sends the ticket and shows it to the guest',
				/Zz guest ticket/.test( pg.main ),
				pg.notice + ' | ' + pg.main.slice( 0, 250 )
			);
			await shot( 'sd2-guest-ticket' );
		}
		await api( '/wp-json/zz/v1/mails?clear=1' );
		await go( as( '/support/?sd=recover', 'nobody' ), 6500 );
		await fill( '#sd-email', 'zzguest@example.invalid' );
		await submit( '^Email me my links$' );
		await api( '/wp-json/zz/v1/runcron' );
		pg = await now();
		clean( 'guest recovery', pg );
		result(
			'asking for links says so without revealing anything',
			/emailed links to them|If that address has tickets/.test(
				pg.notice + pg.main
			),
			pg.notice + ' | ' + pg.main.slice( 0, 200 )
		);
		const recMails = await api( '/wp-json/zz/v1/mails' );
		const recLink =
			( Array.isArray( recMails ) ? recMails : [] )
				.map(
					( m ) =>
						m.message.match(
							/https?:\/\/[^\s"<>]*sd_key=[A-Za-z0-9_-]+/
						)?.[ 0 ]
				)
				.find( Boolean ) || '';
		result(
			"the recovery email carries a link to the guest's ticket",
			!! recLink,
			JSON.stringify( recMails ).slice( 0, 300 )
		);
		if ( recLink ) {
			const rel = recLink.startsWith( root )
				? recLink.slice( root.length )
				: new URL( recLink ).pathname.replace( /^\/scope:[^/]+/, '' ) +
					new URL( recLink ).search;
			await go( rel, 6500 );
			pg = await now();
			clean( 'a guest ticket opened from a link', pg );
			result(
				"the link opens the guest's ticket",
				/Zz guest/.test( pg.main ),
				pg.main.slice( 0, 250 )
			);
		}
		pg = await visit( sd.staff, 'admin' );
		result(
			'staff see the guest ticket in their queue',
			/Zz guest ticket/.test( pg.main ),
			pg.main.slice( 0, 250 )
		);
		pg = await visit( '/support/?sd=new', 'zzreader' );
		clean( 'choosing a topic', pg );
		result(
			'a new ticket without a topic asks for one',
			/Zz Account help/.test( pg.main ),
			pg.main.slice( 0, 250 )
		);
		pg = await visit( sd.support, 'zzreader' );
		result(
			"the customer's own list is not cluttered by other people's tickets",
			! /Zz other customer ticket/.test( pg.main ),
			pg.main.slice( 0, 250 )
		);
	} );
}
// Support Desk with Clanbite Shop: topics that need a purchase, which purchases qualify, the purchase on a ticket and in the staff panel, and
// the "Get support with this order" link on the Shop's orders screen.
if (
	addons.includes( 'clanbite-support-desk' ) &&
	addons.includes( 'clanbite-shop' )
) {
	await run( 'supportshop', async () => {
		const sd = await api( '/wp-json/zz/v1/sdseed' );
		await go( '/wp-admin/options-permalink.php', 3000 );
		await go( '/wp-admin/options-permalink.php', 3000 );
		const shop = await api( '/wp-json/zz/v1/sdshopseed' );
		console.log( 'sd shop urls ' + JSON.stringify( shop ).slice( 0, 700 ) );
		const BAD =
			/Fatal error|critical error|Uncaught|Warning:|Notice:|Deprecated:|Undefined (variable|array key|property|index)|Call to undefined|Stack trace/i;
		const as = ( path, user ) =>
			path + ( path.includes( '?' ) ? '&' : '?' ) + 'zz_as=' + user;
		const now = () =>
			fe( () => ( {
				text: document.body.innerText.replace( /\s+/g, ' ' ),
				main: (
					document.querySelector( 'main' ) || document.body
				).innerText.replace( /\s+/g, ' ' ),
				notice:
					document
						.querySelector( '.clanbite-sd__notice' )
						?.innerText.replace( /\s+/g, ' ' ) || '',
				url: location.href,
			} ) );
		const visit = async ( path, user, settle = 6500 ) => {
			await go( as( path, user ), settle );
			return now();
		};
		const clean = ( label, page ) =>
			result(
				label + ': no PHP error on the page',
				! BAD.test( page.text ),
				page.text.match( BAD )?.[ 0 ]
			);
		const choose = ( selector, label ) =>
			fe(
				( selector, label ) => {
					const el = document.querySelector( selector );
					const o =
						el &&
						[ ...el.options ].find( ( x ) =>
							new RegExp( label, 'i' ).test( x.textContent )
						);
					if ( ! o ) return false;
					el.value = o.value;
					el.dispatchEvent(
						new Event( 'change', { bubbles: true } )
					);
					return o.textContent.trim();
				},
				selector,
				label
			);
		const submit = async ( pattern ) => {
			const ok = await press( pattern );
			await wait( 8500 );
			await find();
			return ok;
		};
		const openAll = () =>
			fe( () =>
				document
					.querySelectorAll( 'details' )
					.forEach( ( d ) => ( d.open = true ) )
			);
		const optionTexts = ( selector ) =>
			fe(
				( selector ) =>
					[
						...( document.querySelector( selector )?.options ||
							[] ),
					].map( ( o ) => o.textContent.trim() ),
				selector
			);
		const fillTicket = async ( subject ) => {
			await fill( '#sd-subject', subject );
			await fill( '#sd-field_steps', 'Zz shop steps' );
			await fill( '#sd-body', 'Zz shop ticket body.' );
		};

		// ---- Someone with no purchases.
		let pg = await visit( shop.chooser, 'zzoutsider' );
		clean( 'topic chooser without purchases', pg );
		result(
			'the chooser lists topics and says which ones need a purchase',
			/Zz Headset support/.test( pg.main ) &&
				/Zz Account help/.test( pg.main ) &&
				/Not available on your account/.test( pg.main ),
			pg.main.slice( 0, 400 )
		);
		await shot( 'sd-shop-chooser-outsider' );
		pg = await visit( shop.prod_form, 'zzoutsider' );
		clean( 'a purchase-only topic without a purchase', pg );
		result(
			'a topic that needs a purchase is closed to someone with none, in words',
			/qualifying purchase|could not find one/i.test( pg.main ) &&
				! ( await fe( () => !! document.querySelector( '#sd-body' ) ) ),
			pg.main.slice( 0, 300 )
		);
		pg = await visit( shop.sub_form, 'zzoutsider' );
		result(
			'so is a subscription topic',
			/qualifying purchase|could not find one/i.test( pg.main ) &&
				! ( await fe( () => !! document.querySelector( '#sd-body' ) ) ),
			pg.main.slice( 0, 300 )
		);

		// ---- A customer with purchases.
		pg = await visit( shop.chooser, 'zzbuyer' );
		clean( 'topic chooser with purchases', pg );
		result(
			'nothing is marked unavailable for someone who qualifies',
			/Zz Headset support/.test( pg.main ) &&
				/Zz Members support/.test( pg.main ) &&
				! /Not available on your account/.test( pg.main ),
			pg.main.slice( 0, 400 )
		);
		for ( const [ label, path ] of [
			[ 'any purchase', shop.any_form ],
			[ 'subscription', shop.sub_form ],
		] ) {
			pg = await visit( path, 'zzbuyer' );
			clean( 'a ' + label + ' topic form', pg );
			result(
				'a customer who qualifies gets the ' + label + ' form',
				await fe( () => !! document.querySelector( '#sd-body' ) ),
				pg.main.slice( 0, 200 )
			);
		}
		pg = await visit( shop.prod_form, 'zzbuyer' );
		clean( 'a product topic form', pg );
		const options = await optionTexts( '#sd-purchase' );
		result(
			'the purchase list holds the paid order of the product',
			options.some( ( o ) => /Zz Headset/.test( o ) ),
			JSON.stringify( options )
		);
		result(
			"and no refunded, unpaid or other person's order",
			! options.some( ( o ) =>
				/Zz Refunded Thing|Zz Unpaid Thing|Zz Guest Item/.test( o )
			),
			JSON.stringify( options )
		);
		await shot( 'sd-shop-form' );
		await choose( '#sd-purchase', 'Zz Headset' );
		await fillTicket( 'Zz about my headset' );
		await submit( '^Send ticket$' );
		pg = await now();
		clean( 'a ticket about a purchase', pg );
		const ticketId = ( pg.url.match( /sd_ticket=(\d+)/ ) || [] )[ 1 ] || '';
		result(
			'the ticket is sent and names the purchase',
			/Zz about my headset/.test( pg.main ) &&
				/Zz Headset/.test( pg.main ),
			pg.main.slice( 0, 300 )
		);
		await shot( 'sd-shop-ticket' );

		// Someone else's order cannot be attached by changing the form.
		await go( as( shop.prod_form, 'zzbuyer' ), 6500 );
		await fe( ( value ) => {
			const el = document.querySelector( '#sd-purchase' );
			const o = document.createElement( 'option' );
			o.value = value;
			o.textContent = 'forged';
			el.appendChild( o );
			el.value = value;
		}, 'clanbite_shop|' + shop.o_gst );
		await fillTicket( 'Zz forged purchase' );
		await submit( '^Send ticket$' );
		pg = await now();
		clean( 'a ticket with a forged purchase', pg );
		result(
			"another person's order is never attached to the ticket",
			! /Zz Guest Item/.test( pg.text ),
			pg.main.slice( 0, 300 )
		);

		// ---- Staff see what the customer bought.
		if ( ticketId ) {
			const staffUrl = sd.staff + '?sd=ticket&sd_ticket=' + ticketId;
			pg = await visit( staffUrl, 'admin' );
			clean( 'the staff ticket with a purchase', pg );
			result(
				'staff see the purchase the ticket is about',
				/About:[^]*Zz Headset/.test( pg.main ),
				pg.main.slice( 0, 400 )
			);
			result(
				"and the customer's paid and subscribed purchases",
				/Zz Membership/.test( pg.main ),
				pg.main.slice( 0, 500 )
			);
			result(
				'but not a refunded or unpaid one',
				! /Zz Refunded Thing|Zz Unpaid Thing/.test( pg.main ),
				pg.main.slice( 0, 500 )
			);
			await shot( 'sd-shop-staff-ticket' );
			const adminLink = await fe( () =>
				[ ...document.querySelectorAll( 'main a' ) ].some(
					( a ) =>
						/wp-admin/.test( a.href ) &&
						/Zz Headset|Order|#\d+/.test( a.textContent )
				)
			);
			result( 'a manager can open the order in the Shop', adminLink );
			pg = await visit( staffUrl, 'zzagent' );
			clean( 'the staff ticket with a purchase, as an agent', pg );
			const agentLink = await fe( () =>
				[ ...document.querySelectorAll( 'main a' ) ].some( ( a ) =>
					/wp-admin/.test( a.href )
				)
			);
			result(
				'an agent sees the purchases but gets no link into the Shop admin',
				/Zz Headset/.test( pg.main ) && ! agentLink,
				pg.main.slice( 0, 300 )
			);
		} else {
			result( 'the new ticket has an address', false, pg.url );
		}

		// ---- From the Shop: "Get support with this order".
		pg = await visit( shop.orders, 'zzbuyer', 8000 );
		console.log(
			'orders screen landed on ' +
				pg.url +
				' | ' +
				pg.main.slice( 0, 160 )
		);
		for ( const probe of [
			'/players/settings/',
			'/players/settings/purchases/',
			'/players/zzbuyer/',
		] ) {
			const here = await visit( probe, 'zzbuyer', 6000 );
			console.log(
				'probe ' +
					probe +
					' -> ' +
					here.url +
					' | ' +
					here.main.slice( 0, 120 )
			);
		}
		pg = await visit( shop.orders, 'zzbuyer', 8000 );
		clean( 'the Shop orders screen', pg );
		await openAll();
		const supportLink = await fe(
			() =>
				[ ...document.querySelectorAll( 'a' ) ].find( ( a ) =>
					/Get support with this order/.test( a.textContent )
				)?.href || ''
		);
		result(
			'an order offers a link to get support with it',
			/sd_purchase=/.test( supportLink ) && /sd=new/.test( supportLink ),
			supportLink || pg.main.slice( 0, 300 )
		);
		if ( supportLink ) {
			const rel = supportLink.startsWith( root )
				? supportLink.slice( root.length )
				: new URL( supportLink ).pathname.replace(
						/^\/scope:[^/]+/,
						''
					) + new URL( supportLink ).search;
			await go( rel, 6500 );
			pg = await now();
			clean( 'the support page opened from an order', pg );
			result(
				'the link opens the topic chooser',
				/Zz Headset support/.test( pg.main ),
				pg.main.slice( 0, 300 )
			);
		}
		pg = await visit( shop.pre_form, 'zzbuyer' );
		const chosen = await fe(
			() => document.querySelector( '#sd-purchase' )?.value || ''
		);
		result(
			'a form opened from an order has that order chosen',
			chosen === 'clanbite_shop|' + shop.o_head,
			chosen
		);

		// ---- The site-wide "customers only" setting.
		await api( '/wp-json/zz/v1/sdsetting?key=require_purchase&value=1' );
		pg = await visit( shop.def_form, 'zzoutsider' );
		clean( 'a default-access topic when purchases are required', pg );
		await fill( '#sd-subject', 'Zz needs a purchase' );
		await fill( '#sd-field_steps', 'Zz x' );
		await fill( '#sd-body', 'Zz without a purchase.' );
		await submit( '^Send ticket$' );
		pg = await now();
		result(
			'with purchases required, someone with none cannot open a ticket',
			! /Your ticket was sent/.test( pg.notice + pg.main ),
			pg.notice + ' | ' + pg.main.slice( 0, 300 )
		);
		pg = await visit( shop.def_form, 'zzbuyer' );
		result(
			'and someone with a purchase still can',
			await fe( () => !! document.querySelector( '#sd-body' ) ),
			pg.main.slice( 0, 200 )
		);
		await api( '/wp-json/zz/v1/sdsetting?key=require_purchase&value=0' );

		// ---- A signed-out visitor is told how purchases are checked.
		pg = await visit( shop.chooser, 'nobody' );
		clean( 'topic chooser signed out', pg );
		result(
			'a signed-out visitor is told purchases are checked by email',
			/For customers\. We check the purchase made with your email/.test(
				pg.main
			),
			pg.main.slice( 0, 400 )
		);
		result(
			'and is not offered a topic that does not allow guests',
			! /Zz Headset support|Zz Members support/.test( pg.main ),
			pg.main.slice( 0, 400 )
		);
	} );
}
// Screens that are not a post or a page of their own (a member's settings, a team's management) must show Clanbite's screen on every theme, not the
// theme's post list: a classic theme always has an index.php, which a template lookup can pick by mistake.
await run( 'settings', async () => {
	const as = ( path, user ) =>
		path + ( path.includes( '?' ) ? '&' : '?' ) + 'zz_as=' + user;
	const look = async ( path, user ) => {
		await go( as( path, user ), 7000 );
		return fe( () => ( {
			url: location.href,
			main: (
				document.querySelector( 'main' ) || document.body
			).innerText.replace( /\s+/g, ' ' ),
			body: document.body.innerText.replace( /\s+/g, ' ' ),
		} ) );
	};
	for ( const [ label, path, user, want ] of [
		[
			"a member's settings",
			'/players/settings/',
			'zzposter',
			/Profile|Account|Privacy|Settings/,
		],
		[
			"a member's account settings",
			'/players/settings/account/',
			'zzposter',
			/Account|Email|Password|Settings/,
		],
		[
			"a team's management screen",
			'/teams/zz-alphas/manage/',
			'admin',
			/Zz Alphas|Team|Roster|Manage|Members/,
		],
	] ) {
		const page = await look( path, user );
		result(
			label + ": shows Clanbite's screen, not the theme's post list",
			! /Hello world!/.test( page.main ) && want.test( page.main ),
			page.url + ' | ' + page.main.slice( 0, 220 )
		);
		await shot( 'settings-' + label.replace( /[^a-z]+/gi, '-' ) );
	}
} );
await run( 'sports', async () => {
	const as = ( path ) =>
		path + ( path.includes( '?' ) ? '&' : '?' ) + 'zz_as=admin';
	const seed = ( sport ) => api( '/wp-json/zz/v1/sportsseed?sport=' + sport );
	// Press a scorer button as many times as asked, waiting for each request to finish.
	const tap = ( selector, times ) =>
		fe(
			async ( selector, times ) => {
				const button = document.querySelector( selector );
				if ( ! button ) return 'no button: ' + selector;
				const block = button.closest( '.clanbite-match-scorer' );
				for ( let i = 0; i < times; i++ ) {
					button.click();
					for (
						let w = 0;
						w < 120 && block.getAttribute( 'aria-busy' ) === 'true';
						w++
					) {
						await new Promise( ( r ) => setTimeout( r, 50 ) );
					}
				}
				return 'ok';
			},
			selector,
			times
		);
	const scorer = () =>
		fe( () => {
			const block = document.querySelector( '.clanbite-match-scorer' );
			if ( ! block ) return null;
			return {
				text: block.innerText.replace( /\s+/g, ' ' ),
				buttons: [
					...block.querySelectorAll( 'button[data-type]' ),
				].map( ( b ) => b.dataset.type ),
				home: block.querySelector( '[data-score="home"]' )?.textContent,
				away: block.querySelector( '[data-score="away"]' )?.textContent,
				current:
					block.querySelector( '[data-current="home"]' )
						?.textContent ?? null,
				sets: block.querySelector( '[data-sets]' )?.textContent ?? null,
			};
		} );
	const home = ( type ) =>
		`.clanbite-match-scorer__sides fieldset:first-child button[data-type="${ type }"]`;

	// 1. A fresh site plays esports, exactly as it always did.
	let info = await seed( 'default' );
	result(
		'a fresh site has the sports, and plays esports',
		info.sport === 'esports' && info.sports >= 27,
		JSON.stringify( info )
	);
	await go( as( info.url ), 7000 );
	await tap( 'button[data-type="match_start"]', 1 );
	let s1 = await scorer();
	result(
		'esports: the scorer has its old buttons and wording',
		!! s1 &&
			s1.buttons.includes( 'kill' ) &&
			/Round \(optional\)/.test( s1.text ) &&
			! /Sets won/.test( s1.text ),
		JSON.stringify( s1 )
	);
	await shot( 'sports-esports' );

	// 2. Rugby union through the real scorer.
	info = await seed( 'rugby-union' );
	await go( as( info.url ), 7000 );
	await tap( 'button[data-type="match_start"]', 1 );
	s1 = await scorer();
	result(
		'rugby: the scorer has tries, conversions, penalty goals and drop goals, in halves',
		!! s1 &&
			[ 'try', 'conversion', 'penalty_goal', 'drop_goal' ].every( ( t ) =>
				s1.buttons.includes( t )
			) &&
			/Half \(optional\)/.test( s1.text ) &&
			! s1.buttons.includes( 'kill' ),
		JSON.stringify( s1 )
	);
	await tap( home( 'try' ), 1 );
	await tap( home( 'conversion' ), 1 );
	s1 = await scorer();
	result(
		'rugby: a try and a conversion make 7',
		s1?.home === '7' && s1?.away === '0',
		JSON.stringify( s1 )
	);
	await shot( 'sports-rugby-scorer' );

	// 3. A rugby league table with bonus points, from a match played through the event code.
	const played = await api( '/wp-json/zz/v1/sportsplay?match=' + info.match );
	await go( as( info.table ), 7000 );
	const table = await fe( () => {
		const t = document.querySelector( '.clanbite-league-table table' );
		if ( ! t ) return null;
		return {
			heads: [ ...t.querySelectorAll( 'thead th' ) ].map( ( th ) =>
				th.innerText.trim()
			),
			rows: [ ...t.querySelectorAll( 'tbody tr' ) ].map( ( tr ) =>
				tr.innerText.replace( /\s+/g, ' ' ).trim()
			),
		};
	} );
	result(
		'rugby: the league table shows points for, against, difference and bonus',
		!! table &&
			[ 'PF', 'PA', 'PD', 'B', 'Pts' ].every( ( h ) =>
				table.heads.includes( h )
			),
		JSON.stringify( [ played, table ] )
	);
	// Two matches. The seeded 3-1 was finished while the site still played esports, so it keeps esports' 3 points for a win (a match keeps
	// the sport it was played under). The one played here is rugby: a win (4) and, with six tries, the try bonus (1). Alphas: 3 + 4 + 1 = 8.
	// Bravos lost both: no bonus for the esports loss, and their own four tries in the rugby match earn the try bonus: 1.
	const row = ( team ) =>
		table?.rows.find( ( r ) => r.includes( team ) ) ?? '';
	result(
		'rugby: Alphas have 8 points (an esports win of 3 and a rugby win of 4 with the try bonus), 1 bonus point',
		/ 2 2 0 0 .* \+15 1 8$/.test( row( 'Zz Alphas' ) ),
		JSON.stringify( table )
	);
	result(
		'rugby: Bravos have 1 point, the try bonus for four tries, and the difference is the other way round',
		/ 2 0 0 2 .* -15 1 1$/.test( row( 'Zz Bravos' ) ),
		JSON.stringify( table )
	);
	const fits = await fe( () => {
		const box = document.querySelector( '.clanbite-league-table__scroll' );
		return box ? [ box.scrollWidth, box.clientWidth ] : null;
	} );
	result(
		'rugby: the whole table, points column included, fits without scrolling',
		!! fits && fits[ 0 ] <= fits[ 1 ],
		JSON.stringify( fits )
	);
	// A theme may style the abbreviations in the header (Twenty Twenty-One gives them a coloured box): the table keeps them plain.
	const abbr = await fe( () => {
		const el = document.querySelector( '.clanbite-league-table th abbr' );
		if ( ! el ) return null;
		const css = getComputedStyle( el );
		const button = el.closest( 'button' );
		const own = button ? getComputedStyle( button ) : null;
		return [
			css.backgroundColor,
			css.borderBottomStyle,
			css.textDecorationLine,
			// The sort button too: a theme may give every button a box.
			own ? own.backgroundColor : 'transparent',
			own ? own.borderTopStyle : 'none',
		];
	} );
	result(
		'rugby: the header abbreviations are plain, with no box or underline from the theme',
		!! abbr &&
			/rgba\(0, 0, 0, 0\)|transparent/.test( abbr[ 0 ] ) &&
			( abbr[ 1 ] === 'none' || abbr[ 1 ] === 'hidden' ) &&
			abbr[ 2 ] === 'none' &&
			/rgba\(0, 0, 0, 0\)|transparent/.test( abbr[ 3 ] ) &&
			abbr[ 4 ] === 'none',
		JSON.stringify( abbr )
	);
	await shot( 'sports-rugby-table' );

	// 4. Volleyball: points make sets, sets make the match.
	info = await seed( 'volleyball' );
	const volley = info;
	await go( as( info.url ), 7000 );
	await tap( 'button[data-type="match_start"]', 1 );
	s1 = await scorer();
	result(
		'volleyball: the scorer counts sets, has a Point button and no End set button',
		!! s1 &&
			/Sets won/.test( s1.text ) &&
			s1.buttons.includes( 'point' ) &&
			! /End set/i.test( s1.text ) &&
			s1.current === '0',
		JSON.stringify( s1 )
	);
	await tap( home( 'point' ), 25 );
	s1 = await scorer();
	result(
		'volleyball: 25 points win a set: 1 set to 0, and the set is listed',
		s1?.home === '1' && s1?.away === '0' && /25–0/.test( s1?.sets ?? '' ),
		JSON.stringify( s1 )
	);
	const card = await fe(
		() =>
			document
				.querySelector(
					'.clanbite-match-card__score [aria-hidden="true"]'
				)
				?.textContent.trim() ?? null
	);
	result(
		'volleyball: the match card at the top follows the scorer to 1 – 0 without a reload',
		classicTheme || card === '1 – 0',
		JSON.stringify( card )
	);
	await shot( 'sports-volleyball-scorer' );
	await go( info.url + '?zz_as=nobody', 7000 );
	const visitor = await text( 'main', 1500 );
	result(
		'volleyball: a signed-out visitor sees the set on the timeline',
		/25–0/.test( visitor ),
		visitor
	);
	await shot( 'sports-volleyball-visitor' );

	// 5. Changing the site's sport while a match is in progress: the match keeps the sport it began under.
	info = await seed( 'rugby-union' );
	const rugbyMatch = info;
	await go( as( rugbyMatch.url ), 7000 );
	await tap( 'button[data-type="match_start"]', 1 );
	await tap( home( 'try' ), 2 );
	await tap( home( 'conversion' ), 1 );
	await seed( 'volleyball' );
	let pinned = await api(
		'/wp-json/zz/v1/sportsget?match=' + rugbyMatch.match
	);
	result(
		'switching sport: the site now plays volleyball, and the rugby match is pinned to rugby union',
		pinned.site === 'volleyball' && pinned.match === 'rugby-union',
		JSON.stringify( pinned )
	);
	await go( as( rugbyMatch.url ), 7000 );
	s1 = await scorer();
	result(
		'switching sport: the rugby match in progress still has its rugby buttons and its score of 12',
		!! s1 &&
			s1.buttons.includes( 'try' ) &&
			s1.home === '12' &&
			s1.sets === null,
		JSON.stringify( s1 )
	);
	await tap( home( 'try' ), 1 );
	s1 = await scorer();
	result(
		'switching sport: and a further try is still worth 5, not a volleyball point',
		s1?.home === '17',
		JSON.stringify( s1 )
	);
	await shot( 'sports-switched' );

	// 6. The settings screen: choose a sport, then its variation.
	await go(
		as( '/wp-admin/admin.php?page=clanbite&tab=ext-clanbite_matches' ),
		9000
	);
	const picker = await fe( () => {
		const wrap = document.querySelector( '.clanbite-admin-grouped-select' );
		if ( ! wrap ) return null;
		const selects = [ ...wrap.querySelectorAll( 'select' ) ];
		return selects.map( ( sel ) => ( {
			label: sel
				.closest( '.components-base-control' )
				?.querySelector( 'label' )?.innerText,
			value: sel.value,
			options: [ ...sel.options ].map( ( o ) => o.textContent ),
		} ) );
	} );
	result(
		'settings: the sport is a two-step picker, a sport and then its variation (volleyball is chosen, so Indoor and Beach)',
		!! picker &&
			picker.length === 2 &&
			picker[ 0 ].options.includes( 'Rugby' ) &&
			picker[ 0 ].options.includes( 'Esports and games' ) &&
			picker[ 1 ].options.join() === 'Indoor,Beach',
		JSON.stringify( picker )
	);
	// Pick Rugby: the variation list becomes Union, Sevens and League.
	const choose = ( index, text ) =>
		fe(
			( index, text ) => {
				const sel = document.querySelectorAll(
					'.clanbite-admin-grouped-select select'
				)[ index ];
				const option = [ ...( sel?.options ?? [] ) ].find(
					( o ) => o.textContent === text
				);
				if ( ! option ) return false;
				Object.getOwnPropertyDescriptor(
					HTMLSelectElement.prototype,
					'value'
				).set.call( sel, option.value );
				sel.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				return true;
			},
			index,
			text
		);
	await choose( 0, 'Rugby' );
	await wait( 800 );
	const afterRugby = await fe( () =>
		[
			...document.querySelectorAll(
				'.clanbite-admin-grouped-select select'
			),
		].map( ( sel ) => [
			sel.value,
			[ ...sel.options ].map( ( o ) => o.textContent ).join(),
		] )
	);
	result(
		'settings: choosing Rugby offers Union, Sevens and League, with Union chosen',
		afterRugby.length === 2 &&
			afterRugby[ 1 ][ 1 ] === 'Union,Sevens,League' &&
			afterRugby[ 1 ][ 0 ] === 'rugby-union',
		JSON.stringify( afterRugby )
	);
	await choose( 1, 'Sevens' );
	await wait( 400 );
	await fe( () =>
		document
			.querySelector( '.clanbite-admin-grouped-select' )
			?.scrollIntoView( { block: 'center' } )
	);
	await wait( 400 );
	await shot( 'sports-settings-picker' );
	await press( '^Save', 'body' );
	await wait( 3000 );
	pinned = await api( '/wp-json/zz/v1/sportsget' );
	result(
		'settings: saving stores one value, the variation: rugby-sevens',
		pinned.saved === 'rugby-sevens',
		JSON.stringify( pinned )
	);

	// 7. The match editor: which sport the match is played under, and the points of each set.
	await go(
		as( '/wp-admin/post.php?post=' + volley.match + '&action=edit' ),
		11000
	);
	await fe( () => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'welcomeGuide',
			false
		);
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'fullscreenMode',
			false
		);
		dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/document' );
		const panel = 'clanbite-match-sidebar/clanbite-match-details';
		if ( ! select( 'core/editor' ).isEditorPanelOpened( panel ) ) {
			dispatch( 'core/editor' ).toggleEditorPanelOpened( panel );
		}
	} );
	await wait( 2500 );
	const editor = await fe( () => ( {
		note:
			[
				...document.querySelectorAll(
					'.clanbite-match-document-panel .description, .clanbite-match-document-panel p'
				),
			]
				.map( ( p ) => p.innerText )
				.find( ( t ) => /^Sport:/.test( t ) ) ?? null,
		hasSets: !! [
			...document.querySelectorAll(
				'.clanbite-match-document-panel label'
			),
		].find( ( l ) => /set scores/i.test( l.innerText ) ),
	} ) );
	result(
		'editor: the match says which sport it is played under, and that it is fixed',
		/^Sport: Volleyball.*fixed when the match started/.test(
			editor.note ?? ''
		),
		JSON.stringify( editor )
	);
	result(
		'editor: a volleyball match has the set scores field',
		editor.hasSets,
		JSON.stringify( editor )
	);
	// Type two sets and save, as a person would.
	await fe( () => {
		const input = [
			...document.querySelectorAll(
				'.clanbite-match-document-panel label'
			),
		]
			.find( ( l ) => /set scores/i.test( l.innerText ) )
			?.closest( '.components-base-control' )
			?.querySelector( 'input' );
		if ( ! input ) return false;
		const setter = Object.getOwnPropertyDescriptor(
			HTMLInputElement.prototype,
			'value'
		).set;
		setter.call( input, '25-20, 22-25' );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		return true;
	} );
	await wait( 600 );
	await fe( () => window.wp.data.dispatch( 'core/editor' ).savePost() );
	await wait( 4000 );
	const saved = await api( '/wp-json/zz/v1/sportsget?match=' + volley.match );
	result(
		'editor: the set scores are saved with the match',
		JSON.parse( saved.sets || '[]' ).length === 2 &&
			saved.sets === '[[25,20],[22,25]]',
		JSON.stringify( saved )
	);
	await shot( 'sports-editor' );

	// 8. Competitions and seasons.
	const comp = await api( '/wp-json/zz/v1/compseed' );
	await go( as( comp.page ), 7000 );
	const tables = await fe( () =>
		[ ...document.querySelectorAll( '.clanbite-league-table table' ) ].map(
			( t ) =>
				[ ...t.querySelectorAll( 'tbody tr' ) ].map( ( tr ) =>
					tr.innerText.replace( /\s+/g, ' ' ).trim()
				)
		)
	);
	result(
		'competitions: a table of the whole competition counts both seasons, Alphas P 2 W 2',
		tables.length === 2 &&
			/ 2 2 0 0 /.test(
				tables[ 0 ].find( ( r ) => r.includes( 'Zz Alphas' ) ) ?? ''
			),
		JSON.stringify( tables )
	);
	result(
		'competitions: a table of its current season counts only 2025/26, Alphas P 1',
		/ 1 1 0 0 /.test(
			tables[ 1 ]?.find( ( r ) => r.includes( 'Zz Alphas' ) ) ?? ''
		),
		JSON.stringify( tables )
	);
	await shot( 'sports-competition-tables' );
	await go( as( comp.term ), 6000 );
	const termScreen = await fe( () => ( {
		box: !! document.querySelector(
			'input[name="clanbite_competition_current"]'
		),
		ticked:
			document.querySelector(
				'input[name="clanbite_competition_current"]'
			)?.checked ?? null,
	} ) );
	result(
		"competitions: the season's screen has the current-season checkbox, ticked for 2025/26",
		termScreen.box && termScreen.ticked === true,
		JSON.stringify( termScreen )
	);
	// The block editor: pick a competition, then a season, on a league table.
	await go( as( comp.edit ), 11000 );
	const control = await fe( async () => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'welcomeGuide',
			false
		);
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'fullscreenMode',
			false
		);
		const first = select( 'core/block-editor' ).getBlocks()[ 0 ];
		dispatch( 'core/block-editor' ).selectBlock( first.clientId );
		dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/block' );
		await new Promise( ( r ) => setTimeout( r, 2500 ) );
		const labels = [
			...document.querySelectorAll(
				'.block-editor-block-inspector label'
			),
		].map( ( l ) => l.innerText.trim().toLowerCase() );
		return {
			labels,
			hasCompetition: labels.includes( 'competition' ),
			hasSeason: labels.includes( 'season' ),
		};
	} );
	result(
		"competitions: the league table's settings offer a competition, then a season",
		control.hasCompetition && control.hasSeason,
		JSON.stringify( control )
	);
	await shot( 'sports-competition-editor' );

	// 9. A match decided by a shootout: overtime, penalties, the clock, and what a visitor sees at full time.
	const away = ( type ) =>
		`.clanbite-match-scorer__sides fieldset:nth-child(2) button[data-type="${ type }"]`;
	info = await seed( 'ice-hockey' );
	const hockey = info;
	await go( as( hockey.url ), 7000 );
	await tap( 'button[data-type="match_start"]', 1 );
	s1 = await scorer();
	result(
		'hockey: the scorer has goals, an overtime button and a shootout for each side',
		!! s1 &&
			s1.buttons.includes( 'goal' ) &&
			s1.buttons.includes( 'overtime_start' ) &&
			s1.buttons.includes( 'shootout_goal' ) &&
			/Penalty shootout/.test( s1.text ),
		JSON.stringify( s1 )
	);
	const clockNow = () =>
		fe( () => {
			const el = document.querySelector(
				'.clanbite-match-scorer [data-clock]'
			);
			return el ? [ el.textContent.trim(), el.dataset.running ] : null;
		} );
	const first = await clockNow();
	await wait( 2600 );
	const later = await clockNow();
	result(
		'hockey: the match clock is running and ticks without asking the server',
		!! first &&
			first[ 1 ] === '1' &&
			/^\d\d:\d\d$/.test( first[ 0 ] ) &&
			later[ 0 ] !== first[ 0 ],
		JSON.stringify( [ first, later ] )
	);
	await tap( home( 'goal' ), 1 );
	await tap( away( 'goal' ), 1 );
	await tap( 'button[data-type="overtime_start"]', 1 );
	await tap( home( 'shootout_goal' ), 2 );
	await tap( away( 'shootout_goal' ), 1 );
	await tap( away( 'shootout_miss' ), 1 );
	const so = await fe( () => ( {
		home: document.querySelector( '[data-shootout="home"]' )?.textContent,
		away: document.querySelector( '[data-shootout="away"]' )?.textContent,
		score: [
			document.querySelector( '[data-score="home"]' )?.textContent,
			document.querySelector( '[data-score="away"]' )?.textContent,
		],
	} ) );
	result(
		'hockey: level at 1-1, the shootout tally reads 2-1 (misses are not goals)',
		so.home === '2' &&
			so.away === '1' &&
			so.score[ 0 ] === '1' &&
			so.score[ 1 ] === '1',
		JSON.stringify( so )
	);
	await shot( 'sports-hockey-shootout' );
	const ended = await api( '/wp-json/zz/v1/sportsend?match=' + hockey.match );
	result(
		'hockey: a level match with a shootout winner can end, decided by shootout',
		ended.ok && ended.status === 'finished' && ended.decided === 'shootout',
		JSON.stringify( ended )
	);
	await go( hockey.url + '?zz_as=nobody', 7000 );
	const seen = await fe( () => ( {
		card:
			document
				.querySelector(
					'.clanbite-match-card__decided, .clanbite-match-decided'
				)
				?.textContent.trim() ?? null,
		winner: document.querySelector( '.clanbite-match-card__home' )
			? document
					.querySelector( '.clanbite-match-card__home' )
					.classList.contains( 'is-winner' )
			: true,
		timeline:
			document
				.querySelector( '.clanbite-match-timeline__decided' )
				?.textContent.trim() ?? null,
	} ) );
	result(
		'hockey: a visitor sees "2–1 on penalties" on the card and the timeline, and the home side as the winner',
		seen.card === '2–1 on penalties' &&
			seen.timeline === '2–1 on penalties' &&
			seen.winner === true,
		JSON.stringify( seen )
	);
	await shot( 'sports-hockey-finished' );

	// 10. Tennis by the point: the game is called as it is played.
	info = await seed( 'tennis' );
	await go( as( info.url ), 7000 );
	await tap( 'button[data-type="match_start"]', 1 );
	const calls = () =>
		fe( () => ( {
			home: document.querySelector( '[data-game="home"]' )?.textContent,
			away: document.querySelector( '[data-game="away"]' )?.textContent,
			games: [
				document.querySelector( '[data-current="home"]' )?.textContent,
				document.querySelector( '[data-current="away"]' )?.textContent,
			],
		} ) );
	await tap( home( 'point' ), 2 );
	await tap( away( 'point' ), 1 );
	let called = await calls();
	result(
		'tennis: two points to one are called 30-15',
		called.home === '30' && called.away === '15',
		JSON.stringify( called )
	);
	await tap( home( 'point' ), 1 );
	await tap( away( 'point' ), 2 );
	called = await calls();
	result(
		'tennis: three points each is deuce',
		called.home === 'Deuce' && called.away === 'Deuce',
		JSON.stringify( called )
	);
	await tap( home( 'point' ), 2 );
	called = await calls();
	result(
		'tennis: two clear points from deuce win the game, which starts the next at love',
		called.games[ 0 ] === '1' && called.home === '0' && called.away === '0',
		JSON.stringify( called )
	);
	await shot( 'sports-tennis' );

	// 11. Squads: a captain gives a player a number and a position, picks the squad, and publishes it.
	const asUser = ( path, user ) =>
		path + ( path.includes( '?' ) ? '&' : '?' ) + 'zz_as=' + user;
	info = await seed( 'rugby-union' );
	await go(
		asUser( '/teams/zz-alphas/manage/?section=squad', 'zzalice' ),
		8000
	);
	const squadScreen = await fe( () => ( {
		rows: document.querySelectorAll( '.clanbite-squad-table tbody tr' )
			.length,
		hasNumber: !! document.querySelector(
			'input[name^="squad["][name$="[number]"]'
		),
		hasPosition: !! document.querySelector(
			'select[name^="squad["][name$="[position]"]'
		),
	} ) );
	result(
		'squads: the team settings have a Squad section with each player, a number and (for rugby) a position',
		squadScreen.rows >= 2 &&
			squadScreen.hasNumber &&
			squadScreen.hasPosition,
		JSON.stringify( squadScreen )
	);
	await shot( 'sports-squad-settings' );
	info = await seed( 'rugby-union' );
	await go( asUser( info.url, 'zzalice' ), 8000 );
	const picker2 = await fe( () => ( {
		form: !! document.querySelector(
			'.clanbite-match-squad-editor__form[data-side="home"]'
		),
		away: !! document.querySelector(
			'.clanbite-match-squad-editor__form[data-side="away"]'
		),
		rows: document.querySelectorAll(
			'.clanbite-match-squad-editor__form tbody tr'
		).length,
		fifteen: document.querySelector( '.clanbite-match-squad-editor__form' )
			?.dataset.maxStarters,
	} ) );
	result(
		'squads: the captain of Alphas has the picker for their own side only, with the roster and the rugby limit of 15',
		picker2.form &&
			! picker2.away &&
			picker2.rows >= 2 &&
			picker2.fifteen === '15',
		JSON.stringify( picker2 )
	);
	await fe( () => {
		const row = document.querySelector(
			'.clanbite-match-squad-editor__form tbody tr[data-user]'
		);
		const set = ( el, value ) => {
			const proto =
				el.tagName === 'SELECT'
					? HTMLSelectElement.prototype
					: HTMLInputElement.prototype;
			Object.getOwnPropertyDescriptor( proto, 'value' ).set.call(
				el,
				value
			);
			el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		};
		set( row.querySelector( '[data-field="group"]' ), 'starters' );
		set( row.querySelector( '[data-field="number"]' ), '9' );
		set(
			row.querySelector( '[data-field="position"]' ),
			'rugby_scrum_half'
		);
		document
			.querySelector(
				'.clanbite-match-squad-editor__form [data-action="publish"]'
			)
			.click();
	} );
	await wait( 3500 );
	const published = await fe( () => ( {
		status: document
			.querySelector( '.clanbite-match-squad-editor__status' )
			?.textContent.trim(),
		error: document
			.querySelector( '.clanbite-match-squad-editor__error' )
			?.textContent.trim(),
	} ) );
	result(
		'squads: Save and publish says so, with no error',
		/published/i.test( published.status ?? '' ) && ! published.error,
		JSON.stringify( published )
	);
	await shot( 'sports-squad-picker' );
	await go( info.url + '?zz_as=nobody', 7000 );
	const publicSquad = await fe( () => ( {
		block:
			document
				.querySelector( '.clanbite-match-squad' )
				?.innerText.replace( /\s+/g, ' ' ) ?? null,
		picker: !! document.querySelector(
			'.clanbite-match-squad-editor__form'
		),
	} ) );
	result(
		'squads: a visitor sees the published squad (number 9, scrum-half) and no picker',
		/9/.test( publicSquad.block ?? '' ) &&
			/Scrum-half/.test( publicSquad.block ?? '' ) &&
			! publicSquad.picker,
		JSON.stringify( publicSquad )
	);
	await shot( 'sports-squad-public' );

	// Back to the default, so what follows is not affected.
	await seed( 'default' );
} );
await run( 'looks', async () => {
	for ( const [ label, path ] of [
		[ 'forums index', '/forums/?zz_as=zzreader' ],
		[ 'forum topic', forum.topic + '?zz_as=zzreader' ],
		[ 'feed', feed.page + '?zz_as=zzreader' ],
		[ 'group', grp.groupUrl + '?zz_as=zzreader' ],
		[ 'team', '/teams/zz-alphas/?zz_as=zzreader' ],
		[ 'player profile', '/players/zzposter/?zz_as=zzreader' ],
	] ) {
		let look = null;
		for ( let attempt = 0; attempt < 3; attempt++ ) {
			await go( path, 8000 );
			look = await measure( label ).catch( () => null );
			// A frame that died shows the browser's own error page (system font, no theme): load it again.
			if ( look && look.bodyFont !== 'system-ui' ) break;
			await find();
		}
		console.log( 'LOOK ' + JSON.stringify( look ) );
		await p.screenshot( {
			path:
				out +
				'fresh-' +
				theme +
				'-' +
				label.replace( /\W+/g, '-' ) +
				'.png',
		} );
	}
} );
// How well Clanbite fits the theme: its primary button, link, text and corners next to the theme's own, as the browser computes them.
await run( 'fit', async () => {
	const page = await api( '/wp-json/zz/v1/fitseed' );
	await go( '/wp-admin/options-permalink.php', 3000 );
	await go( '/wp-admin/options-permalink.php', 3000 );
	const seeded = await api( '/wp-json/zz/v1/fitseed' );
	await go( seeded.page + '?zz_as=zzposter', 9000 );
	const fit = await fe( () => {
		const cs = ( el ) => ( el ? getComputedStyle( el ) : null );
		const pick = ( s, keys ) =>
			s ? Object.fromEntries( keys.map( ( k ) => [ k, s[ k ] ] ) ) : null;
		const q = ( sel ) =>
			[ ...document.querySelectorAll( sel ) ].find(
				( e ) => e.offsetParent !== null
			);
		const core = q( '.wp-block-button__link' );
		const mine = q( '.clanbite-button--primary' );
		const themeLink = q(
			'main p a, .wp-block-post-content p a, .entry-content p a'
		);
		const myLink = q(
			'.clanbite-social-feed__user-status a, .clanbite-social-feed__author a'
		);
		const themeText = q(
			'main p, .wp-block-post-content p, .entry-content p'
		);
		const myText = q(
			'.clanbite-social-feed__card-body, .clanbite-social-feed__card'
		);
		const card = q( '.clanbite-social-feed__card' );
		const btnKeys = [
			'backgroundColor',
			'color',
			'borderTopLeftRadius',
			'fontSize',
			'fontWeight',
			'fontFamily',
		];
		return {
			coreButton: pick( cs( core ), btnKeys ),
			clanbiteButton: pick( cs( mine ), btnKeys ),
			themeLink: cs( themeLink )?.color,
			clanbiteLink: cs( myLink )?.color,
			themeText: pick( cs( themeText ), [
				'color',
				'fontFamily',
				'fontSize',
			] ),
			clanbiteText: pick( cs( myText ), [ 'color', 'fontFamily' ] ),
			pageBg: cs( document.body ).backgroundColor,
			cardBg: cs( card )?.backgroundColor,
			cardRadius: cs( card )?.borderTopLeftRadius,
			tokens: {
				accent: getComputedStyle( document.documentElement )
					.getPropertyValue( '--clanbite-accent' )
					.trim(),
				surface: getComputedStyle( document.documentElement )
					.getPropertyValue( '--clanbite-surface' )
					.trim(),
				onSurface: getComputedStyle( document.documentElement )
					.getPropertyValue( '--clanbite-on-surface' )
					.trim(),
				radiusLarge: getComputedStyle( document.documentElement )
					.getPropertyValue( '--clanbite-radius-large' )
					.trim(),
				buttonFont: getComputedStyle( document.documentElement )
					.getPropertyValue( '--clanbite-button-font-family' )
					.trim(),
				buttonRadius: getComputedStyle( document.documentElement )
					.getPropertyValue( '--clanbite-button-radius' )
					.trim(),
			},
		};
	} );
	const same = ( a, b, k ) => !! a && !! b && a[ k ] === b[ k ];
	const verdict = {
		buttonColours:
			same( fit.coreButton, fit.clanbiteButton, 'backgroundColor' ) &&
			same( fit.coreButton, fit.clanbiteButton, 'color' ),
		buttonShape: same(
			fit.coreButton,
			fit.clanbiteButton,
			'borderTopLeftRadius'
		),
		buttonType: same( fit.coreButton, fit.clanbiteButton, 'fontFamily' ),
		linkColour: fit.themeLink === fit.clanbiteLink,
		textColour: same( fit.themeText, fit.clanbiteText, 'color' ),
		textFont: same( fit.themeText, fit.clanbiteText, 'fontFamily' ),
	};
	console.log(
		'FIT ' +
			theme +
			( process.env.FIT_OFF ? ' (fit OFF)' : '' ) +
			' ' +
			JSON.stringify( verdict )
	);
	console.log(
		'FITDETAIL ' + theme + ' ' + JSON.stringify( fit ).slice( 0, 1700 )
	);
	await shot( 'fit-' + theme + ( process.env.FIT_OFF ? '-off' : '' ) );
} );

// Which rules decide a flat ("plain") feed button's background: on a classic theme it can come out solid, and this shows why.
await run( 'buttons', async () => {
	await go( feed.page + '?zz_as=zzreader', 7000 );
	const rules = await fe( () => {
		const el = [
			...document.querySelectorAll(
				'.clanbite-social-feed__engagement-btn'
			),
		].find( ( e ) => e.offsetParent );
		if ( ! el ) return { error: 'no engagement button' };
		const hits = [];
		const walk = ( list, sheet ) => {
			for ( const r of list ) {
				if ( r.cssRules && ! r.selectorText ) {
					walk( r.cssRules, sheet );
					continue;
				}
				if ( ! r.selectorText ) continue;
				let ok = false;
				try {
					ok = el.matches( r.selectorText );
				} catch ( e ) {
					/* a selector this browser cannot read */
				}
				const bg =
					r.style.getPropertyValue( 'background' ) ||
					r.style.getPropertyValue( 'background-color' );
				if ( ok && bg )
					hits.push( {
						sheet: ( sheet.href || 'inline' )
							.split( '/' )
							.slice( -2 )
							.join( '/' )
							.slice( 0, 60 ),
						selector: r.selectorText.slice( 0, 100 ),
						bg: bg.slice( 0, 40 ),
						important:
							r.style.getPropertyPriority( 'background' ) ||
							r.style.getPropertyPriority( 'background-color' ),
					} );
			}
		};
		for ( const sheet of document.styleSheets ) {
			try {
				walk( sheet.cssRules, sheet );
			} catch ( e ) {
				/* another site's stylesheet */
			}
		}
		return {
			classes: el.className.slice( 0, 170 ),
			computedBg: getComputedStyle( el ).backgroundColor,
			rules: hits,
		};
	} );
	console.log( 'BUTTONRULES ' + JSON.stringify( rules ).slice( 0, 2400 ) );
} );

// A product review can be reported by someone else, not by its own author, and a manager can delete it from the report.
if ( addons.includes( 'clanbite-shop' ) ) {
	await run( 'shop-review', async () => {
		const shop = await api( '/wp-json/zz/v1/shopreviewseed' );
		await go( '/wp-admin/options-permalink.php', 3000 );
		await go( '/wp-admin/options-permalink.php', 3000 );
		Object.assign( shop, await api( '/wp-json/zz/v1/shopreviewseed' ) );
		await go( shop.product + '?zz_as=zzreader', 7000 );
		const has = () =>
			fe(
				() =>
					!! document.querySelector(
						'[data-clanbite-report-type="shop_review"]'
					)
			);
		result(
			'another member is offered Report on a review',
			await has(),
			await text( 'main', 300 )
		);
		await fe( () => {
			window.__zzCreated = [];
			window.wp.hooks.addAction(
				'clanbite.reports.created',
				'zz',
				( type, id, res ) =>
					window.__zzCreated.push( [ type, id, res?.id ] )
			);
			document
				.querySelector( '[data-clanbite-report-type="shop_review"]' )
				?.click();
		} );
		await wait( 1200 );
		const dlg = await fe( () => {
			const d = document.querySelector( 'dialog.clanbite-report' );
			return d
				? { open: d.open, title: d.querySelector( 'h2' )?.innerText }
				: null;
		} );
		result(
			'it opens the shared report form',
			!! dlg && dlg.open,
			JSON.stringify( dlg )
		);
		await fill(
			'dialog.clanbite-report textarea',
			'This review is abusive.'
		);
		await fe( () => {
			[ ...document.querySelectorAll( 'dialog.clanbite-report button' ) ]
				.find( ( b ) => /Send report/.test( b.innerText ) )
				.click();
		} );
		await wait( 3000 );
		const sent = await fe( () => ( {
			dialog: !! document.querySelector( 'dialog.clanbite-report' ),
			created: window.__zzCreated,
		} ) );
		result(
			'it is sent and the browser action fires for a shop_review',
			! sent.dialog &&
				sent.created.length === 1 &&
				sent.created[ 0 ][ 0 ] === 'shop_review',
			JSON.stringify( sent )
		);
		await go( shop.product + '?zz_as=zzposter', 7000 );
		result(
			"the review's own author is not offered it",
			! ( await has() )
		);
		await go( shop.product + '?zz_as=admin', 7000 );
		const queue = await fe( async () =>
			wp.apiFetch( {
				path: '/clanbite/v1/reports?target_type=shop_review',
			} )
		);
		result(
			'a manager sees it in the queue with the review text',
			queue.total === 1 &&
				/Zz rude review/.test( JSON.stringify( queue.reports[ 0 ] ) ),
			JSON.stringify( queue ).slice( 0, 300 )
		);
		const done = await fe(
			async ( id ) =>
				wp
					.apiFetch( {
						path: `/clanbite/v1/reports/${ id }/handle`,
						method: 'POST',
						data: { actions: [ 'delete_content' ] },
					} )
					.catch( ( e ) => ( { error: String( e.message ) } ) ),
			queue.reports[ 0 ].id
		);
		await go( shop.product + '?zz_as=zzreader', 6000 );
		result(
			'deleting it from the report removes the review',
			! ( await fe( () =>
				/Zz rude review/.test( document.body.innerText )
			) ),
			JSON.stringify( done ).slice( 0, 160 )
		);
	} );
}

// The post popup (opened from a photo) has the same Report entry as the feed's own menu, and it works.
if ( addons.includes( 'clanbite-social-kit' ) ) {
	await run( 'popup', async () => {
		await api( '/wp-json/zz/v1/popupseed' );
		await go( '/wp-admin/options-permalink.php', 3000 );
		await go( '/wp-admin/options-permalink.php', 3000 );
		const photo = await api( '/wp-json/zz/v1/popupseed' );
		await go( photo.page + '?zz_as=zzreader', 8000 );
		await fe( () => {
			window.__zzCreated = [];
			window.wp.hooks.addAction(
				'clanbite.reports.created',
				'zz',
				( type, id, res ) =>
					window.__zzCreated.push( [ type, id, res?.id ] )
			);
			document
				.querySelector( '.clanbite-social-feed__media-tile' )
				?.click();
		} );
		await wait( 3000 );
		const open = await fe( () => {
			const m = document.querySelector(
				'.clanbite-social-feed__thread-modal'
			);
			return { exists: !! m, hidden: m ? m.hidden : null };
		} );
		result(
			'clicking the photo opens the post popup',
			open.exists && open.hidden === false,
			JSON.stringify( open )
		);
		await fe( () =>
			document
				.querySelector(
					'.clanbite-social-feed__thread-modal [data-clanbite-menu-trigger]'
				)
				?.click()
		);
		await wait( 600 );
		const item = await fe( () => {
			const i = document.querySelector(
				'.clanbite-social-feed__thread-modal [data-clanbite-menu-item="reportPost"]'
			);
			return {
				found: !! i,
				visible: !! ( i && ! i.hidden && i.offsetParent ),
			};
		} );
		result(
			"the popup's menu offers Report to another member",
			item.found && item.visible,
			JSON.stringify( item )
		);
		await fe( () =>
			document
				.querySelector(
					'.clanbite-social-feed__thread-modal [data-clanbite-menu-item="reportPost"]'
				)
				?.click()
		);
		await wait( 1500 );
		const dlg = await fe( () => {
			const d = document.querySelector( 'dialog.clanbite-report' );
			return d
				? { open: d.open, title: d.querySelector( 'h2' )?.innerText }
				: null;
		} );
		result(
			'choosing it opens the report form, named for the post',
			!! dlg && dlg.open && /Feed post/.test( dlg.title ),
			JSON.stringify( dlg )
		);
		await fill(
			'dialog.clanbite-report textarea',
			'Report from the popup.'
		);
		await fe( () => {
			[ ...document.querySelectorAll( 'dialog.clanbite-report button' ) ]
				.find( ( b ) => /Send report/.test( b.innerText ) )
				.click();
		} );
		await wait( 3000 );
		const sent = await fe( () => window.__zzCreated );
		result(
			'it is sent from the popup and the browser action fires',
			sent.length === 1 && sent[ 0 ][ 0 ] === 'social_post',
			JSON.stringify( sent )
		);
	} );
}
// The words after a count are chosen for one or for several: "1 view", "2 views", "1 reply", "2 replies".
if ( addons.includes( 'clanbite-social-kit' ) ) {
	await run( 'plurals', async () => {
		const urls = await api( '/wp-json/zz/v1/feedmenuseed' );
		await api( '/wp-json/zz/v1/pluralseed' );
		await go( urls.page + '?zz_as=zzreader', 9000 );
		const words = await fe( () =>
			[
				...document.querySelectorAll(
					'.clanbite-social-feed__view-count, .clanbite-social-feed__reply-count'
				),
			]
				.filter( ( el ) => ! el.hidden )
				.map( ( el ) => el.innerText.replace( /\s+/g, ' ' ).trim() )
		);
		const has = ( s ) => words.includes( s );
		result(
			'one view and one reply are singular',
			has( '1 view' ) &&
				has( '1 reply' ) &&
				! has( '1 views' ) &&
				! has( '1 replies' ),
			JSON.stringify( words )
		);
		result(
			'two views and two replies are plural',
			has( '2 views' ) && has( '2 replies' ),
			JSON.stringify( words )
		);
	} );
}
// What a first-time site owner hit on a fresh install: the team menu, the Feed address, inviting a player, the events calendar on an
// ordinary page, the address on an event page, and a team's record following its matches.
await run( 'firstrun', async () => {
	const as = ( path ) =>
		path + ( path.includes( '?' ) ? '&' : '?' ) + 'zz_as=admin';
	const seed = await api( '/wp-json/zz/v1/firstrunseed' );
	console.log( 'firstrun ' + JSON.stringify( seed ) );

	// The team menu (the default teams mode is a single team).
	await go( as( seed.team ) );
	const links = await fe( () =>
		[
			...document.querySelectorAll( '.clanbite-team-profile-nav__link' ),
		].map( ( a ) => a.textContent.trim() + ' ' + a.getAttribute( 'href' ) )
	);
	const labels = links.map( ( l ) => l.split( ' ' )[ 0 ] );
	result(
		'menu (' +
			seed.mode +
			' mode): Matches, Events and Feed are in the team menu',
		[ 'Matches', 'Events', 'Feed' ].every( ( l ) => labels.includes( l ) ),
		JSON.stringify( links )
	);
	for ( const link of links.filter( ( l ) =>
		/^(Matches|Events|Feed) /.test( l )
	) ) {
		const [ label, href ] = link.split( ' ' );
		await go(
			as(
				href
					.replace( /^https?:\/\/[^/]+/, '' )
					.replace( /^\/scope:[^/]+/, '' )
			)
		);
		const page = await fe( () => ( {
			h1: document.querySelectorAll( 'h1' ).length,
			is404: /not found|nothing here|404/i.test(
				document.title +
					' ' +
					( document.querySelector( 'main' )?.innerText || '' ).slice(
						0,
						200
					)
			),
			code: /<\?php|defined\( ?'ABSPATH'/.test( document.body.innerText ),
		} ) );
		result(
			'menu: the ' + label + ' tab opens a real page, not a 404 or code',
			! page.is404 && ! page.code && page.h1 === 1,
			JSON.stringify( page )
		);
	}

	// The team's /feed/ address is WordPress's RSS address: it goes to the Feed tab.
	await go( seed.team + 'feed/' );
	const where_ = await fe( () => ( {
		path: location.pathname,
		code: /<rss|<\?xml/.test( document.body.innerText ),
	} ) );
	result(
		'feed: the team /feed/ address opens the Feed tab, not a page of code',
		/activity\/?$/.test( where_.path ) && ! where_.code,
		JSON.stringify( where_ )
	);

	// Inviting a player: typing in the search finds one.
	await go( as( seed.team + 'manage/?section=roster' ), 4000 );
	const typed = await fill( '.clanbite-team-invite__search', 'zzfree' );
	await wait( 3500 );
	const invite = await fe( () => ( {
		buttons: [
			...document.querySelectorAll( '[data-invite-results] button' ),
		].map( ( b ) => b.textContent.trim() ),
		status: document
			.querySelector( '[data-invite-status]' )
			?.textContent.trim(),
	} ) );
	result(
		'invite: searching for a player lists them with an Invite button',
		typed && invite.buttons.length === 1,
		JSON.stringify( invite )
	);

	// An events calendar on an ordinary page.
	await go( seed.cal );
	let cal = await text( 'main', 400 );
	result(
		'calendar: a visitor is not shown "No team context for events."',
		! /No team context/i.test( cal ),
		cal
	);
	await go( as( seed.cal ) );
	cal = await text( 'main', 400 );
	result(
		'calendar: an editor is told to choose a team',
		/Choose a team/i.test( cal ),
		cal
	);
	await go( seed.calpick );
	const picked = await fe( () => ( {
		calendar:
			! document.querySelector(
				'.clanbite-event-calendar--placeholder'
			) &&
			/Month\s+Week\s+Day/i.test(
				document.querySelector( 'main' )?.innerText || ''
			),
		note: /No team context|Choose a team/i.test(
			document.querySelector( 'main' )?.innerText || ''
		),
	} ) );
	result(
		'calendar: with a team chosen in the block it shows the calendar',
		picked.calendar && ! picked.note,
		JSON.stringify( picked ) + ' :: ' + ( await text( 'main', 300 ) )
	);

	// The address on an event page starts at the same edge on every line.
	if ( seed.event ) {
		await go( seed.event );
		const lines = await fe( () => {
			const box = document.querySelector(
				'.clanbite-event-detail__address'
			);
			if ( ! box ) return null;
			const left = ( node ) => {
				const r = document.createRange();
				r.selectNodeContents( node );
				return Math.round( r.getBoundingClientRect().left );
			};
			const texts = [ ...box.childNodes ].filter(
				( n ) => n.nodeType === 3 && n.textContent.trim()
			);
			return {
				box: Math.round( box.getBoundingClientRect().left ),
				lefts: texts.map( left ),
				count: texts.length,
			};
		} );
		result(
			'event: every line of the address starts at the same edge',
			lines &&
				lines.count >= 2 &&
				new Set( [ lines.box, ...lines.lefts ] ).size === 1,
			JSON.stringify( lines )
		);
	}

	// The getting started checklist on the Dashboard, and the record button and keyboard-friendly invite list in the team settings.
	await go( as( '/wp-admin/index.php' ), 3000 );
	const start = await fe( () => ( {
		text:
			document
				.querySelector( '.clanbite-getting-started' )
				?.innerText.replace( /\s+/g, ' ' ) || '',
		links: document.querySelectorAll( '.clanbite-getting-started a' )
			.length,
	} ) );
	result(
		'getting started: the Dashboard lists the first steps for a new site owner',
		/Getting started with Clanbite/.test( start.text ) &&
			/Add a match/.test( start.text ) &&
			start.links >= 3,
		start.text.slice( 0, 200 )
	);
	await go( as( seed.team + 'manage/?section=profile' ), 4000 );
	const recalc = await fe(
		() =>
			!! document.querySelector(
				'[data-clanbite-action-url*="recalculate-record"]'
			)
	);
	result(
		'record: the team settings offer "Recalculate from matches"',
		recalc
	);
	await go( as( seed.team + 'manage/?section=roster' ), 4000 );
	await fill( '.clanbite-team-invite__search', 'zzfree' );
	await wait( 3500 );
	await f.focus( '.clanbite-team-invite__search' );
	await p.keyboard.press( 'ArrowDown' );
	const focused = await fe( () =>
		document.body.ownerDocument.activeElement?.matches(
			'[data-invite-results] button'
		)
	);
	await p.keyboard.press( 'ArrowUp' );
	const back = await fe( () =>
		document.body.ownerDocument.activeElement?.matches(
			'.clanbite-team-invite__search'
		)
	);
	result(
		'invite: the arrow keys move between the search box and the players found',
		focused && back,
		JSON.stringify( { focused, back } )
	);

	// A team's record follows its finished matches.
	const before = await api( '/wp-json/zz/v1/firstrunrecord' );
	await api( '/wp-json/zz/v1/firstrunfinish' );
	await wait( 1500 );
	const after = await api( '/wp-json/zz/v1/firstrunrecord' );
	const n = ( rec, i ) => Number( String( rec ).split( '-' )[ i ] );
	result(
		'record: a finished match adds a win to the winner and a loss to the loser',
		n( after.alphas, 0 ) === n( before.alphas, 0 ) + 1 &&
			n( after.bravos, 1 ) === n( before.bravos, 1 ) + 1,
		JSON.stringify( { before, after } )
	);
} );
console.log(
	'PHPLOG ' +
		JSON.stringify( await api( '/wp-json/zz/v1/log' ) ).slice( 0, 1800 )
);
console.log( '--- browser errors:' );
[ ...jsErrors ].forEach( ( e ) => console.log( e ) );
await b.close();
