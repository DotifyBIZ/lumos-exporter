<?php
/**
 * Plugin Name:       Lumos Exporter
 * Description:       Lets a Lumos site read this site's content, Elementor layouts, media, menus, SEO fields and redirects, to move it to Lumos. Read-only.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Dotify
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lumos-exporter
 *
 * @package LumosExporter
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/src/Plugin.php';
require __DIR__ . '/src/Token.php';
require __DIR__ . '/src/Reader.php';
require __DIR__ . '/src/Routes.php';
require __DIR__ . '/src/Screen.php';

\Dotify\LumosExporter\Plugin::boot();
