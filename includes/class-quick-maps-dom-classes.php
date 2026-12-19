<?php
/**
 * This file is part of Quick Maps.
 *
 * Copyright (C) 2010-2026, Renzo Johnson (renzo.johnson@gmail.com)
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

defined('ABSPATH') || exit;

/**
 * Injects a server-side version fingerprint class ( quickmaps-<version> ) onto
 * the front-end <html> and <body> elements. No JavaScript: inspect any page to
 * read the deployed plugin version — a support and field-debugging aid, and a
 * hook for version-targeted CSS. Quick Maps has no external connection or Pro
 * edition, so the version is the only fingerprint there is to emit.
 */
class Quick_Maps_Dom_Classes
{
    public function __construct()
    {
        add_filter('body_class', array( $this, 'add_body_class' ));
        add_filter('language_attributes', array( $this, 'add_html_class' ));
    }

    /**
     * Append the fingerprint class to the <body> class list.
     *
     * @param string[] $classes Existing body classes.
     * @return string[]
     */
    public function add_body_class(array $classes): array
    {
        return array_merge($classes, $this->classes());
    }

    /**
     * Splice the fingerprint class into the opening <html> tag.
     *
     * WordPress exposes no html_class filter, so language_attributes — the string
     * printed inside <html ...> (for example lang="en-US") — is the only
     * server-side seam into that tag. Admin requests are skipped.
     *
     * @param string $output The language_attributes string.
     * @return string
     */
    public function add_html_class(string $output): string
    {
        if (is_admin()) {
            return $output;
        }

        $classes = $this->classes();

        if (empty($classes)) {
            return $output;
        }

        $escaped = esc_attr(implode(' ', $classes));

        if (preg_match('/class\s*=\s*"[^"]*"/i', $output)) {
            return preg_replace('/(class\s*=\s*")/i', '${1}' . $escaped . ' ', $output, 1);
        }

        return $output . ' class="' . $escaped . '"';
    }

    /**
     * Build the fingerprint classes.
     *
     * Produces quickmaps-<version> from QMAPS_VERSION (dots stripped, passed
     * through sanitize_html_class() so the result is always a safe single token).
     *
     * @return string[] Sanitized classes (may be empty).
     */
    private function classes(): array
    {
        $classes = array();

        if (defined('QMAPS_VERSION')) {
            $classes[] = sanitize_html_class('quickmaps-' . str_replace('.', '', QMAPS_VERSION));
        }

        return $classes;
    }
}
