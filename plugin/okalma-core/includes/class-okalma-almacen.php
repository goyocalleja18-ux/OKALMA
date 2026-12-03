<?php
/**
 * Tablero de almacén (OKALMA → Almacén).
 *
 * Columnas: Recibido · En preparación · Preparado · En reparto · Entregado hoy. Cada pedido es una tarjeta con sus
 * líneas para ir marcando, las notas de la llamada y un botón para pasar al siguiente paso (que avisa al cliente).
 * Con ?pantalla=1 se ve a pantalla completa, pensado para una tablet en el almacén. ?imprimir=<id> da la hoja de
 * preparación.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Almacen {

	const SLUG = 'okalma-almacen';

	/** Pasos permitidos desde cada estado. */
	const SIGUIENTE = [
		'processing' => [ 'preparando' ],
		'preparando' => [ 'preparado', 'processing' ],
		'preparado'  => [ 'en-reparto', 'completed', 'preparando' ],
		'en-reparto' => [ 'completed', 'preparado' ],
		'completed'  => [ 'en-reparto', 'preparado' ],
	];

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 6 );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_action( 'admin_init', [ __CLASS__, 'maybe_print' ] );
	}

	public static function menu() {
		$hook = add_submenu_page( Okalma_Panel::PARENT, 'Almacén', 'Almacén', Okalma_Staff::CAP, self::SLUG, [ __CLASS__, 'render' ] );
		add_action( 'load-' . $hook, fn() => Okalma_Staff::enqueue( empty( $_GET['preparar'] ) ? 'almacen' : 'preparar' ) );
	}

	public static function routes() {
		register_rest_route( Okalma_Sync::NS, '/staff/almacen', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'board' ],
			'permission_callback' => [ 'Okalma_Staff', 'permission' ],
		] );
		register_rest_route( Okalma_Sync::NS, '/staff/pedidos/(?P<id>\d+)/estado', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'set_status' ],
			'permission_callback' => [ 'Okalma_Staff', 'permission' ],
		] );
		register_rest_route( Okalma_Sync::NS, '/staff/pedidos/(?P<id>\d+)/linea', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'toggle_line' ],
			'permission_callback' => [ 'Okalma_Staff', 'permission' ],
		] );
	}

	public static function board() {
		$vivos = wc_get_orders( [ 'status' => [ 'processing', 'preparando', 'preparado', 'en-reparto' ], 'limit' => 150, 'orderby' => 'date', 'order' => 'ASC' ] );
		$hoy   = wc_get_orders( [ 'status' => [ 'completed' ], 'limit' => 50, 'date_modified' => '>=' . strtotime( wp_date( 'Y-m-d 00:00:00' ) . ' ' . wp_timezone_string() ), 'orderby' => 'modified', 'order' => 'DESC' ] );
		return [
			'hora'    => wp_date( 'H:i' ),
			'pedidos' => array_map( [ 'Okalma_Staff', 'order_array' ], array_merge( $vivos, $hoy ) ),
		];
	}

	public static function set_status( WP_REST_Request $request ) {
		$o  = wc_get_order( (int) $request['id'] );
		$to = sanitize_key( (string) ( $request->get_json_params()['estado'] ?? '' ) );
		if ( ! $o ) {
			return new WP_Error( 'okalma_pedido', 'Pedido no encontrado.', [ 'status' => 404 ] );
		}
		$from = $o->get_status();
		if ( ! in_array( $to, self::SIGUIENTE[ $from ] ?? [], true ) ) {
			return new WP_Error( 'okalma_estado', 'Ese cambio de estado no está permitido desde «' . wc_get_order_status_name( $from ) . '».', [ 'status' => 400 ] );
		}
		if ( $to === 'en-reparto' && Okalma_Estados::es_recogida( $o ) ) {
			return new WP_Error( 'okalma_estado', 'Este pedido es de recogida en tienda: pásalo directamente a entregado cuando lo recojan.', [ 'status' => 400 ] );
		}
		$o->update_status( $to, 'Cambiado en el tablero de almacén por ' . wp_get_current_user()->display_name . '.' );
		return Okalma_Staff::order_array( wc_get_order( $o->get_id() ) );
	}

	public static function toggle_line( WP_REST_Request $request ) {
		$o = wc_get_order( (int) $request['id'] );
		if ( ! $o ) {
			return new WP_Error( 'okalma_pedido', 'Pedido no encontrado.', [ 'status' => 404 ] );
		}
		$p       = $request->get_json_params();
		$item_id = absint( $p['item_id'] ?? 0 );
		if ( ! $o->get_item( $item_id ) ) {
			return new WP_Error( 'okalma_linea', 'Línea no encontrada.', [ 'status' => 404 ] );
		}
		$hechas             = (array) $o->get_meta( '_okalma_preparado_lineas' );
		$hechas[ $item_id ] = ! empty( $p['hecho'] ) ? 1 : 0;
		$o->update_meta_data( '_okalma_preparado_lineas', array_filter( $hechas ) );
		$o->save_meta_data();
		return Okalma_Staff::order_array( $o );
	}

	/** Hoja de preparación para imprimir: admin.php?page=okalma-almacen&imprimir=<id>. */
	public static function maybe_print() {
		if ( ( $_GET['page'] ?? '' ) !== self::SLUG || empty( $_GET['imprimir'] ) || ! current_user_can( Okalma_Staff::CAP ) ) {
			return;
		}
		$o = wc_get_order( absint( $_GET['imprimir'] ) );
		if ( ! $o ) {
			wp_die( 'Pedido no encontrado.' );
		}
		$d = Okalma_Staff::order_array( $o );
		?><!doctype html><html lang="es"><head><meta charset="utf-8"><title>Hoja de preparación · pedido <?php echo esc_html( $d['numero'] ); ?></title>
		<style>body{font:14px/1.45 Arial,sans-serif;margin:24px;color:#000}h1{font-size:26px;margin:0}table{width:100%;border-collapse:collapse;margin-top:16px}th,td{border-bottom:1px solid #999;padding:8px 6px;text-align:left;vertical-align:top}th{font-size:12px;text-transform:uppercase}.box{width:22px;height:22px;border:2px solid #000;display:inline-block}.head{display:flex;justify-content:space-between;gap:20px;border-bottom:3px solid #000;padding-bottom:10px}.tag{display:inline-block;border:2px solid #000;padding:4px 10px;font-weight:bold;text-transform:uppercase}.notes{border:2px dashed #000;padding:10px;margin-top:14px;white-space:pre-wrap}.firma{margin-top:40px;display:flex;gap:40px}.firma div{flex:1;border-top:1px solid #000;padding-top:4px;font-size:12px}@media print{button{display:none}}</style></head>
		<body><div class="head"><div><h1>Pedido nº <?php echo esc_html( $d['numero'] ); ?></h1><div><?php echo esc_html( $d['cliente'] ); ?> · <?php echo esc_html( $d['telefono'] ); ?></div><div>Recibido: <?php echo esc_html( $d['hora'] ); ?> · Origen: <?php echo esc_html( [ 'telefono' => 'teléfono', 'whatsapp' => 'WhatsApp' ][ $d['origen'] ] ?? 'web' ); ?></div><div>Para SQL Pyme («Su pedido»): <b><?php echo esc_html( Okalma_Albaranes::referencia( $o ) ); ?></b></div></div>
		<div style="text-align:right"><span class="tag"><?php echo $d['recogida'] ? 'Recoge en tienda' : 'Reparto'; ?></span><?php if ( ! $d['recogida'] ) : ?><div style="margin-top:6px"><?php echo esc_html( $d['direccion'] ); ?></div><?php endif; ?><?php if ( $d['entrega_fecha'] ) : ?><div>Entregar el <?php echo esc_html( wp_date( 'd/m/Y', strtotime( $d['entrega_fecha'] ) ) ); ?></div><?php endif; ?><div>Pago: <?php echo esc_html( $d['pago'] ); ?></div></div></div>
		<?php if ( $d['notas'] || $d['nota_cliente'] ) : ?><div class="notes"><?php echo esc_html( trim( $d['notas'] . "\n" . $d['nota_cliente'] ) ); ?></div><?php endif; ?>
		<table><thead><tr><th style="width:40px">✓</th><th>Referencia</th><th>Artículo</th><th style="text-align:right">Cantidad</th></tr></thead><tbody>
		<?php foreach ( $d['lineas'] as $l ) : ?><tr><td><span class="box"></span></td><td><?php echo esc_html( $l['ref'] ?: '—' ); ?></td><td><?php echo esc_html( $l['nombre'] ); ?></td><td style="text-align:right;font-size:18px;font-weight:bold"><?php echo esc_html( $l['cantidad'] ); ?></td></tr><?php endforeach; ?>
		</tbody></table>
		<div class="firma"><div>Preparado por</div><div>Revisado por</div></div>
		<p style="font-size:12px;margin-top:14px">Hoja interna de preparación. No es un albarán: el albarán (el papel que firma el cliente) se hace en SQL Pyme.</p>
		<button onclick="window.print()" style="margin-top:20px;padding:10px 18px">Imprimir</button>
		<script>window.addEventListener('load',()=>window.print())</script></body></html>
		<?php
		exit;
	}

	/** Preparar un pedido con la tablet y la pistola: admin.php?page=okalma-almacen&preparar=<id>. */
	public static function render_preparar( $id ) {
		$o = wc_get_order( $id );
		if ( ! $o ) {
			echo '<div class="wrap"><p>Pedido no encontrado.</p></div>';
			return;
		}
		?>
		<div class="wrap okalma-staff is-kiosk ok-prep" id="okalma-preparar" data-pedido="<?php echo esc_attr( wp_json_encode( Okalma_Staff::order_array( $o ) ) ); ?>">
			<header class="ok-head prep-head">
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&pantalla=1' ) ); ?>">← Almacén</a>
				<h1 id="pp-titulo"></h1>
				<span class="ok-hint" id="pp-cliente"></span>
				<div class="prep-scan"><span class="dot"></span><span id="pp-scan-txt">Pistola lista: pasa los artículos</span></div>
			</header>
			<div class="prep-aviso" id="pp-aviso" role="status" aria-live="assertive"></div>
			<div class="prep-prog"><i id="pp-barra"></i><span id="pp-cuenta"></span></div>
			<div class="prep-notas" id="pp-notas" hidden></div>
			<div class="prep-lineas" id="pp-lineas"></div>
			<form class="prep-manual" id="pp-manual"><input id="pp-codigo" placeholder="¿Sin pistola? Escribe el código o la referencia" autocomplete="off" inputmode="text"><button class="button">Marcar</button></form>
			<footer class="prep-fin" id="pp-fin"></footer>
			<dialog class="prep-dlg" id="pp-dlg"></dialog>
			<input type="file" accept="image/*" capture="environment" id="pp-foto" hidden>
		</div>
		<?php
	}

	public static function render() {
		if ( ! empty( $_GET['preparar'] ) ) {
			self::render_preparar( absint( $_GET['preparar'] ) );
			return;
		}
		$pantalla = ! empty( $_GET['pantalla'] );
		?>
		<div class="wrap okalma-staff<?php echo $pantalla ? ' is-kiosk' : ''; ?>" id="okalma-almacen">
			<header class="ok-head">
				<h1>Almacén</h1>
				<span class="ok-hint" id="al-hora"></span>
				<input type="search" id="al-q" placeholder="Buscar nº de pedido o cliente" class="ok-filter">
				<a class="button button-primary ok-wa-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Okalma_Whatsapp::SLUG . ( $pantalla ? '&pantalla=1' : '' ) ) ); ?>">+ Pedido de WhatsApp</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Okalma_Telefono::SLUG ) ); ?>">+ Pedido por teléfono</a>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'pantalla', $pantalla ? null : 1 ) ); ?>"><?php echo $pantalla ? 'Salir de pantalla completa' : 'Pantalla completa (tablet)'; ?></a>
			</header>
			<div class="ok-board" id="al-board">
				<section class="ok-colb" data-col="processing"><h2>Recibido <span class="n"></span></h2><div class="ok-cards"></div></section>
				<section class="ok-colb" data-col="preparando"><h2>En preparación <span class="n"></span></h2><div class="ok-cards"></div></section>
				<section class="ok-colb" data-col="preparado"><h2>Preparado / para recoger <span class="n"></span></h2><div class="ok-cards"></div></section>
				<section class="ok-colb" data-col="en-reparto"><h2>En reparto <span class="n"></span></h2><div class="ok-cards"></div></section>
				<section class="ok-colb" data-col="completed"><h2>Entregado hoy <span class="n"></span></h2><div class="ok-cards"></div></section>
			</div>
			<p class="ok-msg" id="al-msg" role="alert"></p>
		</div>
		<?php
	}
}
