<?php
// Run with wp eval-file tests/gutenberg-roundtrip.php on a test site.
defined( 'WP_CLI' ) && WP_CLI || exit;

$markup = \Nebulas\EditorialMCP\paragraph_blocks( "È già l’ora.\r\n«Sì!»\r\n \r\nMorale & <x>" );
$blocks = array_values( array_filter( parse_blocks( $markup ), static function ( $block ) {
    return null !== $block['blockName'] || '' !== trim( $block['innerHTML'] );
} ) );
if ( array( 'core/paragraph', 'core/paragraph' ) !== array_column( $blocks, 'blockName' )
    || '<p>È già l’ora.<br>«Sì!»</p>' !== trim( $blocks[0]['innerHTML'] )
    || '<p>Morale &amp; &lt;x&gt;</p>' !== trim( $blocks[1]['innerHTML'] )
    || serialize_blocks( parse_blocks( $markup ) ) !== $markup ) {
    WP_CLI::error( 'Unexpected paragraph serialization.' );
}
WP_CLI::success( 'Paragraph round trip passed.' );
