<?php
/**
 * Alquiler de maquinaria: parque de máquinas y ocupación sincronizados desde SQL Pyme.
 *
 * El conector envía cada pocos minutos:
 *   POST /wp-json/okalma/v1/alquiler   (con clave)
 *   { "maquinas":  [ { "ref": "ALQ-DEM16", "nombre": "...", "unidades": 2, "precio_dia": 38, "fianza": 150 } ],
 *     "ocupacion": [ { "ref": "ALQ-DEM16", "desde": "2026-11-12", "hasta": "2026-11-14",
 *                      "cliente": "...", "email": "...", "documento": "AL-123" } ] }
 * cliente, email y documento son opcionales: sirven para el recordatorio de devolución.
 * La ocupación que llega sustituye a la anterior de origen ERP. Las reservas hechas en la web se guardan
 * con origen "web" 48 h, hasta que SQL Pyme las registra y vuelven en la ocupación del ERP.
 *
 * La web consulta (público, sin clave):
 *   GET /wp-json/okalma/v1/alquiler/disponibilidad?ref=ALQ-DEM16&desde=2026-11-10&dias=35
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Alquiler {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'okalma_ocupacion';
	}

	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ref varchar(64) NOT NULL,
			desde date NOT NULL,
			hasta date NOT NULL,
			origen varchar(10) NOT NULL DEFAULT 'erp',
			pedido_id bigint(20) unsigned NULL,
			cliente varchar(120) NULL,
			email varchar(120) NULL,
			documento varchar(40) NULL,
			codigo varchar(32) NULL,
			creado datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY ref_fechas (ref, desde, hasta)
		) " . $wpdb->get_charset_collate() . ';' );
	}

	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
	}

	public static function routes() {
		register_rest_route( Okalma_Sync::NS, '/alquiler', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'post_alquiler' ],
			'permission_callback' => [ 'Okalma_Sync', 'connector_permission' ],
		] );
		register_rest_route( Okalma_Sync::NS, '/alquiler/disponibilidad', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'get_disponibilidad' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'ref'   => [ 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
				'desde' => [ 'required' => false, 'sanitize_callback' => 'sanitize_text_field' ],
				'dias'  => [ 'required' => false, 'sanitize_callback' => 'absint' ],
			],
		] );
	}

	/** Las máquinas de alquiler se guardan como opción: son pocas y no se venden como artículos. */
	public static function maquinas() {
		return (array) get_option( 'okalma_maquinas', [] );
	}

	public static function post_alquiler( WP_REST_Request $request ) {
		global $wpdb;
		$body      = $request->get_json_params();
		$maquinas  = $body['maquinas'] ?? null;
		$ocupacion = $body['ocupacion'] ?? null;
		if ( ! is_array( $maquinas ) || ! is_array( $ocupacion ) ) {
			return new WP_Error( 'okalma_formato', 'Faltan "maquinas" u "ocupacion".', [ 'status' => 400 ] );
		}
		Okalma_Demo::antes_de_sincronizar();

		$clean = [];
		foreach ( $maquinas as $m ) {
			$ref = sanitize_text_field( $m['ref'] ?? '' );
			if ( $ref === '' ) {
				continue;
			}
			$clean[ $ref ] = [
				'ref'        => $ref,
				'nombre'     => sanitize_text_field( $m['nombre'] ?? $ref ),
				'unidades'   => max( 0, (int) ( $m['unidades'] ?? 0 ) ),
				'precio_dia' => (float) ( $m['precio_dia'] ?? 0 ),
				'fianza'     => (float) ( $m['fianza'] ?? 0 ),
			];
		}

		$rows = [];
		foreach ( $ocupacion as $o ) {
			$ref = sanitize_text_field( $o['ref'] ?? '' );
			if ( ! isset( $clean[ $ref ] ) || ! self::is_date( $o['desde'] ?? '' ) || ! self::is_date( $o['hasta'] ?? '' ) || $o['hasta'] < $o['desde'] ) {
				continue;
			}
			$rows[] = [
				'ref'       => $ref,
				'desde'     => $o['desde'],
				'hasta'     => $o['hasta'],
				'cliente'   => sanitize_text_field( $o['cliente'] ?? '' ) ?: null,
				'email'     => sanitize_email( $o['email'] ?? '' ) ?: null,
				'documento' => sanitize_text_field( $o['documento'] ?? '' ) ?: null,
				'codigo'    => sanitize_text_field( (string) ( $o['codigo'] ?? '' ) ) ?: null,
			];
		}

		$wpdb->query( 'START TRANSACTION' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE origen = %s', 'erp' ) );
		$now = current_time( 'mysql' );
		foreach ( $rows as $row ) {
			$wpdb->insert( self::table(), $row + [ 'origen' => 'erp', 'creado' => $now ] );
		}
		$wpdb->query( 'COMMIT' );
		update_option( 'okalma_maquinas', $clean, false );

		$resumen = [ 'maquinas' => count( $clean ), 'ocupaciones' => count( $rows ), 'descartadas' => count( $ocupacion ) - count( $rows ) ];
		Okalma_Settings::log_sync( 'alquiler', $resumen );
		return $resumen;
	}

	public static function get_disponibilidad( WP_REST_Request $request ) {
		$ref      = $request['ref'];
		$maquinas = self::maquinas();
		if ( ! isset( $maquinas[ $ref ] ) ) {
			return new WP_Error( 'okalma_maquina', 'Máquina no encontrada.', [ 'status' => 404 ] );
		}
		$desde = self::is_date( $request['desde'] ) ? $request['desde'] : wp_date( 'Y-m-d' );
		$dias  = min( 120, max( 1, (int) ( $request['dias'] ?: 35 ) ) );
		return [
			'ref'      => $ref,
			'unidades' => $maquinas[ $ref ]['unidades'],
			'festivos' => Okalma_Settings::festivos(),
			'dias'     => self::libres( $ref, $desde, $dias ),
		];
	}

	/** Las reservas de la web sin confirmar caducan a las 48 h. Las confirmadas (origen «webok») cuentan hasta su fecha de devolución o hasta que se marcan como pasadas a SQL Pyme. */
	public static function purge_holds() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE origen = %s AND creado < %s', 'web', wp_date( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ) );
		// Reservas web confirmadas que ya terminaron: dejan de contar.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE origen = %s AND hasta < %s', 'webok', wp_date( 'Y-m-d' ) ) );
	}

	public static function hold( $ref, $desde, $hasta, $consulta_id ) {
		global $wpdb;
		$wpdb->insert( self::table(), [ 'ref' => $ref, 'desde' => $desde, 'hasta' => $hasta, 'origen' => 'web', 'pedido_id' => $consulta_id, 'creado' => current_time( 'mysql' ) ] );
	}

	public static function is_closed( $date ) {
		return in_array( (int) gmdate( 'N', strtotime( $date . ' UTC' ) ), [ 6, 7 ], true ) || in_array( $date, Okalma_Settings::festivos(), true );
	}

	/**
	 * Comprueba una petición de reserva: máquina, fechas laborables y una unidad libre cada día laborable.
	 * Devuelve los datos de la reserva o WP_Error con el motivo para el cliente.
	 */
	public static function check_request( $ref, $desde, $hasta ) {
		$maquinas = self::maquinas();
		if ( ! isset( $maquinas[ $ref ] ) ) {
			return new WP_Error( 'okalma_maquina', 'Elige una máquina.', [ 'status' => 400 ] );
		}
		if ( ! self::is_date( $desde ) || ! self::is_date( $hasta ) || $hasta < $desde ) {
			return new WP_Error( 'okalma_fechas', 'Revisa las fechas: la devolución no puede ser anterior a la recogida.', [ 'status' => 400 ] );
		}
		if ( $desde < wp_date( 'Y-m-d' ) ) {
			return new WP_Error( 'okalma_fechas', 'La fecha de recogida ya ha pasado.', [ 'status' => 400 ] );
		}
		if ( self::is_closed( $desde ) || self::is_closed( $hasta ) ) {
			return new WP_Error( 'okalma_cerrado', 'La tienda está cerrada ese día. Elige recogida y devolución de lunes a viernes no festivos.', [ 'status' => 400 ] );
		}
		$dias = (int) round( ( strtotime( $hasta . ' UTC' ) - strtotime( $desde . ' UTC' ) ) / DAY_IN_SECONDS ) + 1;
		if ( $dias > 90 ) {
			return new WP_Error( 'okalma_fechas', 'Para alquileres de más de 90 días, llámanos.', [ 'status' => 400 ] );
		}
		$facturables = 0;
		foreach ( self::libres( $ref, $desde, $dias ) as $d => $n ) {
			if ( self::is_closed( $d ) ) {
				continue;
			}
			if ( $n < 1 ) {
				return new WP_Error( 'okalma_ocupada', 'No queda ninguna unidad libre el ' . wp_date( 'd/m/Y', strtotime( $d ) ) . '. Elige otras fechas.', [ 'status' => 409 ] );
			}
			if ( $d < $hasta ) {
				$facturables++;
			}
		}
		return [ 'ref' => $ref, 'nombre' => $maquinas[ $ref ]['nombre'], 'desde' => $desde, 'hasta' => $hasta, 'dias' => max( 1, $facturables ) ];
	}

	/** Unidades libres por día: [ 'AAAA-MM-DD' => n ]. */
	public static function libres( $ref, $desde, $dias ) {
		global $wpdb;
		self::purge_holds();
		$maquinas = self::maquinas();
		$total    = $maquinas[ $ref ]['unidades'] ?? 0;
		$hasta    = gmdate( 'Y-m-d', strtotime( $desde . ' +' . ( $dias - 1 ) . ' days UTC' ) );
		$ocupadas = $wpdb->get_results( $wpdb->prepare(
			'SELECT desde, hasta FROM ' . self::table() . ' WHERE ref = %s AND desde <= %s AND hasta >= %s',
			$ref, $hasta, $desde
		) );
		$out = [];
		for ( $i = 0; $i < $dias; $i++ ) {
			$d    = gmdate( 'Y-m-d', strtotime( $desde . " +$i days UTC" ) );
			$used = 0;
			foreach ( $ocupadas as $o ) {
				if ( $o->desde <= $d && $d <= $o->hasta ) {
					$used++;
				}
			}
			$out[ $d ] = max( 0, $total - $used );
		}
		return $out;
	}

	/** Alquileres de SQL Pyme que vencen en una fecha, o que ya vencieron, con correo del cliente. */
	public static function con_email( $hasta, $vencidos = false ) {
		global $wpdb;
		$op = $vencidos ? '<' : '=';
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM ' . self::table() . " WHERE origen = 'erp' AND email IS NOT NULL AND email <> '' AND hasta $op %s",
			$hasta
		) );
	}

	public static function is_date( $value ) {
		return is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) && strtotime( $value );
	}
}
