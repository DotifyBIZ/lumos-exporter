<?php
/**
 * Removes the plugin's one option, the token's hash, when the plugin is deleted.
 *
 * @package LumosExporter
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'lumos_exporter_token' );
