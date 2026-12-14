<?php
/**
 * Generates languages/ai-customer-experience.pot from the plugin source.
 *
 * Development helper (WP-CLI "wp i18n make-pot" produces an equivalent file).
 * Usage: php bin/make-pot.php <plugin_dir> <out.pot>
 *
 * Supports __, _e, esc_html__, esc_html_e, esc_attr__, esc_attr_e and _n with
 * literal strings, plus "translators:" comments.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
$dir     = rtrim( $argv[1], '/' );
$out     = $argv[2];
$funcs   = array( '__' => 1, '_e' => 1, 'esc_html__' => 1, 'esc_html_e' => 1, 'esc_attr__' => 1, 'esc_attr_e' => 1, '_n' => 2 );
$entries = array();
$skip    = '#/(vendor|tests|node_modules|\.git)/#';

/**
 * Value of a PHP string literal token.
 *
 * @param string $literal Literal including quotes.
 * @return string
 */
function aicxa_pot_literal( $literal ) {
	$q    = $literal[0];
	$body = substr( $literal, 1, -1 );
	if ( "'" === $q ) {
		return str_replace( array( "\\\\", "\\'" ), array( "\\", "'" ), $body );
	}
	return stripcslashes( $body );
}

$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	if ( 'php' !== $file->getExtension() || preg_match( $skip, $file->getPathname() ) ) {
		continue;
	}
	$rel     = substr( $file->getPathname(), strlen( $dir ) + 1 );
	$tokens  = token_get_all( file_get_contents( $file->getPathname() ) );
	$comment = '';
	for ( $i = 0, $n = count( $tokens ); $i < $n; $i++ ) {
		$t = $tokens[ $i ];
		if ( is_array( $t ) && T_COMMENT === $t[0] && false !== stripos( $t[1], 'translators:' ) ) {
			$comment = trim( preg_replace( '#^/\*+|\*+/$|^//#', '', $t[1] ) );
			continue;
		}
		if ( ! is_array( $t ) || T_STRING !== $t[0] || ! isset( $funcs[ $t[1] ] ) ) {
			continue;
		}
		$j = $i + 1;
		while ( isset( $tokens[ $j ] ) && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
			$j++;
		}
		if ( '(' !== $tokens[ $j ] ) {
			continue;
		}
		$strings = array();
		$line    = 0;
		for ( $k = $j + 1; $k < $n && count( $strings ) < $funcs[ $t[1] ]; $k++ ) {
			$tk = $tokens[ $k ];
			if ( is_array( $tk ) && in_array( $tk[0], array( T_WHITESPACE, T_COMMENT ), true ) || ',' === $tk ) {
				continue;
			}
			if ( ! is_array( $tk ) || T_CONSTANT_ENCAPSED_STRING !== $tk[0] ) {
				break;
			}
			$strings[] = aicxa_pot_literal( $tk[1] );
			$line      = $tk[2];
		}
		if ( count( $strings ) !== $funcs[ $t[1] ] ) {
			continue;
		}
		$key = implode( "\0", $strings );
		if ( ! isset( $entries[ $key ] ) ) {
			$entries[ $key ] = array(
				'strings' => $strings,
				'refs'    => array(),
				'comment' => '',
			);
		}
		$entries[ $key ]['refs'][] = $rel . ':' . $line;
		if ( $comment ) {
			$entries[ $key ]['comment'] = $comment;
			$comment                    = '';
		}
	}
}

preg_match( '/Version:\s*([^\s]+)/', file_get_contents( $dir . '/ai-customer-experience.php' ), $m );
$esc  = function ( $s ) {
	return addcslashes( $s, "\"\\\n\t" );
};
$pot  = "# Copyright (C) Omaha SEO Company\n# This file is distributed under the GPL-2.0-or-later.\nmsgid \"\"\nmsgstr \"\"\n";
$pot .= "\"Project-Id-Version: AI Customer Experience Assistant " . ( $m[1] ?? '' ) . "\\n\"\n\"MIME-Version: 1.0\\n\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\"Content-Transfer-Encoding: 8bit\\n\"\n\"Plural-Forms: nplurals=INTEGER; plural=EXPRESSION;\\n\"\n\"X-Domain: ai-customer-experience\\n\"\n\n";
foreach ( $entries as $e ) {
	if ( $e['comment'] ) {
		$pot .= '#. ' . $e['comment'] . "\n";
	}
	$pot .= '#: ' . implode( ' ', array_slice( $e['refs'], 0, 4 ) ) . "\n";
	if ( preg_match( '/%[0-9$]*[sd]/', $e['strings'][0] ) ) {
		$pot .= "#, php-format\n";
	}
	$pot .= 'msgid "' . $esc( $e['strings'][0] ) . "\"\n";
	if ( 2 === count( $e['strings'] ) ) {
		$pot .= 'msgid_plural "' . $esc( $e['strings'][1] ) . "\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n\n";
	} else {
		$pot .= "msgstr \"\"\n\n";
	}
}
file_put_contents( $out, $pot );
echo count( $entries ) . " strings written to $out\n";
