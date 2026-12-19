<?php
/**
 * Plugin Name: Quick Maps – Google Maps Without API Key
 * Plugin URI: https://quickmaps.io
 * Description: The easiest google map integration for your website [quick-maps]Orlando, Florida[/quick-maps] - No Google API required.
 * Author: quickmaps
 * Author URI: https://quickmaps.io
 * Text Domain: quick-maps
 * Domain Path: /languages
 * Version: 26.12.19.11
 * Requires PHP: 7.4
 * Requires at least: 6.2
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Quick Maps
 */

/**
 * This file is part of Quick Maps.
 *
 * Copyright (C) 2010-2025, Renzo Johnson (renzo.johnson@gmail.com)
 *
 * Quick Maps is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses>.
 */

defined( 'ABSPATH' ) || exit;

define( 'QMAPS_VERSION', '26.12.19.11' );
define( 'QMAPS_PLUGIN_FILE', __FILE__ );
define( 'QMAPS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'QMAPS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'QMAPS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'QMAPS_PLUGIN_NAME', dirname( plugin_basename( __FILE__ ) ) );

// Load bootstrap.
require_once QMAPS_PLUGIN_DIR . 'includes/bootstrap.php';

register_activation_hook( QMAPS_PLUGIN_FILE, array( 'Quick_Maps_Signls_Runtime', 'activate' ) );
register_deactivation_hook( QMAPS_PLUGIN_FILE, array( 'Quick_Maps_Signls_Runtime', 'deactivate' ) );
