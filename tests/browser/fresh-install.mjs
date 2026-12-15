/* eslint-disable no-console, no-shadow, no-undef, no-unused-vars, curly, no-nested-ternary */
/**
 * A fresh WordPress, a default theme and only the plugin zips: what a person who has just installed Clanbite sees.
 *
 * Run from the Clanbite folder:   node tests/browser/fresh-install.mjs [scenarios]
 *   scenarios   comma list of `looks`, `seo` (default: all)
 *   THEME       a WordPress.org theme slug (default `twentytwentyfive`; try `twentytwentyone` for a classic theme)
 *   ADDONS      comma list of add-on folders to install beside Clanbite (default `clanbite-forums,clanbite-social-kit`)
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
console.log(
	'PHPLOG ' +
		JSON.stringify( await api( '/wp-json/zz/v1/log' ) ).slice( 0, 1800 )
);
console.log( '--- browser errors:' );
[ ...jsErrors ].forEach( ( e ) => console.log( e ) );
await b.close();
