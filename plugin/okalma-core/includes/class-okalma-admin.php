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
		update_option( 'okalma_email_mostrador', sanitize_email( wp_unslash( $_POST['okalma_email_mostrador'] ?? '' ) ) );
		update_option( 'okalma_whatsapp', preg_replace( '/\D/', '', wp_unslash( $_POST['okalma_whatsapp'] ?? '' ) ) );
		update_option( 'okalma_festivos', sanitize_textarea_field( wp_unslash( $_POST['okalma_festivos'] ?? '' ) ) );
		update_option( 'okalma_resena_url', esc_url_raw( wp_unslash( $_POST['okalma_resena_url'] ?? '' ) ) );
		update_option( 'okalma_envio_gratis_desde', max( 0, (float) str_replace( ',', '.', wp_unslash( $_POST['okalma_envio_gratis_desde'] ?? 100 ) ) ) );
		update_option( 'okalma_envio_portes', max( 0, (float) str_replace( ',', '.', wp_unslash( $_POST['okalma_envio_portes'] ?? 8 ) ) ) );
		Okalma_Envios::actualizar_tarifas();
		wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'guardado' => 1 ], admin_url( 'admin.php' ) ) );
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
					<tr><th><label for="okalma_email_mostrador">Correo del mostrador</label></th><td><input type="email" class="regular-text" id="okalma_email_mostrador" name="okalma_email_mostrador" value="<?php echo esc_attr( Okalma_Settings::get( 'okalma_email_mostrador' ) ); ?>"><p class="description">Aquí llegan las consultas del Mostrador Exprés, las listas en foto, las reservas y el resumen diario de alquileres.</p></td></tr>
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
