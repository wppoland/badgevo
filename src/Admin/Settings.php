<?php

declare(strict_types=1);

namespace Trust\Admin;

defined('ABSPATH') || exit;

use Trust\Badges\BadgeLibrary;
use Trust\Contract\HasHooks;
use Trust\Service\Texts;

/**
 * Admin settings page registered under the WooCommerce menu.
 *
 * Stores everything in the `trust_settings` option (array): the master toggle,
 * heading, the selected bundled badges, the single-product toggle and the icon
 * colour. All output is escaped; all input is sanitised on save against the
 * BadgeLibrary allowlist.
 */
final class Settings implements HasHooks
{
    private const OPTION = 'trust_settings';
    private const PAGE   = 'trust-settings';

    private ?ProUpsell $proUpsell = null;

    private function proUpsell(): ProUpsell
    {
        return $this->proUpsell ??= new ProUpsell();
    }

    public function registerHooks(): void
    {
        add_action('admin_menu', [$this, 'addMenuPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_init', [$this, 'addPrivacyPolicyContent']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_filter('plugin_action_links_' . plugin_basename(\Trust\PLUGIN_FILE), [$this, 'addSettingsLink']);
        $this->proUpsell()->registerHooks();
    }

    /**
     * Add a "Settings" link on the Plugins screen row.
     *
     * @param array<int|string, string> $links
     * @return array<int|string, string>
     */
    public function addSettingsLink(array $links): array
    {
        $url = admin_url('admin.php?page=' . self::PAGE);

        $settingsLink = sprintf(
            '<a href="%s">%s</a>',
            esc_url($url),
            esc_html__('Settings', 'badgevo'),
        );

        array_unshift($links, $settingsLink);

        return $links;
    }

    public function addMenuPage(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Trust Badges', 'badgevo'),
            __('Trust Badges', 'badgevo'),
            'manage_woocommerce',
            self::PAGE,
            [$this, 'renderPage'],
        );
    }

    /**
     * Load the settings-page stylesheet only on the Trust screen.
     */
    public function enqueueAssets(string $hookSuffix): void
    {
        if ($hookSuffix !== 'woocommerce_page_' . self::PAGE) {
            return;
        }

        wp_enqueue_style(
            'trust-admin',
            \TRUST_URL . 'assets/css/admin.css',
            [],
            \Trust\VERSION,
        );
    }

    public function registerSettings(): void
    {
        register_setting(
            self::PAGE,
            self::OPTION,
            [
                'type'              => 'array',
                'sanitize_callback' => [$this, 'sanitize'],
            ],
        );

        // The menu uses manage_woocommerce; align the options.php save capability
        // so shop managers (not just manage_options admins) can save.
        add_filter(
            'option_page_capability_' . self::PAGE,
            static fn (): string => 'manage_woocommerce',
        );
    }

    public function renderPage(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }

        $settings = $this->settings();
        $selected = is_array($settings['badges'] ?? null) ? array_map('strval', $settings['badges']) : [];
        ?>
        <div class="wrap trust-admin">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <?php
            // Pages outside the Settings menu never get options-head.php, so the
            // "Settings saved." notice options.php queued has to be printed here.
            settings_errors();
            ?>

            <?php $this->proUpsell()->banner(); ?>

            <div class="trust-admin__intro">
                <span class="trust-admin__intro-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
                        <path d="M12 3 5 6v5c0 4.2 2.9 8.1 7 9 4.1-.9 7-4.8 7-9V6l-7-3Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                        <path d="m9 12 2.2 2.2L15 10" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <div class="trust-admin__intro-text">
                    <h2><?php esc_html_e('Reassure shoppers at the moment they decide to buy', 'badgevo'); ?></h2>
                    <p><?php esc_html_e('Badgevo shows a row of secure-checkout badges with a short heading after the add-to-cart button. Pick the badges, write the heading and choose the colour.', 'badgevo'); ?></p>
                </div>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields(self::PAGE); ?>

                <div class="trust-card">
                    <h2><?php esc_html_e('Display', 'badgevo'); ?></h2>
                    <p class="trust-card__intro"><?php esc_html_e('Badgevo works out of the box: leaving everything at its defaults shows four secure-checkout badges under the add-to-cart button. Adjust below only if you want to change what appears or where.', 'badgevo'); ?></p>
                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row"><?php esc_html_e('Enable trust badges', 'badgevo'); ?></th>
                                <td>
                                    <label for="trust_enabled">
                                        <input type="checkbox" id="trust_enabled" name="<?php echo esc_attr(self::OPTION); ?>[enabled]" value="1" <?php checked((bool) ($settings['enabled'] ?? false), true); ?> />
                                        <?php esc_html_e('Show the trust-badge row on the storefront.', 'badgevo'); ?>
                                    </label>
                                    <p class="description"><?php esc_html_e('When off, no badges and no stylesheet load anywhere, the storefront is completely unaffected.', 'badgevo'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e('Show on product pages', 'badgevo'); ?></th>
                                <td>
                                    <label for="trust_show_on_product">
                                        <input type="checkbox" id="trust_show_on_product" name="<?php echo esc_attr(self::OPTION); ?>[show_on_product]" value="1" <?php checked((bool) ($settings['show_on_product'] ?? false), true); ?> />
                                        <?php esc_html_e('Show the badge row after the add-to-cart button on single product pages.', 'badgevo'); ?>
                                    </label>
                                    <p class="description"><?php esc_html_e('Turn this off to keep the badges out of the product template and place them yourself with the [trust_badges] shortcode, for example inside a footer or a block.', 'badgevo'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e('Show on checkout', 'badgevo'); ?></th>
                                <td>
                                    <label for="trust_show_on_checkout">
                                        <input type="checkbox" id="trust_show_on_checkout" name="<?php echo esc_attr(self::OPTION); ?>[show_on_checkout]" value="1" <?php checked((bool) ($settings['show_on_checkout'] ?? false), true); ?> />
                                        <?php esc_html_e('Show the badge row on checkout, near the Place order button.', 'badgevo'); ?>
                                    </label>
                                    <p class="description"><?php esc_html_e('On the classic checkout it sits under the button. With the Checkout block it sits under the checkout form, below the button.', 'badgevo'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e('Show captions', 'badgevo'); ?></th>
                                <td>
                                    <label for="trust_show_captions">
                                        <input type="checkbox" id="trust_show_captions" name="<?php echo esc_attr(self::OPTION); ?>[show_captions]" value="1" <?php checked((bool) ($settings['show_captions'] ?? false), true); ?> />
                                        <?php esc_html_e('Print a short caption under each badge, such as "Secure checkout".', 'badgevo'); ?>
                                    </label>
                                    <p class="description"><?php esc_html_e('Turn this off for icons only. Screen readers hear the same caption either way.', 'badgevo'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e('Show the heading', 'badgevo'); ?></th>
                                <td>
                                    <label for="trust_show_heading">
                                        <input type="checkbox" id="trust_show_heading" name="<?php echo esc_attr(self::OPTION); ?>[show_heading]" value="1" <?php checked((bool) ($settings['show_heading'] ?? false), true); ?> />
                                        <?php esc_html_e('Print a line of text above the badges.', 'badgevo'); ?>
                                    </label>
                                    <p class="description"><?php esc_html_e('Turn this off to show the icons on their own.', 'badgevo'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="trust_heading"><?php esc_html_e('Heading', 'badgevo'); ?></label>
                                </th>
                                <td>
                                    <?php $headingDefault = Texts::defaults()['heading']; ?>
                                    <input type="text" id="trust_heading" name="<?php echo esc_attr(self::OPTION); ?>[heading]" value="<?php echo esc_attr((string) ($settings['heading'] ?? '')); ?>" placeholder="<?php echo esc_attr($headingDefault); ?>" class="regular-text" />
                                    <p class="description"><?php esc_html_e('Short reassurance shown above the badges. Keep it under a line so it reads at a glance; leave it empty to use the wording shown in the field, translated into your site language.', 'badgevo'); ?></p>
                                    <span class="trust-admin__example">
                                        <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                            <path d="M12 3 5 6v5c0 4.2 2.9 8.1 7 9 4.1-.9 7-4.8 7-9V6l-7-3Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                                            <path d="m9 12 2.2 2.2L15 10" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        <?php
                                        // Preview only. The raw value above is what gets saved, so an
                                        // untouched empty field stays empty in the option.
                                        $headingPreview = trim((string) ($settings['heading'] ?? ''));
                                        echo esc_html($headingPreview !== '' ? $headingPreview : $headingDefault);
                                        ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="trust_icon_color"><?php esc_html_e('Icon colour', 'badgevo'); ?></label>
                                </th>
                                <td>
                                    <input type="color" id="trust_icon_color" name="<?php echo esc_attr(self::OPTION); ?>[icon_color]" value="<?php echo esc_attr($this->colorValue((string) ($settings['icon_color'] ?? '#3c4858'))); ?>" />
                                    <p class="description"><?php esc_html_e('Tints the icons and heading. Pick a shade that stays readable against your product page background, a dark slate or your brand colour usually works best.', 'badgevo'); ?></p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="trust-card">
                    <h2><?php esc_html_e('Badges', 'badgevo'); ?></h2>
                    <p class="trust-card__intro"><?php esc_html_e('Choose which bundled badges to show. They are safe inline graphics, no external requests and no third-party logos.', 'badgevo'); ?></p>

                    <fieldset class="trust-badge-picker">
                        <legend class="screen-reader-text"><?php esc_html_e('Bundled badges', 'badgevo'); ?></legend>
                        <?php foreach (BadgeLibrary::all() as $slug => $badge) : ?>
                            <label class="trust-badge-option" for="<?php echo esc_attr('trust_badge_' . $slug); ?>">
                                <input
                                    type="checkbox"
                                    id="<?php echo esc_attr('trust_badge_' . $slug); ?>"
                                    name="<?php echo esc_attr(self::OPTION); ?>[badges][]"
                                    value="<?php echo esc_attr($slug); ?>"
                                    <?php checked(in_array($slug, $selected, true), true); ?>
                                />
                                <span class="trust-badge-option__icon" aria-hidden="true"><?php $this->printSvg($badge['svg']); ?></span>
                                <span class="trust-badge-option__label"><?php echo esc_html($badge['label']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                </div>

                <?php submit_button(); ?>
            </form>

            <?php
            $this->renderCompanionCard();
            $this->proUpsell()->cards();
            ?>
        </div>
        <?php
    }

    /**
     * Cross-recommendation card for sister plugins (Atesto Social Proof).
     * Strictly scoped to the Badgevo settings screen per WordPress.org Guideline 11.
     */
    private function renderCompanionCard(): void
    {
        $isAtestoActive = defined('\\Proof\\VERSION') || (function_exists('is_plugin_active') && (is_plugin_active('proof/atesto.php') || is_plugin_active('atesto/atesto.php')));

        ?>
        <div class="card" style="max-width: 800px; margin-top: 24px; padding: 18px 22px;">
            <h2 class="title" style="margin-top: 0; font-size: 15px;"><?php echo esc_html__('Complementary integration: Atesto - Social Proof for WooCommerce', 'badgevo'); ?></h2>
            <p style="color: #50575e; line-height: 1.5;">
                <?php echo esc_html__('Pair trust badges with live recent-purchase sales notifications to build authentic urgency and increase shopper checkout conversion rates.', 'badgevo'); ?>
            </p>
            <?php if ($isAtestoActive) : ?>
                <p style="color: #007017; font-weight: 600; margin-bottom: 0;">
                    <span class="dashicons dashicons-yes-alt" style="vertical-align: text-bottom;"></span>
                    <?php echo esc_html__('Atesto is active.', 'badgevo'); ?>
                </p>
            <?php else : ?>
                <p style="margin-bottom: 0;">
                    <a href="<?php echo esc_url(admin_url('plugin-install.php?s=' . rawurlencode('Atesto - Social Proof for WooCommerce') . '&tab=search&type=term')); ?>" class="button button-secondary">
                        <?php echo esc_html__('Explore Atesto Social Proof', 'badgevo'); ?> &rarr;
                    </a>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Echo trusted BadgeLibrary SVG markup, filtered through an SVG-safe
     * allowlist for Plugin Check.
     */
    private function printSvg(string $svg): void
    {
        echo wp_kses(
            $svg,
            [
                'svg'    => ['viewbox' => true, 'fill' => true, 'xmlns' => true, 'focusable' => true, 'aria-hidden' => true, 'role' => true, 'width' => true, 'height' => true],
                'path'   => ['d' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true],
                'rect'   => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linejoin' => true],
                'circle' => ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true],
                'g'      => ['fill' => true, 'stroke' => true],
            ],
        );
    }

    private function colorValue(string $value): string
    {
        $color = sanitize_hex_color($value);

        return is_string($color) && $color !== '' ? $color : '#3c4858';
    }

    /**
     * Sanitise submitted settings before save, preserving defaults for fields
     * not present on the form.
     *
     * @param mixed $raw
     * @return array<string, mixed>
     */
    public function sanitize(mixed $raw): array
    {
        if (! is_array($raw)) {
            $raw = [];
        }

        $defaults = $this->settings();

        // Badges: keep only known slugs, de-duplicated, in submitted order.
        $badges = [];
        if (isset($raw['badges']) && is_array($raw['badges'])) {
            foreach ($raw['badges'] as $slug) {
                $slug = sanitize_key((string) $slug);
                if (BadgeLibrary::has($slug) && ! in_array($slug, $badges, true)) {
                    $badges[] = $slug;
                }
            }
        }

        // An empty heading is stored as empty, never replaced with the packaged
        // English: the storefront resolves it through Texts, so it follows the
        // site language instead of freezing one language into the option.
        $heading = isset($raw['heading']) ? sanitize_text_field((string) $raw['heading']) : '';

        $color = isset($raw['icon_color']) ? sanitize_hex_color((string) $raw['icon_color']) : null;
        if (! is_string($color) || $color === '') {
            $color = (string) ($defaults['icon_color'] ?? '#3c4858');
        }


        $sanitized = array_merge($defaults, [
            'enabled'         => ! empty($raw['enabled']),
            'heading'         => $heading,
            'show_heading'    => ! empty($raw['show_heading']),
            'badges'          => $badges,
            'show_on_product' => ! empty($raw['show_on_product']),
            'show_on_checkout' => ! empty($raw['show_on_checkout']),
            'show_captions'   => ! empty($raw['show_captions']),
            'icon_color'      => $color,
        ]);

        return (array) apply_filters('trust_sanitize_settings', $sanitized, $raw);
    }

    /**
     * Stored settings merged over packaged defaults, RAW.
     *
     * Deliberately no Texts::apply() here: the settings screen must show what is
     * actually stored, so an untouched empty heading is saved back empty and
     * keeps following the site language. Resolving it here would write one
     * language into the option on the next save.
     *
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        $stored = get_option(self::OPTION, []);

        if (! is_array($stored)) {
            $stored = [];
        }

        /** @var array<string, mixed> $defaults */
        $defaults = require \TRUST_DIR . 'config/defaults.php';

        return array_merge($defaults, $stored);
    }

    /**
     * Adds a pointer to the plugin's privacy notice to the Privacy Policy guide.
     */
    public function addPrivacyPolicyContent(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            'Badgevo - Trust Badges for WooCommerce',
            wp_kses_post(wpautop(sprintf(
                /* translators: %s: link to the privacy notice */
                __('What this plugin stores and sends is described at %s.', 'badgevo'),
                '<a href="https://plogins.com/badgevo/privacy/">plogins.com/badgevo/privacy/</a>',
            ))),
        );
    }
}
