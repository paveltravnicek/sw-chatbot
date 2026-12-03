<?php
/**
 * Plugin Name:       Chatbot
 * Plugin URI:        https://smart-websites.cz/
 * Description:       Chytrý pomocník pro návštěvníky webu. Odpoví na jejich dotazy podle obsahu webu, a když si neví rady, nabídne kontaktní formulář.
 * Version:           0.8.10
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Smart Websites
 * Author URI:        https://smart-websites.cz/
 * Update URI:        https://github.com/paveltravnicek/sw-chatbot/
 * Text Domain:       sw-chatbot
 * License:           GPL-2.0-or-later
 * SW Plugin:         yes
 * SW Service Type:   active
 * SW License Group:  own
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SWC_VERSION', '0.8.10' );
define( 'SWC_FILE', __FILE__ );
define( 'SWC_DIR', plugin_dir_path( __FILE__ ) );
define( 'SWC_URL', plugin_dir_url( __FILE__ ) );
if ( ! defined( 'SWC_AGENT_URL' ) ) {
	// Jde přepsat ve wp-config.php (testovací Agent) nebo filtrem swc_agent_url.
	define( 'SWC_AGENT_URL', 'https://agent.smart-websites.cz' );
}

require_once SWC_DIR . 'includes/class-swc-nastaveni.php';
require_once SWC_DIR . 'includes/class-swc-agent.php';
require_once SWC_DIR . 'includes/class-swc-licence.php';
require_once SWC_DIR . 'includes/class-swc-znalosti.php';
require_once SWC_DIR . 'includes/class-swc-konverzace.php';
require_once SWC_DIR . 'includes/class-swc-vzhled.php';
require_once SWC_DIR . 'includes/class-swc-frontend.php';
require_once SWC_DIR . 'includes/class-swc-admin.php';

/**
 * Plugin Update Checker (YahnisElsts) – napojení na GitHub.
 * Knihovna se do pluginu vkládá zvlášť (složka /plugin-update-checker/),
 * proto je require guardované file_exists(), aby plugin nespadl bez ní.
 */
$swc_puc = SWC_DIR . 'plugin-update-checker/plugin-update-checker.php';
if ( file_exists( $swc_puc ) ) {
	require_once $swc_puc;
	if ( class_exists( '\\YahnisElsts\\PluginUpdateChecker\\v5\\PucFactory' ) ) {
		$swc_uc = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
			'https://github.com/paveltravnicek/sw-chatbot/',
			SWC_FILE,
			'sw-chatbot'
		);
		if ( method_exists( $swc_uc, 'setBranch' ) ) {
			$swc_uc->setBranch( 'main' );
		}
		if ( method_exists( $swc_uc, 'getVcsApi' ) ) {
			$swc_vcs = $swc_uc->getVcsApi();
			if ( $swc_vcs && method_exists( $swc_vcs, 'enableReleaseAssets' ) ) {
				$swc_vcs->enableReleaseAssets();
			}
		}
	}
}

function swc_init() {
	SWC_Licence::instance();
	SWC_Znalosti::instance();
	SWC_Konverzace::instance();
	SWC_Frontend::instance();
	if ( is_admin() ) {
		SWC_Admin::instance();
	}
}
add_action( 'plugins_loaded', 'swc_init' );

/*
 * Vzhled, texty a e-mail widgetu jsou přímo v HTML stránek (window.SWChatbot), takže po uložení
 * nastavení se musí promazat cache webu, jinak by návštěvníci viděli starou verzi. Stav bota
 * (licence, limit, výpadek) se bere živě přes admin-ajax a cache se netýká.
 * sw_full_purge = sdílené funkce SW (Varnish přes Proxy Cache Purge); swc_promazat_cache = pro jinou cache.
 */
function swc_promazat_cache() {
	do_action( 'sw_full_purge' );
	do_action( 'swc_promazat_cache' );
}
foreach ( array( 'swc_vzhled', 'swc_nastaveni' ) as $swc_opt ) {
	add_action( 'update_option_' . $swc_opt, 'swc_promazat_cache' );
	add_action( 'add_option_' . $swc_opt, 'swc_promazat_cache' );
}

register_activation_hook(
	__FILE__,
	function () {
		SWC_Licence::schedule_cron();
		SWC_Znalosti::install();
		SWC_Konverzace::install();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		SWC_Licence::clear_cron();
		SWC_Znalosti::clear_cron();
		SWC_Konverzace::clear_cron();
	}
);
