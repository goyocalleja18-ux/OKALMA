<?php
/**
 * Panel del personal (menú OKALMA del escritorio de WordPress):
 *
 * - «Resumen del día»: lo primero que ve el personal al entrar. Pedidos por estado, últimos pedidos,
 *   alquileres de hoy, reservas de la web por confirmar, consultas del Mostrador Exprés y conexión con SQL Pyme.
 * - «Alquileres»: disponibilidad de cada máquina en las próximas dos semanas, reservas de la web para
 *   confirmar o anular, máquinas que están fuera, devoluciones de hoy y vencidas.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Panel {

	const PARENT     = 'okalma-resumen';
	const ALQUILERES = 'okalma-alquileres';
	/** Orden de las pantallas dentro del menú OKALMA. */
	const ORDEN = [ 'okalma-resumen', 'okalma-whatsapp', 'okalma-telefono', 'okalma-almacen', 'okalma-alquileres', 'edit.php?post_type=okalma_consulta', 'okalma' ];

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 12 );
		add_action( 'admin_menu', [ __CLASS__, 'ordenar_menu' ], 999 );
		add_action( 'admin_post_okalma_reserva', [ __CLASS__, 'accion_reserva' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'estilos' ] );
		// Al entrar al escritorio, el personal de tienda va directo al resumen.
		add_filter( 'login_redirect', [ __CLASS__, 'login_redirect' ], 20, 3 );
		add_action( 'add_meta_boxes', [ __CLASS__, 'caja_pedido' ] );
		add_action( 'admin_menu', [ __CLASS__, 'menu_personal' ], 9999 );
		add_action( 'load-index.php', [ __CLASS__, 'escritorio_personal' ] );
	}

	/** El personal de tienda (no administradores) no necesita entradas, comentarios, marketing, etc. */
	private static function es_personal() {
		return current_user_can( Okalma_Staff::CAP ) && ! current_user_can( 'manage_options' );
	}

	public static function menu_personal() {
		global $menu;
		if ( ! self::es_personal() ) {
			return;
		}
		$fuera = [ 'index.php', 'woocommerce-marketing', 'edit.php', 'upload.php', 'edit-comments.php', 'edit.php?post_type=page', 'themes.php', 'tools.php' ];
		foreach ( (array) $menu as $i => $item ) {
			$slug = $item[2] ?? '';
			if ( in_array( $slug, $fuera, true ) || str_contains( $slug, 'path=/analytics' ) || str_contains( $slug, 'path=/marketing' ) || str_contains( $slug, 'PAYMENTS_MENU_ITEM' ) || $slug === 'separator1' ) {
				unset( $menu[ $i ] );
			}
		}
	}

	/** Si el personal abre el escritorio de WordPress, va al Resumen del día. */
	public static function escritorio_personal() {
		if ( self::es_personal() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::PARENT ) );
			exit;
		}
	}

	/** Caja «OKALMA» en la ficha de cada pedido: de dónde viene, notas, entrega, seguimiento y atajos. */
	public static function caja_pedido() {
		$pantalla = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'okalma_pedido', 'OKALMA · seguimiento del pedido', [ __CLASS__, 'render_caja_pedido' ], $pantalla, 'normal', 'high' );
	}

	public static function render_caja_pedido( $obj ) {
		$o = $obj instanceof WC_Order ? $obj : wc_get_order( $obj->ID ?? 0 );
		if ( ! $o ) {
			return;
		}
		$via    = $o->get_meta( '_okalma_origen' );
		$origen = in_array( $via, [ 'telefono', 'whatsapp' ], true ) ? ( $via === 'whatsapp' ? 'Por WhatsApp' : 'Por teléfono' ) . ( $o->get_meta( '_okalma_tomado_por' ) ? ' (lo pasó ' . $o->get_meta( '_okalma_tomado_por' ) . ')' : '' ) : 'Web';
		$fecha  = $o->get_meta( '_okalma_fecha_entrega' );
		$notas  = $o->get_meta( '_okalma_notas_llamada' );
		?>
		<div class="okalma-staff okalma-caja">
			<div class="ok-caja-grid">
				<div>
					<p><b>Vía:</b> <?php echo esc_html( $origen ); ?></p>
					<p><b>Entrega:</b> <?php echo Okalma_Estados::es_recogida( $o ) ? 'Recoge en tienda' : 'Reparto con furgoneta'; ?><?php echo $fecha ? ' · ' . esc_html( wp_date( 'l j/m', strtotime( $fecha . ' 12:00' ) ) ) : ''; ?></p>
					<?php Okalma_Albaranes::caja( $o ); ?>
					<?php if ( $notas ) : ?><p class="ok-notas"><b>Notas de la llamada:</b><br><?php echo nl2br( esc_html( $notas ) ); ?></p><?php endif; ?>
					<p class="ok-quick">
						<a class="button" target="_blank" href="<?php echo esc_url( admin_url( 'admin.php?page=okalma-almacen&imprimir=' . $o->get_id() ) ); ?>">Imprimir hoja</a>
						<a class="button" target="_blank" href="<?php echo esc_url( Okalma_Seguimiento::url( $o ) ); ?>">Ver lo que ve el cliente</a>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=okalma-almacen' ) ); ?>">Abrir el almacén</a>
					</p>
					<p class="description">El estado se cambia en el Almacén o arriba, en «Estado». Cada cambio avisa al cliente por correo.</p>
				</div>
				<div><?php echo Okalma_Seguimiento::render_timeline( $o, true ); // phpcs:ignore ?></div>
			</div>
		</div>
		<?php
	}

	public static function menu() {
		add_submenu_page( self::PARENT, 'Alquileres', 'Alquileres' . self::burbuja( self::reservas_pendientes() ), Okalma_Staff::CAP, self::ALQUILERES, [ __CLASS__, 'alquileres' ] );
	}

	public static function ordenar_menu() {
		global $submenu;
		if ( empty( $submenu[ self::PARENT ] ) ) {
			return;
		}
		usort( $submenu[ self::PARENT ], function ( $a, $b ) {
			$pa = array_search( $a[2], self::ORDEN, true );
			$pb = array_search( $b[2], self::ORDEN, true );
			return ( $pa === false ? 99 : $pa ) <=> ( $pb === false ? 99 : $pb );
		} );
	}

	public static function estilos( $hook ) {
		$pedido = function_exists( 'wc_get_page_screen_id' ) && get_current_screen() && get_current_screen()->id === wc_get_page_screen_id( 'shop-order' );
		if ( str_contains( (string) $hook, 'okalma' ) || $pedido ) {
			wp_enqueue_style( 'okalma-staff', OKALMA_URL . 'assets/staff.css', [], OKALMA_VERSION );
		}
		if ( $pedido ) {
			wp_enqueue_style( 'okalma-seguimiento', OKALMA_URL . 'assets/seguimiento.css', [], OKALMA_VERSION );
		}
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( $user instanceof WP_User && ! user_can( $user, 'manage_options' ) && user_can( $user, Okalma_Staff::CAP ) && ( ! $requested || str_ends_with( $requested, '/wp-admin/' ) ) ) {
			return admin_url( 'admin.php?page=' . self::PARENT );
		}
		return $to;
	}

	private static function burbuja( $n ) {
		return $n ? ' <span class="awaiting-mod"><span class="pending-count">' . (int) $n . '</span></span>' : '';
	}

	/* ---------------------------------------------------------------- datos */

	private static function hoy() {
		return wp_date( 'Y-m-d' );
	}

	private static function filas( $where, ...$args ) {
		global $wpdb;
		$sql = 'SELECT * FROM ' . Okalma_Alquiler::table() . ' WHERE ' . $where . ' ORDER BY desde, hasta';
		return $args ? $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) ) : $wpdb->get_results( $sql );
	}

	public static function reservas_pendientes() {
		global $wpdb;
		Okalma_Alquiler::purge_holds();
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Okalma_Alquiler::table() . ' WHERE origen = %s', 'web' ) );
	}

	private static function maquina( $ref ) {
		return Okalma_Alquiler::maquinas()[ $ref ]['nombre'] ?? $ref;
	}

	private static function fecha( $d ) {
		return wp_date( 'D j M', strtotime( $d . ' 12:00:00' ) );
	}

	private static function pedidos_por_estado() {
		$out = [];
		foreach ( [ 'processing', 'preparando', 'preparado', 'en-reparto' ] as $s ) {
			$out[ $s ] = count( wc_get_orders( [ 'status' => [ $s ], 'limit' => -1, 'return' => 'ids' ] ) );
		}
		$inicio           = strtotime( self::hoy() . ' 00:00:00 ' . wp_timezone_string() );
		$out['entregado'] = count( wc_get_orders( [ 'status' => [ 'completed' ], 'date_completed' => '>=' . $inicio, 'limit' => -1, 'return' => 'ids' ] ) );
		return $out;
	}

	private static function consultas_nuevas() {
		return get_posts( [
			'post_type'   => Okalma_Consultas::CPT,
			'post_status' => 'any',
			'numberposts' => 6,
			'meta_key'    => '_okalma_estado',
			'meta_value'  => 'nueva',
		] );
	}

	/* ---------------------------------------------------------------- Resumen del día */

	public static function resumen() {
		$hoy      = self::hoy();
		$estados  = self::pedidos_por_estado();
		$ultimos  = wc_get_orders( [ 'limit' => 8, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' ] );
		$fuera    = self::filas( "origen IN ('erp','webok') AND desde <= %s AND hasta >= %s", $hoy, $hoy );
		$vuelven  = array_filter( $fuera, fn( $r ) => $r->hasta === $hoy );
		$salen    = self::filas( "origen IN ('erp','webok') AND desde = %s", $hoy );
		$vencidos = self::filas( "origen = 'erp' AND hasta < %s", $hoy );
		$reservas = self::reservas_pendientes();
		$consult  = self::consultas_nuevas();
		$sync     = (int) get_option( 'okalma_last_sync_articulos' );
		$sin_alb  = Okalma_Albaranes::conectado() ? Okalma_Albaranes::entregados_sin_albaran() : null;
		$alm      = admin_url( 'admin.php?page=okalma-almacen' );
		$tarjetas = [
			[ 'processing', 'Nuevos', 'Por empezar a preparar', 'is-new' ],
			[ 'preparando', 'En preparación', 'Alguien los está preparando', '' ],
			[ 'preparado', 'Preparados', 'Listos para recoger o para cargar', '' ],
			[ 'en-reparto', 'En reparto', 'En la furgoneta', '' ],
			[ 'entregado', 'Entregados hoy', 'Recogidos o entregados', 'is-ok' ],
		];
		?>
		<div class="wrap okalma-staff okalma-panel">
			<div class="ok-top">
				<h1>Resumen del día <small><?php echo esc_html( wp_date( 'l j \d\e F' ) ); ?></small></h1>
				<div class="ok-quick">
					<a class="button button-primary ok-wa-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=okalma-whatsapp' ) ); ?>">+ Pedido de WhatsApp</a>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=okalma-telefono' ) ); ?>">+ Pedido por teléfono</a>
					<a class="button" href="<?php echo esc_url( $alm ); ?>">Almacén</a>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::ALQUILERES ) ); ?>">Alquileres</a>
				</div>
			</div>
			<?php if ( Okalma_Demo::activo() ) : ?>
				<div class="notice notice-warning inline"><p><strong>Datos de ejemplo.</strong> Los artículos, máquinas y alquileres son de prueba hasta que el conector envíe los de SQL Pyme.</p></div>
			<?php endif; ?>

			<h2 class="ok-h">Pedidos</h2>
			<div class="ok-kpis">
				<?php foreach ( $tarjetas as [ $k, $t, $s, $c ] ) : ?>
					<a class="ok-kpi <?php echo esc_attr( $c ); ?>" href="<?php echo esc_url( $alm ); ?>"><b><?php echo (int) $estados[ $k ]; ?></b><span><?php echo esc_html( $t ); ?></span><small><?php echo esc_html( $s ); ?></small></a>
				<?php endforeach; ?>
			</div>

			<div class="ok-cols">
				<section class="ok-box">
					<h2>Últimos pedidos</h2>
					<?php if ( ! $ultimos ) : ?>
						<p class="ok-none">Todavía no hay pedidos. Los de la web y los tomados por teléfono aparecerán aquí.</p>
					<?php else : ?>
						<table class="ok-table">
							<thead><tr><th>Nº</th><th>Cliente</th><th>Vía</th><th>Entrega</th><th class="r">Total</th><th>Estado</th></tr></thead>
							<tbody>
							<?php foreach ( $ultimos as $o ) : ?>
								<tr>
									<td><a href="<?php echo esc_url( $o->get_edit_order_url() ); ?>"><b><?php echo esc_html( $o->get_order_number() ); ?></b></a><small><?php echo esc_html( $o->get_date_created() ? 'hace ' . human_time_diff( $o->get_date_created()->getTimestamp() ) : '' ); ?></small></td>
									<td><?php echo esc_html( $o->get_billing_company() ?: $o->get_formatted_billing_full_name() ); ?></td>
									<td><?php echo [ 'telefono' => '<span class="ok-tag tel">Teléfono</span>', 'whatsapp' => '<span class="ok-tag wa">WhatsApp</span>' ][ $o->get_meta( '_okalma_origen' ) ] ?? '<span class="ok-tag">Web</span>'; ?></td>
									<td><?php echo Okalma_Estados::es_recogida( $o ) ? 'Recoge' : 'Reparto'; ?></td>
									<td class="r"><?php echo wp_kses_post( wc_price( $o->get_total() ) ); ?></td>
									<td><span class="ok-st st-<?php echo esc_attr( $o->get_status() ); ?>"><?php echo esc_html( wc_get_order_status_name( $o->get_status() ) ); ?></span></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-orders' ) ); ?>">Ver todos los pedidos →</a></p>
					<?php endif; ?>
				</section>

				<section class="ok-box">
					<h2>Alquiler hoy</h2>
					<?php if ( $reservas ) : ?>
						<a class="ok-alert" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::ALQUILERES ) ); ?>"><b><?php echo (int) $reservas; ?></b> reserva<?php echo $reservas > 1 ? 's' : ''; ?> de la web por confirmar →</a>
					<?php endif; ?>
					<?php if ( $vencidos ) : ?>
						<p class="ok-alert bad"><b><?php echo count( $vencidos ); ?></b> alquiler<?php echo count( $vencidos ) > 1 ? 'es vencidos' : ' vencido'; ?> sin devolver</p>
					<?php endif; ?>
					<ul class="ok-list">
						<li><span>Máquinas fuera ahora</span><b><?php echo count( $fuera ); ?></b></li>
						<li><span>Salen hoy</span><b><?php echo count( $salen ); ?></b></li>
						<li><span>Vuelven hoy</span><b><?php echo count( $vuelven ); ?></b></li>
					</ul>
					<?php foreach ( $vuelven as $r ) : ?>
						<p class="ok-line">↩ <?php echo esc_html( self::maquina( $r->ref ) ); ?> · <?php echo esc_html( $r->cliente ?: 'cliente sin nombre' ); ?><?php echo $r->documento ? ' · ' . esc_html( $r->documento ) : ''; ?></p>
					<?php endforeach; ?>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::ALQUILERES ) ); ?>">Ver alquileres →</a></p>

					<h2 style="margin-top:22px">Mostrador Exprés</h2>
					<?php if ( ! $consult ) : ?>
						<p class="ok-none">Sin consultas nuevas.</p>
					<?php else : ?>
						<?php foreach ( $consult as $c ) : ?>
							<p class="ok-line"><a href="<?php echo esc_url( get_edit_post_link( $c->ID ) ); ?>"><?php echo esc_html( get_the_title( $c ) ); ?></a><small><?php echo esc_html( get_post_meta( $c->ID, '_okalma_nombre', true ) . ' · ' . get_post_meta( $c->ID, '_okalma_contacto', true ) . ' · hace ' . human_time_diff( get_post_timestamp( $c ) ) ); ?></small></p>
						<?php endforeach; ?>
					<?php endif; ?>
					<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Okalma_Consultas::CPT ) ); ?>">Ver todas las consultas →</a></p>

					<h2 style="margin-top:22px">Conexión con SQL Pyme</h2>
					<p class="ok-line"><?php echo $sync ? 'Última sincronización de stock: hace ' . esc_html( human_time_diff( $sync ) ) : 'Todavía no se ha conectado el programa de la tienda.'; ?></p>

					<h2 style="margin-top:22px" id="sin-albaran">Entregados sin albarán<?php echo $sin_alb ? ' <span class="ok-count">' . count( $sin_alb ) . '</span>' : ''; ?></h2>
					<?php if ( $sin_alb === null ) : ?>
						<p class="ok-none">Cuando el conector envíe los albaranes de SQL Pyme, aquí saldrán los pedidos entregados que aún no tienen albarán.</p>
					<?php elseif ( ! $sin_alb ) : ?>
						<p class="ok-none">Todo bien: cada pedido entregado en los últimos <?php echo (int) Okalma_Albaranes::DIAS; ?> días tiene su albarán en SQL Pyme.</p>
					<?php else : ?>
						<p class="ok-alert bad">Material entregado sin albarán. Hazlo en SQL Pyme con la referencia indicada en «Su pedido».</p>
						<?php foreach ( array_slice( $sin_alb, 0, 8 ) as $o ) : ?>
							<p class="ok-line"><a href="<?php echo esc_url( $o->get_edit_order_url() ); ?>"><b><?php echo esc_html( Okalma_Albaranes::referencia( $o ) ); ?></b></a> · <?php echo esc_html( $o->get_billing_company() ?: $o->get_formatted_billing_full_name() ); ?><small><?php echo esc_html( $o->get_date_completed() ? 'entregado el ' . $o->get_date_completed()->date_i18n( 'd/m' ) : '' ); ?></small></p>
						<?php endforeach; ?>
						<?php if ( count( $sin_alb ) > 8 ) : ?><p class="ok-line">y <?php echo count( $sin_alb ) - 8; ?> más.</p><?php endif; ?>
					<?php endif; ?>
				</section>
			</div>
		</div>
		<script>setTimeout(() => { if (!document.hidden) location.reload(); }, 120000);</script>
		<?php
	}

	/* ---------------------------------------------------------------- Alquileres */

	public static function alquileres() {
		$hoy      = self::hoy();
		$maquinas = Okalma_Alquiler::maquinas();
		$dias     = 14;
		$web      = self::filas( "origen = 'web'" );
		$fuera    = self::filas( "(origen = 'erp' AND desde <= %s) OR (origen = 'webok' AND desde <= %s AND hasta >= %s)", $hoy, $hoy, $hoy );
		$proximas = self::filas( "origen IN ('erp','webok') AND desde > %s AND desde <= %s", $hoy, gmdate( 'Y-m-d', strtotime( "$hoy +14 days UTC" ) ) );
		$msg      = sanitize_key( $_GET['hecho'] ?? '' );
		?>
		<div class="wrap okalma-staff okalma-panel">
			<div class="ok-top"><h1>Alquileres</h1>
				<p class="ok-sub">Lo que está fuera viene de SQL Pyme (empresa de alquiler). Las reservas de la web se confirman aquí y después se meten en SQL Pyme.</p></div>
			<?php if ( $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( [ 'confirmada' => 'Reserva confirmada. Si dejó correo, el cliente ya tiene el aviso. Recuerda meterla en SQL Pyme.', 'anulada' => 'Reserva anulada: la máquina vuelve a estar libre esas fechas.', 'pasada' => 'Marcada como pasada a SQL Pyme.' ][ $msg ] ?? 'Hecho.' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $maquinas ) : ?>
				<section class="ok-box"><p class="ok-none">El parque de alquiler aparecerá aquí en cuanto el programa de la tienda lo envíe desde SQL Pyme (o cargando los datos de ejemplo en OKALMA → Ajustes y conexión).</p></section>
			<?php else : ?>

			<section class="ok-box">
				<h2>Reservas de la web por confirmar <span class="ok-count"><?php echo count( $web ); ?></span></h2>
				<?php if ( ! $web ) : ?>
					<p class="ok-none">No hay reservas pendientes. Cuando un cliente reserve en la web aparecerá aquí, y la máquina queda apartada 48 horas.</p>
				<?php else : ?>
					<table class="ok-table">
						<thead><tr><th>Reserva</th><th>Máquina</th><th>Fechas</th><th>Cliente</th><th>Caduca</th><th></th></tr></thead>
						<tbody>
						<?php foreach ( $web as $r ) :
							$c      = $r->pedido_id ? get_post( $r->pedido_id ) : null;
							$nombre = $c ? get_post_meta( $c->ID, '_okalma_nombre', true ) : '';
							$cont   = $c ? get_post_meta( $c->ID, '_okalma_contacto', true ) : '';
							$caduca = strtotime( $r->creado . ' ' . wp_timezone_string() ) + 2 * DAY_IN_SECONDS - time();
							?>
							<tr>
								<td><?php echo $c ? '<a href="' . esc_url( get_edit_post_link( $c->ID ) ) . '">' . esc_html( get_post_meta( $c->ID, '_okalma_numero', true ) ) . '</a>' : '—'; ?></td>
								<td><b><?php echo esc_html( self::maquina( $r->ref ) ); ?></b></td>
								<td><?php echo esc_html( self::fecha( $r->desde ) . ' → ' . self::fecha( $r->hasta ) ); ?></td>
								<td><?php echo esc_html( $nombre ); ?><small><?php echo esc_html( $cont ); ?></small></td>
								<td><?php echo $caduca > 0 ? 'en ' . esc_html( human_time_diff( time(), time() + $caduca ) ) : 'ya'; ?></td>
								<td class="ok-actions-cell">
									<?php self::boton( $r->id, 'confirmar', 'Confirmar', 'button-primary' ); ?>
									<?php self::boton( $r->id, 'anular', 'Anular', '', '¿Anular esta reserva? La máquina quedará libre esas fechas.' ); ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</section>

			<section class="ok-box">
				<h2>Disponibilidad de las próximas dos semanas</h2>
				<p class="ok-sub">Unidades libres cada día. <span class="ok-k libre">libre</span> <span class="ok-k parte">quedan pocas</span> <span class="ok-k nada">ninguna</span> <span class="ok-k cerr">cerrado</span></p>
				<div class="ok-cal-wrap"><table class="ok-cal">
					<thead><tr><th>Máquina</th><?php for ( $i = 0; $i < $dias; $i++ ) : $d = gmdate( 'Y-m-d', strtotime( "$hoy +$i days UTC" ) ); ?><th class="<?php echo Okalma_Alquiler::is_closed( $d ) ? 'cerr' : ''; ?>"><?php echo esc_html( wp_date( 'D', strtotime( $d . ' 12:00' ) ) ); ?><br><b><?php echo esc_html( wp_date( 'j', strtotime( $d . ' 12:00' ) ) ); ?></b></th><?php endfor; ?></tr></thead>
					<tbody>
					<?php foreach ( $maquinas as $ref => $m ) : $lib = Okalma_Alquiler::libres( $ref, $hoy, $dias ); ?>
						<tr><th><?php echo esc_html( $m['nombre'] ); ?><small><?php echo esc_html( $ref . ' · ' . $m['unidades'] . ' ud.' ); ?></small></th>
						<?php foreach ( $lib as $d => $n ) :
							$cls = Okalma_Alquiler::is_closed( $d ) ? 'cerr' : ( $n < 1 ? 'nada' : ( $n < $m['unidades'] ? 'parte' : 'libre' ) ); ?>
							<td class="<?php echo esc_attr( $cls ); ?>"><?php echo $cls === 'cerr' ? '' : (int) $n; ?></td>
						<?php endforeach; ?></tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			</section>

			<div class="ok-cols">
				<section class="ok-box">
					<h2>Fuera ahora <span class="ok-count"><?php echo count( $fuera ); ?></span></h2>
					<?php if ( ! $fuera ) : ?><p class="ok-none">No hay ninguna máquina fuera.</p><?php else : ?>
					<table class="ok-table">
						<thead><tr><th>Máquina</th><th>Cliente</th><th>Documento</th><th>Devolución</th></tr></thead>
						<tbody>
						<?php foreach ( $fuera as $r ) :
							$retraso = (int) round( ( strtotime( $hoy . ' UTC' ) - strtotime( $r->hasta . ' UTC' ) ) / DAY_IN_SECONDS );
							$estado  = $retraso > 0 ? '<span class="ok-st st-bad">Vencido hace ' . $retraso . ' día' . ( $retraso > 1 ? 's' : '' ) . '</span>' : ( $retraso === 0 ? '<span class="ok-st st-warn">Vuelve hoy</span>' : esc_html( self::fecha( $r->hasta ) ) ); ?>
							<tr><td><b><?php echo esc_html( self::maquina( $r->ref ) ); ?></b></td><td><?php echo esc_html( $r->cliente ?: '—' ); ?><small><?php echo esc_html( (string) $r->email ); ?></small></td><td><?php echo esc_html( $r->documento ?: '—' ); ?><?php if ( $r->origen === 'webok' ) : ?><br><span class="ok-tag">Web confirmada</span> <?php self::boton( $r->id, 'pasada', 'Ya está en SQL Pyme', 'button-small' ); ?><?php endif; ?></td><td><?php echo $estado; // phpcs:ignore ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p class="ok-sub">A los clientes con correo se les manda solo el recordatorio el día antes de devolver, y otro aviso si se pasa la fecha.</p>
					<?php endif; ?>
				</section>

				<section class="ok-box">
					<h2>Próximas salidas</h2>
					<?php if ( ! $proximas ) : ?><p class="ok-none">Nada reservado para los próximos 14 días.</p><?php else : ?>
					<table class="ok-table">
						<thead><tr><th>Sale</th><th>Máquina</th><th>Hasta</th><th>Origen</th></tr></thead>
						<tbody>
						<?php foreach ( $proximas as $r ) : ?>
							<tr><td><?php echo esc_html( self::fecha( $r->desde ) ); ?></td><td><b><?php echo esc_html( self::maquina( $r->ref ) ); ?></b><small><?php echo esc_html( (string) $r->cliente ); ?></small></td><td><?php echo esc_html( self::fecha( $r->hasta ) ); ?></td>
							<td><?php if ( $r->origen === 'webok' ) : ?><span class="ok-tag">Web confirmada</span> <?php self::boton( $r->id, 'pasada', 'Ya está en SQL Pyme', 'button-small' ); ?><?php else : ?><span class="ok-tag tel">SQL Pyme</span><?php endif; ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php endif; ?>
				</section>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function boton( $id, $hacer, $texto, $clase = '', $confirmar = '' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ok-inline"<?php echo $confirmar ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirmar ) ) . ')"' : ''; ?>>
			<?php wp_nonce_field( 'okalma_reserva_' . $id ); ?>
			<input type="hidden" name="action" value="okalma_reserva"><input type="hidden" name="id" value="<?php echo (int) $id; ?>"><input type="hidden" name="hacer" value="<?php echo esc_attr( $hacer ); ?>">
			<button class="button <?php echo esc_attr( $clase ); ?>"><?php echo esc_html( $texto ); ?></button>
		</form>
		<?php
	}

	/** Confirmar (avisa al cliente), anular (libera la máquina) o marcar como pasada a SQL Pyme. */
	public static function accion_reserva() {
		global $wpdb;
		$id = absint( $_POST['id'] ?? 0 );
		check_admin_referer( 'okalma_reserva_' . $id );
		if ( ! current_user_can( Okalma_Staff::CAP ) ) {
			wp_die( 'Sin permiso.' );
		}
		$t     = Okalma_Alquiler::table();
		$r     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) );
		$hacer = sanitize_key( $_POST['hacer'] ?? '' );
		$hecho = '';
		if ( $r && $hacer === 'confirmar' && $r->origen === 'web' ) {
			$c       = $r->pedido_id ? get_post( $r->pedido_id ) : null;
			$contact = $c ? (string) get_post_meta( $c->ID, '_okalma_contacto', true ) : '';
			preg_match( '/[^\s@,;]+@[^\s@,;]+\.[a-z]{2,}/i', $contact, $em );
			$nombre  = $c ? (string) get_post_meta( $c->ID, '_okalma_nombre', true ) : '';
			$wpdb->update( $t, [ 'origen' => 'webok', 'cliente' => $nombre ?: null, 'email' => $em[0] ?? null, 'documento' => $c ? get_post_meta( $c->ID, '_okalma_numero', true ) : null ], [ 'id' => $id ] );
			if ( $c ) {
				update_post_meta( $c->ID, '_okalma_estado', 'en_curso' );
			}
			if ( ! empty( $em[0] ) ) {
				self::email_confirmada( $em[0], $nombre, $r );
			}
			$hecho = 'confirmada';
		} elseif ( $r && $hacer === 'anular' ) {
			$wpdb->delete( $t, [ 'id' => $id ] );
			if ( $r->pedido_id ) {
				update_post_meta( $r->pedido_id, '_okalma_estado', 'resuelta' );
			}
			$hecho = 'anulada';
		} elseif ( $r && $hacer === 'pasada' && $r->origen === 'webok' ) {
			// Ya está en SQL Pyme: a partir de ahora la ocupación llega con el conector.
			$wpdb->delete( $t, [ 'id' => $id ] );
			if ( $r->pedido_id ) {
				update_post_meta( $r->pedido_id, '_okalma_estado', 'resuelta' );
			}
			$hecho = 'pasada';
		}
		wp_safe_redirect( add_query_arg( [ 'page' => self::ALQUILERES, 'hecho' => $hecho ], admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function email_confirmada( $to, $nombre, $r ) {
		$m      = Okalma_Alquiler::maquinas()[ $r->ref ] ?? [ 'nombre' => $r->ref, 'fianza' => 0 ];
		$desde  = wp_date( 'l j \d\e F', strtotime( $r->desde . ' 12:00' ) );
		$hasta  = wp_date( 'l j \d\e F', strtotime( $r->hasta . ' 12:00' ) );
		$fianza = ! empty( $m['fianza'] ) ? ' La fianza es de ' . wp_strip_all_tags( wc_price( $m['fianza'] ) ) . '.' : '';
		$body   = '<p>Hola' . ( $nombre ? ' ' . esc_html( $nombre ) : '' ) . ',</p>'
			. '<p>Tu reserva de <strong>' . esc_html( $m['nombre'] ) . '</strong> está <strong>confirmada</strong>: recogida el ' . esc_html( $desde ) . ' y devolución el ' . esc_html( $hasta ) . '.</p>'
			. '<p>Te esperamos en Avda de Castellbisbal, 60 (Rubí), de 08:00 a 13:00 y de 15:00 a 19:00. Trae el DNI/NIE o CIF del titular.' . esc_html( $fianza ) . '</p>'
			. '<p>¿Algún cambio? Llámanos al 93 164 86 03.</p>';
		$mailer = WC()->mailer();
		$mailer->send( $to, 'Reserva confirmada: ' . $m['nombre'] . ' · OKALMA', $mailer->wrap_message( 'Reserva confirmada', $body ), Okalma_Correo::cabeceras_cliente() );
	}
}
