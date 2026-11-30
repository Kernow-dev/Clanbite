<?php
/**
 * The optional block title. Read-only. Run: `php tests/php/block-titles.php`.
 *
 * @package clanbite
 */

require __DIR__ . '/harness.php';

do_action( 'init' );

foreach ( array(
	'nothing'                             => array( '', false ),
	'an empty wrapper'                    => array( '<div class="a"><ul></ul></div>', false ),
	'only script, style and template'     => array( '<div><script>var a=1;</script><style>a{}</style><template><p>No</p></template></div>', false ),
	'only a hidden message'               => array( '<div><p hidden>No</p></div>', false ),
	'hidden sections inside each other'   => array( '<div hidden><div><div><button>No</button></div></div><p>No</p></div>', false ),
	'a closed dialog'                     => array( '<div><dialog><div><button>Close</button></div></dialog></div>', false ),
	'screen reader text and hidden field' => array( '<div><span class="screen-reader-text">No</span><input type="hidden" value="1"></div>', false ),
	'text'                                => array( '<div><p>Yes</p></div>', true ),
	'text after a hidden section'         => array( '<div><div hidden><div></div></div><p>Yes</p></div>', true ),
	'a picture'                           => array( '<div><img src="a.png" alt=""></div>', true ),
	'an icon link'                        => array( '<ul><li><a href="#"><svg></svg></a></li></ul>', true ),
	'a message'                           => array( '<div><p>No media uploaded.</p></div>', true ),
) as $label => $case ) {
	$t->ok( $label, clanbite_block_output_has_content( $case[0] ) === $case[1] );
}

$block = static function ( string $name, array $attrs ): string {
	return render_block(
		array(
			'blockName'    => $name,
			'attrs'        => $attrs,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		)
	);
};

$registry = WP_Block_Type_Registry::get_instance();
foreach ( clanbite_titled_blocks() as $name ) {
	$type = $registry->get_registered( $name );
	if ( $type ) {
		$t->ok( "{$name} accepts a title", isset( $type->attributes['heading'], $type->attributes['headingLevel'] ) );
	}
}

$with = $block( 'clanbite/match-list', array( 'heading' => 'Zz <b>Title</b>', 'headingLevel' => 2 ) );
$t->ok( 'the title is printed above the block, as plain text', str_contains( $with, '<h2 class="wp-block-heading clanbite-block-title">Zz Title</h2>' ) && strpos( $with, 'clanbite-block-title' ) < strpos( $with, 'wp-block-clanbite-match-list' ) );
$t->ok( 'heading levels stay between 2 and 6', str_contains( $block( 'clanbite/match-list', array( 'heading' => 'Zz', 'headingLevel' => 1 ) ), '<h2 ' ) );
$t->ok( 'a wide block stays wide', str_contains( $block( 'clanbite/match-list', array( 'heading' => 'Zz', 'align' => 'wide' ) ), 'clanbite-titled-block alignwide' ) );
$t->ok( 'no title leaves the block as it was', ! str_contains( $block( 'clanbite/match-list', array() ), 'clanbite-titled-block' ) );

wp_set_current_user( 0 );
foreach ( array( 'clanbite/profile-completion', 'clanbite/match-card', 'clanbite/player-social-links' ) as $name ) {
	$t->ok( "{$name} shows a visitor neither content nor title", '' === trim( $block( $name, array( 'heading' => 'Zz' ) ) ) );
}
$t->ok( 'a block that offers no title ignores one', ! str_contains( $block( 'clanbite/player-display-name', array( 'heading' => 'Zz' ) ), 'clanbite-titled-block' ) );

exit( $t->finish() );
