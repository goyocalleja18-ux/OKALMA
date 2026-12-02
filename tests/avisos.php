<?php
// Recordatorios de alquiler: se envían una vez y no se repiten; los días cerrados no se envía nada.
$_SERVER['HTTP_HOST'] = preg_replace( '#^https?://#', '', getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080' );
require dirname( __DIR__ ) . '/site/wp-load.php';
delete_option( 'okalma_avisos_enviados' );
$hoy = wp_date( 'Y-m-d' );
while ( Okalma_Alquiler::is_closed( $hoy ) ) { $hoy = gmdate( 'Y-m-d', strtotime( "$hoy +1 day UTC" ) ); }
$a = Okalma_Avisos::run( $hoy );
$b = Okalma_Avisos::run( $hoy );
echo "Primera pasada: ", json_encode( $a ), " · segunda: ", json_encode( $b ), "\n";
$ok = array_sum( $b ) === 0;
echo $ok ? "  ✓ no se repiten avisos\n" : "  FALLO: avisos repetidos\n";
exit( $ok ? 0 : 1 );
