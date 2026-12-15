<?php
// SOLO DESARROLLO: guarda los correos en wp-content/correos/ en lugar de enviarlos. No subir a producción.
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	$dir = WP_CONTENT_DIR . '/correos';
	wp_mkdir_p( $dir );
	$to = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : $atts['to'];
	$name = gmdate( 'His' ) . '-' . substr( md5( $to . $atts['subject'] . microtime() ), 0, 6 ) . '.html';
	file_put_contents( "$dir/$name", "<!-- Para: $to -->\n<!-- Asunto: {$atts['subject']} -->\n<!-- Cabeceras: " . str_replace( [ "\r", "\n", '--' ], [ '', ' | ', '-' ], is_array( $atts['headers'] ) ? implode( "\n", $atts['headers'] ) : (string) $atts['headers'] ) . " -->\n" . $atts['message'] );
	return true;
}, 10, 2 );
