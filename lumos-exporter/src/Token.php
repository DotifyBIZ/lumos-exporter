<?php

namespace Dotify\LumosExporter;

defined( 'ABSPATH' ) || exit;

/**
 * The one token that lets a Lumos site read this site. It is shown once, kept
 * only as a SHA-256 hash, and works for a day or until it is revoked. A new
 * token replaces the old one.
 */
final class Token {

	public const OPTION = 'lumos_exporter_token';

	public const LIFETIME = DAY_IN_SECONDS;

	/** A new token, to be shown once. */
	public static function create(): string {
		$token = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		update_option(
			self::OPTION,
			array(
				'hash'    => hash( 'sha256', $token ),
				'expires' => time() + self::LIFETIME,
			),
			false
		);

		return $token;
	}

	public static function revoke(): void {
		delete_option( self::OPTION );
	}

	/** When the token stops working, as a Unix time; null when there is none or it has expired. */
	public static function expires(): ?int {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || ! is_int( $stored['expires'] ?? null ) || $stored['expires'] <= time() ) {
			return null;
		}

		return $stored['expires'];
	}

	public static function valid( string $given ): bool {
		$stored = get_option( self::OPTION );

		return '' !== $given
			&& null !== self::expires()
			&& is_array( $stored )
			&& is_string( $stored['hash'] ?? null )
			&& hash_equals( $stored['hash'], hash( 'sha256', $given ) );
	}
}
