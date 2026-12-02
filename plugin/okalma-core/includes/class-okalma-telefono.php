<?php
/**
 * Pantalla «Pedido por teléfono» (OKALMA → Pedido por teléfono).
 *
 * Para quien coge las llamadas: buscar cliente, añadir artículos por referencia / nombre / código de barras o como
 * línea libre, apuntar las notas de la llamada y crear el pedido. El pedido entra como «Recibido» en el tablero del
 * almacén y el cliente recibe la confirmación con su número y el enlace de seguimiento.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Telefono {

	const SLUG = 'okalma-telefono';

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 6 );
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
	}

	public static function menu() {
		$hook = add_submenu_page( Okalma_Panel::PARENT, 'Pedido por teléfono', 'Pedido por teléfono', Okalma_Staff::CAP, self::SLUG, [ __CLASS__, 'render' ] );
		add_action( 'load-' . $hook, fn() => Okalma_Staff::enqueue( 'telefono' ) );
	}

	public static function routes() {
		register_rest_route( Okalma_Sync::NS, '/staff/pedidos', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'create' ],
			'permission_callback' => [ 'Okalma_Staff', 'permission' ],
		] );
		register_rest_route( Okalma_Sync::NS, '/staff/pedidos/(?P<id>\d+)/lineas', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'order_lines' ],
			'permission_callback' => [ 'Okalma_Staff', 'permission' ],
		] );
	}

	/** Líneas de un pedido anterior, para «Repetir pedido». */
	public static function order_lines( WP_REST_Request $request ) {
		$o = wc_get_order( (int) $request['id'] );
		if ( ! $o ) {
			return new WP_Error( 'okalma_pedido', 'Pedido no encontrado.', [ 'status' => 404 ] );
		}
		$out = [];
		foreach ( $o->get_items() as $item ) {
			$p     = $item->get_product();
			$qty   = (float) $item->get_quantity();
			$out[] = $p && $p->exists()
				? Okalma_Staff::product_array( $p ) + [ 'cantidad' => $qty ]
				: [ 'id' => 0, 'libre' => true, 'nombre' => $item->get_name(), 'cantidad' => $qty, 'neto' => $qty ? round( (float) $item->get_subtotal() / $qty, 4 ) : 0 ];
		}
		return $out;
	}

	/**
	 * Crea el pedido.
	 * { cliente_id | cliente:{nombre,empresa,email,telefono,nif,direccion,cp,poblacion}, crear_cuenta,
	 *   lineas:[ {id,cantidad} | {libre:true,nombre,cantidad,neto} ], entrega:'recogida'|'reparto',
	 *   direccion_entrega, fecha_entrega, pago, notas_llamada, nota_cliente, avisar }
	 */
	public static function create( WP_REST_Request $request ) {
		$d      = (array) $request->get_json_params();
		$lineas = array_values( array_filter( (array) ( $d['lineas'] ?? [] ), fn( $l ) => (float) ( $l['cantidad'] ?? 0 ) > 0 ) );
		if ( ! $lineas ) {
			return new WP_Error( 'okalma_lineas', 'Añade al menos un artículo.', [ 'status' => 400 ] );
		}
		$c      = array_map( fn( $v ) => sanitize_text_field( (string) $v ), (array) ( $d['cliente'] ?? [] ) );
		$uid    = absint( $d['cliente_id'] ?? 0 );
		$email  = sanitize_email( $c['email'] ?? '' );
		if ( ! $uid && empty( $c['nombre'] ) && empty( $c['empresa'] ) ) {
			return new WP_Error( 'okalma_cliente', 'Elige un cliente o escribe al menos su nombre o empresa.', [ 'status' => 400 ] );
		}

		// Cliente nuevo con correo: se le crea cuenta para que vea sus pedidos en Mi cuenta.
		if ( ! $uid && $email && ! empty( $d['crear_cuenta'] ) ) {
			$existing = get_user_by( 'email', $email );
			if ( $existing ) {
				$uid = $existing->ID;
			} else {
				$new = wc_create_new_customer( $email, '', '', [ 'first_name' => $c['nombre'] ?? '' ] );
				if ( ! is_wp_error( $new ) ) {
					$uid = $new;
				}
			}
			if ( $uid ) {
				$customer = new WC_Customer( $uid );
				$customer->set_billing_first_name( $c['nombre'] ?? '' );
				$customer->set_billing_company( $c['empresa'] ?? '' );
				$customer->set_billing_email( $email );
				$customer->set_billing_phone( $c['telefono'] ?? '' );
				$customer->set_billing_address_1( $c['direccion'] ?? '' );
				$customer->set_billing_postcode( $c['cp'] ?? '' );
				$customer->set_billing_city( $c['poblacion'] ?? '' );
				$customer->set_billing_country( 'ES' );
				$customer->save();
				if ( ! empty( $c['nif'] ) ) {
					update_user_meta( $uid, 'billing_nif', strtoupper( $c['nif'] ) );
				}
			}
		}

		$order = wc_create_order( [ 'customer_id' => $uid, 'created_via' => 'okalma-telefono' ] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		if ( $uid ) {
			$customer = new WC_Customer( $uid );
			$order->set_address( [
				'first_name' => $customer->get_billing_first_name(),
				'last_name'  => $customer->get_billing_last_name(),
				'company'    => $customer->get_billing_company(),
				'email'      => $customer->get_billing_email() ?: $customer->get_email(),
				'phone'      => $customer->get_billing_phone(),
				'address_1'  => $customer->get_billing_address_1(),
				'postcode'   => $customer->get_billing_postcode(),
				'city'       => $customer->get_billing_city(),
				'country'    => 'ES',
			], 'billing' );
			$nif = get_user_meta( $uid, 'billing_nif', true );
		} else {
			$order->set_address( [
				'first_name' => $c['nombre'] ?? '',
				'company'    => $c['empresa'] ?? '',
				'email'      => $email,
				'phone'      => $c['telefono'] ?? '',
				'address_1'  => $c['direccion'] ?? '',
				'postcode'   => $c['cp'] ?? '',
				'city'       => $c['poblacion'] ?? '',
				'country'    => 'ES',
			], 'billing' );
			$nif = $c['nif'] ?? '';
		}
		if ( $nif ) {
			$order->update_meta_data( '_billing_nif', strtoupper( $nif ) );
		}

		foreach ( $lineas as $l ) {
			$qty = (float) $l['cantidad'];
			if ( ! empty( $l['libre'] ) ) {
				$neto = max( 0, (float) ( $l['neto'] ?? 0 ) );
				$item = new WC_Order_Item_Product();
				$item->set_name( sanitize_text_field( $l['nombre'] ?? 'Artículo' ) );
				$item->set_quantity( $qty );
				$item->set_tax_class( '' );
				$item->set_subtotal( $neto * $qty );
				$item->set_total( $neto * $qty );
				$item->add_meta_data( '_okalma_libre', 1 );
				$order->add_item( $item );
				continue;
			}
			$p = wc_get_product( absint( $l['id'] ?? 0 ) );
			if ( ! $p ) {
				return new WP_Error( 'okalma_articulo', 'Un artículo ya no existe en la web. Quítalo y vuelve a buscarlo.', [ 'status' => 400 ] );
			}
			$item_id = $order->add_product( $p, $qty );
			// Cliente de empresa: su tarifa de SQL Pyme (el personal ve precios de particular).
			$dto = $uid ? Okalma_Empresas::descuento( $p, $uid ) : 0;
			if ( $dto && $item_id ) {
				$item  = $order->get_item( $item_id );
				$total = (float) wc_get_price_excluding_tax( $p, [ 'qty' => $qty ] ) * ( 1 - $dto );
				$item->set_subtotal( $total );
				$item->set_total( $total );
				$item->add_meta_data( '_okalma_dto', round( $dto * 100 ), true );
				$item->save();
			}
		}

		$reparto  = ( $d['entrega'] ?? 'recogida' ) === 'reparto';
		$shipping = new WC_Order_Item_Shipping();
		// Portes: los mismos que en la web (gratis desde el mínimo). Se pueden perdonar desmarcando «Cobrar portes».
		$portes = 0.0;
		if ( $reparto && ! empty( $d['cobrar_portes'] ) ) {
			$order->calculate_totals( true );
			if ( Okalma_Envios::portes_para( (float) $order->get_total() ) > 0 ) {
				$portes = Okalma_Envios::portes_neto();
			}
		}
		$shipping->set_method_title( $reparto ? ( $portes ? 'Envío a domicilio' : 'Envío gratis' ) : 'Recogida en tienda' );
		$shipping->set_method_id( $reparto ? ( $portes ? 'flat_rate' : 'free_shipping' ) : 'local_pickup' );
		$shipping->set_total( $portes );
		$order->add_item( $shipping );
		if ( $reparto ) {
			$order->set_address( [
				'first_name' => $order->get_billing_first_name(),
				'company'    => $order->get_billing_company(),
				'address_1'  => sanitize_text_field( $d['direccion_entrega'] ?? '' ) ?: $order->get_billing_address_1(),
				'postcode'   => $order->get_billing_postcode(),
				'city'       => $order->get_billing_city(),
				'country'    => 'ES',
			], 'shipping' );
		}
		if ( ! empty( $d['fecha_entrega'] ) && Okalma_Alquiler::is_date( $d['fecha_entrega'] ) ) {
			$order->update_meta_data( '_okalma_fecha_entrega', $d['fecha_entrega'] );
		}

		$pagos = [ 'cuenta' => 'A cuenta del cliente', 'tienda' => 'Pago en tienda al recoger', 'reparto' => 'Pago al repartidor', 'transferencia' => 'Transferencia bancaria' ];
		$order->set_payment_method( 'okalma_' . ( isset( $pagos[ $d['pago'] ?? '' ] ) ? $d['pago'] : 'tienda' ) );
		$order->set_payment_method_title( $pagos[ $d['pago'] ?? '' ] ?? $pagos['tienda'] );
		$order->set_customer_note( sanitize_textarea_field( $d['nota_cliente'] ?? '' ) );
		$notas = sanitize_textarea_field( $d['notas_llamada'] ?? '' );
		if ( $notas ) {
			$order->update_meta_data( '_okalma_notas_llamada', $notas );
		}
		$origen = ( $d['origen'] ?? '' ) === 'whatsapp' ? 'whatsapp' : 'telefono';
		$order->update_meta_data( '_okalma_origen', $origen );
		$order->update_meta_data( '_okalma_tomado_por', wp_get_current_user()->display_name );
		$order->calculate_totals();
		$order->save();

		$avisar = ! empty( $d['avisar'] ) && $order->get_billing_email();
		if ( ! $avisar ) {
			add_filter( 'woocommerce_email_enabled_customer_processing_order', '__return_false', 99 );
		}
		$order->update_status( 'processing', ( $origen === 'whatsapp' ? 'Pedido de WhatsApp pasado a la web por ' : 'Pedido tomado por teléfono por ' ) . wp_get_current_user()->display_name . '.' );
		if ( $notas ) {
			$order->add_order_note( ( $origen === 'whatsapp' ? "Mensaje de WhatsApp:\n" : "Notas de la llamada:\n" ) . $notas );
		}

		return [
			'id'          => $order->get_id(),
			'numero'      => $order->get_order_number(),
			'total'       => html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total() ) ) ),
			'avisado'     => (bool) $avisar,
			'email'       => $order->get_billing_email(),
			'telefono'    => $order->get_billing_phone(),
			'seguimiento' => Okalma_Seguimiento::url( $order ),
		];
	}

	public static function render() {
		?>
		<div class="wrap okalma-staff" id="okalma-telefono">
			<header class="ok-head">
				<h1>Pedido por teléfono</h1>
				<span class="ok-hint">Atajos: <kbd>/</kbd> buscar artículo · <kbd>Ctrl</kbd>+<kbd>Intro</kbd> crear pedido</span>
			</header>
			<div class="ok-grid">
				<div class="ok-col">
					<section class="ok-box">
						<h2>1 · Cliente</h2>
						<div class="ok-search"><input type="search" id="tf-cliente-q" placeholder="Nombre, empresa, teléfono, correo o NIF" autocomplete="off"><div class="ok-results" id="tf-clientes" hidden></div></div>
						<div id="tf-cliente-sel"></div>
						<details id="tf-nuevo"><summary>Cliente nuevo o sin cuenta</summary>
							<div class="ok-form2">
								<label>Nombre<input id="tf-n-nombre"></label>
								<label>Empresa<input id="tf-n-empresa"></label>
								<label>Teléfono<input id="tf-n-telefono" inputmode="tel"></label>
								<label>Correo<input id="tf-n-email" type="email"></label>
								<label>NIF / CIF<input id="tf-n-nif"></label>
								<label>Dirección<input id="tf-n-direccion"></label>
								<label>C. P.<input id="tf-n-cp" inputmode="numeric"></label>
								<label>Población<input id="tf-n-poblacion" value="Rubí"></label>
							</div>
							<label class="ok-check"><input type="checkbox" id="tf-n-cuenta" checked> Crearle cuenta en la web (podrá ver sus pedidos)</label>
						</details>
					</section>
					<section class="ok-box">
						<h2>2 · Artículos</h2>
						<div class="ok-search"><input type="search" id="tf-art-q" placeholder="Referencia, código de barras o nombre" autocomplete="off"><div class="ok-results" id="tf-arts" hidden></div></div>
						<details class="ok-libre"><summary>Añadir artículo que no está en la web</summary>
							<div class="ok-form3"><label>Descripción<input id="tf-l-nombre" placeholder="Ej.: Rodamiento 6205-2RS"></label><label>Cantidad<input id="tf-l-cant" type="number" min="1" value="1"></label><label>Precio sin IVA<input id="tf-l-precio" type="number" min="0" step="0.01" placeholder="0,00"></label><button type="button" class="button" id="tf-l-add">Añadir</button></div>
						</details>
						<table class="ok-lines"><thead><tr><th>Artículo</th><th class="r">Cant.</th><th class="r">Precio</th><th class="r">Importe</th><th></th></tr></thead><tbody id="tf-lineas"><tr class="ok-empty"><td colspan="5">Todavía no hay artículos.</td></tr></tbody></table>
						<p class="ok-portes" id="tf-portes-linea" hidden><span>Portes</span><b id="tf-portes-imp">0,00 €</b></p>
						<p class="ok-total"><span>Total con IVA</span><b id="tf-total">0,00 €</b></p>
					</section>
				</div>
				<div class="ok-col">
					<section class="ok-box">
						<h2>3 · Entrega y pago</h2>
						<div class="ok-seg" role="radiogroup"><label><input type="radio" name="tf-entrega" value="recogida" checked> Recoge en tienda</label><label><input type="radio" name="tf-entrega" value="reparto"> Se lo llevamos</label></div>
						<div id="tf-reparto" hidden class="ok-form2"><label class="full">Dirección de entrega<input id="tf-dir" placeholder="Si es distinta de la del cliente: obra, nave…"></label><label>Día de entrega<input id="tf-fecha" type="date"></label><label class="ok-check full"><input type="checkbox" id="tf-portes" checked> Cobrar portes (<?php echo esc_html( Okalma_Envios::texto() ); ?>)</label></div>
						<label class="ok-lbl">Forma de pago<select id="tf-pago"><option value="cuenta">A cuenta del cliente</option><option value="tienda" selected>Pago en tienda al recoger</option><option value="reparto">Pago al repartidor</option><option value="transferencia">Transferencia bancaria</option></select></label>
					</section>
					<section class="ok-box">
						<h2>4 · Notas</h2>
						<label class="ok-lbl">Notas de la llamada <small>(solo las ve el equipo)</small><textarea id="tf-notas" rows="5" placeholder="Lo importante: para qué obra, a quién entregar, prisas, si confirma por WhatsApp…"></textarea></label>
						<label class="ok-lbl">Nota para el cliente <small>(sale en su pedido)</small><textarea id="tf-nota-cliente" rows="2"></textarea></label>
						<label class="ok-check"><input type="checkbox" id="tf-avisar" checked> Enviar al cliente la confirmación con el número y el enlace de seguimiento</label>
					</section>
					<p class="ok-msg" id="tf-msg" role="alert"></p>
					<button type="button" class="button button-primary ok-go" id="tf-crear">Crear pedido</button>
					<section class="ok-box ok-done" id="tf-done" hidden></section>
				</div>
			</div>
		</div>
		<?php
	}
}
