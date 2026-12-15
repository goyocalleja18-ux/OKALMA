<?php
/**
 * Mostrador Exprés, contacto y solicitudes de reserva de alquiler.
 *
 *   POST /wp-json/okalma/v1/consultas   (público, multipart/form-data)
 *   campos: busca*, contacto* (teléfono o correo), nombre, referencia, urgencia, via, fotos[] (hasta 4)
 *   tipo: pieza (por defecto) | contacto | reserva | lista (lista de pedido enviada en foto)
 *   para tipo=reserva además: maquina*, desde*, hasta* (AAAA-MM-DD). Se comprueba la disponibilidad y se
 *   bloquea una unidad 48 h, el tiempo para que el mostrador confirme y la registre en SQL Pyme.
 *
 * Cada consulta se guarda en el panel (OKALMA → Mostrador Exprés) con sus fotos y se avisa por correo al mostrador.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Consultas {

	const CPT       = 'okalma_consulta';
	const MAX_FILES = 4;
	const MAX_BYTES = 8 * MB_IN_BYTES;
	const ESTADOS   = [ 'nueva' => 'Nueva', 'en_curso' => 'En curso', 'resuelta' => 'Resuelta' ];
	const TIPOS     = [ 'pieza' => 'Pieza', 'contacto' => 'Contacto', 'reserva' => 'Reserva de alquiler', 'lista' => 'Lista de pedido', 'alta' => 'Alta de empresa' ];

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register_post_type' ] );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_filter( 'manage_' . self::CPT . '_posts_columns', [ __CLASS__, 'columns' ] );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', [ __CLASS__, 'column' ], 10, 2 );
		add_action( 'add_meta_boxes', [ __CLASS__, 'meta_boxes' ] );
		add_action( 'save_post_' . self::CPT, [ __CLASS__, 'save_estado' ] );
	}

	public static function register_post_type() {
		register_post_type( self::CPT, [
			'labels'          => [ 'name' => 'Mostrador Exprés', 'singular_name' => 'Consulta', 'all_items' => 'Mostrador Exprés', 'edit_item' => 'Consulta', 'search_items' => 'Buscar consultas', 'not_found' => 'No hay consultas.' ],
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => Okalma_Panel::PARENT,
			'supports'        => [ 'title' ],
			'capabilities'    => [ 'create_posts' => 'do_not_allow' ],
			'map_meta_cap'    => true,
			'capability_type' => 'post',
		] );
	}

	public static function routes() {
		register_rest_route( Okalma_Sync::NS, '/consultas', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'post_consulta' ],
			'permission_callback' => '__return_true',
		] );
	}

	public static function post_consulta( WP_REST_Request $request ) {
		if ( $request->get_param( 'web' ) ) { // campo trampa: solo lo rellenan los programas de spam
			return [ 'ok' => true ];
		}
		$ip    = $_SERVER['REMOTE_ADDR'] ?? '0';
		$limit = 'okalma_consultas_' . md5( $ip );
		if ( (int) get_transient( $limit ) >= 5 ) {
			return new WP_Error( 'okalma_limite', 'Has enviado varias consultas seguidas. Llámanos al 93 164 86 03 o inténtalo dentro de una hora.', [ 'status' => 429 ] );
		}

		$tipo     = sanitize_key( (string) $request->get_param( 'tipo' ) );
		$tipo     = isset( self::TIPOS[ $tipo ] ) ? $tipo : 'pieza';
		$busca    = sanitize_textarea_field( (string) $request->get_param( 'busca' ) );
		$contacto = sanitize_text_field( (string) $request->get_param( 'contacto' ) );
		$reserva  = null;
		if ( $tipo === 'reserva' ) {
			$reserva = Okalma_Alquiler::check_request( (string) $request->get_param( 'maquina' ), (string) $request->get_param( 'desde' ), (string) $request->get_param( 'hasta' ) );
			if ( is_wp_error( $reserva ) ) {
				return $reserva;
			}
			$busca = sprintf( 'Reserva de %s del %s al %s (%d días facturables).', $reserva['nombre'], wp_date( 'd/m/Y', strtotime( $reserva['desde'] ) ), wp_date( 'd/m/Y', strtotime( $reserva['hasta'] ) ), $reserva['dias'] ) . ( $busca ? "\n" . $busca : '' );
		}
		$alta = [];
		if ( $tipo === 'alta' ) {
			foreach ( [ 'empresa', 'nif', 'email', 'telefono', 'codigo' ] as $k ) {
				$alta[ $k ] = sanitize_text_field( (string) $request->get_param( $k ) );
			}
			$alta['email'] = sanitize_email( $alta['email'] );
			if ( mb_strlen( $alta['empresa'] ) < 2 || mb_strlen( $alta['nif'] ) < 8 || ! is_email( $alta['email'] ) ) {
				return new WP_Error( 'okalma_alta', 'Para darte de alta necesitamos la razón social, el NIF/CIF y un correo.', [ 'status' => 400 ] );
			}
			$contacto = $contacto ?: $alta['email'];
			$busca    = sprintf( "Solicitud de cuenta de empresa: %s (NIF %s).%s%s", $alta['empresa'], strtoupper( $alta['nif'] ), $alta['codigo'] ? ' Dice que ya es cliente: código ' . $alta['codigo'] . '.' : '', $busca ? "\n" . $busca : '' );
		}
		if ( $tipo === 'lista' && mb_strlen( $busca ) < 5 ) {
			$busca = 'Lista de pedido enviada en foto.';
		}
		if ( mb_strlen( $busca ) < 5 ) {
			return new WP_Error( 'okalma_busca', 'Describe la pieza o suministro que buscas.', [ 'status' => 400 ] );
		}
		if ( mb_strlen( $contacto ) < 6 ) {
			return new WP_Error( 'okalma_contacto', 'Déjanos un teléfono o correo para contestarte.', [ 'status' => 400 ] );
		}

		$files = self::normalize_files( $request->get_file_params()['fotos'] ?? [] );
		if ( count( $files ) > self::MAX_FILES ) {
			return new WP_Error( 'okalma_fotos', 'Máximo ' . self::MAX_FILES . ' archivos.', [ 'status' => 400 ] );
		}
		if ( $tipo === 'lista' && ! $files ) {
			return new WP_Error( 'okalma_fotos', 'Adjunta la foto de tu lista.', [ 'status' => 400 ] );
		}

		$post_id = wp_insert_post( [
			'post_type'   => self::CPT,
			'post_status' => 'private',
			'post_title'  => $reserva
				? 'Alquiler: ' . $reserva['nombre'] . ' · ' . wp_date( 'd/m', strtotime( $reserva['desde'] ) ) . ' → ' . wp_date( 'd/m', strtotime( $reserva['hasta'] ) )
				: ( $tipo === 'alta' ? 'Alta de empresa: ' . $alta['empresa'] : ( $tipo === 'pieza' ? '' : self::TIPOS[ $tipo ] . ': ' ) . wp_trim_words( $busca, 12, '…' ) ),
		], true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$numero = 'MX-' . wp_date( 'ymd' ) . '-' . $post_id;
		$meta   = [
			'numero'     => $numero,
			'busca'      => $busca,
			'referencia' => sanitize_text_field( (string) $request->get_param( 'referencia' ) ),
			'urgencia'   => sanitize_text_field( (string) $request->get_param( 'urgencia' ) ),
			'nombre'     => sanitize_text_field( (string) $request->get_param( 'nombre' ) ),
			'contacto'   => $contacto,
			'via'        => sanitize_text_field( (string) $request->get_param( 'via' ) ),
			'estado'     => 'nueva',
			'tipo'       => $tipo,
		];
		foreach ( $meta + $alta as $k => $v ) {
			update_post_meta( $post_id, '_okalma_' . $k, $v );
		}

		$adjuntos = [];
		foreach ( $files as $file ) {
			$id = self::save_file( $file, $post_id );
			$adjuntos[] = is_wp_error( $id ) ? $file['name'] . ': ' . $id->get_error_message() : wp_get_attachment_url( $id );
		}

		if ( $reserva ) {
			Okalma_Alquiler::hold( $reserva['ref'], $reserva['desde'], $reserva['hasta'], $post_id );
		}
		set_transient( $limit, (int) get_transient( $limit ) + 1, HOUR_IN_SECONDS );
		self::notify( $post_id, $meta, $adjuntos );
		return [ 'ok' => true, 'numero' => $numero ];
	}

	/** Convierte fotos[] de PHP ($_FILES con arrays) en una lista de archivos. */
	private static function normalize_files( $raw ) {
		if ( empty( $raw ) || ! isset( $raw['name'] ) ) {
			return [];
		}
		if ( ! is_array( $raw['name'] ) ) {
			return $raw['error'] === UPLOAD_ERR_NO_FILE ? [] : [ $raw ];
		}
		$out = [];
		foreach ( $raw['name'] as $i => $name ) {
			if ( $raw['error'][ $i ] === UPLOAD_ERR_NO_FILE ) {
				continue;
			}
			$out[] = [ 'name' => $name, 'type' => $raw['type'][ $i ], 'tmp_name' => $raw['tmp_name'][ $i ], 'error' => $raw['error'][ $i ], 'size' => $raw['size'][ $i ] ];
		}
		return $out;
	}

	private static function save_file( array $file, $post_id ) {
		if ( $file['error'] !== UPLOAD_ERR_OK ) {
			return new WP_Error( 'subida', 'no se pudo subir' );
		}
		if ( $file['size'] > self::MAX_BYTES ) {
			return new WP_Error( 'tamano', 'pesa más de 8 MB' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$mimes  = [ 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf' ];
		$upload = wp_handle_upload( $file, [ 'test_form' => false, 'mimes' => $mimes ] );
		if ( isset( $upload['error'] ) ) {
			return new WP_Error( 'tipo', 'formato no admitido (JPG, PNG, WEBP o PDF)' );
		}
		$id = wp_insert_attachment( [ 'post_mime_type' => $upload['type'], 'post_title' => sanitize_file_name( $file['name'] ), 'post_status' => 'private' ], $upload['file'], $post_id );
		if ( ! is_wp_error( $id ) ) {
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		}
		return $id;
	}

	private static function notify( $post_id, array $m, array $adjuntos ) {
		// Listas de pedido y reservas, al buzón de pedidos; piezas, contacto y altas, al de consultas.
		$to = in_array( $m['tipo'], [ 'lista', 'reserva' ], true ) ? Okalma_Correo::pedidos() : Okalma_Correo::consultas();
		if ( ! $to ) {
			return;
		}
		$lines = [
			self::TIPOS[ $m['tipo'] ] . " recibida en la web ({$m['numero']})",
			'',
			"Mensaje: {$m['busca']}",
			'Referencia o asunto: ' . ( $m['referencia'] ?: '—' ),
			'Para cuándo: ' . ( $m['urgencia'] ?: '—' ),
			'Nombre: ' . ( $m['nombre'] ?: '—' ),
			'Contestar por ' . ( $m['via'] ?: 'teléfono' ) . ": {$m['contacto']}",
			'',
			$adjuntos ? "Adjuntos:\n" . implode( "\n", $adjuntos ) : 'Sin adjuntos.',
			'',
			'Ver en el panel: ' . admin_url( 'post.php?post=' . $post_id . '&action=edit' ),
		];
		// Si el cliente dejó un correo, «Responder» le contesta directamente.
		$cab = is_email( $m['contacto'] ) ? [ 'Reply-To: ' . ( $m['nombre'] ? str_replace( [ '"', "\r", "\n" ], '', $m['nombre'] ) . ' ' : '' ) . '<' . $m['contacto'] . '>' ] : [];
		wp_mail( $to, self::TIPOS[ $m['tipo'] ] . " {$m['numero']}: " . wp_trim_words( $m['busca'], 8, '…' ), implode( "\n", $lines ), $cab );
	}

	public static function columns( $cols ) {
		return [ 'cb' => $cols['cb'], 'title' => 'Consulta', 'okalma_tipo' => 'Tipo', 'okalma_contacto' => 'Contactar', 'okalma_urgencia' => 'Para cuándo', 'okalma_estado' => 'Estado', 'date' => 'Fecha' ];
	}

	public static function column( $col, $post_id ) {
		if ( $col === 'okalma_contacto' ) {
			echo esc_html( trim( get_post_meta( $post_id, '_okalma_nombre', true ) . ' · ' . get_post_meta( $post_id, '_okalma_via', true ) . ' ' . get_post_meta( $post_id, '_okalma_contacto', true ), ' ·' ) );
		} elseif ( $col === 'okalma_tipo' ) {
			echo esc_html( self::TIPOS[ get_post_meta( $post_id, '_okalma_tipo', true ) ] ?? 'Pieza' );
		} elseif ( $col === 'okalma_urgencia' ) {
			echo esc_html( get_post_meta( $post_id, '_okalma_urgencia', true ) );
		} elseif ( $col === 'okalma_estado' ) {
			echo esc_html( self::ESTADOS[ get_post_meta( $post_id, '_okalma_estado', true ) ] ?? 'Nueva' );
		}
	}

	public static function meta_boxes() {
		add_meta_box( 'okalma_consulta', 'Consulta', [ __CLASS__, 'render_box' ], self::CPT, 'normal', 'high' );
	}

	public static function render_box( WP_Post $post ) {
		$g = fn( $k ) => get_post_meta( $post->ID, '_okalma_' . $k, true );
		wp_nonce_field( 'okalma_estado', 'okalma_estado_nonce' );
		echo '<table class="form-table"><tbody>';
		$campos = [ 'numero' => 'Número', 'tipo' => 'Tipo', 'busca' => 'Mensaje', 'referencia' => 'Referencia o asunto', 'urgencia' => 'Para cuándo', 'nombre' => 'Nombre', 'via' => 'Contestar por', 'contacto' => 'Teléfono o correo' ];
		if ( $g( 'tipo' ) === 'alta' ) {
			$campos = [ 'numero' => 'Número', 'tipo' => 'Tipo', 'empresa' => 'Empresa', 'nif' => 'NIF / CIF', 'nombre' => 'Persona de contacto', 'email' => 'Correo', 'telefono' => 'Teléfono', 'codigo' => 'Código de cliente que indica', 'busca' => 'Mensaje' ];
		}
		foreach ( $campos as $k => $label ) {
			$v = $k === 'tipo' ? ( self::TIPOS[ $g( $k ) ] ?? 'Pieza' ) : $g( $k );
			echo '<tr><th>' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( $v ?: '—' ) ) . '</td></tr>';
		}
		echo '<tr><th>Adjuntos</th><td>';
		$files = get_attached_media( '', $post->ID );
		if ( ! $files ) {
			echo 'Sin adjuntos.';
		}
		foreach ( $files as $f ) {
			$url = wp_get_attachment_url( $f->ID );
			echo wp_attachment_is_image( $f->ID )
				? '<a href="' . esc_url( $url ) . '" target="_blank">' . wp_get_attachment_image( $f->ID, 'medium' ) . '</a> '
				: '<a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( get_the_title( $f->ID ) ) . '</a> ';
		}
		echo '</td></tr><tr><th><label for="okalma_estado">Estado</label></th><td><select name="okalma_estado" id="okalma_estado">';
		foreach ( self::ESTADOS as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $g( 'estado' ), $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		if ( $g( 'tipo' ) === 'alta' ) {
			$uid = (int) $g( 'usuario' );
			echo $uid
				? ' <a class="button" href="' . esc_url( get_edit_user_link( $uid ) ) . '">Ver la cuenta creada</a>'
				: ' <a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=okalma_crear_empresa&consulta=' . $post->ID ), 'okalma_crear_empresa_' . $post->ID ) ) . '">Crear cuenta de empresa</a><p class="description">Crea la cuenta con su correo (le llega un enlace para poner su contraseña) y te lleva a su ficha para poner el código de cliente de SQL Pyme.</p>';
		}
		if ( $g( 'tipo' ) === 'lista' ) {
			echo ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=okalma-telefono' ) ) . '">Pasarla a pedido</a>';
		}
		echo '</td></tr></tbody></table>';
	}

	public static function save_estado( $post_id ) {
		if ( ! isset( $_POST['okalma_estado_nonce'] ) || ! wp_verify_nonce( $_POST['okalma_estado_nonce'], 'okalma_estado' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$estado = sanitize_key( $_POST['okalma_estado'] ?? '' );
		if ( isset( self::ESTADOS[ $estado ] ) ) {
			update_post_meta( $post_id, '_okalma_estado', $estado );
		}
	}
}
