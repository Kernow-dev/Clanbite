const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

// Hand-written (non-block) scripts and styles live in src/assets/ and are built to assets/dist/ with the same relative names.
const src = ( file ) => path.resolve( __dirname, 'src', 'assets', file );

module.exports = {
	...defaultConfig,
	entry: {
		'block-icons-editor': src( 'block-icons-editor.css' ),
		'css/clanbite-avatars': src( 'css/clanbite-avatars.css' ),
		'css/clanbite-block-title': src( 'css/clanbite-block-title.css' ),
		'css/clanbite-buttons': src( 'css/clanbite-buttons.css' ),
		'css/clanbite-forms': src( 'css/clanbite-forms.css' ),
		'css/clanbite-player-media-editor': src(
			'css/clanbite-player-media-editor.css'
		),
		'css/clanbite-players-directory': src(
			'css/clanbite-players-directory.css'
		),
		'css/clanbite-player-notifications-page': src(
			'css/clanbite-player-notifications-page.css'
		),
		'css/clanbite-skeleton': src( 'css/clanbite-skeleton.css' ),
		'css/clanbite-toasts': src( 'css/clanbite-toasts.css' ),
		'css/clanbite-typing': src( 'css/clanbite-typing.css' ),
		'css/clanbite-empty': src( 'css/clanbite-empty.css' ),
		'css/clanbite-confirm': src( 'css/clanbite-confirm.css' ),
		'css/clanbite-menu': src( 'css/clanbite-menu.css' ),
		'css/clanbite-settings': src( 'css/clanbite-settings.css' ),
		'css/clanbite-tokens': src( 'css/clanbite-tokens.css' ),
		'js/admin/match-sources': src( 'js/admin/match-sources.js' ),
		'js/admin/games': src( 'js/admin/games.js' ),
		'js/admin/steam': src( 'js/admin/steam.js' ),
		'js/clanbite-games-editor': src( 'js/clanbite-games-editor.js' ),
		'css/clanbite-games-editor': src( 'css/clanbite-games-editor.css' ),
		'js/admin/team-options-editor': src(
			'js/admin/team-options-editor.js'
		),
		'js/clanbite-block-fields': src( 'js/clanbite-block-fields.js' ),
		'js/clanbite-block-title': src( 'js/clanbite-block-title.js' ),
		'js/clanbite-components': src( 'js/clanbite-components.js' ),
		'js/clanbite-copy-text': src( 'js/clanbite-copy-text.js' ),
		'js/clanbite-player-media-editor': src(
			'js/clanbite-player-media-editor.js'
		),
		'js/clanbite-player-notifications-page': src(
			'js/clanbite-player-notifications-page.js'
		),
		'js/clanbite-image-upload': src( 'js/clanbite-image-upload.js' ),
		'js/clanbite-popups': src( 'js/clanbite-popups.js' ),
		'js/clanbite-skeleton': src( 'js/clanbite-skeleton.js' ),
		'js/clanbite-realtime': src( 'js/clanbite-realtime.js' ),
		'js/clanbite-live-media': src( 'js/clanbite-live-media.js' ),
		'js/clanbite-live-refresh': src( 'js/clanbite-live-refresh.js' ),
		'js/clanbite-live-nav': src( 'js/clanbite-live-nav.js' ),
		'js/clanbite-typing': src( 'js/clanbite-typing.js' ),
		'js/clanbite-time': src( 'js/clanbite-time.js' ),
		'js/clanbite-confirm': src( 'js/clanbite-confirm.js' ),
		'js/clanbite-api': src( 'js/clanbite-api.js' ),
		'js/clanbite-report': src( 'js/clanbite-report.js' ),
		'js/clanbite-menu': src( 'js/clanbite-menu.js' ),
		'js/clanbite-settings': src( 'js/clanbite-settings.js' ),
		'js/clanbite-toasts': src( 'js/clanbite-toasts.js' ),
		'clanbite-admin': path.resolve( __dirname, 'src', 'admin', 'index.js' ),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'assets', 'dist' ),
	},
	plugins: ( defaultConfig.plugins || [] ).filter( ( plugin ) => {
		const n = plugin?.constructor?.name || '';
		// Avoid copying block assets / PHP from the whole plugin tree into dist/.
		return n !== 'CopyPlugin' && n !== 'PhpFilePathsPlugin';
	} ),
};
