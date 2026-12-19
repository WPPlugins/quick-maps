<?php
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
 *
 * @package Quick Maps
 */

defined( 'ABSPATH' ) || exit;

require_once QMAPS_PLUGIN_DIR . 'includes/class-quick-maps.php';
require_once QMAPS_PLUGIN_DIR . 'includes/class-quick-maps-dom-classes.php';
require_once QMAPS_PLUGIN_DIR . 'includes/class-quick-maps-signls-runtime.php';

require_once QMAPS_PLUGIN_DIR . 'includes/wp.php';
require_once QMAPS_PLUGIN_DIR . 'includes/settings_menu.php';
require_once QMAPS_PLUGIN_DIR . 'includes/quick_maps_widget.php';

Quick_Maps_Signls_Runtime::init();

/**
 * Initialize the plugin after all extensions are available.
 */
function qmaps_init(): void {
	$GLOBALS['quickmaps'] = new Quick_Maps();

	// Front-end DOM version fingerprint (quickmaps-<version> on <html>/<body>).
	// The constructor registers the body_class/language_attributes filters, which
	// hold the reference, so no assignment is needed.
	new Quick_Maps_Dom_Classes();
}
add_action( 'plugins_loaded', 'qmaps_init' );
