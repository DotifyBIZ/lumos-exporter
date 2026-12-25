<?php

namespace Dotify\LumosExporter;

defined( 'ABSPATH' ) || exit;

/**
 * The read-only routes of Lumos ADR 0004, under /wp-json/lumos-export/v1/ or
 * ?rest_route=/lumos-export/v1/. Each needs the token in an X-Lumos-Token
 * header, and answers JSON with "v": 1.
 */
final class Routes {

	public static function register(): void {
		$page = static function ( \WP_REST_Request $request ): int {
			return max( 1, (int) $request->get_param( 'page' ) );
		};
		$text = static function ( \WP_REST_Request $request, string $name ): string {
			$value = $request->get_param( $name );

			return is_string( $value ) ? $value : '';
		};

		self::route(
			'manifest',
			static function (): array {
				return Reader::manifest();
			}
		);
		self::route(
			'entries',
			static function ( \WP_REST_Request $request ) use ( $page, $text ) {
				return Reader::entries( $text( $request, 'type' ), $page( $request ) );
			}
		);
		self::route(
			'terms',
			static function ( \WP_REST_Request $request ) use ( $page, $text ) {
				return Reader::terms( $text( $request, 'taxonomy' ), $page( $request ) );
			}
		);
		self::route(
			'media',
			static function ( \WP_REST_Request $request ) use ( $page ): array {
				return Reader::media( $page( $request ) );
			}
		);
		self::route(
			'comments',
			static function ( \WP_REST_Request $request ) use ( $page ): array {
				return Reader::comments( $page( $request ) );
			}
		);
		self::route(
			'menus',
			static function (): array {
				return Reader::menus();
			}
		);
		self::route(
			'users',
			static function ( \WP_REST_Request $request ) use ( $page ): array {
				return Reader::users( $page( $request ), is_ssl() );
			}
		);
		self::route(
			'submissions',
			static function ( \WP_REST_Request $request ) use ( $page ): array {
				return Reader::submissions( $page( $request ) );
			}
		);
		self::route(
			'redirects',
			static function ( \WP_REST_Request $request ) use ( $page ): array {
				return Reader::redirects( $page( $request ) );
			}
		);
	}

	/** Only a request that carries the current token reads anything. */
	public static function allowed( \WP_REST_Request $request ): bool {
		$token = $request->get_header( 'x_lumos_token' );

		return Token::valid( is_string( $token ) ? $token : '' );
	}

	/** @param callable(\WP_REST_Request): (array<string, mixed>|\WP_Error) $read */
	private static function route( string $path, callable $read ): void {
		register_rest_route(
			Plugin::API,
			'/' . $path,
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'allowed' ),
				'callback'            => static function ( \WP_REST_Request $request ) use ( $read ) {
					$data = $read( $request );
					if ( $data instanceof \WP_Error ) {
						return $data;
					}
					$response = new \WP_REST_Response( array( 'v' => 1 ) + $data );
					$response->header( 'Cache-Control', 'no-store' );

					return $response;
				},
			)
		);
	}
}
