<?php

defined( 'ABSPATH' ) or exit;
class BULLETINWP_Language {
    public function __construct() {
        add_action( 'init', array($this, 'load_text_domain') );
        add_action( 'init', array($this, 'register_polylang_plugin_string_translations') );
        add_action( 'init', array($this, 'register_wpml_plugin_string_translations') );
    }

    /**
     * Check if Polylang plugin is activated
     *
     * @since 3.0.0
     *
     * @param void
     * @return bool
     */
    public function maybe_polylang_plugin_is_activated() {
        return function_exists( 'pll_the_languages' );
    }

    /**
     * Check if WPML plugin is activated
     *
     * @since 3.0.0
     *
     * @param void
     * @return bool
     */
    public function maybe_wpml_plugin_is_activated() {
        return is_plugin_active( 'sitepress-multilingual-cms/sitepress.php' );
    }

    /**
     * Get locale
     *
     * @since 3.0.0
     *
     * @param void
     * @return string
     */
    public function get_locale() {
        $locale = get_locale();
        if ( function_exists( 'get_user_locale' ) && is_admin() ) {
            $locale = get_user_locale();
        }
        if ( function_exists( 'get_user_locale' ) && isset( $_GET['_locale'] ) && 'user' === $_GET['_locale'] ) {
            $locale = get_user_locale();
        }
        if ( !empty( $_GET['wp_lang'] ) && !empty( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
            $locale = sanitize_text_field( $_GET['wp_lang'] );
        }
        return $locale;
    }

    /**
     * Load plugin text domain
     *
     * The text domain is the WordPress.org slug, bulletin-announcements, so
     * WordPress.org language packs apply. Bundled translations in /languages
     * win over the packs (see prefer_bundled_translations()); locales without a
     * bundled file use the pack. Loaded on init, as WP 6.7+ requires.
     *
     * @since 3.0.0
     * @since 3.18.0 Text domain bulletin-announcements (was bulletinwp).
     *
     * @param void
     * @return bool
     */
    public function load_text_domain() {
        add_filter(
            'load_textdomain_mofile',
            array($this, 'prefer_bundled_translations'),
            10,
            2
        );
        return load_plugin_textdomain( BULLETINWP_TEXT_DOMAIN, false, dirname( plugin_basename( BULLETINWP__FILE__ ) ) . '/languages' );
    }

    /**
     * Use the bundled translation for a locale when there is one, instead of
     * the WordPress.org language pack (which WordPress tries first and which is
     * less complete). Since WP 6.5 the .l10n.php next to the .mo is used first.
     *
     * @since 3.18.0
     *
     * @param string $mofile Path WordPress is about to load.
     * @param string $domain Text domain.
     * @return string
     */
    public function prefer_bundled_translations( $mofile, $domain ) {
        if ( BULLETINWP_TEXT_DOMAIN !== $domain ) {
            return $mofile;
        }
        $bundled = BULLETINWP_PLUGIN_PATH . 'languages/' . basename( $mofile );
        return ( is_readable( $bundled ) ? $bundled : $mofile );
    }

    /**
     * Register string translations for Polylang plugin
     *
     * @since 3.0.0
     *
     * @param void
     * @return void
     */
    public function register_polylang_plugin_string_translations() {
        if ( $this->maybe_polylang_plugin_is_activated() && function_exists( 'pll_register_string' ) ) {
            $bulletins = BULLETINWP::instance()->sql->get_all_bulletins();
            if ( !empty( $bulletins ) ) {
                foreach ( $bulletins as $bulletin ) {
                    $bulletin_id = $bulletin['id'];
                    $bulletin_title = ( isset( $bulletin['bulletin_title'] ) && !empty( $bulletin['bulletin_title'] ) ? $bulletin['bulletin_title'] : '' );
                    if ( isset( $bulletin['content'] ) && !empty( $bulletin['content'] ) ) {
                        pll_register_string(
                            "{$bulletin_title} ({$bulletin_id}) - Content",
                            $bulletin['content'],
                            'Bulletin',
                            true
                        );
                    }
                    if ( isset( $bulletin['mobile_content'] ) && !empty( $bulletin['mobile_content'] ) ) {
                        pll_register_string(
                            "{$bulletin_title} ({$bulletin_id}) - Mobile Content",
                            $bulletin['mobile_content'],
                            'Bulletin',
                            true
                        );
                    }
                }
            }
        }
    }

    /**
     * Register string translations for WPML plugin
     *
     * @since 3.0.0
     *
     * @param void
     * @return void
     */
    public function register_wpml_plugin_string_translations() {
        if ( $this->maybe_wpml_plugin_is_activated() ) {
            $bulletins = BULLETINWP::instance()->sql->get_all_bulletins();
            if ( !empty( $bulletins ) ) {
                foreach ( $bulletins as $bulletin ) {
                    $bulletin_id = $bulletin['id'];
                    $bulletin_title = ( isset( $bulletin['bulletin_title'] ) && !empty( $bulletin['bulletin_title'] ) ? $bulletin['bulletin_title'] : '' );
                    if ( isset( $bulletin['content'] ) && !empty( $bulletin['content'] ) ) {
                        do_action(
                            'wpml_register_single_string',
                            BULLETINWP_PLUGIN_SLUG,
                            "{$bulletin_title} ({$bulletin_id}) - Content",
                            $bulletin['content']
                        );
                    }
                    if ( isset( $bulletin['mobile_content'] ) && !empty( $bulletin['mobile_content'] ) ) {
                        do_action(
                            'wpml_register_single_string',
                            BULLETINWP_PLUGIN_SLUG,
                            "{$bulletin_title} ({$bulletin_id}) - Mobile Content",
                            $bulletin['mobile_content']
                        );
                    }
                }
            }
        }
    }

}
