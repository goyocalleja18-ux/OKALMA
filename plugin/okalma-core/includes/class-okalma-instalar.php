<?php
/**
 * Deja WooCommerce preparado para OKALMA con un solo botón (OKALMA → Ajustes y conexión → «Preparar WooCommerce»):
 * España y euro, IVA 21 % (precios guardados sin IVA y mostrados con IVA), páginas en español, pagos en tienda
 * y por transferencia, zonas de envío y enlaces permanentes. Se puede repetir sin estropear nada.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Instalar {

	public static function woocommerce() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return false;
		}
		update_option( 'permalink_structure', '/%postname%/' );
		update_option( 'timezone_string', 'Europe/Madrid' );
		update_option( 'date_format', 'd/m/Y' );
		update_option( 'time_format', 'H:i' );
		update_option( 'start_of_week', 1 );

		$o = [
			'woocommerce_store_address'      => 'Avda de Castellbisbal, 60',
			'woocommerce_store_city'         => 'Rubí',
			'woocommerce_store_postcode'     => '08191',
			'woocommerce_default_country'    => 'ES:B',
			'woocommerce_currency'           => 'EUR',
			'woocommerce_currency_pos'       => 'right_space',
			'woocommerce_price_thousand_sep' => '.',
			'woocommerce_price_decimal_sep'  => ',',
			'woocommerce_price_num_decimals' => '2',
			'woocommerce_calc_taxes'         => 'yes',
			'woocommerce_prices_include_tax' => 'no',
			'woocommerce_tax_display_shop'   => 'incl',
			'woocommerce_tax_display_cart'   => 'incl',
			'woocommerce_tax_based_on'       => 'base',
			'woocommerce_manage_stock'       => 'yes',
			'woocommerce_hide_out_of_stock_items' => 'yes',
			'woocommerce_coming_soon'        => 'no',
			'woocommerce_email_from_name'    => 'OKALMA Ferretería',
			'woocommerce_email_base_color'   => '#FF5A00',
			'woocommerce_email_background_color' => '#F3F4F6',
			'woocommerce_email_body_background_color' => '#FFFFFF',
			'woocommerce_email_text_color'   => '#141619',
			'woocommerce_task_list_hidden'   => 'yes',
			'woocommerce_onboarding_profile' => [ 'skipped' => true ],
			'woocommerce_permalinks'         => [ 'product_base' => 'producto', 'category_base' => 'familia', 'tag_base' => 'etiqueta', 'attribute_base' => '', 'use_verbose_page_rules' => false ],
		];
		foreach ( $o as $k => $v ) {
			update_option( $k, $v );
		}

		global $wpdb;
		if ( ! $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_tax_rates WHERE tax_rate_country = 'ES' AND tax_rate_class = ''" ) ) {
			WC_Tax::_insert_tax_rate( [ 'tax_rate_country' => 'ES', 'tax_rate' => '21.0000', 'tax_rate_name' => 'IVA', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 0, 'tax_rate_class' => '' ] );
		}

		// Páginas de WooCommerce con direcciones en español.
		if ( function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) < 1 ) {
			WC_Install::create_pages();
		}
		$paginas = [ 'shop' => [ 'tienda', 'Tienda' ], 'cart' => [ 'cesta', 'Cesta' ], 'checkout' => [ 'finalizar-compra', 'Finalizar compra' ], 'myaccount' => [ 'mi-cuenta', 'Mi cuenta' ] ];
		foreach ( $paginas as $key => [ $slug, $title ] ) {
			$id = wc_get_page_id( $key );
			if ( $id > 0 ) {
				wp_update_post( [ 'ID' => $id, 'post_name' => $slug, 'post_title' => $title ] );
			}
		}
		$devoluciones = get_page_by_path( 'refund_returns' );
		if ( $devoluciones ) {
			wp_update_post( [ 'ID' => $devoluciones->ID, 'post_status' => 'draft' ] );
		}

		update_option( 'woocommerce_cod_settings', [ 'enabled' => 'yes', 'title' => 'Pago en tienda al recoger', 'description' => 'Pagas con tarjeta o efectivo cuando recoges el pedido en Avda de Castellbisbal, 60.', 'instructions' => 'Te avisamos cuando el pedido esté preparado.', 'enable_for_methods' => [], 'enable_for_virtual' => 'yes' ] );
		update_option( 'woocommerce_bacs_settings', [ 'enabled' => 'yes', 'title' => 'Transferencia bancaria', 'description' => 'Preparamos el pedido al recibir la transferencia.', 'instructions' => 'Indica el número de pedido en el concepto.' ] );

		Okalma_Envios::crear_zonas( true );
		okalma_create_familias();
		Okalma_Seguimiento::create_page();
		Okalma_Area_Empresa::create_page();
		flush_rewrite_rules( false );
		return true;
	}
}
