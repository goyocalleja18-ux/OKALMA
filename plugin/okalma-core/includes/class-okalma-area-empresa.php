<?php
/**
 * Área de empresa dentro de «Mi cuenta» (solo para cuentas de empresa):
 *
 *   Panel de empresa · Pedido rápido · Mis pedidos · Albaranes · Facturas · Alquileres · Direcciones · Datos de acceso
 *
 * Los particulares siguen viendo su «Mi cuenta» normal (pedidos, direcciones, datos).
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Area_Empresa {

	const ENDPOINTS = [
		'panel-empresa' => 'Panel de empresa',
		'pedido-rapido' => 'Pedido rápido',
		'albaranes'     => 'Albaranes',
		'facturas'      => 'Facturas',
		'alquileres'    => 'Alquileres',
		'documento'     => 'Documento',
	];

	public static function init() {
		add_filter( 'woocommerce_get_query_vars', [ __CLASS__, 'query_vars' ] );
		add_action( 'init', [ __CLASS__, 'flush' ], 99 );
		add_filter( 'woocommerce_account_menu_items', [ __CLASS__, 'menu' ], 20 );
		add_action( 'template_redirect', [ __CLASS__, 'redirigir_escritorio' ] );
		add_action( 'template_redirect', [ __CLASS__, 'redirigir_empresas' ] );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'scripts' ] );
		foreach ( self::ENDPOINTS as $ep => $titulo ) {
			add_filter( "woocommerce_endpoint_{$ep}_title", fn() => $titulo );
			add_action( "woocommerce_account_{$ep}_endpoint", [ __CLASS__, 'pagina_' . str_replace( '-', '_', $ep ) ] );
		}
	}

	/** Página «Empresas y profesionales» (/empresas/): presentación, acceso y solicitud de alta. */
	public static function create_page() {
		if ( get_page_by_path( 'empresas' ) ) {
			return;
		}
		wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'empresas', 'post_title' => 'Empresas y profesionales', 'post_content' => '' ] );
	}

	public static function query_vars( $vars ) {
		foreach ( array_keys( self::ENDPOINTS ) as $ep ) {
			$vars[ $ep ] = $ep;
		}
		return $vars;
	}

	/** Tras instalar o actualizar, las direcciones nuevas de «Mi cuenta» necesitan regenerar los enlaces. */
	public static function flush() {
		if ( get_option( 'okalma_flush_rewrite' ) !== OKALMA_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'okalma_flush_rewrite', OKALMA_VERSION );
		}
	}

	public static function menu( $items ) {
		if ( ! Okalma_Empresas::es_empresa() ) {
			return $items;
		}
		return [
			'panel-empresa'   => 'Panel de empresa',
			'pedido-rapido'   => 'Pedido rápido',
			'orders'          => 'Mis pedidos',
			'albaranes'       => 'Albaranes',
			'facturas'        => 'Facturas',
			'alquileres'      => 'Alquileres',
			'edit-address'    => 'Direcciones',
			'edit-account'    => 'Datos de acceso',
			'customer-logout' => 'Salir',
		];
	}

	/** Una empresa que entra en «Mi cuenta» va directo a su panel. */
	public static function redirigir_escritorio() {
		// Sin «endpoint» = escritorio de Mi cuenta. Las empresas van a su panel.
		if ( is_account_page() && is_user_logged_in() && ! is_wc_endpoint_url() && Okalma_Empresas::es_empresa() ) {
			wp_safe_redirect( wc_get_account_endpoint_url( 'panel-empresa' ) );
			exit;
		}
	}

	/** Una empresa con sesión iniciada que abre /empresas/ va a su panel. */
	public static function redirigir_empresas() {
		if ( is_page( 'empresas' ) && Okalma_Empresas::es_empresa() && ! isset( $_GET['ver'] ) ) {
			wp_safe_redirect( wc_get_account_endpoint_url( 'panel-empresa' ) );
			exit;
		}
	}

	public static function scripts() {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || ! Okalma_Empresas::es_empresa() ) {
			return;
		}
		wp_enqueue_style( 'okalma-empresa', OKALMA_URL . 'assets/empresa.css', [], OKALMA_VERSION );
		if ( is_wc_endpoint_url( 'pedido-rapido' ) ) {
			wp_enqueue_script( 'okalma-empresa', OKALMA_URL . 'assets/empresa.js', [], OKALMA_VERSION, true );
			wp_localize_script( 'okalma-empresa', 'OKALMA_EMPRESA', [
				'store' => esc_url_raw( rest_url( 'wc/store/v1/' ) ),
				'nonce' => wp_create_nonce( 'wc_store_api' ),
				'cesta' => wc_get_cart_url(),
			] );
		}
	}

	/* ---------------------------------------------------------------- utilidades */

	private static function cliente() {
		return Okalma_Empresas::cliente();
	}

	private static function euros( $n ) {
		return wp_strip_all_tags( wc_price( (float) $n ) );
	}

	private static function fecha( $d ) {
		return $d ? wp_date( 'd/m/Y', strtotime( $d . ' 12:00:00' ) ) : '—';
	}

	private static function estado_doc( $d ) {
		$e = mb_strtolower( (string) $d->estado );
		if ( $d->tipo === 'factura' && $d->vencimiento && $d->vencimiento < wp_date( 'Y-m-d' ) && ! str_contains( $e, 'pagad' ) && ! str_contains( $e, 'cobrad' ) ) {
			return '<span class="b2b-st bad">Vencida</span>';
		}
		$cls = str_contains( $e, 'pagad' ) || str_contains( $e, 'cobrad' ) || str_contains( $e, 'entregad' ) ? 'ok' : ( str_contains( $e, 'factur' ) ? 'info' : 'pend' );
		return '<span class="b2b-st ' . $cls . '">' . esc_html( $d->estado ?: '—' ) . '</span>';
	}

	private static function sin_datos() {
		echo '<div class="b2b-aviso">Tu cuenta de empresa está activa. Tus datos de SQL Pyme (tarifa, riesgo, albaranes, facturas y alquileres) aparecerán aquí en cuanto se sincronicen. Para cualquier cosa, llámanos al <a href="tel:+34931648603">93 164 86 03</a>.</div>';
	}

	private static function alquileres_cliente( $codigo, $solo_activos = false ) {
		global $wpdb;
		$hoy = wp_date( 'Y-m-d' );
		$sql = 'SELECT * FROM ' . Okalma_Alquiler::table() . " WHERE codigo = %s AND origen IN ('erp','webok')" . ( $solo_activos ? ' AND (desde <= %s)' : '' ) . ' ORDER BY desde';
		return $solo_activos ? $wpdb->get_results( $wpdb->prepare( $sql, $codigo, $hoy ) ) : $wpdb->get_results( $wpdb->prepare( $sql, $codigo ) );
	}

	/* ---------------------------------------------------------------- Panel de empresa */

	public static function pagina_panel_empresa() {
		$c = self::cliente();
		if ( ! $c ) {
			return;
		}
		$d         = $c->datos;
		$concedido = (float) ( $d['riesgo_concedido'] ?? 0 );
		$dispuesto = (float) ( $d['riesgo_dispuesto'] ?? 0 );
		$libre     = max( 0, $concedido - $dispuesto );
		$facturas  = Okalma_Empresas::documentos( $c->codigo, 'factura', 100 );
		$pend      = array_filter( $facturas, fn( $f ) => ! preg_match( '/pagad|cobrad/i', (string) $f->estado ) );
		$en_curso  = wc_get_orders( [ 'customer_id' => get_current_user_id(), 'status' => [ 'processing', 'preparando', 'preparado', 'en-reparto', 'on-hold' ], 'limit' => 10 ] );
		$alq       = self::alquileres_cliente( $c->codigo, true );
		?>
		<div class="b2b-panel">
			<div class="b2b-head">
				<div><p class="eyebrow">Área Empresas y Profesionales</p><h2><?php echo esc_html( $c->nombre ); ?></h2>
				<p class="b2b-sub">Nº de cliente <?php echo esc_html( $c->codigo ); ?><?php echo $c->nif ? ' · NIF ' . esc_html( $c->nif ) : ''; ?></p></div>
				<a class="btn btn-blue" href="<?php echo esc_url( wc_get_account_endpoint_url( 'pedido-rapido' ) ); ?>">Pedido rápido</a>
			</div>
			<?php if ( ! $c->actualizado ) { self::sin_datos(); } ?>
			<?php if ( ! empty( $d['bloqueado'] ) ) : ?><div class="b2b-aviso bad">Tu cuenta tiene un aviso de administración. Llámanos al 93 164 86 03 para pedir.</div><?php endif; ?>

			<div class="b2b-kpis">
				<div class="b2b-kpi"><span>Tarifa asignada</span><b><?php echo esc_html( $d['tarifa'] ?? '—' ); ?></b><small>Precios netos sin IVA en toda la tienda</small></div>
				<div class="b2b-kpi"><span>Riesgo disponible</span><b><?php echo $concedido ? esc_html( self::euros( $libre ) ) : '—'; ?></b>
					<?php if ( $concedido ) : ?><div class="b2b-bar"><i style="width:<?php echo esc_attr( min( 100, round( $libre / $concedido * 100 ) ) ); ?>%"></i></div><small>de <?php echo esc_html( self::euros( $concedido ) ); ?> concedidos</small><?php endif; ?></div>
				<div class="b2b-kpi"><span>Forma de pago</span><b><?php echo esc_html( $d['forma_pago'] ?? '—' ); ?></b><small><?php echo esc_html( $d['vencimientos'] ?? '' ); ?></small></div>
				<div class="b2b-kpi"><span>Facturas pendientes</span><b><?php echo esc_html( self::euros( array_sum( array_map( fn( $f ) => (float) $f->total, $pend ) ) ) ); ?></b><small><?php echo count( $pend ); ?> factura<?php echo count( $pend ) === 1 ? '' : 's'; ?> · <a href="<?php echo esc_url( wc_get_account_endpoint_url( 'facturas' ) ); ?>">ver</a></small></div>
			</div>

			<div class="b2b-grid">
				<section class="b2b-box">
					<h3>Pedidos en curso</h3>
					<?php if ( ! $en_curso ) : ?><p class="b2b-none">No tienes pedidos en curso. <a href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>">Ver todos tus pedidos</a>.</p><?php else : ?>
					<table class="b2b-tbl"><thead><tr><th>Pedido</th><th>Fecha</th><th>Estado</th><th></th></tr></thead><tbody>
					<?php foreach ( $en_curso as $o ) : ?>
						<tr><td><b>Nº <?php echo esc_html( $o->get_order_number() ); ?></b><small><?php echo esc_html( wp_strip_all_tags( wc_price( $o->get_total() ) ) ); ?></small></td><td><?php echo esc_html( wc_format_datetime( $o->get_date_created(), 'd/m/Y' ) ); ?></td><td><span class="b2b-st info"><?php echo esc_html( wc_get_order_status_name( $o->get_status() ) ); ?></span></td>
						<td><a class="btn btn-ghost btn-sm" href="<?php echo esc_url( Okalma_Seguimiento::url( $o ) ); ?>">Ver por dónde va</a></td></tr>
					<?php endforeach; ?>
					</tbody></table><?php endif; ?>
				</section>
				<section class="b2b-box">
					<h3>Máquinas que tienes alquiladas</h3>
					<?php if ( ! $alq ) : ?><p class="b2b-none">Ahora mismo no tienes máquinas alquiladas. <a href="<?php echo esc_url( home_url( '/#alquiler' ) ); ?>">Ver parque de alquiler</a>.</p><?php else : ?>
					<?php self::tabla_alquileres( $alq ); ?><p><a href="<?php echo esc_url( wc_get_account_endpoint_url( 'alquileres' ) ); ?>">Todos tus alquileres →</a></p><?php endif; ?>
				</section>
			</div>

			<section class="b2b-box">
				<h3>Otras formas de pedir</h3>
				<div class="b2b-ways">
					<a href="tel:+34931648603"><b>Por teléfono</b><span>93 164 86 03 · lo apuntamos al momento y te llega el número de pedido por correo</span></a>
					<?php if ( Okalma_Settings::wa_url() ) : ?><a href="<?php echo esc_url( Okalma_Settings::wa_url( 'Hola OKALMA, soy ' . $c->nombre . ' (cliente ' . $c->codigo . '). Os paso un pedido: ' ) ); ?>" target="_blank" rel="noopener"><b>Por WhatsApp</b><span><?php echo esc_html( Okalma_Settings::wa_bonito() ); ?> · escríbenos o manda una foto de la lista</span></a><?php endif; ?>
					<a href="<?php echo esc_url( home_url( '/empresas/#lista' ) ); ?>"><b>Lista en foto</b><span>Haz una foto a tu hoja de pedido y te lo preparamos</span></a>
					<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><b>Tienda con tu tarifa</b><span>Todo el stock con tus precios netos</span></a>
				</div>
			</section>
		</div>
		<?php
	}

	private static function tabla_alquileres( array $filas ) {
		$hoy = wp_date( 'Y-m-d' );
		$maq = Okalma_Alquiler::maquinas();
		echo '<table class="b2b-tbl"><thead><tr><th>Máquina</th><th>Desde</th><th>Devolución</th><th>Estado</th></tr></thead><tbody>';
		foreach ( $filas as $r ) {
			if ( $r->hasta < $hoy && $r->origen === 'erp' ) {
				$st = '<span class="b2b-st bad">Vencido · llámanos</span>';
			} elseif ( $r->hasta === $hoy ) {
				$st = '<span class="b2b-st pend">Se devuelve hoy</span>';
			} elseif ( $r->desde > $hoy ) {
				$st = '<span class="b2b-st info">Reservada</span>';
			} else {
				$st = '<span class="b2b-st ok">En tu obra</span>';
			}
			printf( '<tr><td><b>%s</b><small>%s</small></td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $maq[ $r->ref ]['nombre'] ?? $r->ref ), esc_html( $r->documento ?: '' ), esc_html( self::fecha( $r->desde ) ), esc_html( self::fecha( $r->hasta ) ), $st ); // phpcs:ignore
		}
		echo '</tbody></table>';
	}

	/* ---------------------------------------------------------------- Pedido rápido */

	public static function pagina_pedido_rapido() {
		?>
		<div class="b2b-panel">
			<div class="b2b-head"><div><p class="eyebrow">Área Empresas y Profesionales</p><h2>Pedido rápido</h2>
			<p class="b2b-sub">Escribe la referencia y la cantidad, o pega varias líneas desde tu hoja de pedido. Precios netos de tu tarifa, sin IVA.</p></div></div>
			<section class="b2b-box">
				<form class="b2b-qo" id="qo-form" autocomplete="off">
					<label>Referencia o código de barras<input id="qo-ref" class="mono" placeholder="Ej.: TOR-2105"></label>
					<label>Unidades<input id="qo-qty" type="number" min="1" value="1"></label>
					<button class="btn btn-blue" type="submit">Añadir línea</button>
				</form>
				<details class="b2b-paste"><summary>Pegar varias líneas</summary>
					<textarea id="qo-paste" class="mono" rows="5" placeholder="REFERENCIA;UNIDADES&#10;FIJ-1110;24&#10;SEG-9105;12"></textarea>
					<button class="btn btn-ghost" type="button" id="qo-parse">Cargar líneas</button>
				</details>
				<p class="b2b-msg" id="qo-msg" role="alert"></p>
				<table class="b2b-tbl"><thead><tr><th>Referencia</th><th>Artículo</th><th class="r">Unidades</th><th class="r">Precio neto</th><th class="r">Importe</th><th></th></tr></thead><tbody id="qo-body"><tr class="empty"><td colspan="6">Todavía no hay líneas.</td></tr></tbody></table>
				<div class="b2b-qo-foot"><span id="qo-sum"></span><button class="btn btn-blue" type="button" id="qo-send" disabled>Pasar a la cesta</button></div>
			</section>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------- Albaranes y facturas */

	public static function pagina_albaranes() {
		self::lista_documentos( 'albaran' );
	}

	public static function pagina_facturas() {
		self::lista_documentos( 'factura' );
	}

	private static function lista_documentos( $tipo ) {
		$c = self::cliente();
		if ( ! $c ) {
			return;
		}
		$docs   = Okalma_Empresas::documentos( $c->codigo, $tipo, 200 );
		$es_fac = $tipo === 'factura';
		echo '<div class="b2b-panel"><div class="b2b-head"><div><p class="eyebrow">Área Empresas y Profesionales</p><h2>' . ( $es_fac ? 'Facturas' : 'Albaranes' ) . '</h2>';
		echo '<p class="b2b-sub">' . ( $es_fac ? 'Tus facturas con su vencimiento. Descarga el PDF original o imprime una copia.' : 'Cada entrega o recogida de material, con la obra o referencia que nos diste.' ) . '</p></div></div>';
		if ( ! $docs ) {
			echo $c->actualizado ? '<section class="b2b-box"><p class="b2b-none">Todavía no hay ' . ( $es_fac ? 'facturas' : 'albaranes' ) . ' en tu cuenta.</p></section>' : '';
			if ( ! $c->actualizado ) {
				self::sin_datos();
			}
			echo '</div>';
			return;
		}
		if ( $es_fac ) {
			$pend = array_filter( $docs, fn( $f ) => ! preg_match( '/pagad|cobrad/i', (string) $f->estado ) );
			echo '<p class="b2b-total">Pendiente de pago: <b>' . esc_html( self::euros( array_sum( array_map( fn( $f ) => (float) $f->total, $pend ) ) ) ) . '</b> en ' . count( $pend ) . ' factura' . ( count( $pend ) === 1 ? '' : 's' ) . '</p>';
		}
		echo '<section class="b2b-box"><table class="b2b-tbl"><thead><tr><th>' . ( $es_fac ? 'Factura' : 'Albarán' ) . '</th><th>Fecha</th><th>' . ( $es_fac ? 'Vencimiento' : 'Obra / referencia' ) . '</th><th class="r">' . ( $es_fac ? 'Total' : 'Importe neto' ) . '</th><th>Estado</th><th></th></tr></thead><tbody>';
		foreach ( $docs as $d ) {
			$ver = wc_get_account_endpoint_url( 'documento' ) . $d->id . '/';
			$pdf = $d->pdf ? rest_url( 'okalma/v1/mis-documentos/' . $d->id ) . '?_wpnonce=' . wp_create_nonce( 'wp_rest' ) : '';
			printf(
				'<tr><td><b>%s</b></td><td>%s</td><td>%s</td><td class="r">%s</td><td>%s</td><td class="b2b-acc"><a class="btn btn-ghost btn-sm" href="%s">Ver</a>%s</td></tr>',
				esc_html( $d->numero ),
				esc_html( self::fecha( $d->fecha ) ),
				esc_html( $es_fac ? self::fecha( $d->vencimiento ) : ( $d->obra ?: '—' ) ),
				esc_html( self::euros( $es_fac ? $d->total : $d->base ) ),
				self::estado_doc( $d ), // phpcs:ignore
				esc_url( $ver ),
				$pdf ? ' <a class="btn btn-ghost btn-sm" target="_blank" rel="noopener" href="' . esc_url( $pdf ) . '">PDF</a>' : ''
			);
		}
		echo '</tbody></table></section></div>';
	}

	/** Copia imprimible de un albarán o factura. */
	public static function pagina_documento( $id ) {
		$d = Okalma_Empresas::documento( (int) $id );
		$c = self::cliente();
		if ( ! $d ) {
			echo '<p class="b2b-none">Documento no disponible.</p>';
			return;
		}
		$es_fac = $d->tipo === 'factura';
		$lineas = json_decode( (string) $d->lineas, true ) ?: [];
		$iva    = max( 0, (float) $d->total - (float) $d->base );
		?>
		<div class="b2b-doc">
			<div class="b2b-doc-actions no-print">
				<a class="btn btn-ghost btn-sm" href="<?php echo esc_url( wc_get_account_endpoint_url( $es_fac ? 'facturas' : 'albaranes' ) ); ?>">← Volver</a>
				<button class="btn btn-blue btn-sm" type="button" onclick="window.print()">Imprimir o guardar en PDF</button>
				<?php if ( $d->pdf ) : ?><a class="btn btn-ghost btn-sm" target="_blank" rel="noopener" href="<?php echo esc_url( rest_url( 'okalma/v1/mis-documentos/' . $d->id ) . '?_wpnonce=' . wp_create_nonce( 'wp_rest' ) ); ?>">PDF original</a><?php endif; ?>
			</div>
			<div class="b2b-doc-head">
				<div><b class="b2b-doc-logo">OKALMA</b><span>Avda de Castellbisbal, 60 · 08191 Rubí (Barcelona) · 93 164 86 03</span></div>
				<div class="r"><h2><?php echo $es_fac ? 'Factura' : 'Albarán'; ?> <?php echo esc_html( $d->numero ); ?></h2><span>Fecha <?php echo esc_html( self::fecha( $d->fecha ) ); ?><?php echo $es_fac && $d->vencimiento ? ' · Vence ' . esc_html( self::fecha( $d->vencimiento ) ) : ''; ?></span></div>
			</div>
			<div class="b2b-doc-cli"><b><?php echo esc_html( $c ? $c->nombre : '' ); ?></b><span>Cliente <?php echo esc_html( $d->cliente ); ?><?php echo $c && $c->nif ? ' · NIF ' . esc_html( $c->nif ) : ''; ?><?php echo $d->obra ? ' · ' . esc_html( $d->obra ) : ''; ?></span></div>
			<table class="b2b-tbl"><thead><tr><th>Referencia</th><th>Artículo</th><th class="r">Cantidad</th><th class="r">Precio</th><th class="r">Importe</th></tr></thead><tbody>
			<?php if ( ! $lineas ) : ?><tr><td colspan="5" class="b2b-none">El detalle de líneas está en el PDF original.</td></tr><?php endif; ?>
			<?php foreach ( $lineas as $l ) : ?>
				<tr><td class="mono"><?php echo esc_html( $l['ref'] ?? '' ); ?></td><td><?php echo esc_html( $l['nombre'] ?? '' ); ?></td><td class="r"><?php echo esc_html( wc_format_localized_decimal( $l['cantidad'] ?? '' ) ); ?></td><td class="r"><?php echo esc_html( self::euros( $l['precio'] ?? 0 ) ); ?></td><td class="r"><?php echo esc_html( self::euros( $l['importe'] ?? 0 ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<div class="b2b-doc-tot">
				<span>Base imponible</span><b><?php echo esc_html( self::euros( $d->base ) ); ?></b>
				<?php if ( $es_fac ) : ?><span>IVA</span><b><?php echo esc_html( self::euros( $iva ) ); ?></b><span class="big">Total</span><b class="big"><?php echo esc_html( self::euros( $d->total ) ); ?></b><?php endif; ?>
			</div>
			<p class="b2b-doc-note">Copia informativa generada desde la web. El documento válido es el emitido por OKALMA desde su programa de gestión.</p>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------- Alquileres */

	public static function pagina_alquileres() {
		$c = self::cliente();
		if ( ! $c ) {
			return;
		}
		$filas = self::alquileres_cliente( $c->codigo );
		$wa    = Okalma_Settings::wa_url( 'Hola OKALMA, soy ' . $c->nombre . ' y quiero ampliar un alquiler.' );
		echo '<div class="b2b-panel"><div class="b2b-head"><div><p class="eyebrow">Área Empresas y Profesionales</p><h2>Alquileres</h2><p class="b2b-sub">Las máquinas que tienes alquiladas o reservadas con nosotros. Te avisamos por correo el día antes de la devolución.</p></div>';
		echo '<a class="btn btn-blue" href="' . esc_url( home_url( '/#alquiler' ) ) . '">Reservar otra máquina</a></div>';
		if ( ! $filas ) {
			echo $c->actualizado ? '<section class="b2b-box"><p class="b2b-none">No tienes máquinas alquiladas ahora mismo.</p></section>' : '';
			if ( ! $c->actualizado ) {
				self::sin_datos();
			}
		} else {
			echo '<section class="b2b-box">';
			self::tabla_alquileres( $filas );
			echo '<p class="b2b-sub" style="margin-top:14px">¿Necesitas la máquina más días? Llámanos al <a href="tel:+34931648603">93 164 86 03</a>' . ( $wa ? ' o escríbenos por <a target="_blank" rel="noopener" href="' . esc_url( $wa ) . '">WhatsApp</a>' : '' ) . ' y te lo ampliamos.</p>';
			echo '</section>';
		}
		echo '</div>';
	}
}
