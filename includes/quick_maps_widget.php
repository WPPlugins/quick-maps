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

if (!defined('ABSPATH')) {
    exit;
}

class Quick_Maps_Widget extends WP_Widget
{
    private Quick_Maps $quickmaps_class;

    public function __construct()
    {
        $widget_ops = array(
            'classname' => 'quick_maps_widget',
            'description' => 'Quickly integrate google maps to your page',
        );
        parent::__construct('quick_maps_widget', 'Quick Maps', $widget_ops);

        $this->quickmaps_class = new Quick_Maps();
    }

    public function widget($args, $instance): void
    {

        if (isset($instance['address']) && !empty($instance['address'])) {
            $address = $instance['address'];
        } else {
            $address = apply_filters('quickmaps_default_address', $this->quickmaps_class::getDefaultPlace());
        }

        $height = $this->validateDimension(
            $instance['height'] ?? '',
            apply_filters('quickmaps_default_height', $this->quickmaps_class::getDefaultHeight())
        );

        $width = $this->validateDimension(
            $instance['width'] ?? '',
            apply_filters('quickmaps_default_width', $this->quickmaps_class::getDefaultWidth())
        );

        $sanitized_address = sanitize_text_field($address);
        $encoded_query = rawurlencode($sanitized_address);
        $map_url = esc_url("https://www.google.com/maps?q={$encoded_query}&output=embed");

        echo sprintf(
            '<iframe src="%1$s" width="%2$s" height="%3$s" style="border:0;" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade" data-quickmaps="%4$s" class="quickmaps" title="%5$s"></iframe>',
			esc_url( $map_url ),
            esc_attr($width),
            esc_attr($height),
            esc_attr(QMAPS_VERSION),
            /* translators: %s: map location */
            esc_attr(sprintf(__('Map of %s', 'quick-maps'), $sanitized_address))
        );
    }

    private function validateDimension(string $value, string $default): string
    {
        if (empty($value)) {
            return $default;
        }

        if (is_numeric($value)) {
            return absint($value) . 'px';
        }

        if (preg_match('/^(\d+)(px|%|em|rem|vh|vw)$/i', $value, $matches)) {
            return absint($matches[1]) . strtolower($matches[2]);
        }

        return $default;
    }

    public function form($instance): void
    {
        $default_height = $this->quickmaps_class::getDefaultHeight();
        $default_width = $this->quickmaps_class::getDefaultWidth();
        $default_address = $this->quickmaps_class::getDefaultPlace();

        $height = !empty($instance['height']) ? $instance['height'] : $default_height;
        $width = !empty($instance['width']) ? $instance['width'] : $default_width;
        $address = !empty($instance['address']) ? $instance['address'] : $default_address;
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('address')); ?>">
                <?php esc_html_e('Address:', 'quick-maps'); ?>
            </label>
            <input
                class="widefat"
                id="<?php echo esc_attr($this->get_field_id('address')); ?>"
                name="<?php echo esc_attr($this->get_field_name('address')); ?>"
                type="text"
                value="<?php echo esc_attr($address); ?>"
                placeholder="<?php esc_attr_e('e.g., Orlando, Florida', 'quick-maps'); ?>">
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('height')); ?>">
                <?php esc_html_e('Height:', 'quick-maps'); ?>
            </label>
            <input
                class="widefat"
                id="<?php echo esc_attr($this->get_field_id('height')); ?>"
                name="<?php echo esc_attr($this->get_field_name('height')); ?>"
                type="text"
                value="<?php echo esc_attr($height); ?>"
                placeholder="<?php esc_attr_e('e.g., 300px or 50%', 'quick-maps'); ?>">
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('width')); ?>">
                <?php esc_html_e('Width:', 'quick-maps'); ?>
            </label>
            <input
                class="widefat"
                id="<?php echo esc_attr($this->get_field_id('width')); ?>"
                name="<?php echo esc_attr($this->get_field_name('width')); ?>"
                type="text"
                value="<?php echo esc_attr($width); ?>"
                placeholder="<?php esc_attr_e('e.g., 500px or 100%', 'quick-maps'); ?>">
        </p>
        <?php
    }

    public function update($new_instance, $old_instance): array
    {
        $instance = [];

        // Sanitize and validate height
        if (!empty($new_instance['height'])) {
            $height = sanitize_text_field($new_instance['height']);
            if (preg_match('/^(\d+)(px|%|em|rem|vh|vw)?$/i', $height)) {
                $instance['height'] = $height;
            }
        }

        // Sanitize and validate width
        if (!empty($new_instance['width'])) {
            $width = sanitize_text_field($new_instance['width']);
            if (preg_match('/^(\d+)(px|%|em|rem|vh|vw)?$/i', $width)) {
                $instance['width'] = $width;
            }
        }

        // Sanitize address
        if (!empty($new_instance['address'])) {
            $instance['address'] = sanitize_text_field($new_instance['address']);
        }

        return $instance;
    }
}
