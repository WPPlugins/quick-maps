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
 */

defined('ABSPATH') || exit;

class Quick_Maps
{
    private string $shortcode_tag   = 'quick-maps';

    public static string $default_width   = '100%';

    public static string $default_height  = '300px';

    public static string $default_content = 'Orlando International Airport, Jeff Fuqua Boulevard, Orlando, FL';

    public function __construct()
    {
        add_action('init', array( $this, 'init' ));
        add_action('widgets_init', function () {
            register_widget('Quick_Maps_Widget');
        });
    }

    public function init(): void
    {
        add_shortcode($this->getQuickShortcodeTag(), [$this, 'quickShortcode']);
    }

    private function getQuickShortcodeTag(): string
    {
        /** @var string */
        return apply_filters('quickmaps_shortcode_tag', $this->shortcode_tag);
    }

    public function quickShortcode(array $args, ?string $content = null): string
    {
        $atts = shortcode_atts(
            array(
                // Native, keyless attributes handled here in free core.
                'width'   => '',
                'height'  => '',
                'zoom'    => '',
                'type'    => '',
                'lang'    => '',
                'from'    => '',
                'to'      => '',
                // Premium styling attributes: parsed here so the shortcode is
                // stable, but only acted on by a premium add-on via the
                // `quickmaps_render` filter. Free core leaves them inert.
                'scheme'  => '',
                'radius'  => '',
                'shadow'  => '',
                'lazy'    => '',
                'marker'  => '',
                'caption' => '',
                'cta'     => '',
                'class'   => '',
            ),
            is_array($args) ? $args : array(),
            $this->shortcode_tag
        );

        $w = $this->validateDimension(
            $atts['width'],
            apply_filters('quickmaps_default_width', self::getDefaultWidth())
        );

        $h = $this->validateDimension(
            $atts['height'],
            apply_filters('quickmaps_default_height', self::getDefaultHeight())
        );

        if (is_null($content) || '' === trim((string) $content)) {
            $content = apply_filters('quickmaps_default_content', self::getDefaultPlace());
        }

        $place   = sanitize_text_field($content);
        $map_url = $this->buildMapUrl($place, $atts);

        // A "click"/"scroll" facade (premium) manages its own load; native path keeps native lazy-loading.
        $loading = ('eager' === $atts['lazy']) ? 'eager' : 'lazy';

        $iframe = sprintf(
            '<iframe src="%1$s" width="%2$s" height="%3$s" style="border:0;" loading="%6$s" allowfullscreen referrerpolicy="no-referrer-when-downgrade" data-quickmaps="%4$s" class="quickmaps" title="%5$s"></iframe>',
            $map_url,
            esc_attr($w),
            esc_attr($h),
            esc_attr(QMAPS_VERSION),
            /* translators: %s: map location */
            esc_attr(sprintf(__('Map of %s', 'quick-maps'), $place)),
            esc_attr($loading)
        );

        /**
         * Premium extension seam. Free core returns the iframe unchanged; the
         * premium add-on hooks this to wrap it (color schemes, click/scroll
         * facades, chrome, overlay markers, caption/CTA) based on $atts.
         *
         * @param string $iframe  Rendered iframe HTML.
         * @param array  $atts    Full parsed shortcode attributes.
         * @param string $place   Sanitized place / query string.
         * @param string $map_url Final keyless embed URL.
         */
        return (string) apply_filters('quickmaps_render', $iframe, $atts, $place, $map_url);
    }

    /**
     * Build the keyless Google Maps embed URL from the shortcode attributes.
     *
     * All parameters below are honored by Google's classic `output=embed`
     * iframe with no API key (verified against live embeds): `z` (zoom),
     * `t` (map type m/k/h/p), `hl` (language), and `saddr`/`daddr` (directions).
     *
     * @param string $place Sanitized place name / address / coordinates.
     * @param array  $atts  Parsed shortcode attributes.
     */
    private function buildMapUrl(string $place, array $atts): string
    {
        $to = sanitize_text_field((string) $atts['to']);

        if ('' !== $to) {
            // Directions mode: route from `from` (defaults to the shortcode body) to `to`.
            $from   = '' !== trim((string) $atts['from'])
                ? sanitize_text_field((string) $atts['from'])
                : $place;
            $params = array(
                'saddr'  => $from,
                'daddr'  => $to,
                'output' => 'embed',
            );
        } else {
            $params = array(
                'q'      => $place,
                'output' => 'embed',
            );
        }

        // Zoom: clamp to Google's valid 0..21 range.
        if (is_numeric($atts['zoom'])) {
            $params['z'] = max(0, min(21, absint($atts['zoom'])));
        }

        // Map type: friendly name -> Google's single-letter `t` code. Roadmap is the default (omit).
        $type_map = array(
            'satellite' => 'k',
            'hybrid'    => 'h',
            'terrain'   => 'p',
        );
        $type = strtolower(trim((string) $atts['type']));
        if (isset($type_map[$type])) {
            $params['t'] = $type_map[$type];
        }

        // Language: ISO 639-1, optionally with a region subtag (e.g. es, pt-BR).
        if (preg_match('/^[a-z]{2}(-[a-z]{2})?$/i', (string) $atts['lang'])) {
            $params['hl'] = (string) $atts['lang'];
        }

        /**
         * Filter the raw embed query parameters before the URL is assembled,
         * so add-ons can inject additional keyless params.
         *
         * @param array  $params Query parameters (values are raw, not yet encoded).
         * @param string $place  Sanitized place / query string.
         * @param array  $atts   Full parsed shortcode attributes.
         */
        $params = (array) apply_filters('quickmaps_url_params', $params, $place, $atts);

        // PHP_QUERY_RFC3986 => rawurlencode (spaces as %20), which Google expects.
        $url = 'https://www.google.com/maps?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return esc_url($url);
    }

    private function validateDimension(string $value, string $default): string
    {
        if (empty($value)) {
            return $default;
        }

        if (is_numeric($value)) {
            return absint($value) . 'px';
        }

        // Check if valid dimension with unit (px, %, em, rem, vh, vw)
        if (preg_match('/^(\d+)(px|%|em|rem|vh|vw)$/i', $value, $matches)) {
            return absint($matches[1]) . strtolower($matches[2]);
        }

        return $default;
    }

    public static function getDefaultHeight(): string
    {
        $default_height = self::$default_height;
        return $default_height;
    }

    public static function getDefaultWidth(): string
    {
        $default_width = self::$default_width;
        return $default_width;
    }

    public static function getDefaultPlace(): string
    {
        $default_place = self::$default_content;
        return $default_place;
    }
}