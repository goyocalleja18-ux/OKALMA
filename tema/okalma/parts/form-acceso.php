<?php
/** Formulario de acceso de empresa (recuadro de la cabecera y página /empresas/). Lo procesa Okalma_Empresas::procesar_acceso(). */
defined( 'ABSPATH' ) || exit;
$error = isset( $_GET['acceso'] ) && $_GET['acceso'] === 'error';
?>
<form class="acceso-form" method="post" action="<?php echo esc_url( home_url( '/empresas/' ) ); ?>">
	<input type="hidden" name="okalma_acceso" value="1">
	<?php if ( $error ) : ?><p class="form-msg">El usuario o la contraseña no son correctos. Si no la recuerdas, pide una nueva.</p><?php endif; ?>
	<div class="field"><label for="acc-u-<?php echo esc_attr( $args['id'] ?? 'd' ); ?>">Correo o usuario</label><input class="inp" id="acc-u-<?php echo esc_attr( $args['id'] ?? 'd' ); ?>" name="usuario" autocomplete="username" required></div>
	<div class="field"><label for="acc-p-<?php echo esc_attr( $args['id'] ?? 'd' ); ?>">Contraseña</label><input class="inp" id="acc-p-<?php echo esc_attr( $args['id'] ?? 'd' ); ?>" name="clave" type="password" autocomplete="current-password" required></div>
	<div class="acceso-row">
		<label class="check"><input type="checkbox" name="recordar" value="1" checked><span>Recordarme en este equipo</span></label>
		<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>">¿Has olvidado la contraseña?</a>
	</div>
	<button class="btn btn-blue btn-block" type="submit">Entrar</button>
</form>
