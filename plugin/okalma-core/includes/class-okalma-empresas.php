<?php
/**
 * Clientes de empresa (B2B): datos que vienen de SQL Pyme y lo que cambia en la web para ellos.
 *
 * - Clientes: código y NIF de SQL Pyme, tarifa, descuentos por familia, riesgo concedido/dispuesto y forma de pago.
 *   El conector los envía a POST /okalma/v1/clientes. Una cuenta de la web es «de empresa» cuando tiene un código
 *   de cliente de SQL Pyme (meta `okalma_codigo`), que se pone al crearla desde una solicitud de alta o a mano en
 *   la ficha del usuario. Si no lo tiene, se busca por NIF.
 * - Documentos: albaranes y facturas de cada cliente (POST /okalma/v1/documentos) y, opcionalmente, su PDF original
 *   (POST /okalma/v1/documentos/pdf). Solo los ve su cliente.
 * - Precios: con cuenta de empresa se ven los precios netos de su tarifa y sin IVA; puede pagar «a cuenta».
 * - Acceso: formulario propio de acceso de empresa (recuadro de la cabecera y página /empresas/).
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Empresas {

	const META_CODIGO = 'okalma_codigo';
	const DB_VERSION  = 5;

	public static function init() {
		add_action( 'plugins_loaded', [ __CLASS__, 'upgrade' ], 20 );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_action( 'init', [ __CLASS__, 'procesar_acceso' ], 5 );

		// Precios de tarifa y sin IVA para empresas.
		add_filter( 'woocommerce_product_get_price', [ __CLASS__, 'precio' ], 20, 2 );
		add_filter( 'woocommerce_product_get_regular_price', [ __CLASS__, 'precio' ], 20, 2 );
		add_filter( 'woocommerce_get_price_html', [ __CLASS__, 'precio_html' ], 20, 2 );
		add_filter( 'pre_option_woocommerce_tax_display_shop', [ __CLASS__, 'mostrar_iva' ] );
		add_filter( 'pre_option_woocommerce_tax_display_cart', [ __CLASS__, 'mostrar_iva' ] );
		add_filter( 'woocommerce_get_variation_prices_hash', [ __CLASS__, 'hash_precios' ] );

		// Pago a cuenta para empresas.
		add_filter( 'woocommerce_payment_gateways', [ __CLASS__, 'pasarelas' ] );
		add_action( 'woocommerce_blocks_payment_method_type_registration', [ __CLASS__, 'pasarela_bloques' ] );

		// Ficha del usuario en el escritorio: código de cliente de SQL Pyme.
		add_action( 'show_user_profile', [ __CLASS__, 'campos_usuario' ] );
		add_action( 'edit_user_profile', [ __CLASS__, 'campos_usuario' ] );
		add_action( 'personal_options_update', [ __CLASS__, 'guardar_usuario' ] );
		add_action( 'edit_user_profile_update', [ __CLASS__, 'guardar_usuario' ] );
		add_action( 'admin_post_okalma_crear_empresa', [ __CLASS__, 'crear_cuenta_desde_solicitud' ] );
	}

	/* ---------------------------------------------------------------- tablas */

	public static function t_clientes() {
		global $wpdb;
		return $wpdb->prefix . 'okalma_clientes';
	}

	public static function t_documentos() {
		global $wpdb;
		return $wpdb->prefix . 'okalma_documentos';
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t_clientes() . " (
			codigo varchar(32) NOT NULL,
			nif varchar(20) NULL,
			nombre varchar(160) NOT NULL,
			email varchar(160) NULL,
			datos longtext NULL,
			actualizado datetime NOT NULL,
			PRIMARY KEY  (codigo),
			KEY nif (nif)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t_documentos() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			cliente varchar(32) NOT NULL,
			tipo varchar(10) NOT NULL,
			numero varchar(40) NOT NULL,
			fecha date NOT NULL,
			vencimiento date NULL,
			obra varchar(160) NULL,
			base decimal(12,2) NOT NULL DEFAULT 0,
			total decimal(12,2) NOT NULL DEFAULT 0,
			estado varchar(40) NULL,
			lineas longtext NULL,
			pdf varchar(190) NULL,
			pedido varchar(20) NULL,
			actualizado datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY tipo_numero (tipo, numero),
			KEY cliente_tipo (cliente, tipo, fecha),
			KEY pedido (pedido)
		) $c;" );
		Okalma_Alquiler::create_table(); // añade la columna «codigo» a la ocupación
	}

	public static function upgrade() {
		if ( (int) get_option( 'okalma_db_version' ) < self::DB_VERSION ) {
			self::create_tables();
			add_action( 'init', [ 'Okalma_Area_Empresa', 'create_page' ] );
			update_option( 'okalma_db_version', self::DB_VERSION );
		}
	}

	/* ---------------------------------------------------------------- cliente del usuario */

	/** Datos del cliente de SQL Pyme de un usuario de la web, o null si no es cuenta de empresa. */
	public static function cliente( $user_id = null ) {
		global $wpdb;
		static $cache = [];
		$user_id = $user_id ?? get_current_user_id();
		if ( ! $user_id ) {
			return null;
		}
		if ( array_key_exists( $user_id, $cache ) ) {
			return $cache[ $user_id ];
		}
		$codigo = (string) get_user_meta( $user_id, self::META_CODIGO, true );
		$row    = null;
		if ( $codigo !== '' ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_clientes() . ' WHERE codigo = %s', $codigo ) );
		} else {
			$nif = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) get_user_meta( $user_id, 'billing_nif', true ) ) );
			if ( $nif ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_clientes() . ' WHERE nif = %s', $nif ) );
				if ( $row ) {
					update_user_meta( $user_id, self::META_CODIGO, $row->codigo );
				}
			}
		}
		if ( $row ) {
			$row->datos = json_decode( (string) $row->datos, true ) ?: [];
		} elseif ( $codigo !== '' ) {
			// Cuenta de empresa creada antes de que el conector envíe sus datos.
			$row = (object) [ 'codigo' => $codigo, 'nif' => get_user_meta( $user_id, 'billing_nif', true ), 'nombre' => get_user_meta( $user_id, 'billing_company', true ), 'email' => '', 'datos' => [], 'actualizado' => null ];
		}
		return $cache[ $user_id ] = $row;
	}

	public static function es_empresa( $user_id = null ) {
		return (bool) self::cliente( $user_id );
	}

	/** Descuento (0-1) de la tarifa del cliente para una familia de la web. */
	public static function descuento( WC_Product $p, $user_id = null ) {
		$c = self::cliente( $user_id );
		if ( ! $c || empty( $c->datos['descuentos'] ) ) {
			return 0.0;
		}
		$d   = $c->datos['descuentos'];
		$num = null;
		foreach ( $p->get_category_ids() as $cat ) {
			$n = (int) get_term_meta( $cat, 'okalma_familia', true );
			if ( $n ) {
				$num = $n;
				break;
			}
		}
		$pct = ( $num && isset( $d[ (string) $num ] ) ) ? $d[ (string) $num ] : ( $d['otras'] ?? 0 );
		return max( 0, min( 90, (float) $pct ) ) / 100;
	}

	/* ---------------------------------------------------------------- precios */

	public static function precio( $price, $product ) {
		if ( $price === '' || $price === null || is_admin() && ! wp_doing_ajax() && ! defined( 'REST_REQUEST' ) ) {
			return $price;
		}
		$d = self::descuento( $product );
		return $d ? (string) round( (float) $price * ( 1 - $d ), 4 ) : $price;
	}

	public static function precio_html( $html, $product ) {
		if ( ! self::es_empresa() || is_admin() && ! wp_doing_ajax() ) {
			return $html;
		}
		$d = self::descuento( $product );
		return $html . ' <small class="b2b-neto">sin IVA' . ( $d ? ' · tu tarifa −' . esc_html( round( $d * 100 ) ) . ' %' : '' ) . '</small>';
	}

	/** Las empresas ven precios sin IVA; los particulares, con IVA. */
	public static function mostrar_iva( $value ) {
		return ( did_action( 'init' ) && ! is_admin() && self::es_empresa() ) ? 'excl' : $value;
	}

	public static function hash_precios( $hash ) {
		$c      = self::cliente();
		$hash[] = $c ? 'okalma-' . $c->codigo : 'okalma-particular';
		return $hash;
	}

	/* ---------------------------------------------------------------- pago a cuenta */

	public static function pasarelas( $gateways ) {
		require_once OKALMA_DIR . '/includes/class-okalma-pago-cuenta.php';
		$gateways[] = 'Okalma_Pago_Cuenta';
		return $gateways;
	}

	public static function pasarela_bloques( $registry ) {
		require_once OKALMA_DIR . '/includes/class-okalma-pago-cuenta.php';
		$registry->register( new Okalma_Pago_Cuenta_Bloques() );
	}

	/* ---------------------------------------------------------------- sincronización desde SQL Pyme */

	public static function routes() {
		$con = [ 'Okalma_Sync', 'connector_permission' ];
		register_rest_route( Okalma_Sync::NS, '/clientes', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'post_clientes' ], 'permission_callback' => $con ] );
		register_rest_route( Okalma_Sync::NS, '/documentos', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'post_documentos' ], 'permission_callback' => $con ] );
		register_rest_route( Okalma_Sync::NS, '/documentos/pdf', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'post_pdf' ], 'permission_callback' => $con ] );
		register_rest_route( Okalma_Sync::NS, '/documentos/pdf/pendientes', [ 'methods' => 'GET', 'callback' => [ __CLASS__, 'pdf_pendientes' ], 'permission_callback' => $con ] );
		register_rest_route( Okalma_Sync::NS, '/mis-documentos/(?P<id>\d+)', [ 'methods' => 'GET', 'callback' => [ __CLASS__, 'descargar_pdf' ], 'permission_callback' => 'is_user_logged_in' ] );
	}

	/**
	 * { "clientes": [ { "codigo": "004217", "nif": "B12345678", "nombre": "...", "email": "...", "telefono": "...",
	 *   "tarifa": "Tarifa B", "descuentos": { "14": 25, "8": 22, "otras": 12 }, "forma_pago": "Giro 60 días",
	 *   "vencimientos": "Días 10 y 25", "riesgo_concedido": 12000, "riesgo_dispuesto": 6529.25 } ] }
	 */
	public static function post_clientes( WP_REST_Request $r ) {
		global $wpdb;
		Okalma_Demo::antes_de_sincronizar();
		$lista = $r->get_json_params()['clientes'] ?? null;
		if ( ! is_array( $lista ) ) {
			return new WP_Error( 'okalma_formato', 'Falta la lista "clientes".', [ 'status' => 400 ] );
		}
		$n = 0;
		foreach ( $lista as $c ) {
			$codigo = sanitize_text_field( (string) ( $c['codigo'] ?? '' ) );
			if ( $codigo === '' || empty( $c['nombre'] ) ) {
				continue;
			}
			$desc = [];
			foreach ( (array) ( $c['descuentos'] ?? [] ) as $k => $v ) {
				$desc[ sanitize_key( (string) $k ) ] = (float) $v;
			}
			$datos = [
				'telefono'         => sanitize_text_field( (string) ( $c['telefono'] ?? '' ) ),
				'tarifa'           => sanitize_text_field( (string) ( $c['tarifa'] ?? '' ) ),
				'descuentos'       => $desc,
				'forma_pago'       => sanitize_text_field( (string) ( $c['forma_pago'] ?? '' ) ),
				'vencimientos'     => sanitize_text_field( (string) ( $c['vencimientos'] ?? '' ) ),
				'riesgo_concedido' => (float) ( $c['riesgo_concedido'] ?? 0 ),
				'riesgo_dispuesto' => (float) ( $c['riesgo_dispuesto'] ?? 0 ),
				'bloqueado'        => ! empty( $c['bloqueado'] ),
			];
			$wpdb->replace( self::t_clientes(), [
				'codigo'      => $codigo,
				'nif'         => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $c['nif'] ?? '' ) ) ) ?: null,
				'nombre'      => sanitize_text_field( (string) $c['nombre'] ),
				'email'       => sanitize_email( (string) ( $c['email'] ?? '' ) ) ?: null,
				'datos'       => wp_json_encode( $datos ),
				'actualizado' => current_time( 'mysql' ),
			] );
			$n++;
		}
		Okalma_Settings::log_sync( 'clientes', [ 'clientes' => $n ] );
		return [ 'clientes' => $n ];
	}

	/**
	 * { "documentos": [ { "cliente": "004217", "tipo": "factura"|"albaran", "numero": "FV-26/01944", "fecha": "2026-09-30",
	 *   "vencimiento": "2026-11-29", "obra": "Obra Rubí centro", "base": 2932.40, "total": 3548.20, "estado": "Pendiente",
	 *   "pedido": "WEB-1234",
	 *   "lineas": [ { "ref": "TOR-2105", "nombre": "...", "cantidad": 200, "precio": 0.12, "importe": 24.0 } ] } ] }
	 * «pedido» (opcional) une el documento con su pedido de la web; si no viene, se busca «WEB-1234» en la obra.
	 */
	public static function post_documentos( WP_REST_Request $r ) {
		global $wpdb;
		Okalma_Demo::antes_de_sincronizar();
		$lista = $r->get_json_params()['documentos'] ?? null;
		if ( ! is_array( $lista ) ) {
			return new WP_Error( 'okalma_formato', 'Falta la lista "documentos".', [ 'status' => 400 ] );
		}
		$n = 0;
		foreach ( $lista as $d ) {
			$tipo = in_array( $d['tipo'] ?? '', [ 'factura', 'albaran' ], true ) ? $d['tipo'] : null;
			$num  = sanitize_text_field( (string) ( $d['numero'] ?? '' ) );
			if ( ! $tipo || $num === '' || empty( $d['cliente'] ) || ! Okalma_Alquiler::is_date( $d['fecha'] ?? '' ) ) {
				continue;
			}
			$fila = [
				'cliente'     => sanitize_text_field( (string) $d['cliente'] ),
				'tipo'        => $tipo,
				'numero'      => $num,
				'fecha'       => $d['fecha'],
				'vencimiento' => Okalma_Alquiler::is_date( $d['vencimiento'] ?? '' ) ? $d['vencimiento'] : null,
				'obra'        => sanitize_text_field( (string) ( $d['obra'] ?? '' ) ) ?: null,
				'base'        => (float) ( $d['base'] ?? 0 ),
				'total'       => (float) ( $d['total'] ?? 0 ),
				'estado'      => sanitize_text_field( (string) ( $d['estado'] ?? '' ) ) ?: null,
				'pedido'      => Okalma_Albaranes::numero_pedido( $d['pedido'] ?? '', $d['obra'] ?? '' ),
				'lineas'      => isset( $d['lineas'] ) ? wp_json_encode( array_slice( (array) $d['lineas'], 0, 300 ) ) : null,
				'actualizado' => current_time( 'mysql' ),
			];
			$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t_documentos() . ' WHERE tipo = %s AND numero = %s', $tipo, $num ) );
			$id ? $wpdb->update( self::t_documentos(), $fila, [ 'id' => $id ] ) : $wpdb->insert( self::t_documentos(), $fila );
			$n++;
		}
		Okalma_Settings::log_sync( 'documentos', [ 'documentos' => $n ] );
		return [ 'documentos' => $n ];
	}

	/** Carpeta privada para los PDF (no accesible por dirección web). */
	private static function carpeta_pdf() {
		$dir = wp_upload_dir()['basedir'] . '/okalma-privado';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
			file_put_contents( $dir . '/index.html', '' );
		}
		return $dir;
	}

	/** POST /documentos/pdf?tipo=factura&numero=FV-26/01944 con el PDF en el cuerpo. */
	public static function post_pdf( WP_REST_Request $r ) {
		global $wpdb;
		$tipo = $r->get_param( 'tipo' );
		$num  = (string) $r->get_param( 'numero' );
		$id   = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t_documentos() . ' WHERE tipo = %s AND numero = %s', $tipo, $num ) );
		$pdf  = $r->get_body();
		if ( ! $id ) {
			return new WP_Error( 'okalma_documento', 'Ese documento no está en la web: envía primero sus datos.', [ 'status' => 404 ] );
		}
		if ( strncmp( $pdf, '%PDF', 4 ) !== 0 || strlen( $pdf ) > 15 * MB_IN_BYTES ) {
			return new WP_Error( 'okalma_pdf', 'El archivo no es un PDF válido o pasa de 15 MB.', [ 'status' => 400 ] );
		}
		$nombre = $tipo . '-' . $id . '-' . wp_generate_password( 12, false ) . '.pdf';
		file_put_contents( self::carpeta_pdf() . '/' . $nombre, $pdf );
		$viejo = $wpdb->get_var( $wpdb->prepare( 'SELECT pdf FROM ' . self::t_documentos() . ' WHERE id = %d', $id ) );
		if ( $viejo ) {
			wp_delete_file( self::carpeta_pdf() . '/' . basename( $viejo ) );
		}
		$wpdb->update( self::t_documentos(), [ 'pdf' => $nombre ], [ 'id' => $id ] );
		return [ 'ok' => true ];
	}

	/** Documentos sin PDF, para que el conector suba solo los que faltan. */
	public static function pdf_pendientes() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT tipo, numero FROM ' . self::t_documentos() . ' WHERE pdf IS NULL ORDER BY fecha DESC LIMIT 500', ARRAY_A );
	}

	/** Documentos de un cliente. */
	public static function documentos( $codigo, $tipo, $limite = 50 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t_documentos() . ' WHERE cliente = %s AND tipo = %s ORDER BY fecha DESC, numero DESC LIMIT %d', $codigo, $tipo, $limite ) );
	}

	/** Documento de la cuenta que lo pide (o de cualquiera si es personal de la tienda). */
	public static function documento( $id ) {
		global $wpdb;
		$d = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_documentos() . ' WHERE id = %d', $id ) );
		if ( ! $d ) {
			return null;
		}
		$c = self::cliente();
		return ( $c && $c->codigo === $d->cliente ) || current_user_can( Okalma_Staff::CAP ) ? $d : null;
	}

	public static function descargar_pdf( WP_REST_Request $r ) {
		$d = self::documento( (int) $r['id'] );
		if ( ! $d || ! $d->pdf || ! is_file( self::carpeta_pdf() . '/' . basename( $d->pdf ) ) ) {
			return new WP_Error( 'okalma_pdf', 'Documento no disponible.', [ 'status' => 404 ] );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $d->numero ) . '.pdf"' );
		readfile( self::carpeta_pdf() . '/' . basename( $d->pdf ) );
		exit;
	}

	/* ---------------------------------------------------------------- acceso de empresa */

	/**
	 * Formulario de acceso propio (recuadro «Empresas y profesionales» y página /empresas/).
	 * Campos: okalma_acceso=1, usuario, clave, recordar, volver.
	 */
	public static function procesar_acceso() {
		if ( empty( $_POST['okalma_acceso'] ) || is_user_logged_in() ) {
			return;
		}
		$volver = wp_validate_redirect( wp_unslash( $_POST['volver'] ?? '' ), home_url( '/empresas/' ) );
		$user   = wp_signon( [
			'user_login'    => sanitize_user( wp_unslash( $_POST['usuario'] ?? '' ) ),
			'user_password' => (string) wp_unslash( $_POST['clave'] ?? '' ),
			'remember'      => ! empty( $_POST['recordar'] ),
		] );
		if ( is_wp_error( $user ) ) {
			wp_safe_redirect( add_query_arg( 'acceso', $user->get_error_code() === 'okalma_bloqueado' ? 'bloqueado' : 'error', home_url( '/empresas/' ) ) . '#acceso' );
			exit;
		}
		if ( self::es_empresa( $user->ID ) ) {
			$volver = wc_get_account_endpoint_url( 'panel-empresa' );
		} elseif ( user_can( $user, Okalma_Staff::CAP ) ) {
			$volver = admin_url( 'admin.php?page=okalma-resumen' );
		}
		wp_safe_redirect( $volver );
		exit;
	}

	/* ---------------------------------------------------------------- escritorio: código de cliente y alta */

	public static function campos_usuario( $user ) {
		if ( ! current_user_can( Okalma_Staff::CAP ) ) {
			return;
		}
		$c = self::cliente( $user->ID );
		?>
		<?php if ( isset( $_GET['okalma_alta'] ) ) : ?><div class="notice notice-success inline"><p><strong>Cuenta de empresa creada.</strong> Le hemos enviado un correo para poner su contraseña. Revisa abajo su código de cliente de SQL Pyme.</p></div><?php endif; ?>
		<h2>Cliente de empresa (SQL Pyme)</h2>
		<table class="form-table"><tr>
			<th><label for="okalma_codigo">Código de cliente en SQL Pyme</label></th>
			<td><input type="text" class="regular-text" id="okalma_codigo" name="okalma_codigo" value="<?php echo esc_attr( get_user_meta( $user->ID, self::META_CODIGO, true ) ); ?>">
			<p class="description">Con un código, la cuenta pasa a ser de empresa: ve su tarifa sin IVA, sus albaranes, facturas y alquileres, y puede pagar a cuenta. <?php echo $c && $c->actualizado ? 'Datos recibidos de SQL Pyme: ' . esc_html( $c->nombre ) . '.' : ( $c ? 'Todavía no han llegado datos de SQL Pyme para este código.' : '' ); ?></p></td>
		</tr></table>
		<?php
	}

	public static function guardar_usuario( $user_id ) {
		if ( ! current_user_can( Okalma_Staff::CAP ) || ! isset( $_POST['okalma_codigo'] ) ) {
			return;
		}
		check_admin_referer( 'update-user_' . $user_id );
		$codigo = sanitize_text_field( wp_unslash( $_POST['okalma_codigo'] ) );
		$codigo === '' ? delete_user_meta( $user_id, self::META_CODIGO ) : update_user_meta( $user_id, self::META_CODIGO, $codigo );
	}

	/** Desde una solicitud de alta del Mostrador Exprés: crea la cuenta de empresa y le manda el correo para poner su contraseña. */
	public static function crear_cuenta_desde_solicitud() {
		$id = absint( $_REQUEST['consulta'] ?? 0 );
		check_admin_referer( 'okalma_crear_empresa_' . $id );
		if ( ! current_user_can( Okalma_Staff::CAP ) ) {
			wp_die( 'Sin permiso.' );
		}
		$g      = fn( $k ) => (string) get_post_meta( $id, '_okalma_' . $k, true );
		$email  = sanitize_email( $g( 'email' ) ?: $g( 'contacto' ) );
		$codigo = sanitize_text_field( $g( 'codigo' ) );
		$volver = get_edit_post_link( $id, 'url' );
		if ( ! is_email( $email ) ) {
			wp_safe_redirect( add_query_arg( 'okalma_msg', 'sin_email', $volver ) );
			exit;
		}
		$uid = email_exists( $email );
		if ( ! $uid ) {
			$uid = wc_create_new_customer( $email, '', '', [ 'first_name' => $g( 'nombre' ) ] ); // WooCommerce le envía el enlace para crear su contraseña
			if ( is_wp_error( $uid ) ) {
				wp_safe_redirect( add_query_arg( 'okalma_msg', 'error', $volver ) );
				exit;
			}
		}
		update_user_meta( $uid, 'billing_company', $g( 'empresa' ) );
		update_user_meta( $uid, 'billing_first_name', $g( 'nombre' ) );
		update_user_meta( $uid, 'billing_email', $email );
		update_user_meta( $uid, 'billing_phone', $g( 'telefono' ) );
		update_user_meta( $uid, 'billing_nif', strtoupper( $g( 'nif' ) ) );
		if ( $codigo !== '' ) {
			update_user_meta( $uid, self::META_CODIGO, $codigo );
		}
		update_post_meta( $id, '_okalma_estado', 'resuelta' );
		update_post_meta( $id, '_okalma_usuario', $uid );
		// A la ficha del usuario para revisar o poner su código de cliente de SQL Pyme.
		wp_safe_redirect( add_query_arg( 'okalma_alta', 1, get_edit_user_link( $uid ) ) . '#okalma_codigo' );
		exit;
	}
}
