<?php
/**
 * Seguridad del acceso: frena a quien prueba contraseñas, exige contraseñas fuertes al personal y no da pistas
 * sobre qué usuarios existen.
 *
 * - 5 intentos fallidos desde la misma conexión → 15 minutos sin poder entrar (vale para todos los formularios:
 *   wp-admin, «Mi cuenta» y el acceso de empresas).
 * - Personal y administradores: contraseña de 12 caracteres como mínimo, con letras y números.
 * - XML-RPC desactivado (una puerta antigua de WordPress que la web no usa).
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Seguridad {

	const INTENTOS = 5;
	const BLOQUEO  = 15 * MINUTE_IN_SECONDS;
	const MINIMO   = 12;

	public static function init() {
		add_filter( 'authenticate', [ __CLASS__, 'comprobar_bloqueo' ], 30, 3 );
		add_action( 'wp_login_failed', [ __CLASS__, 'fallo' ] );
		add_action( 'wp_login', [ __CLASS__, 'acierto' ], 10, 2 );
		add_filter( 'authenticate', [ __CLASS__, 'mensaje_generico' ], 99 );
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_action( 'user_profile_update_errors', [ __CLASS__, 'validar_perfil' ], 10, 3 );
		add_action( 'validate_password_reset', [ __CLASS__, 'validar_reset' ], 10, 2 );
	}

	private static function clave() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'sin-ip';
		return 'okalma_login_' . md5( $ip );
	}

	public static function bloqueado() {
		return (int) get_transient( self::clave() ) >= self::INTENTOS;
	}

	public static function comprobar_bloqueo( $user, $username, $password ) {
		if ( $username !== '' && $username !== null && self::bloqueado() ) {
			return new WP_Error( 'okalma_bloqueado', 'Demasiados intentos fallidos. Por seguridad, espera 15 minutos antes de volver a probar o llámanos al 93 164 86 03.' );
		}
		return $user;
	}

	public static function fallo() {
		$n = (int) get_transient( self::clave() );
		set_transient( self::clave(), $n + 1, self::BLOQUEO );
	}

	public static function acierto() {
		delete_transient( self::clave() );
	}

	/** No decir si el usuario existe o si lo que falla es la contraseña. */
	public static function mensaje_generico( $user ) {
		if ( is_wp_error( $user ) && array_intersect( $user->get_error_codes(), [ 'invalid_username', 'invalid_email', 'incorrect_password' ] ) ) {
			return new WP_Error( 'okalma_credenciales', '<strong>Error:</strong> el usuario o la contraseña no son correctos.' );
		}
		return $user;
	}

	/** ¿Esta cuenta es del personal (puede ver pedidos) o administradora? */
	public static function es_personal( $user ) {
		if ( ! $user ) {
			return false;
		}
		$roles = (array) ( $user->roles ?? [] );
		if ( isset( $user->role ) && $user->role ) {
			$roles[] = $user->role;
		}
		if ( array_intersect( $roles, [ 'administrator', 'shop_manager', 'editor' ] ) ) {
			return true;
		}
		return ! empty( $user->ID ) && user_can( $user->ID, 'edit_shop_orders' );
	}

	/** Devuelve el motivo si la contraseña no es suficiente para el personal, o '' si vale. */
	public static function problema( $clave ) {
		if ( strlen( $clave ) < self::MINIMO ) {
			return 'La contraseña del personal debe tener al menos ' . self::MINIMO . ' caracteres.';
		}
		if ( ! preg_match( '/[a-zA-Z]/', $clave ) || ! preg_match( '/\d/', $clave ) ) {
			return 'La contraseña del personal debe llevar letras y números.';
		}
		return '';
	}

	public static function validar_perfil( $errors, $update, $user ) {
		$clave = $user->user_pass ?? '';
		if ( $clave === '' || empty( $_POST['pass1'] ) ) {
			return;
		}
		if ( self::es_personal( $user ) && ( $p = self::problema( wp_unslash( $_POST['pass1'] ) ) ) ) {
			$errors->add( 'okalma_clave', '<strong>Error:</strong> ' . esc_html( $p ) );
		}
	}

	public static function validar_reset( $errors, $user ) {
		if ( empty( $_POST['pass1'] ) || ! $user || is_wp_error( $user ) ) {
			return;
		}
		if ( self::es_personal( $user ) && ( $p = self::problema( wp_unslash( $_POST['pass1'] ) ) ) ) {
			$errors->add( 'okalma_clave', esc_html( $p ) );
		}
	}
}
