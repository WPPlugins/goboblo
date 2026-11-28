<?php
/**
 * The content of the pattern "Sports bar (Lyktan)", printed only when WordPress needs it: WordPress
 * 6.5+ includes this file (the pattern's filePath) when the editor fetches the patterns, so no other
 * request builds it (testare W9 B1). Before 6.5 Goboblo_Patterns::load() builds the content itself
 * (Goboblo_Lyktan::pattern_content(), no file).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

// Block markup built from escaped parts (Goboblo_Lyktan::markup()), escaped again as it is printed.
echo wp_kses_post( Goboblo_Lyktan::pattern_content() );
