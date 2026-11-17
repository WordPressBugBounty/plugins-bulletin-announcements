<?php

defined( 'ABSPATH' ) or exit;
class BULLETINWP_Frontend {
    private static $bulletin_html_comment = '<!-- this cool-looking banner is made using bulletin. https://www.rocksolidplugins.com/plugins/bulletin/ -->';

    /**
     * Whether the top bulletins were printed at wp_body_open.
     *
     * @var bool
     */
    private $top_printed = false;

    public function __construct() {
        if ( $this->maybe_load_bulletins() ) {
            add_action( 'wp_enqueue_scripts', array($this, 'enqueue_frontend_assets') );
            // Placement top bulletins: printed at the top of <body> so they render in
            // place with the page (no layout shift). Themes without wp_body_open get
            // the old behaviour from wp_footer, where JS moves them into place.
            add_action( 'wp_body_open', array($this, 'insert_placement_top_bulletins'), 1 );
            add_action( 'wp_footer', array($this, 'insert_placement_top_bulletins_fallback'), 1 );
            // Placement sticky footer bulletins
            add_action( 'wp_footer', array($this, 'insert_placement_sticky_footer_bulletins') );
            // Placement float bottom bulletins
            add_action( 'wp_footer', array($this, 'insert_placement_float_bottom_bulletins') );
            add_filter(
                'safe_style_css',
                function ( $allowed_styles ) {
                    $custom_styles = [
                        'position',
                        'top',
                        'bottom',
                        'left',
                        'right'
                    ];
                    return array_merge( $allowed_styles, $custom_styles );
                },
                10,
                2
            );
        }
    }

    /**
     * Check if need to load bulletins
     *
     * @param void
     *
     * @return bool
     * @since 1.0.0
     *
     */
    private function maybe_load_bulletins() {
        if ( BULLETINWP::instance()->helpers->maybe_in_preview_mode() ) {
            return true;
        }
        return !empty( BULLETINWP::instance()->sql->get_all_active_bulletins_count() );
    }

    /**
     * Enqueue frontend assets
     *
     * @param void
     *
     * @return void
     * @since 1.0.0
     *
     */
    public function enqueue_frontend_assets() {
        $plugin_slug = BULLETINWP_PLUGIN_SLUG;
        wp_enqueue_script( 'jquery' );
        wp_enqueue_style(
            "{$plugin_slug}-frontend-styles",
            plugin_dir_url( BULLETINWP__FILE__ ) . 'frontend/build/free.css',
            array(),
            BULLETINWP_PLUGIN_VERSION
        );
        wp_enqueue_script(
            "{$plugin_slug}-frontend-scripts",
            plugin_dir_url( BULLETINWP__FILE__ ) . 'frontend/build/free.js',
            array('jquery'),
            BULLETINWP_PLUGIN_VERSION,
            true
        );
        wp_localize_script( "{$plugin_slug}-frontend-scripts", 'BULLETINWP', [
            'pluginSlug'          => $plugin_slug,
            'moveAboveHeaderBars' => (bool) apply_filters( 'bulletinwp_move_above_header_bars', false ),
        ] );
    }

    /**
     * Insert bulletins by placement
     *
     * @param void
     *
     * @return void
     * @since 1.0.0
     *
     */
    public function insert_bulletins_by_placement(
        $placement,
        $corner_position = null,
        $use_generator = true,
        $filter = null
    ) {
        $bulletins = [];
        if ( BULLETINWP::instance()->helpers->maybe_in_preview_mode() ) {
            if ( !empty( $bulletin_id = BULLETINWP::instance()->helpers->get_preview_mode_bulletin_id() ) && BULLETINWP::instance()->sql->get_bulletin_data( $bulletin_id, 'placement' ) === $placement ) {
                $bulletin = BULLETINWP::instance()->sql->get_bulletin( $bulletin_id, $corner_position );
                if ( !empty( $bulletin ) ) {
                    $bulletins = [$bulletin];
                }
            }
        } else {
            $bulletins = BULLETINWP::instance()->sql->get_all_active_bulletins_by_placement( $placement, $corner_position );
        }
        if ( $filter ) {
            $bulletins = array_values( array_filter( $bulletins, $filter ) );
        }
        if ( is_customize_preview() && !$filter || !empty( $bulletins ) ) {
            ob_start();
            ?>
        <!-- only use generator for top placements that JS has to move -->
        <?php 
            if ( $placement === 'top' && $use_generator ) {
                ?>
          <div id="<?php 
                echo esc_attr( BULLETINWP_PLUGIN_SLUG );
                ?>-generator" style="display: none;">
            <?php 
                include BULLETINWP_PLUGIN_PATH . 'frontend/views/bulletins.php';
                ?>
          </div>
        <?php 
            } else {
                ?>
          <?php 
                include BULLETINWP_PLUGIN_PATH . 'frontend/views/bulletins.php';
                ?>
        <?php 
            }
            ?>
      <?php 
            $html = ob_get_clean();
            echo wp_kses( self::$bulletin_html_comment, [] );
            echo wp_kses( BULLETINWP::instance()->helpers->get_compressed_html_string( $html ), $this->get_allowed_tags() );
            // Bars rendered in place: drop ones this visitor dismissed before the
            // first paint, instead of showing them and removing them later.
            if ( $placement === 'top' && !$use_generator ) {
                $this->print_dismissed_check( wp_list_pluck( $bulletins, 'id' ) );
            }
        }
    }

    /**
     * Inline script that removes dismissed top bulletins before paint. Uses the
     * same localStorage key and expiry format as the front-end script.
     *
     * @param int[] $ids Bulletin IDs.
     *
     * @return void
     * @since 3.17.0
     */
    private function print_dismissed_check( $ids ) {
        $ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
        if ( !$ids ) {
            return;
        }
        $script = sprintf( '(function(s,ids){try{ids.forEach(function(id){var v=localStorage.getItem(s+"-dismiss-expiry["+id+"]");if(!v)return;var x=(JSON.parse(v)||{}).expires;if(x&&new Date(x)<new Date())return;var e=document.getElementById(s+"-bulletin-item-"+id);if(e)e.parentNode.removeChild(e);});}catch(e){}})(%s,%s);', wp_json_encode( BULLETINWP_PLUGIN_SLUG ), wp_json_encode( $ids ) );
        if ( function_exists( 'wp_print_inline_script_tag' ) ) {
            wp_print_inline_script_tag( $script );
        } else {
            echo '<script>' . $script . '</script>';
            // phpcs:ignore WordPress.Security.EscapeOutput -- built from integers and the plugin slug.
        }
    }

    /**
     * Returns allowed kses tags for echoing bulletins content
     *
     * @param void
     *
     * @return Array
     * @since 3.5.2
     *
     */
    public function get_allowed_tags() {
        $post_allowed_tags = wp_kses_allowed_html( 'post' );
        $data_attribs = [
            'onclick'                    => [],
            'data-show-elements'         => [],
            'data-hide-elements'         => [],
            'data-tab'                   => [],
            'data-checked-label'         => [],
            'data-unchecked-label'       => [],
            'data-hide-show-elements'    => [],
            'data-show-elements'         => [],
            'data-default-color'         => [],
            'data-font-target'           => [],
            'data-end-date-element'      => [],
            'data-button-status'         => [],
            'data-loading-label'         => [],
            'data-default-label'         => [],
            'data-status-action'         => [],
            'data-bulletin-id'           => [],
            'data-header-banner-style'   => [],
            'data-header-banner-scroll'  => [],
            'data-site-has-fixed-header' => [],
            'data-fixed-header-selector' => [],
            'data-id'                    => [],
            'data-cycle-speed'           => [],
            'data-marquee-speed'         => [],
            'data-button-cookie-expiry'  => [],
            'data-cookie-expiry'         => [],
            'data-countdown-expiry'      => [],
            'data-show-countdown'        => [],
            'data-plugin'                => [],
            'data-type'                  => [],
            'data-module-id'             => [],
            'data-plugin-id'             => [],
            'data-slug'                  => [],
            'data-plan-id'               => [],
            'data-plan'                  => [],
            'data-billing-cycle'         => [],
            'data-pricing'               => [],
            'data-install-id'            => [],
            'data-title'                 => [],
            'data-manager-id'            => [],
            'data-require-license'       => [],
            'data-public-url'            => [],
            'data-val'                   => [],
            'data-blog-id'               => [],
            'data-is-disconnected'       => [],
            'data-left'                  => [],
            'data-license-key'           => [],
            'data-license-id'            => [],
            'data-input-type'            => [],
            'data-input-placeholder'     => [],
            'data-panel-id'              => [],
            'data-action-type'           => [],
            'data-placement-location'    => [],
        ];
        $svg_kses = BULLETINWP::instance()->helpers->get_kses_allowed_protocols_for_svg();
        $allowed_tags = [];
        if ( is_array( $post_allowed_tags ) ) {
            $keys = array_keys( $post_allowed_tags );
            foreach ( $keys as $tag ) {
                $attributes = $post_allowed_tags[$tag];
                $new_attributes = [];
                if ( is_array( $attributes ) ) {
                    $attribute_keys = array_keys( $attributes );
                    if ( is_array( $attribute_keys ) ) {
                        foreach ( $attribute_keys as $attribute ) {
                            $new_attributes[$attribute] = [];
                        }
                        $allowed_tags[$tag] = array_merge( $new_attributes, $data_attribs );
                    }
                }
            }
        }
        $allowed_tags['style'] = [];
        $allowed_tags = array_merge( $allowed_tags, $svg_kses );
        return $allowed_tags;
    }

    /**
     * Insert header bulletins
     *
     * @param void
     *
     * @return void
     * @since 1.0.0
     *
     */
    public function insert_placement_top_bulletins() {
        $this->top_printed = true;
        // The Customizer preview expects every top bulletin in the hidden generator.
        if ( is_customize_preview() ) {
            $this->insert_bulletins_by_placement( 'top' );
            return;
        }
        // "Above header" (the default) renders right here; "below header" still
        // needs JS to find the header, so it waits in the hidden generator.
        $this->insert_bulletins_by_placement(
            'top',
            null,
            false,
            function ( $bulletin ) {
                return 'below-header' !== ($bulletin['header_banner_style'] ?? '');
            }
        );
        $this->insert_bulletins_by_placement(
            'top',
            null,
            true,
            function ( $bulletin ) {
                return 'below-header' === ($bulletin['header_banner_style'] ?? '');
            }
        );
    }

    /**
     * Top bulletins for themes that don't call wp_body_open().
     *
     * @return void
     * @since 3.17.0
     */
    public function insert_placement_top_bulletins_fallback() {
        if ( !$this->top_printed ) {
            $this->insert_bulletins_by_placement( 'top' );
        }
    }

    /**
     * Insert footer bulletins
     *
     * @param void
     *
     * @return void
     * @since 1.0.0
     *
     */
    public function insert_placement_sticky_footer_bulletins() {
        $this->insert_bulletins_by_placement( 'sticky-footer' );
    }

    /**
     * Insert footer bulletins
     *
     * @param void
     *
     * @return void
     * @since 1.0.0
     *
     */
    public function insert_placement_float_bottom_bulletins() {
        $this->insert_bulletins_by_placement( 'float-bottom' );
    }

    /**
     * Insert corner top left bulletins
     *
     * @param void
     *
     * @return void
     * @since 1.0.0
     *
     */
    public function insert_placement_corner_top_left_bulletins() {
        $this->insert_bulletins_by_placement( 'corner', 'top-left' );
    }

    /**
     * Insert corner top right bulletins
     *
     * @param void
     *
     * @return void
     * @since 1.0.0
     *
     */
    public function insert_placement_corner_top_right_bulletins() {
        $this->insert_bulletins_by_placement( 'corner', 'top-right' );
    }

    /**
     * Insert corner bottom left bulletins
     *
     * @param void
     *
     * @return void
     * @since 1.0.0
     *
     */
    public function insert_placement_corner_bottom_left_bulletins() {
        $this->insert_bulletins_by_placement( 'corner', 'bottom-left' );
    }

    /**
     * Insert corner bottom right bulletins
     *
     * @param void
     *
     * @return void
     * @since 1.0.0
     *
     */
    public function insert_placement_corner_bottom_right_bulletins() {
        $this->insert_bulletins_by_placement( 'corner', 'bottom-right' );
    }

}
