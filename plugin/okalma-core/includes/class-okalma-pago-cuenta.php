<?php
/**
 * Forma de pago «A cuenta» para clientes de empresa: el pedido se carga a su cuenta con las condiciones que
 * tiene en SQL Pyme (giro, transferencia a X días…). Solo aparece con cuenta de empresa no bloqueada y con
 * riesgo disponible suficiente.
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

class Okalma_Pago_Cuenta extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'okalma_cuenta';
		$this->method_title       = 'A cuenta (empresas)';
		$this->method_description = 'Solo para clientes de empresa con código de SQL Pyme: el pedido se carga a su cuenta con sus condiciones de pago. No aparece si la cuenta está bloqueada o no le queda riesgo disponible.';
		$this->has_fields         = false;
		$this->supports           = [ 'products' ];
		$this->init_form_fields();
		$this->init_settings();
		$this->enabled     = $this->get_option( 'enabled', 'yes' );
		$this->title       = $this->get_option( 'title', 'A cuenta (según tus condiciones)' );
		$this->description = $this->get_option( 'description', 'Se carga a tu cuenta de empresa con tu forma de pago habitual.' );
	}

	public function init_form_fields() {
		$this->form_fields = [
			'enabled'     => [ 'title' => 'Activar', 'type' => 'checkbox', 'label' => 'Permitir pagar a cuenta a las empresas', 'default' => 'yes' ],
			'title'       => [ 'title' => 'Nombre', 'type' => 'text', 'default' => 'A cuenta (según tus condiciones)' ],
			'description' => [ 'title' => 'Descripción', 'type' => 'textarea', 'default' => 'Se carga a tu cuenta de empresa con tu forma de pago habitual.' ],
		];
	}

	/** Riesgo que le queda al cliente (null = sin límite conocido). */
	public static function disponible() {
		$c = Okalma_Empresas::cliente();
		if ( ! $c ) {
			return 0.0;
		}
		$concedido = (float) ( $c->datos['riesgo_concedido'] ?? 0 );
		return $concedido > 0 ? $concedido - (float) ( $c->datos['riesgo_dispuesto'] ?? 0 ) : null;
	}

	public function is_available() {
		$c = Okalma_Empresas::cliente();
		if ( 'yes' !== $this->enabled || ! $c || ! empty( $c->datos['bloqueado'] ) ) {
			return false;
		}
		$disp = self::disponible();
		if ( $disp !== null && WC()->cart && (float) WC()->cart->get_total( 'edit' ) > $disp ) {
			return false;
		}
		return true;
	}

	public function get_description() {
		$c = Okalma_Empresas::cliente();
		$fp = $c && ! empty( $c->datos['forma_pago'] ) ? ' Forma de pago: ' . $c->datos['forma_pago'] . '.' : '';
		return $this->description . $fp;
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$c     = Okalma_Empresas::cliente( $order->get_customer_id() );
		if ( $c ) {
			$order->update_meta_data( '_okalma_codigo_cliente', $c->codigo );
			if ( ! empty( $c->datos['forma_pago'] ) ) {
				$order->set_payment_method_title( 'A cuenta · ' . $c->datos['forma_pago'] );
			}
		}
		$order->payment_complete(); // pasa a «Recibido» y entra en el almacén
		WC()->cart->empty_cart();
		return [ 'result' => 'success', 'redirect' => $this->get_return_url( $order ) ];
	}
}

/** Registro para el pago de WooCommerce con bloques (la página «Finalizar compra»). */
class Okalma_Pago_Cuenta_Bloques extends AbstractPaymentMethodType {

	protected $name = 'okalma_cuenta';

	public function initialize() {
		$this->settings = get_option( 'woocommerce_okalma_cuenta_settings', [] );
	}

	public function is_active() {
		$g = new Okalma_Pago_Cuenta();
		return $g->is_available();
	}

	public function get_payment_method_script_handles() {
		wp_register_script( 'okalma-pago-cuenta', OKALMA_URL . 'assets/pago-cuenta.js', [ 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ], OKALMA_VERSION, true );
		return [ 'okalma-pago-cuenta' ];
	}

	public function get_payment_method_data() {
		$g = new Okalma_Pago_Cuenta();
		return [ 'title' => $g->title, 'description' => $g->get_description(), 'supports' => [ 'products' ] ];
	}
}
