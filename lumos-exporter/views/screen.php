<?php
/**
 * Tools → Lumos export.
 *
 * @package LumosExporter
 *
 * @var string|null $token   a token made just now, shown this once
 * @var int|null    $expires when the current token stops working
 * @var string      $address this site's address, which Lumos asks for
 * @var string      $slug    the screen's slug, also its nonce action
 */

defined( 'ABSPATH' ) || exit;

$when = null === $expires ? '' : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $expires );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Lumos export', 'lumos-exporter' ); ?></h1>
	<p><?php esc_html_e( 'A Lumos site reads this site with a token: its content, Elementor layouts, media, menus, SEO fields, redirects, form submissions and users with their password hashes. Nothing here is changed.', 'lumos-exporter' ); ?></p>

	<?php if ( null !== $token ) : ?>
	<div class="notice notice-success">
		<p><strong><?php esc_html_e( 'Copy the token now: it is shown only once.', 'lumos-exporter' ); ?></strong></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="lumos-address"><?php esc_html_e( 'Site address', 'lumos-exporter' ); ?></label></th>
				<td><input id="lumos-address" class="regular-text code" type="text" readonly value="<?php echo esc_attr( $address ); ?>" onfocus="this.select()"></td>
			</tr>
			<tr>
				<th scope="row"><label for="lumos-token"><?php esc_html_e( 'Token', 'lumos-exporter' ); ?></label></th>
				<td><input id="lumos-token" class="large-text code" type="text" readonly value="<?php echo esc_attr( $token ); ?>" onfocus="this.select()"></td>
			</tr>
		</table>
	</div>
	<?php endif; ?>

	<?php if ( null !== $expires ) : ?>
	<p>
		<?php
		/* translators: %s: date and time */
		echo esc_html( sprintf( __( 'A token works until %s.', 'lumos-exporter' ), $when ) );
		?>
	</p>
	<?php else : ?>
	<p><?php esc_html_e( 'No token works now.', 'lumos-exporter' ); ?></p>
	<?php endif; ?>

	<form method="post">
		<?php wp_nonce_field( $slug ); ?>
		<p>
			<label for="lumos-days"><?php esc_html_e( 'Works for', 'lumos-exporter' ); ?></label>
			<select id="lumos-days" name="lumos_days">
				<option value="1"><?php esc_html_e( '1 day', 'lumos-exporter' ); ?></option>
				<option value="7"><?php esc_html_e( '7 days', 'lumos-exporter' ); ?></option>
				<option value="30"><?php esc_html_e( '30 days', 'lumos-exporter' ); ?></option>
			</select>
			<button class="button button-primary" type="submit" name="lumos_action" value="create">
				<?php null === $expires ? esc_html_e( 'Create a token', 'lumos-exporter' ) : esc_html_e( 'Replace the token', 'lumos-exporter' ); ?>
			</button>
			<?php if ( null !== $expires ) : ?>
			<button class="button" type="submit" name="lumos_action" value="revoke"><?php esc_html_e( 'Revoke the token', 'lumos-exporter' ); ?></button>
			<?php endif; ?>
		</p>
	</form>
</div>
