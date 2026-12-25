<?php

namespace Dotify\LumosExporter;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress: the export routes and the admin screen
 * that makes the token.
 */
final class Plugin {

	/** Kept equal to the Version in the plugin header. */
	public const VERSION = '1.3.0';

	/** The protocol of Lumos ADR 0004; a breaking change is a new version beside this one. */
	public const API = 'lumos-export/v1';

	public static function boot(): void {
		add_action( 'rest_api_init', array( Routes::class, 'register' ) );
		add_action( 'admin_menu', array( Screen::class, 'register' ) );
	}
}
