<?php

namespace Dotify\LumosExporter;

defined( 'ABSPATH' ) || exit;

/**
 * Tools → Lumos export: makes the token a Lumos site needs to read this site,
 * shows it once, and revokes it.
 */
final class Screen {

	private const SLUG = 'lumos-export';

	public static function register(): void {
		add_management_page(
			__( 'Lumos export', 'lumos-exporter' ),
			__( 'Lumos export', 'lumos-exporter' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export this site.', 'lumos-exporter' ) );
		}
		$token = null;
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			check_admin_referer( self::SLUG );
			$action = isset( $_POST['lumos_action'] ) ? sanitize_key( wp_unslash( $_POST['lumos_action'] ) ) : '';
			if ( 'create' === $action ) {
				$days  = isset( $_POST['lumos_days'] ) ? (int) $_POST['lumos_days'] : 1;
				$token = Token::create( $days );
			} elseif ( 'revoke' === $action ) {
				Token::revoke();
			}
		}
		$expires = Token::expires();
		$address = home_url( '/' );
		$slug    = self::SLUG;
		require __DIR__ . '/../views/screen.php';
	}
}
