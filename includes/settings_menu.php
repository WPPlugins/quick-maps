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

$settings_menu = new Settings_menu();

class Settings_menu
{
    private const OPTION_GROUP = 'quick_maps_page';
    private const OPTION_NAME = 'quick_maps_options';

    private Quick_Maps $quickmaps_class;

    public function __construct()
    {
        add_action('init', array( $this, 'init' ));
        $this->quickmaps_class = new Quick_Maps();
    }

    public function init(): void
    {
        add_action('admin_menu', [$this, 'adminMenu']);
        add_action('admin_init', [$this, 'settingsPageFields']);
    }

    public function adminMenu(): void
    {
        add_options_page(
            __('Quick Maps Settings', 'quick-maps'),
            __('Quick Maps', 'quick-maps'),
            'manage_options',
            'quick-maps',
            array( $this, 'quickMapsSettingsView' )
        );
    }

    public function quickMapsSettingsView(): void
    {
        // Check user capabilities
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'quick-maps'));
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields(self::OPTION_GROUP);
                do_settings_sections(self::OPTION_GROUP);
                submit_button();
                ?>
            </form>
            <div class="notice notice-info">
                <p>
                    <?php
                    printf(
                        /* translators: %s: Link to Quick Maps Pro */
                        esc_html__('Want more features? Check out %s', 'quick-maps'),
                        '<a href="' . esc_url('https://quickmaps.io') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Quick Maps Pro', 'quick-maps') . '</a>'
                    );
                    ?>
                </p>
            </div>
        </div>
        <?php
    }

    public function settingsPageFields(): void
    {
        register_setting(self::OPTION_GROUP, self::OPTION_NAME, [
            'sanitize_callback' => [$this, 'sanitizeOptions'],
            'default' => []
        ]);

        add_settings_section(
            'quick_maps_settings_div',
            esc_html__('Default Map Settings', 'quick-maps'),
            function () {
                echo '<p>' . esc_html__('Configure default values for your maps.', 'quick-maps') . '</p>';
            },
            self::OPTION_GROUP
        );

        add_settings_field(
            'default_place_field',
            esc_html__('Default Address', 'quick-maps'),
            [$this, 'defaultPlaceFieldHtml'],
            self::OPTION_GROUP,
            'quick_maps_settings_div'
        );

        add_settings_field(
            'default_height_field',
            esc_html__('Default Height', 'quick-maps'),
            [$this, 'defaultHeightFieldHtml'],
            self::OPTION_GROUP,
            'quick_maps_settings_div'
        );

        add_settings_field(
            'default_width_field',
            esc_html__('Default Width', 'quick-maps'),
            [$this, 'defaultWidthFieldHtml'],
            self::OPTION_GROUP,
            'quick_maps_settings_div'
        );

        add_settings_field(
            'default_zoom_field',
            esc_html__('Default Zoom Level', 'quick-maps'),
            [$this, 'defaultZoomFieldHtml'],
            self::OPTION_GROUP,
            'quick_maps_settings_div'
        );
    }

    public function sanitizeOptions(array $input): array
    {
        $output = [];

        if (isset($input['default_place'])) {
            $output['default_place'] = sanitize_text_field($input['default_place']);
        }

        if (isset($input['default_height'])) {
            $output['default_height'] = $this->sanitizeDimension($input['default_height'], '300px');
        }

        if (isset($input['default_width'])) {
            $output['default_width'] = $this->sanitizeDimension($input['default_width'], '100%');
        }

        if (isset($input['default_zoom'])) {
            $output['default_zoom'] = max(0, min(18, absint($input['default_zoom'])));
        }

		$output['signls_enabled'] = ! empty( $input['signls_enabled'] );

        return $output;
    }

    private function sanitizeDimension(string $value, string $default): string
    {
        $value = sanitize_text_field($value);

        if (empty($value)) {
            return $default;
        }

        // Check if valid dimension with unit
        if (preg_match('/^(\d+)(px|%|em|rem|vh|vw)?$/i', $value, $matches)) {
            $number = absint($matches[1]);
            $unit = isset($matches[2]) ? strtolower($matches[2]) : 'px';
            return $number . $unit;
        }

        return $default;
    }

    public function defaultHeightFieldHtml(): void
    {
        $options = get_option(self::OPTION_NAME, []);
        $value = $options['default_height'] ?? $this->quickmaps_class->getDefaultHeight();

        printf(
            '<input type="text" name="%s[default_height]" value="%s" class="regular-text">
            <p class="description">%s</p>',
            esc_attr(self::OPTION_NAME),
            esc_attr($value),
            esc_html__('Enter height with unit (e.g., 300px or 50%)', 'quick-maps')
        );
    }

    public function defaultWidthFieldHtml(): void
    {
        $options = get_option(self::OPTION_NAME, []);
        $value = $options['default_width'] ?? $this->quickmaps_class->getDefaultWidth();

        printf(
            '<input type="text" name="%s[default_width]" value="%s" class="regular-text">
            <p class="description">%s</p>',
            esc_attr(self::OPTION_NAME),
            esc_attr($value),
            esc_html__('Enter width with unit (e.g., 500px or 100%)', 'quick-maps')
        );
    }

    public function defaultPlaceFieldHtml(): void
    {
        $options = get_option(self::OPTION_NAME, []);
        $value = $options['default_place'] ?? $this->quickmaps_class->getDefaultPlace();

        printf(
            '<input type="text" name="%s[default_place]" value="%s" class="regular-text">
            <p class="description">%s</p>',
            esc_attr(self::OPTION_NAME),
            esc_attr($value),
            esc_html__('Default address to show when no address is provided', 'quick-maps')
        );
    }

    public function defaultZoomFieldHtml(): void
    {
        $options = get_option(self::OPTION_NAME, []);
        $current_zoom = $options['default_zoom'] ?? 12;

        printf('<select name="%s[default_zoom]" id="quick_maps_zoom">', esc_attr(self::OPTION_NAME));

        for ($i = 0; $i <= 18; $i++) {
            printf(
                '<option value="%1$d"%2$s>%3$s</option>',
				absint( $i ),
                selected($current_zoom, $i, false),
                sprintf(
                    /* translators: %d: zoom level */
                    esc_html__('Zoom Level %d', 'quick-maps'),
					absint( $i )
                )
            );
        }

        echo '</select>';
        echo '<p class="description">' . esc_html__('Default zoom level for maps (0-18, where 18 is closest)', 'quick-maps') . '</p>';
    }
}
