<?php
/**
 * OKALMA → Ajustes y conexión: estado de la conexión con SQL Pyme, clave del conector y ajustes de la tienda.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Admin {

	const SLUG = 'okalma';

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 20 );
		add_action( 'admin_post_okalma_save', [ __CLASS__, 'save' ] );
		add_action( 'admin_post_okalma_rotate_key', [ __CLASS__, 'rotate_key' ] );
		add_action( 'admin_post_okalma_zonas', [ __CLASS__, 'zonas' ] );
		add_action( 'admin_post_okalma_preparar', [ __CLASS__, 'preparar' ] );
		add_action( 'admin_post_okalma_demo', [ __CLASS__, 'demo' ] );
		add_action( 'admin_post_okalma_correo_prueba', [ __CLASS__, 'correo_prueba' ] );
	}

	public static function menu() {
		add_submenu_page( Okalma_Panel::PARENT, 'Ajustes y conexión', 'Ajustes y conexión', 'manage_woocommerce', self::SLUG, [ __CLASS__, 'render' ] );
	}

	public static function save() {
		check_admin_referer( 'okalma_save' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		update_option( 'okalma_cofan_url', esc_url_raw( wp_unslash( $_POST['okalma_cofan_url'] ?? '' ) ) );
		foreach ( [ 'okalma_email_mostrador', 'okalma_email_pedidos', 'okalma_email_remitente', 'okalma_email_responder' ] as $k ) {
			update_option( $k, sanitize_email( wp_unslash( $_POST[ $k ] ?? '' ) ) );
		}
		update_option( 'okalma_email_remitente_nombre', sanitize_text_field( wp_unslash( $_POST['okalma_email_remitente_nombre'] ?? '' ) ) ?: 'OKALMA Ferretería' );
		delete_transient( 'okalma_dns_' . md5( (string) substr( strrchr( (string) Okalma_Correo::remitente(), '@' ), 1 ) ) );
		update_option( 'okalma_whatsapp', preg_replace( '/\D/', '', wp_unslash( $_POST['okalma_whatsapp'] ?? '' ) ) );
		update_option( 'okalma_festivos', sanitize_textarea_field( wp_unslash( $_POST['okalma_festivos'] ?? '' ) ) );
		update_option( 'okalma_resena_url', esc_url_raw( wp_unslash( $_POST['okalma_resena_url'] ?? '' ) ) );
		update_option( 'okalma_envio_gratis_desde', max( 0, (float) str_replace( ',', '.', wp_unslash( $_POST['okalma_envio_gratis_desde'] ?? 100 ) ) ) );
		update_option( 'okalma_envio_portes', max( 0, (float) str_replace( ',', '.', wp_unslash( $_POST['okalma_envio_portes'] ?? 8 ) ) ) );
		Okalma_Envios::actualizar_tarifas();
		wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'guardado' => 1 ], admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Prueba de correo: envía a la dirección indicada un correo de prueba o una muestra de los avisos que recibe
	 * el cliente (pedido recibido, preparado, en reparto, entregado), con los datos del último pedido.
	 * Sirve para comprobar que el hosting envía correos y que no llegan a spam.
	 */
	public static function correo_prueba() {
		check_admin_referer( 'okalma_correo_prueba' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		$dest  = sanitize_email( wp_unslash( $_POST['correo'] ?? '' ) ) ?: Okalma_Settings::get( 'okalma_email_mostrador' );
		$fallo = '';
		add_action( 'wp_mail_failed', function ( $e ) use ( &$fallo ) {
			$fallo = $e->get_error_message();
		} );
		$enviados = 0;
		$mailer   = WC()->mailer();
		add_filter( 'wp_mail', function ( $a ) use ( &$enviados ) {
			$enviados++;
			return $a;
		} );
		if ( ( $_POST['que'] ?? '' ) === 'avisos' ) {
			$ids   = wc_get_orders( [ 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids', 'type' => 'shop_order' ] );
			$order = $ids ? wc_get_order( $ids[0] ) : null;
			if ( ! $order ) {
				wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'correo' => 'sinpedido' ], admin_url( 'admin.php' ) ) . '#correos' );
				exit;
			}
			$a_prueba = fn() => $dest;
			$asunto   = fn( $s ) => '[PRUEBA] ' . $s;
			foreach ( [ 'customer_processing_order' => 'WC_Email_Customer_Processing_Order', 'customer_completed_order' => 'WC_Email_Customer_Completed_Order' ] as $id => $clase ) {
				$email = $mailer->get_emails()[ $clase ] ?? null;
				if ( $email ) {
					add_filter( 'woocommerce_email_recipient_' . $id, $a_prueba, 999 );
					add_filter( 'woocommerce_email_subject_' . $id, $asunto, 999 );
					add_filter( 'woocommerce_email_enabled_' . $id, '__return_true', 999 );
					$email->trigger( $order->get_id(), $order );
				}
			}
			foreach ( [ 'preparado', 'en-reparto' ] as $estado ) {
				Okalma_Estados::send_status_email( $order, $estado, $dest );
			}
		} else {
			$body = '<p>Este es un correo de prueba de la web de OKALMA.</p><p>Si lo estás leyendo, la web envía correos correctamente. Comprueba que no ha llegado a la carpeta de spam.</p><p>Enviado el ' . esc_html( wp_date( 'd/m/Y \a \l\a\s H:i' ) ) . '.</p>';
			$mailer->send( $dest, '[PRUEBA] Correo de prueba de la web · OKALMA', $mailer->wrap_message( 'Correo de prueba', $body ), "Content-Type: text/html\r\n" );
		}
		if ( $enviados && ! $fallo ) {
			delete_option( Okalma_Correo::FALLO ); // ya envía bien
		}
		set_transient( 'okalma_correo_res_' . get_current_user_id(), [ 'dest' => $dest, 'n' => $enviados, 'fallo' => $fallo ], 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'correo' => 'ok' ], admin_url( 'admin.php' ) ) . '#correos' );
		exit;
	}

	public static function rotate_key() {
		check_admin_referer( 'okalma_rotate_key' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		set_transient( 'okalma_new_key_' . get_current_user_id(), Okalma_Settings::rotate_api_key(), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG ], admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Borra las zonas de envío y crea las recomendadas (península + islas solo recogida). */
	public static function zonas() {
		check_admin_referer( 'okalma_zonas' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		Okalma_Envios::crear_zonas( true );
		wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'zonas' => 1 ], admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Configura WooCommerce para OKALMA (IVA, euro, páginas en español, pagos, envíos). */
	public static function preparar() {
		check_admin_referer( 'okalma_preparar' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		Okalma_Instalar::woocommerce();
		wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'preparado' => 1 ], admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Carga o borra los datos de ejemplo. */
	public static function demo() {
		check_admin_referer( 'okalma_demo' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		$hecho = ( $_POST['hacer'] ?? '' ) === 'borrar' ? 'borrado' : 'cargado';
		$hecho === 'borrado' ? Okalma_Demo::borrar() : Okalma_Demo::cargar();
		wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'demo' => $hecho ], admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function ago( $ts ) {
		return $ts ? sprintf( 'hace %s (%s)', human_time_diff( $ts ), wp_date( 'd/m/Y H:i', $ts ) ) : 'nunca';
	}

	public static function render() {
		$new_key = get_transient( 'okalma_new_key_' . get_current_user_id() );
		delete_transient( 'okalma_new_key_' . get_current_user_id() );
		$has_key = (bool) get_option( 'okalma_api_key_hash' );
		$log     = (array) get_option( 'okalma_sync_log', [] );
		$pend    = count( Okalma_Pedidos::pending_ids() );
		$next    = wp_next_scheduled( Okalma_Avisos::HOOK );
		?>
		<div class="wrap">
			<h1>Ajustes y conexión</h1>
			<?php if ( isset( $_GET['guardado'] ) ) : ?><div class="notice notice-success"><p>Ajustes guardados.</p></div><?php endif; ?>
			<?php if ( isset( $_GET['preparado'] ) ) : ?><div class="notice notice-success"><p>WooCommerce preparado: España, euro, IVA 21 %, páginas en español, pagos y envíos.</p></div><?php endif; ?>
			<?php if ( isset( $_GET['demo'] ) ) : ?><div class="notice notice-success"><p><?php echo $_GET['demo'] === 'borrado' ? 'Datos de ejemplo borrados.' : 'Datos de ejemplo cargados: 58 artículos y 6 máquinas de alquiler.'; ?></p></div><?php endif; ?>
			<?php if ( Okalma_Demo::activo() ) : ?><div class="notice notice-warning"><p><strong>La web muestra datos de ejemplo.</strong> Se borrarán solos la primera vez que el conector envíe datos reales de SQL Pyme.</p></div><?php endif; ?>
			<?php if ( isset( $_GET['zonas'] ) ) : ?><div class="notice notice-success"><p>Zonas de envío creadas: península con portes y envío gratis, e islas, Ceuta y Melilla solo con recogida en tienda.</p></div><?php endif; ?>

			<h2>Conexión con SQL Pyme</h2>
			<table class="widefat striped" style="max-width:860px"><tbody>
				<tr><th>Artículos y stock</th><td>Última sincronización: <?php echo esc_html( self::ago( (int) get_option( 'okalma_last_sync_articulos' ) ) ); ?></td></tr>
				<tr><th>Alquiler</th><td>Última sincronización: <?php echo esc_html( self::ago( (int) get_option( 'okalma_last_sync_alquiler' ) ) ); ?> · <?php echo count( Okalma_Alquiler::maquinas() ); ?> máquinas</td></tr>
				<tr><th>Pedidos pendientes de pasar a SQL Pyme</th><td><?php echo (int) $pend; ?></td></tr>
				<tr><th>Avisos automáticos</th><td>Próxima ejecución: <?php echo $next ? esc_html( wp_date( 'd/m/Y H:i', $next ) ) : 'sin programar'; ?> (recordatorios de devolución y alquileres vencidos)</td></tr>
				<tr><th>Dirección para el conector</th><td><code><?php echo esc_html( rest_url( Okalma_Sync::NS ) ); ?></code></td></tr>
				<tr><th>Clave del conector</th><td>
					<?php if ( $new_key ) : ?>
						<p><strong>Copia esta clave ahora y ponla en la configuración del conector. No se volverá a mostrar:</strong></p>
						<p><code style="font-size:14px;padding:6px 8px;user-select:all"><?php echo esc_html( $new_key ); ?></code></p>
					<?php else : ?>
						<?php echo $has_key ? 'Configurada.' : 'Sin clave: el conector no puede conectarse todavía.'; ?>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px">
						<?php wp_nonce_field( 'okalma_rotate_key' ); ?><input type="hidden" name="action" value="okalma_rotate_key">
						<button class="button"><?php echo $has_key ? 'Generar clave nueva (anula la anterior)' : 'Generar clave'; ?></button>
					</form>
				</td></tr>
			</tbody></table>

			<?php if ( $log ) : ?>
				<h3>Últimas sincronizaciones</h3>
				<table class="widefat striped" style="max-width:860px"><thead><tr><th>Fecha</th><th>Tipo</th><th>Resultado</th></tr></thead><tbody>
				<?php foreach ( $log as $row ) : $fecha = $row['fecha']; $tipo = $row['tipo']; unset( $row['fecha'], $row['tipo'] ); ?>
					<tr><td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $fecha ) ); ?></td><td><?php echo esc_html( $tipo ); ?></td>
					<td><?php echo esc_html( implode( ' · ', array_map( fn( $k, $v ) => "$k: $v", array_keys( $row ), $row ) ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>

			<h2 style="margin-top:28px">Ajustes</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'okalma_save' ); ?><input type="hidden" name="action" value="okalma_save">
				<table class="form-table"><tbody>
					<tr><th><label for="okalma_email_mostrador">Correo de consultas</label></th><td><input type="email" class="regular-text" id="okalma_email_mostrador" name="okalma_email_mostrador" placeholder="info@okalma.es" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_email_mostrador' ) ); ?>"><p class="description">Es el correo que se ve en la web. Aquí llegan las consultas de piezas, los mensajes de contacto y las altas de empresa.</p></td></tr>
					<tr><th><label for="okalma_email_pedidos">Correo de pedidos</label></th><td><input type="email" class="regular-text" id="okalma_email_pedidos" name="okalma_email_pedidos" placeholder="pedidos@okalma.es" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_email_pedidos' ) ); ?>"><p class="description">Aquí llegan los pedidos nuevos, cancelados y fallidos, las listas de pedido en foto, las reservas de alquiler y el resumen diario de alquileres. Si lo dejas vacío, llegan al de consultas.</p></td></tr>
					<tr><th><label for="okalma_email_remitente">Los correos salen desde</label></th><td><input type="email" class="regular-text" id="okalma_email_remitente" name="okalma_email_remitente" placeholder="pedidos@okalma.es" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_email_remitente' ) ); ?>"><p class="description">La dirección que ve el cliente como remitente. Tiene que ser del dominio de la tienda (@okalma.es) y poder enviar por el SMTP configurado. Vacío: la del servidor.</p></td></tr>
					<tr><th><label for="okalma_email_remitente_nombre">Nombre del remitente</label></th><td><input type="text" class="regular-text" id="okalma_email_remitente_nombre" name="okalma_email_remitente_nombre" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_email_remitente_nombre' ) ); ?>"></td></tr>
					<tr><th><label for="okalma_email_responder">Si el cliente responde, va a</label></th><td><input type="email" class="regular-text" id="okalma_email_responder" name="okalma_email_responder" placeholder="" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_email_responder' ) ); ?>"><p class="description">Opcional. Cuando el cliente pulsa «Responder» en un correo de la web, la respuesta va aquí. Vacío: al remitente.</p></td></tr>
					<tr><th><label for="okalma_whatsapp">WhatsApp de mostrador</label></th><td><input type="text" class="regular-text" id="okalma_whatsapp" name="okalma_whatsapp" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_whatsapp' ) ); ?>"><p class="description">Con prefijo de país, sin espacios. Ejemplo: 34600000000.</p></td></tr>
					<tr><th><label for="okalma_resena_url">Enlace para dejar reseña en Google</label></th><td><input type="url" class="regular-text" id="okalma_resena_url" name="okalma_resena_url" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_resena_url' ) ); ?>"><p class="description">Si lo pones, el correo de «Pedido entregado» invita al cliente a dejar su opinión. Se obtiene en el Perfil de Empresa de Google → «Pedir reseñas».</p></td></tr>
					<tr><th><label for="okalma_envio_portes">Envíos (solo península)</label></th><td><label>Portes <input type="text" inputmode="decimal" class="small-text" id="okalma_envio_portes" name="okalma_envio_portes" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_envio_portes' ) ); ?>"> € con IVA</label> &nbsp; <label>gratis desde <input type="text" inputmode="decimal" class="small-text" name="okalma_envio_gratis_desde" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_envio_gratis_desde' ) ); ?>"> € con IVA</label><p class="description">Se aplica en la web y en los pedidos por teléfono con entrega. La recogida en tienda siempre es gratis.</p></td></tr>
					<tr><th><label for="okalma_cofan_url">Tienda online de Cofan</label></th><td><input type="url" class="regular-text" id="okalma_cofan_url" name="okalma_cofan_url" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_cofan_url' ) ); ?>"></td></tr>
					<tr><th><label for="okalma_festivos">Festivos (tienda cerrada)</label></th><td><textarea id="okalma_festivos" name="okalma_festivos" rows="6" class="regular-text"><?php echo esc_textarea( Okalma_Settings::get( 'okalma_festivos' ) ); ?></textarea><p class="description">Un día por línea, formato AAAA-MM-DD. Incluye los festivos locales de Rubí.</p></td></tr>
				</tbody></table>
				<?php submit_button( 'Guardar ajustes' ); ?>
			</form>

			<h2 style="margin-top:28px">Puesta en marcha</h2>
			<p><strong>1. Preparar WooCommerce</strong>: España y euro, IVA 21 % (precios sin IVA, mostrados con IVA), páginas en español (tienda, cesta, finalizar compra, mi cuenta), pago en tienda y transferencia, y envíos. Se puede repetir.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:14px">
				<?php wp_nonce_field( 'okalma_preparar' ); ?><input type="hidden" name="action" value="okalma_preparar">
				<?php submit_button( 'Preparar WooCommerce para OKALMA', 'primary', 'submit', false ); ?>
			</form>
			<p><strong>2. Datos de ejemplo</strong> (opcional): 58 artículos y 6 máquinas para probar la web antes de conectar SQL Pyme. Se borran solos con la primera sincronización real.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'okalma_demo' ); ?><input type="hidden" name="action" value="okalma_demo">
				<?php if ( Okalma_Demo::activo() ) : ?>
					<input type="hidden" name="hacer" value="borrar"><?php submit_button( 'Borrar datos de ejemplo', 'secondary', 'submit', false ); ?>
				<?php else : ?>
					<input type="hidden" name="hacer" value="cargar"><?php submit_button( 'Cargar datos de ejemplo', 'secondary', 'submit', false ); ?>
				<?php endif; ?>
			</form>

			<h2 style="margin-top:28px" id="codigos">Códigos de barras añadidos en la tablet</h2>
			<?php $cods = (array) get_option( 'okalma_codigos_nuevos', [] ); ?>
			<p>Cuando en el almacén se pasa la pistola por un artículo sin código, se dice qué artículo es y la web lo recuerda. <b><?php echo count( $cods ); ?></b> código<?php echo count( $cods ) === 1 ? '' : 's'; ?> añadido<?php echo count( $cods ) === 1 ? '' : 's'; ?> hasta ahora. Conviene pasarlos también a SQL Pyme (ficha del artículo → código de barras).</p>
			<?php if ( $cods ) : ?>
				<table class="widefat striped" style="max-width:820px"><thead><tr><th>Referencia</th><th>Artículo</th><th>Código</th><th>Fecha</th><th>Por</th></tr></thead><tbody>
				<?php foreach ( array_slice( array_reverse( $cods ), 0, 10 ) as $l ) : ?><tr><td><?php echo esc_html( $l['ref'] ); ?></td><td><?php echo esc_html( $l['nombre'] ); ?></td><td><code><?php echo esc_html( $l['codigo'] ); ?></code></td><td><?php echo esc_html( $l['fecha'] ); ?></td><td><?php echo esc_html( $l['por'] ); ?></td></tr><?php endforeach; ?>
				</tbody></table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:10px"><?php wp_nonce_field( 'okalma_codigos_csv' ); ?><input type="hidden" name="action" value="okalma_codigos_csv"><?php submit_button( 'Descargar la lista completa (Excel / CSV)', 'secondary', 'submit', false ); ?></form>
			<?php endif; ?>

			<h2 style="margin-top:28px" id="nombres">Nombres de obra que ya conoce la pantalla de WhatsApp</h2>
			<?php $noms = (array) get_option( Okalma_Whatsapp::NOMBRES, [] ); $sin = (array) get_option( Okalma_Whatsapp::SIN, [] ); ?>
			<p>Cuando un cliente pide algo con su nombre de obra («setas», «tacos de los gordos») y en la tablet se elige el artículo, la próxima vez ya sale solo. Si alguno se aprendió mal, olvídalo aquí.</p>
			<?php if ( $noms ) : ?>
				<table class="widefat striped" style="max-width:820px"><thead><tr><th>El cliente escribe</th><th>Es el artículo</th><th>Aprendido</th><th></th></tr></thead><tbody>
				<?php foreach ( array_slice( array_reverse( $noms, true ), 0, 30, true ) as $k => $n ) : $p = wc_get_product( (int) $n['id'] ); ?>
					<tr><td>«<?php echo esc_html( $n['texto'] ); ?>»</td><td><?php echo esc_html( $p ? $p->get_name() . ' (' . $p->get_sku() . ')' : 'artículo borrado' ); ?></td><td><?php echo esc_html( $n['fecha'] . ' · ' . $n['por'] ); ?></td>
					<td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'okalma_wa_olvidar' ); ?><input type="hidden" name="action" value="okalma_wa_olvidar"><input type="hidden" name="clave" value="<?php echo esc_attr( $k ); ?>"><button class="button-link">Olvidar</button></form></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php else : ?><p><i>Todavía ninguno.</i></p><?php endif; ?>
			<h3>Lo que nos piden y no sabemos qué es (o no tenemos)</h3>
			<p>Líneas de pedidos de WhatsApp que se guardaron sin artículo. Sirve para decidir compras: <b><?php echo count( $sin ); ?></b> apuntadas.</p>
			<?php if ( $sin ) : ?>
				<ul><?php foreach ( array_slice( array_reverse( $sin ), 0, 8 ) as $l ) : ?><li>«<?php echo esc_html( $l['texto'] ); ?>» · <?php echo esc_html( $l['cliente'] . ' · ' . $l['fecha'] ); ?></li><?php endforeach; ?></ul>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'okalma_wa_sin_csv' ); ?><input type="hidden" name="action" value="okalma_wa_sin_csv"><?php submit_button( 'Descargar la lista (Excel / CSV)', 'secondary', 'submit', false ); ?></form>
			<?php endif; ?>

			<h2 style="margin-top:28px" id="correos">Correos: comprobar que llegan</h2>
			<?php
			$dns   = Okalma_Correo::dominio( isset( $_GET['dns'] ) );
			$fallo = get_option( Okalma_Correo::FALLO );
			$si    = fn( $b, $t ) => '<span style="color:' . ( $b ? '#1C7A3B' : '#B42318' ) . ';font-weight:600">' . ( $b ? '✓ ' : '✗ ' ) . esc_html( $t ) . '</span>';
			?>
			<table class="widefat striped" style="max-width:860px;margin-bottom:14px"><tbody>
				<tr><th style="width:190px">Cómo envía la web</th><td><?php echo esc_html( Okalma_Correo::como_envia() ); ?></td></tr>
				<tr><th>Remitente</th><td><?php echo esc_html( Okalma_Settings::get( 'okalma_email_remitente_nombre' ) . ' <' . ( Okalma_Correo::remitente() ?: 'la del servidor' ) . '>' ); ?></td></tr>
				<tr><th>Pedidos y alquileres llegan a</th><td><?php echo esc_html( Okalma_Correo::pedidos() ?: '—' ); ?></td></tr>
				<tr><th>Consultas llegan a</th><td><?php echo esc_html( Okalma_Correo::consultas() ?: '—' ); ?></td></tr>
				<?php if ( $dns['propio'] ) : ?>
				<tr><th>Dominio <?php echo esc_html( $dns['dominio'] ); ?></th><td>
					<?php echo $si( (bool) $dns['mx'], $dns['mx'] ? 'recibe correo (' . implode( ', ', $dns['mx'] ) . ')' : 'no tiene MX: no recibe correo' ); // phpcs:ignore ?><br>
					<?php echo $si( (bool) $dns['spf'], $dns['spf'] ? 'SPF: ' . $dns['spf'] : 'sin SPF: los correos pueden ir a spam' ); // phpcs:ignore ?><br>
					<?php echo $si( (bool) $dns['dmarc'], $dns['dmarc'] ? 'DMARC: ' . $dns['dmarc'] : 'sin DMARC: Gmail y Outlook lo piden' ); // phpcs:ignore ?><br>
					<span class="description">El SPF tiene que incluir el servidor que envía (con Google Workspace: <code>include:_spf.google.com</code>). DKIM se activa en el panel del correo. Lo hace el técnico. <a href="<?php echo esc_url( add_query_arg( [ 'page' => self::SLUG, 'dns' => 1 ], admin_url( 'admin.php' ) ) . '#correos' ); ?>">Volver a comprobar</a></span>
				</td></tr>
				<?php else : ?>
				<tr><th>Dominio</th><td><?php echo $si( false, 'Los correos salen de una dirección ' . ( $dns['dominio'] ?: 'sin dominio' ) . '. Para que no vayan a spam, usad una dirección @okalma.es.' ); // phpcs:ignore ?></td></tr>
				<?php endif; ?>
				<?php if ( $fallo ) : ?><tr><th>Último fallo de envío</th><td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $fallo['fecha'] ) . ' · ' . $fallo['mensaje'] ); ?></td></tr><?php endif; ?>
			</tbody></table>
			<?php
			$res = get_transient( 'okalma_correo_res_' . get_current_user_id() );
			delete_transient( 'okalma_correo_res_' . get_current_user_id() );
			if ( ( $_GET['correo'] ?? '' ) === 'sinpedido' ) {
				echo '<div class="notice notice-warning inline"><p>Todavía no hay ningún pedido para usar de ejemplo. Haz un pedido de prueba en la tienda y vuelve a probar.</p></div>';
			} elseif ( $res ) {
				if ( $res['n'] > 0 && ! $res['fallo'] ) {
					echo '<div class="notice notice-success inline"><p><b>Enviado' . ( $res['n'] > 1 ? 's ' . (int) $res['n'] . ' correos' : '' ) . ' a ' . esc_html( $res['dest'] ) . '.</b> Si en 5 minutos no ha llegado, mira en spam. Si tampoco está, el hosting no está enviando correos: hay que configurar el envío por SMTP (ver la guía del técnico).</p></div>';
				} else {
					echo '<div class="notice notice-error inline"><p><b>No se ha podido enviar.</b> ' . esc_html( $res['fallo'] ?: 'El servidor no acepta el envío.' ) . ' Hay que configurar el envío por SMTP (ver la guía del técnico).</p></div>';
				}
			}
			?>
			<p>La web envía correos al cliente (pedido recibido, preparado, en reparto, entregado, recordatorios de alquiler) y a la tienda (pedidos nuevos, solicitudes, resumen de alquileres). Con estos botones se comprueba que llegan bien.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'okalma_correo_prueba' ); ?><input type="hidden" name="action" value="okalma_correo_prueba">
				<p><label for="okalma-correo">Enviar a </label><input type="email" class="regular-text" id="okalma-correo" name="correo" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_email_mostrador' ) ); ?>"></p>
				<p>
					<button class="button button-primary" name="que" value="prueba">Enviar un correo de prueba</button>
					<button class="button" name="que" value="avisos">Enviar una muestra de los avisos al cliente</button>
				</p>
				<p class="description">La muestra usa el último pedido de la web y se envía solo a esta dirección, no al cliente. Los asuntos llevan «[PRUEBA]».</p>
			</form>

			<h2 style="margin-top:28px">Zonas de envío</h2>
			<p>Península: recogida en tienda, envío a domicilio con portes y envío gratis desde el mínimo. Baleares, Canarias, Ceuta y Melilla: solo recogida en tienda. Solo se vende a España.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Se borrarán las zonas de envío actuales y se crearán las recomendadas. ¿Seguir?');">
				<?php wp_nonce_field( 'okalma_zonas' ); ?><input type="hidden" name="action" value="okalma_zonas">
				<?php submit_button( 'Crear zonas de envío recomendadas', 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
