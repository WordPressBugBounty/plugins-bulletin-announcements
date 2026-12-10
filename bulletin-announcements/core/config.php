<?php

defined( 'BULLETINWP_PLUGIN_NAME' ) or define( 'BULLETINWP_PLUGIN_NAME', 'Bulletin' );
defined( 'BULLETINWP_PLUGIN_SLUG' ) or define( 'BULLETINWP_PLUGIN_SLUG', 'bulletinwp' );
// Gettext domain = WordPress.org slug, so language packs apply. BULLETINWP_PLUGIN_SLUG stays
// 'bulletinwp': it names the admin pages, options and the WPML string context.
defined( 'BULLETINWP_TEXT_DOMAIN' ) or define( 'BULLETINWP_TEXT_DOMAIN', 'bulletin-announcements' );
defined( 'BULLETINWP_PLUGIN_VERSION' ) or define( 'BULLETINWP_PLUGIN_VERSION', '3.19.3' );
defined( 'BULLETINWP_PLUGIN_PATH' ) or define( 'BULLETINWP_PLUGIN_PATH', plugin_dir_path( BULLETINWP__FILE__ ) );
defined( 'BULLETINWP_PLUGIN_WELCOME_PAGE_TRANSIENT_KEY' ) or define( 'BULLETINWP_PLUGIN_WELCOME_PAGE_TRANSIENT_KEY', '_' . BULLETINWP_PLUGIN_SLUG . '_welcome_screen_activation_redirect' );
