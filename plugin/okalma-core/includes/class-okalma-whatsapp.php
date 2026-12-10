<?php
/**
 * OKALMA → Pedido de WhatsApp.
 *
 * El cliente escribe por WhatsApp lo que necesita como le sale («10 tacos del 8, 2 siliconas…»). Aquí se pega ese
 * mensaje tal cual y la web lo convierte en un pedido: separa las líneas, saca las cantidades (números, «x6»,
 * «dos», «media docena», «2 cajas»), busca cada artículo por referencia, código de barras o palabras del nombre, y
 * reconoce al cliente por el nombre o el teléfono que WhatsApp pone al copiar. Lo que no encuentra se queda como
 * texto para que lo lea quien prepara. Nadie vuelve a escribir el pedido.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Whatsapp {

	const SLUG   = 'okalma-whatsapp';
	const INDICE = 'okalma_indice_articulos';

	const NUMEROS = [
		'un' => 1, 'una' => 1, 'uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7,
		'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'once' => 11, 'doce' => 12, 'quince' => 15, 'veinte' => 20,
		'veinticinco' => 25, 'treinta' => 30, 'cincuenta' => 50, 'cien' => 100, 'docena' => 12,
	];

	/** Palabras que no ayudan a saber qué artículo es. */
	const VACIAS = [ 'de', 'del', 'la', 'el', 'los', 'las', 'un', 'una', 'unos', 'unas', 'uno', 'para', 'con', 'sin', 'y', 'o', 'a', 'al',
		'en', 'que', 'me', 'mi', 'te', 'se', 'lo', 'le', 'nos', 'por', 'favor', 'porfa', 'porfavor', 'pf', 'hola', 'buenos', 'buenas', 'dias', 'tardes',
		'gracias', 'mil', 'saludo', 'saludos', 'necesito', 'necesitaria', 'necesitamos', 'quiero', 'querria', 'queria', 'ponme', 'pon', 'poner',
		'preparar', 'prepararme', 'preparame', 'mandar', 'mandame', 'enviar', 'traer', 'traerme', 'tambien', 'mas', 'otra', 'otro', 'otras', 'otros',
		'esto', 'eso', 'esos', 'esas', 'este', 'esta', 'estos', 'estas', 'cosa', 'cosas', 'tipo', 'como', 'llama', 'se', 'no', 'si', 'se', 'cual',
		'x', 'ud', 'uds', 'u', 'unidad', 'unidades', 'unid', 'caja', 'cajas', 'paquete', 'paquetes', 'bolsa', 'bolsas', 'pack', 'mismo', 'misma',
		'medida', 'tamano', 'bueno', 'vale', 'ok', 'tal', 'manana', 'hoy', 'tarde', 'pasado', 'luego', 'ahora', 'urgente', 'obra', 'nave', 'soy',
		'somos', 'es', 'son', 'hay', 'tienes', 'teneis', 'tenéis', 'puedes', 'podeis', 'vez', 'ya', 'pero', 'aqui', 'alli', 'eh', 'pues', 'muy' ];

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 6 );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_action( 'okalma_articulos_sincronizados', [ __CLASS__, 'borrar_indice' ] );
		add_action( 'woocommerce_update_product', [ __CLASS__, 'borrar_indice' ] );
		add_action( 'woocommerce_new_product', [ __CLASS__, 'borrar_indice' ] );
		add_action( 'admin_post_okalma_wa_olvidar', [ __CLASS__, 'olvidar' ] );
		add_action( 'admin_post_okalma_wa_sin_csv', [ __CLASS__, 'csv_sin' ] );
	}

	public static function menu() {
		$hook = add_submenu_page( Okalma_Panel::PARENT, 'Pedido de WhatsApp', 'Pedido de WhatsApp', Okalma_Staff::CAP, self::SLUG, [ __CLASS__, 'render' ] );
		add_action( 'load-' . $hook, fn() => Okalma_Staff::enqueue( 'whatsapp' ) );
	}

	public static function routes() {
		register_rest_route( Okalma_Sync::NS, '/staff/whatsapp/leer', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'leer_rest' ],
			'permission_callback' => [ 'Okalma_Staff', 'permission' ],
		] );
		register_rest_route( Okalma_Sync::NS, '/staff/whatsapp/aprender', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'aprender_rest' ],
			'permission_callback' => [ 'Okalma_Staff', 'permission' ],
		] );
	}

	/* ------------------------------------------------------------------ nombres de obra */

	const NOMBRES = 'okalma_wa_nombres';
	const SIN     = 'okalma_wa_sin_identificar';

	/**
	 * Clave de un trozo para recordarlo: sus palabras útiles, sin cantidad, ordenadas.
	 * «10 setas» y «setas x10» dan la misma clave: «seta».
	 */
	public static function clave( $texto ) {
		[ , , $resto ] = self::cantidad( $texto );
		$p = array_filter( self::palabras( $resto ), fn( $t ) => ! in_array( $t, self::VACIAS, true ) && ( strlen( $t ) >= 3 || ctype_digit( $t ) ) );
		$p = array_values( array_unique( $p ) );
		sort( $p );
		return implode( ' ', $p );
	}

	/** Artículo que el equipo ya ha dicho que es para este nombre («setas» → protector de esperas), o null. */
	public static function nombre_aprendido( $texto, $indice = null ) {
		$k = self::clave( $texto );
		if ( $k === '' ) {
			return null;
		}
		$nombres = (array) get_option( self::NOMBRES, [] );
		$hit     = $nombres[ $k ] ?? null;
		if ( ! $hit ) {
			// También dentro de una frase más larga («10 setas para la obra de Rubí»), pero solo si el nombre
			// aprendido lleva alguna palabra que no sale en ningún artículo: una palabra de obra, no una normal.
			$i     = $indice ?: self::indice();
			$mias  = explode( ' ', $k );
			$largo = 0;
			foreach ( $nombres as $clave => $n ) {
				$suyas = explode( ' ', $clave );
				$jerga = array_filter( $suyas, fn( $t ) => ! ctype_digit( $t ) && ! isset( $i['df'][ $t ] ) );
				if ( $jerga && ! array_diff( $suyas, $mias ) && count( $suyas ) > $largo ) {
					$hit   = $n;
					$largo = count( $suyas );
				}
			}
		}
		$p = $hit ? wc_get_product( (int) $hit['id'] ) : null;
		return $p && $p->get_status() === 'publish' ? $p : null;
	}

	/**
	 * Al guardar un pedido de WhatsApp: lo que el equipo eligió a mano se recuerda para la próxima vez,
	 * y lo que se quedó sin identificar se apunta (lo que nos piden y no encontramos).
	 * { "pares": [ { "texto": "10 setas", "id": 123 } ], "sin": [ "una cosa de esas azules" ], "cliente": "Reformas Vallès" }
	 */
	public static function aprender_rest( WP_REST_Request $r ) {
		$d       = $r->get_json_params();
		$nombres = (array) get_option( self::NOMBRES, [] );
		$n       = 0;
		foreach ( array_slice( (array) ( $d['pares'] ?? [] ), 0, 50 ) as $par ) {
			$k = self::clave( $par['texto'] ?? '' );
			$p = wc_get_product( absint( $par['id'] ?? 0 ) );
			if ( $k === '' || ! $p || mb_strlen( $k ) > 80 ) {
				continue;
			}
			$nombres[ $k ] = [ 'id' => $p->get_id(), 'texto' => sanitize_text_field( mb_substr( $par['texto'], 0, 80 ) ), 'fecha' => wp_date( 'Y-m-d' ), 'por' => wp_get_current_user()->display_name ];
			$n++;
		}
		if ( $n ) {
			update_option( self::NOMBRES, array_slice( $nombres, -3000, null, true ), false );
		}
		$sin = (array) get_option( self::SIN, [] );
		foreach ( array_slice( (array) ( $d['sin'] ?? [] ), 0, 50 ) as $t ) {
			$t = sanitize_text_field( mb_substr( (string) $t, 0, 120 ) );
			if ( $t !== '' ) {
				$sin[] = [ 'texto' => $t, 'cliente' => sanitize_text_field( mb_substr( (string) ( $d['cliente'] ?? '' ), 0, 80 ) ), 'fecha' => wp_date( 'Y-m-d H:i' ) ];
			}
		}
		update_option( self::SIN, array_slice( $sin, -1000 ), false );
		return [ 'aprendidos' => $n ];
	}

	/** Olvidar un nombre aprendido mal (desde Ajustes y conexión). */
	public static function olvidar() {
		check_admin_referer( 'okalma_wa_olvidar' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		$nombres = (array) get_option( self::NOMBRES, [] );
		unset( $nombres[ sanitize_text_field( wp_unslash( $_POST['clave'] ?? '' ) ) ] );
		update_option( self::NOMBRES, $nombres, false );
		wp_safe_redirect( admin_url( 'admin.php?page=okalma#nombres' ) );
		exit;
	}

	/** Lo que se ha pedido por WhatsApp y no se ha sabido qué artículo era, en CSV. */
	public static function csv_sin() {
		check_admin_referer( 'okalma_wa_sin_csv' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=pedido-y-no-identificado-' . wp_date( 'Y-m-d' ) . '.csv' );
		$f = fopen( 'php://output', 'w' );
		fwrite( $f, "\xEF\xBB\xBF" );
		fputcsv( $f, [ 'fecha', 'cliente', 'lo_que_pidio' ], ';' );
		foreach ( (array) get_option( self::SIN, [] ) as $l ) {
			fputcsv( $f, [ $l['fecha'], $l['cliente'], $l['texto'] ], ';' );
		}
		fclose( $f );
		exit;
	}

	public static function borrar_indice() {
		delete_transient( self::INDICE );
	}

	/* ------------------------------------------------------------------ texto */

	public static function normalizar( $s ) {
		$s = remove_accents( mb_strtolower( (string) $s, 'UTF-8' ) );
		$s = str_replace( [ 'ø', '×', '½' ], [ ' ', ' x ', ' 1/2 ' ], $s );
		$s = preg_replace( '/(\d),(\d)/', '$1.$2', $s );
		$s = preg_replace( '/(\d)(mm|cm|m|l|kg|g|v|w|a|ml)\b/', '$1 $2', $s );
		return trim( preg_replace( '/[^a-z0-9.\/]+/', ' ', $s ) );
	}

	/** Singular aproximado: brocas → broca, discos → disco, tornillos → tornillo. */
	public static function raiz( $t ) {
		if ( strlen( $t ) > 4 && str_ends_with( $t, 'es' ) && ! preg_match( '/(ue|ie)s$/', $t ) ) {
			return substr( $t, 0, -2 );
		}
		if ( strlen( $t ) > 3 && str_ends_with( $t, 's' ) ) {
			return substr( $t, 0, -1 );
		}
		return $t;
	}

	public static function palabras( $s ) {
		$out = [];
		foreach ( explode( ' ', self::normalizar( $s ) ) as $t ) {
			$t = trim( $t, './' );
			if ( $t === '' ) {
				continue;
			}
			$out[] = ctype_digit( str_replace( [ '.', '/' ], '', $t ) ) ? $t : self::raiz( $t );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ índice de artículos */

	/** [ id => [ 'p' => [palabras], 'sku' => 'abc-1', 'ean' => [...] ] ] y cuántos artículos llevan cada palabra. */
	public static function indice() {
		$i = get_transient( self::INDICE );
		if ( is_array( $i ) && isset( $i['arts'] ) ) {
			return $i;
		}
		global $wpdb;
		$filas = $wpdb->get_results(
			"SELECT p.ID, p.post_title,
				(SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_sku' LIMIT 1) AS sku,
				(SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_global_unique_id' LIMIT 1) AS ean
			FROM {$wpdb->posts} p WHERE p.post_type = 'product' AND p.post_status = 'publish'"
		);
		$extra = [];
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", Okalma_Codigos::META ) ) as $r ) {
			$extra[ (int) $r->post_id ][] = $r->meta_value;
		}
		$arts = [];
		$df   = [];
		foreach ( $filas as $f ) {
			$p = array_values( array_unique( self::palabras( $f->post_title ) ) );
			foreach ( $p as $t ) {
				$df[ $t ] = ( $df[ $t ] ?? 0 ) + 1;
			}
			$arts[ (int) $f->ID ] = [ 'p' => $p, 'sku' => strtolower( (string) $f->sku ), 'ean' => array_filter( array_merge( [ (string) $f->ean ], $extra[ (int) $f->ID ] ?? [] ) ) ];
		}
		$i = [ 'arts' => $arts, 'df' => $df, 'n' => max( 1, count( $arts ) ) ];
		set_transient( self::INDICE, $i, HOUR_IN_SECONDS );
		return $i;
	}

	/* ------------------------------------------------------------------ lectura del mensaje */

	/**
	 * Quita lo que WhatsApp añade al copiar varios mensajes y devuelve [ remitente, texto ].
	 * «[10:32, 3/12/2026] Juan Obras: …» (ordenador) o «3/12/26, 10:32 - Juan Obras: …» (móvil).
	 */
	public static function quitar_cabeceras( $texto ) {
		$remitente = '';
		$lineas    = [];
		foreach ( preg_split( '/\R/u', (string) $texto ) as $l ) {
			if ( preg_match( '/^\s*\[?\s*(?:\d{1,2}:\d{2}(?::\d{2})?,?\s*\d{1,2}\/\d{1,2}\/\d{2,4}|\d{1,2}\/\d{1,2}\/\d{2,4},?\s*\d{1,2}:\d{2}(?::\d{2})?)\s*\]?\s*-?\s*([^:]{1,60}):\s?(.*)$/u', $l, $m ) ) {
				$remitente = $remitente ?: trim( $m[1] );
				$l         = $m[2];
			}
			$lineas[] = $l;
		}
		return [ $remitente, implode( "\n", $lineas ) ];
	}

	/** Separa el mensaje en trozos que son, cada uno, un artículo. */
	public static function trozos( $texto ) {
		$out = [];
		foreach ( preg_split( '/\R/u', $texto ) as $l ) {
			$l = trim( preg_replace( '/^\s*(?:[-*•·>]+|\d{1,2}[.)](?=\s+\D))\s*/u', '', $l ) );
			if ( $l === '' ) {
				continue;
			}
			// «10 tacos, 2 siliconas y una cinta»: corta en comas, punto y coma y « y » si detrás viene una cantidad.
			$num   = '(?:\d+|' . implode( '|', array_keys( self::NUMEROS ) ) . '|media)';
			$parts = preg_split( '/\s*[;,]\s*|\s+y\s+(?=' . $num . '\b)/iu', $l );
			foreach ( $parts as $p ) {
				$p = trim( preg_replace( '/^(y|e|tambien|también|y también|además|ademas)\s+/iu', '', trim( $p ) ) );
				if ( $p !== '' ) {
					$out[] = $p;
				}
			}
		}
		return $out;
	}

	/** Saca la cantidad del trozo: [ cantidad, ¿en cajas?, texto sin la cantidad ]. */
	public static function cantidad( $t ) {
		$n    = self::normalizar( $t );
		$caja = (bool) preg_match( '/\b(caja|cajas|paquete|paquetes)\b/', $n );
		$qty  = null;
		$pats = [
			'/\b(?:x|por)\s*(\d+(?:\.\d+)?)\b(?!\s*(?:mm|cm|m|l|kg|g|v|w|ml)\b)/' => 1,
			'/\b(\d+(?:\.\d+)?)\s*(?:uds|ud|unidades|unid|u|cajas|caja|paquetes|paquete)\b/' => 1,
			'/^(\d+(?:\.\d+)?)\s*x?\s+(?=[a-z])/' => 1,
		];
		foreach ( $pats as $re => $g ) {
			if ( preg_match( $re, $n, $m ) ) {
				$qty = (float) $m[ $g ];
				$n   = trim( preg_replace( $re, ' ', $n, 1 ) );
				break;
			}
		}
		if ( $qty === null && preg_match( '/^(media docena|una docena|docena|' . implode( '|', array_keys( self::NUMEROS ) ) . ')\b/', $n, $m ) ) {
			$qty = $m[1] === 'media docena' ? 6 : ( $m[1] === 'una docena' ? 12 : self::NUMEROS[ $m[1] ] );
			$n   = trim( substr( $n, strlen( $m[1] ) ) );
		}
		return [ $qty, $caja, $n ];
	}

	/** Busca el artículo: devuelve [ [id, puntuación 0–1], … ] de mejor a peor. */
	public static function buscar( $texto, $indice = null ) {
		$i     = $indice ?: self::indice();
		$toks  = self::palabras( $texto );
		$cands = [];
		// Referencia o código de barras escritos tal cual.
		foreach ( $toks as $t ) {
			if ( strlen( $t ) < 4 ) {
				continue;
			}
			foreach ( $i['arts'] as $id => $a ) {
				if ( ( $a['sku'] && str_replace( '-', '', $a['sku'] ) === str_replace( [ '-', ' ' ], '', $t ) ) || in_array( $t, $a['ean'], true ) ) {
					return [ [ $id, 1.0 ] ];
				}
			}
		}
		$sku = self::normalizar( $texto );
		foreach ( $i['arts'] as $id => $a ) {
			if ( $a['sku'] && preg_match( '/\b' . preg_quote( self::normalizar( $a['sku'] ), '/' ) . '\b/', $sku ) ) {
				return [ [ $id, 1.0 ] ];
			}
		}

		$pal = array_values( array_unique( array_filter( $toks, fn( $t ) => ! ctype_digit( str_replace( [ '.', '/' ], '', $t ) ) && strlen( $t ) >= 3 && ! in_array( $t, self::VACIAS, true ) ) ) );
		$num = array_values( array_unique( array_filter( $toks, fn( $t ) => ctype_digit( str_replace( [ '.', '/' ], '', $t ) ) ) ) );
		if ( ! $pal ) {
			return [];
		}
		$peso  = fn( $t ) => log( 1 + $i['n'] / max( 1, $i['df'][ $t ] ?? 1 ) );
		$total = 0;
		foreach ( $pal as $t ) {
			$total += isset( $i['df'][ $t ] ) || self::prefijo_en_indice( $t, $i ) ? $peso( $t ) : 0.6;
		}
		foreach ( $i['arts'] as $id => $a ) {
			$s = 0.0;
			$hits = 0;
			foreach ( $pal as $t ) {
				foreach ( $a['p'] as $w ) {
					if ( $w === $t || ( strlen( $t ) >= 4 && strlen( $w ) >= 4 && ( str_starts_with( $w, $t ) || str_starts_with( $t, $w ) ) ) ) {
						$s += $peso( $w );
						$hits++;
						break;
					}
				}
			}
			if ( ! $hits ) {
				continue;
			}
			$score = $s / max( 0.01, $total );
			foreach ( $num as $n ) {
				$score += in_array( $n, $a['p'], true ) ? 0.15 : 0;
			}
			$cands[] = [ $id, min( 1.0, $score ) ];
		}
		usort( $cands, fn( $x, $y ) => $y[1] <=> $x[1] );
		return array_slice( $cands, 0, 4 );
	}

	private static function prefijo_en_indice( $t, $i ) {
		if ( strlen( $t ) < 4 ) {
			return false;
		}
		foreach ( $i['df'] as $w => $n ) {
			if ( strlen( $w ) >= 4 && ( str_starts_with( $w, $t ) || str_starts_with( $t, $w ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Lee el mensaje entero. */
	public static function leer( $texto ) {
		[ $remitente, $texto ] = self::quitar_cabeceras( $texto );
		$indice   = self::indice();
		$lineas   = [];
		$ignorado = [];
		foreach ( self::trozos( $texto ) as $trozo ) {
			[ $qty, $caja, $resto ] = self::cantidad( $trozo );
			$cands = self::buscar( $resto, $indice );
			$aprendido = self::nombre_aprendido( $trozo, $indice );
			if ( $aprendido ) {
				// Nombre de obra que ya nos enseñaron: manda sobre la búsqueda normal.
				$cands = array_merge( [ [ $aprendido->get_id(), 1.0 ] ], array_values( array_filter( $cands, fn( $c ) => $c[0] !== $aprendido->get_id() ) ) );
			}
			$mejor = $cands[0] ?? null;
			$segundo = $aprendido ? 0 : ( $cands[1][1] ?? 0 );
			$estado = 'sin';
			if ( $mejor && $mejor[1] >= 0.55 && ( $mejor[1] - $segundo >= 0.1 || $mejor[1] >= 0.95 ) ) {
				$estado = 'ok';
			} elseif ( $mejor && $mejor[1] >= 0.3 ) {
				$estado = 'dudoso';
			}
			$utiles = array_filter( self::palabras( $resto ), fn( $t ) => ! in_array( $t, self::VACIAS, true ) && ! ctype_digit( $t ) && strlen( $t ) >= 3 );
			if ( $estado === 'sin' && ( ! $utiles || $qty === null && count( $utiles ) <= 2 && preg_match( '/\b(hola|buen|gracias|saludo|un saludo|necesit|para (hoy|manana)|porfa|favor|vale|ok)\b/', self::normalizar( $trozo ) ) ) ) {
				$ignorado[] = $trozo;
				continue;
			}
			$prod  = $mejor && $estado !== 'sin' ? wc_get_product( $mejor[0] ) : null;
			$cant  = $qty ?? 1;
			$ncaja = $prod ? max( 1, (int) $prod->get_meta( '_okalma_caja' ) ) : 1;
			$lineas[] = [
				'texto'       => $trozo,
				'cantidad'    => $caja && $ncaja > 1 ? $cant * $ncaja : $cant,
				'cajas'       => $caja && $ncaja > 1 ? [ 'cajas' => $cant, 'por_caja' => $ncaja ] : null,
				'estado'      => $prod ? $estado : 'sin',
				'aprendido'   => (bool) $aprendido,
				'producto'    => $prod ? Okalma_Staff::product_array( $prod ) : null,
				'alternativas'=> array_values( array_filter( array_map( function ( $c ) use ( $mejor ) {
					$p = $c[0] !== ( $mejor[0] ?? 0 ) && $c[1] >= 0.25 ? wc_get_product( $c[0] ) : null;
					return $p ? Okalma_Staff::product_array( $p ) : null;
				}, $cands ) ) ),
			];
		}

		// Cliente: por el teléfono o el nombre con que WhatsApp guarda el contacto.
		$cliente = [ 'nombre' => '', 'telefono' => '', 'candidatos' => [] ];
		if ( $remitente ) {
			$tel = preg_replace( '/\D/', '', $remitente );
			if ( strlen( $tel ) >= 9 && strlen( $tel ) <= 13 && ! preg_match( '/[a-z]{2}/i', $remitente ) ) {
				$cliente['telefono'] = substr( $tel, -9 );
			} else {
				$cliente['nombre'] = $remitente;
			}
			$req = new WP_REST_Request( 'GET' );
			$req->set_param( 'q', $cliente['telefono'] ?: $remitente );
			$cliente['candidatos'] = Okalma_Staff::search_customers( $req );
			if ( ! $cliente['candidatos'] && ! $cliente['telefono'] ) {
				// «Jordi Reformas»: probar con cada palabra larga del nombre.
				foreach ( preg_split( '/\s+/', $remitente ) as $w ) {
					if ( mb_strlen( $w ) >= 4 ) {
						$req->set_param( 'q', $w );
						$cliente['candidatos'] = Okalma_Staff::search_customers( $req );
						if ( $cliente['candidatos'] ) {
							break;
						}
					}
				}
			}
		}

		$n = self::normalizar( $texto );
		$entrega = preg_match( '/\b(llevar|llevais|llevadlo|traer|traeis|enviar|envio|mandar|mandais|a la obra|en la obra|entrega|entregar|reparto|portes)\b/', $n ) ? 'reparto'
			: ( preg_match( '/\b(recojo|recoger|recogemos|paso a|pasare|pasamos|vengo|venimos|a buscar)\b/', $n ) ? 'recogida' : '' );
		$fecha = '';
		if ( preg_match( '/\bpasado manana\b/', $n ) ) {
			$fecha = self::laborable( 2 );
		} elseif ( preg_match( '/\bmanana\b/', $n ) ) {
			$fecha = self::laborable( 1 );
		} elseif ( preg_match( '/\b(hoy|ahora|urgente)\b/', $n ) ) {
			$fecha = wp_date( 'Y-m-d' );
		}

		return [ 'cliente' => $cliente, 'lineas' => $lineas, 'ignorado' => $ignorado, 'entrega' => $entrega, 'fecha' => $fecha, 'texto' => trim( $texto ) ];
	}

	/** Dentro de N días, saltando sábados, domingos y festivos. */
	private static function laborable( $dias ) {
		$t    = current_time( 'timestamp' );
		$fest = Okalma_Settings::festivos();
		while ( $dias > 0 ) {
			$t += DAY_IN_SECONDS;
			if ( (int) gmdate( 'N', $t ) < 6 && ! in_array( gmdate( 'Y-m-d', $t ), $fest, true ) ) {
				$dias--;
			}
		}
		return gmdate( 'Y-m-d', $t );
	}

	public static function leer_rest( WP_REST_Request $request ) {
		$texto = (string) ( $request->get_json_params()['texto'] ?? '' );
		if ( mb_strlen( trim( $texto ) ) < 2 ) {
			return new WP_Error( 'okalma_texto', 'Pega primero el mensaje del cliente.', [ 'status' => 400 ] );
		}
		return self::leer( mb_substr( $texto, 0, 8000 ) );
	}

	/* ------------------------------------------------------------------ pantalla */

	public static function render() {
		$pantalla = ! empty( $_GET['pantalla'] );
		?>
		<div class="wrap okalma-staff ok-wa<?php echo $pantalla ? ' is-kiosk' : ''; ?>" id="okalma-whatsapp">
			<header class="ok-head">
				<h1>Pedido de WhatsApp</h1>
				<span class="ok-hint">Copia el mensaje del cliente en WhatsApp y pégalo aquí. La web saca los artículos y las cantidades.</span>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Okalma_Almacen::SLUG . ( $pantalla ? '&pantalla=1' : '' ) ) ); ?>">Ir al almacén</a>
			</header>
			<section class="ok-box ok-wa-pegar" id="wa-paso1">
				<h2>1 · Pega el mensaje</h2>
				<textarea id="wa-texto" rows="7" placeholder="Ejemplo:&#10;Hola, necesito para mañana:&#10;- 3 brocas multimaterial del 8&#10;- silicona transparente x6&#10;- 2 cajas de tacos para pladur"></textarea>
				<div class="ok-actions"><button type="button" class="button" id="wa-pegar">Pegar del portapapeles</button><button type="button" class="button button-primary ok-go" id="wa-leer">Leer el pedido</button></div>
			</section>
			<div class="ok-grid" id="wa-paso2" hidden>
				<section class="ok-box">
					<h2>2 · Revisa los artículos</h2>
					<p class="ok-hint" id="wa-resumen"></p>
					<div id="wa-lineas" class="wa-lineas"></div>
					<div class="ok-search" style="margin-top:12px"><input type="search" id="wa-art-q" placeholder="Añadir otro artículo: referencia, código o nombre" autocomplete="off"><div class="ok-results" id="wa-arts" hidden></div></div>
					<details class="wa-ign" id="wa-ign" hidden><summary>Texto que no es un artículo</summary><ul></ul></details>
				</section>
				<div class="ok-col">
					<section class="ok-box">
						<h2>3 · Cliente y entrega</h2>
						<div id="wa-cliente"></div>
						<div class="ok-search"><input type="search" id="wa-cli-q" placeholder="Buscar cliente: nombre, empresa o teléfono" autocomplete="off"><div class="ok-results" id="wa-clis" hidden></div></div>
						<div class="ok-form2"><label>Nombre o empresa<input id="wa-nombre"></label><label>Teléfono (WhatsApp)<input id="wa-tel" inputmode="tel"></label></div>
						<div class="ok-seg" role="radiogroup" style="margin-top:12px"><label><input type="radio" name="wa-entrega" value="recogida" checked> Recoge en tienda</label><label><input type="radio" name="wa-entrega" value="reparto"> Se lo llevamos</label></div>
						<div id="wa-reparto" hidden class="ok-form2"><label class="full">Dirección de entrega<input id="wa-dir" placeholder="Obra, nave… (si no, la del cliente)"></label><label>Día<input id="wa-fecha" type="date"></label></div>
						<label class="ok-lbl">Notas para quien prepara <small>(opcional)</small><textarea id="wa-notas" rows="2"></textarea></label>
					</section>
					<p class="ok-msg" id="wa-msg" role="alert"></p>
					<button type="button" class="button button-primary ok-go" id="wa-preparar">Crear y preparar yo ahora</button>
					<button type="button" class="button ok-go2" id="wa-cola">Crear y dejar para el almacén</button>
					<button type="button" class="button-link" id="wa-otro">Empezar otro mensaje</button>
				</div>
			</div>
		</div>
		<?php
	}
}
