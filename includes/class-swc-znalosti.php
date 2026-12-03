<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Znalostní báze: z čeho chatbot odpovídá.
 *
 * Všechno je v jedné tabulce {prefix}swc_znalosti (zadání, sekce 7):
 *  - post    … vybrané stránky a příspěvky, rozdělené na kousky po 200–400 slovech podle nadpisů,
 *  - vlastni … vlastní položky (název + obyčejný text, max 3 000 znaků, jeden kousek),
 *  - oprava  … opravy odpovědí (otázka + správná odpověď), při výběru mají vždy přednost.
 *
 * Text stránek je vykreslený výstup obsahu (the_content, u Elementoru jeho výstup) bez menu
 * a patičky šablony. Sloupec `hledat` drží text bez diakritiky a malými písmeny – nad ním je
 * FULLTEXT index, takže „cenu“ najde „ceny“ i „Ceník“ bez ohledu na háčky a čárky.
 *
 * Agentovi se posílají jen vybrané kousky: když se celá báze vejde do limitu vstupu, pošle
 * se celá (bot nic nepřehlédne), jinak nejlepší kousky z fulltextu, opravy vždy.
 */
class SWC_Znalosti {

	const DB_VERZE      = 1;
	const MAX_POLOZKA   = 3000;    // vlastní položka (znaků)
	const MAX_BAZE      = 100000;  // celá báze (znaků)
	const MAX_OTAZKA    = 300;
	const MAX_ODPOVED   = 1500;
	const VSTUP_ZNAKU   = 18000;   // ≈ 6 000 tokenů (stejný rozpočet ořízne i Agent)
	const SLOV_MIN      = 200;
	const SLOV_MAX      = 400;
	const CRON_HOOK     = 'swc_reindex';
	const OPT_VYBER     = 'swc_vybrane';
	const OPT_STAV      = 'swc_index';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'save_post', array( $this, 'on_save_post' ), 20, 2 );
		add_action( 'before_delete_post', array( $this, 'on_delete_post' ) );
		add_action( 'trashed_post', array( $this, 'on_delete_post' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'reindex_zmenene' ) );
		add_filter( 'swc_pocet_znalosti', array( __CLASS__, 'pocet_aktivnich' ) );
	}

	public static function tabulka() {
		global $wpdb;
		return $wpdb->prefix . 'swc_znalosti';
	}

	/* ---------- Instalace ---------- */

	public static function maybe_install() {
		if ( (int) get_option( 'swc_db_verze', 0 ) >= self::DB_VERZE ) {
			return;
		}
		self::install();
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::tabulka();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			typ varchar(10) NOT NULL DEFAULT 'post',
			zdroj_id bigint(20) unsigned NOT NULL DEFAULT 0,
			poradi int(11) NOT NULL DEFAULT 0,
			nazev varchar(255) NOT NULL DEFAULT '',
			url varchar(500) NOT NULL DEFAULT '',
			text mediumtext NOT NULL,
			hledat mediumtext NOT NULL,
			hash char(32) NOT NULL DEFAULT '',
			aktivni tinyint(1) NOT NULL DEFAULT 1,
			upraveno datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY zdroj (typ, zdroj_id),
			FULLTEXT KEY ft_hledat (hledat)
			) {$charset};"
		);
		update_option( 'swc_db_verze', self::DB_VERZE, false );
		self::schedule_cron();
	}

	public static function schedule_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function clear_cron() {
		$ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
		}
	}

	/* ---------- Text pro hledání ---------- */

	/** Malými písmeny a bez diakritiky – stejná úprava pro bázi i pro dotaz. */
	public static function normalizuj( $text ) {
		return mb_strtolower( remove_accents( (string) $text ), 'UTF-8' );
	}

	/**
	 * Dotaz → boolean fulltext: slova bez diakritiky, oříznutá o koncovky a s hvězdičkou
	 * („cenu“ → „cen*“, „hostingu“ → „hostin*“). Krátká slova (pod 3 znaky) MySQL neindexuje.
	 */
	public static function dotaz_fulltext( $dotaz ) {
		$slova = preg_split( '/[^a-z0-9]+/', self::normalizuj( $dotaz ), -1, PREG_SPLIT_NO_EMPTY );
		$out = array();
		foreach ( $slova as $w ) {
			$n = strlen( $w );
			if ( $n < 3 ) {
				continue;
			}
			if ( ctype_digit( $w ) ) {
				$out[ $w ] = $w;
				continue;
			}
			$p = $n <= 4 ? $n - 1 : ( $n <= 7 ? $n - 2 : 6 );
			$p = max( 3, $p );
			$out[ substr( $w, 0, $p ) ] = substr( $w, 0, $p ) . '*';
		}
		return implode( ' ', array_slice( array_values( $out ), 0, 20 ) );
	}

	/* ---------- HTML → text a kousky ---------- */

	/** Vykreslený obsah příspěvku (bez šablony: menu a patička v něm nejsou). */
	public static function obsah_html( WP_Post $post ) {
		// Elementor: jeho vykreslený výstup, post_content u něj nic neříká.
		if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) && class_exists( '\\Elementor\\Plugin' ) ) {
			try {
				$el = \Elementor\Plugin::instance();
				if ( isset( $el->frontend ) && method_exists( $el->frontend, 'get_builder_content_for_display' ) ) {
					$html = (string) $el->frontend->get_builder_content_for_display( $post->ID, true );
					if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
						return $html;
					}
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			}
		}
		// LiveCanvas / Picostrap, Gutenberg i klasický editor: obsah prohnaný the_content (shortcody, bloky).
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		setup_postdata( $post );
		$html = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		wp_reset_postdata();
		return (string) $html;
	}

	/**
	 * HTML → prostý text. Nadpisy zůstanou jako řádky „## …“ (podle nich se dělí na kousky),
	 * vynechá se navigace, hlavička, patička, formuláře, skripty a styly.
	 */
	public static function html_na_text( $html ) {
		$html = (string) $html;
		if ( '' === trim( $html ) ) {
			return '';
		}
		$doc = new DOMDocument();
		$stare = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div id="swc-root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $stare );
		$root = $doc->getElementById( 'swc-root' );
		if ( ! $root ) {
			return trim( wp_strip_all_tags( $html ) );
		}
		$out = '';
		self::projdi( $root, $out );
		$out = html_entity_decode( $out, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$out = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $out );
		$out = preg_replace( "/ *\n */", "\n", $out );
		$out = preg_replace( "/\n{3,}/", "\n\n", $out );
		return trim( $out );
	}

	private static function projdi( DOMNode $uzel, &$out ) {
		static $vynechat = array( 'script', 'style', 'noscript', 'nav', 'header', 'footer', 'form', 'button', 'svg', 'iframe', 'select', 'textarea', 'template', 'aside' );
		static $bloky = array( 'p', 'div', 'section', 'article', 'main', 'ul', 'ol', 'table', 'tr', 'blockquote', 'figure', 'figcaption', 'dl', 'dt', 'dd', 'address', 'pre' );
		foreach ( $uzel->childNodes as $n ) {
			if ( XML_TEXT_NODE === $n->nodeType ) {
				$out .= $n->nodeValue;
				continue;
			}
			if ( XML_ELEMENT_NODE !== $n->nodeType ) {
				continue;
			}
			$tag = strtolower( $n->nodeName );
			if ( in_array( $tag, $vynechat, true ) ) {
				continue;
			}
			// Prvky skryté v kódu (aria-hidden, hidden) nejsou obsah pro návštěvníka.
			if ( $n instanceof DOMElement && ( $n->hasAttribute( 'hidden' ) || 'true' === $n->getAttribute( 'aria-hidden' ) ) ) {
				continue;
			}
			if ( preg_match( '/^h[1-6]$/', $tag ) ) {
				$t = trim( preg_replace( '/\s+/u', ' ', $n->textContent ) );
				if ( '' !== $t ) {
					$out .= "\n\n## " . $t . "\n\n";
				}
				continue;
			}
			if ( 'br' === $tag ) {
				$out .= "\n";
				continue;
			}
			if ( 'li' === $tag ) {
				$out .= "\n- ";
				self::projdi( $n, $out );
				$out .= "\n";
				continue;
			}
			if ( 'td' === $tag || 'th' === $tag ) {
				self::projdi( $n, $out );
				$out .= ' | ';
				continue;
			}
			$blok = in_array( $tag, $bloky, true );
			if ( $blok ) {
				$out .= "\n";
			}
			self::projdi( $n, $out );
			if ( $blok ) {
				$out .= "\n";
			}
		}
	}

	private static function pocet_slov( $text ) {
		return count( preg_split( '/\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY ) );
	}

	/**
	 * Text → kousky po 200–400 slovech. Dělí se podle nadpisů; krátké sekce se spojují,
	 * dlouhé se rozdělí po odstavcích (a když ani to nestačí, po větách).
	 */
	public static function rozdel( $text ) {
		$sekce = array();
		$akt = '';
		foreach ( explode( "\n", $text ) as $radek ) {
			if ( 0 === strpos( $radek, '## ' ) && '' !== trim( $akt ) ) {
				$sekce[] = trim( $akt );
				$akt = '';
			}
			$akt .= $radek . "\n";
		}
		if ( '' !== trim( $akt ) ) {
			$sekce[] = trim( $akt );
		}
		// Dlouhé sekce rozsekat na díly do SLOV_MAX.
		$dily = array();
		foreach ( $sekce as $s ) {
			if ( self::pocet_slov( $s ) <= self::SLOV_MAX ) {
				$dily[] = $s;
				continue;
			}
			$buf = '';
			$kusy = preg_split( "/\n\s*\n/", $s );
			$jemne = array();
			foreach ( $kusy as $k ) {
				if ( self::pocet_slov( $k ) > self::SLOV_MAX ) {
					foreach ( preg_split( '/(?<=[.!?])\s+/u', $k ) as $veta ) {
						$jemne[] = $veta;
					}
				} else {
					$jemne[] = $k;
				}
			}
			foreach ( $jemne as $k ) {
				if ( '' !== $buf && self::pocet_slov( $buf . ' ' . $k ) > self::SLOV_MAX ) {
					$dily[] = trim( $buf );
					$buf = '';
				}
				$buf .= ( '' === $buf ? '' : "\n\n" ) . $k;
			}
			if ( '' !== trim( $buf ) ) {
				$dily[] = trim( $buf );
			}
		}
		// Krátké díly spojit, dokud nemají aspoň SLOV_MIN (a nepřelezou SLOV_MAX).
		$out = array();
		$buf = '';
		foreach ( $dily as $d ) {
			if ( '' === $buf ) {
				$buf = $d;
			} elseif ( self::pocet_slov( $buf ) < self::SLOV_MIN && self::pocet_slov( $buf . ' ' . $d ) <= self::SLOV_MAX ) {
				$buf .= "\n\n" . $d;
			} else {
				$out[] = $buf;
				$buf = $d;
			}
		}
		if ( '' !== $buf ) {
			$out[] = $buf;
		}
		return $out;
	}

	/* ---------- Výběr stránek ---------- */

	public static function typy_obsahu() {
		return (array) apply_filters( 'swc_typy_obsahu', array( 'page' => 'Stránka', 'post' => 'Příspěvek' ) );
	}

	/**
	 * Obsah k výběru seřazený jako ve WordPressu: nejdřív stránky podle stromu (nadřazená,
	 * pod ní podřazené; v rámci úrovně podle „Řazení“ a názvu), pak příspěvky od nejnovějších,
	 * pak další typy. Vrací [[WP_Post, hloubka], …].
	 */
	public static function seznam_obsahu() {
		$out = array();
		foreach ( array_keys( self::typy_obsahu() ) as $typ ) {
			if ( is_post_type_hierarchical( $typ ) ) {
				$vse = get_posts( array( 'post_type' => $typ, 'post_status' => 'publish', 'numberposts' => 1000, 'orderby' => array( 'menu_order' => 'ASC', 'title' => 'ASC' ), 'has_password' => false ) );
				$deti = array();
				$ids = wp_list_pluck( $vse, 'ID' );
				foreach ( $vse as $p ) {
					// Rodič, který není publikovaný (koncept, soukromá), nesmí schovat své děti – ty jdou do kořene.
					$rodic = in_array( (int) $p->post_parent, $ids, true ) ? (int) $p->post_parent : 0;
					$deti[ $rodic ][] = $p;
				}
				$projdi = function ( $rodic, $hloubka ) use ( &$projdi, &$deti, &$out ) {
					if ( empty( $deti[ $rodic ] ) || $hloubka > 20 ) {
						return;
					}
					foreach ( $deti[ $rodic ] as $p ) {
						$out[] = array( $p, $hloubka );
						$projdi( (int) $p->ID, $hloubka + 1 );
					}
				};
				$projdi( 0, 0 );
			} else {
				foreach ( get_posts( array( 'post_type' => $typ, 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'date', 'order' => 'DESC', 'has_password' => false ) ) as $p ) {
					$out[] = array( $p, 0 );
				}
			}
		}
		return $out;
	}

	public static function vybrane() {
		$v = get_option( self::OPT_VYBER, array() );
		return array_values( array_unique( array_map( 'intval', is_array( $v ) ? $v : array() ) ) );
	}

	/** Uloží výběr: nově vybrané zaindexuje, odebrané smaže. Vrací souhrn indexace. */
	public static function uloz_vyber( array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$platne = array();
		foreach ( $ids as $id ) {
			$p = get_post( $id );
			if ( $p && isset( self::typy_obsahu()[ $p->post_type ] ) ) {
				$platne[] = $id;
			}
		}
		$stare = self::vybrane();
		update_option( self::OPT_VYBER, $platne, false );
		foreach ( array_diff( $stare, $platne ) as $id ) {
			self::smaz_zdroj( 'post', $id );
			self::stav_post( $id, null );
		}
		return self::reindex( array_diff( $platne, $stare ), false );
	}

	/** Stav indexace jednotlivých příspěvků: [id => ['kousku'=>n, 'znaku'=>n, 'chyba'=>'']]. */
	public static function stav() {
		$s = get_option( self::OPT_STAV, array() );
		return is_array( $s ) ? $s : array();
	}

	private static function stav_post( $id, $hodnota ) {
		$s = self::stav();
		if ( null === $hodnota ) {
			unset( $s['posty'][ $id ] );
		} else {
			$s['posty'][ $id ] = $hodnota;
		}
		update_option( self::OPT_STAV, $s, false );
	}

	/* ---------- Indexace ---------- */

	/**
	 * Zaindexuje dané příspěvky. $vynutit = i když se obsah nezměnil (tlačítko Přeindexovat).
	 * Příspěvek, který by přelezl limit báze, se nezaindexuje a dostane chybu „nad limit“.
	 */
	public static function reindex( array $ids, $vynutit ) {
		$souhrn = array( 'zmeneno' => 0, 'beze_zmeny' => 0, 'nad_limit' => 0, 'chyba' => 0 );
		foreach ( $ids as $id ) {
			$r = self::index_post( (int) $id, $vynutit );
			$souhrn[ $r ] = isset( $souhrn[ $r ] ) ? $souhrn[ $r ] + 1 : 1;
		}
		$s = self::stav();
		$s['naposledy'] = time();
		update_option( self::OPT_STAV, $s, false );
		return $souhrn;
	}

	/** Celé přeindexování (tlačítko): všechny vybrané, i nezměněné. */
	public static function reindex_vse() {
		return self::reindex( self::vybrane(), true );
	}

	/** Denní cron: jen změněné (podle hashe obsahu). */
	public static function reindex_zmenene() {
		self::reindex( self::vybrane(), false );
	}

	/** @return string zmeneno | beze_zmeny | nad_limit | chyba */
	public static function index_post( $id, $vynutit = false ) {
		global $wpdb;
		$p = get_post( $id );
		if ( ! $p || 'publish' !== $p->post_status || ! empty( $p->post_password ) ) {
			self::smaz_zdroj( 'post', $id );
			self::stav_post( $id, array( 'kousku' => 0, 'znaku' => 0, 'chyba' => 'nepublikováno' ) );
			return 'chyba';
		}
		$text = self::html_na_text( self::obsah_html( $p ) );
		$nadpis = wp_specialchars_decode( get_the_title( $p ), ENT_QUOTES );
		$hash = md5( $nadpis . "\n" . $text );
		$t = self::tabulka();
		$stary = $wpdb->get_var( $wpdb->prepare( "SELECT hash FROM {$t} WHERE typ='post' AND zdroj_id=%d LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $vynutit && $stary === $hash ) {
			return 'beze_zmeny';
		}
		if ( '' === trim( $text ) ) {
			self::smaz_zdroj( 'post', $id );
			self::stav_post( $id, array( 'kousku' => 0, 'znaku' => 0, 'chyba' => 'bez textu' ) );
			return 'chyba';
		}
		$jinde = self::velikost() - (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(CHAR_LENGTH(text)),0) FROM {$t} WHERE typ='post' AND zdroj_id=%d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $jinde + mb_strlen( $text ) > self::MAX_BAZE ) {
			self::smaz_zdroj( 'post', $id );
			self::stav_post( $id, array( 'kousku' => 0, 'znaku' => mb_strlen( $text ), 'chyba' => 'nad limit' ) );
			return 'nad_limit';
		}
		self::smaz_zdroj( 'post', $id );
		$url = (string) get_permalink( $p );
		$kousky = self::rozdel( $text );
		foreach ( $kousky as $i => $k ) {
			$wpdb->insert(
				$t,
				array(
					'typ'      => 'post',
					'zdroj_id' => $id,
					'poradi'   => $i,
					'nazev'    => mb_substr( $nadpis, 0, 255 ),
					'url'      => mb_substr( $url, 0, 500 ),
					'text'     => $k,
					'hledat'   => self::normalizuj( $nadpis . "\n" . $k ),
					'hash'     => $hash,
					'aktivni'  => 1,
					'upraveno' => current_time( 'mysql', true ),
				)
			);
		}
		self::stav_post( $id, array( 'kousku' => count( $kousky ), 'znaku' => mb_strlen( $text ), 'chyba' => '' ) );
		return 'zmeneno';
	}

	public function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( in_array( (int) $post_id, self::vybrane(), true ) ) {
			self::index_post( (int) $post_id, false );
		}
	}

	public function on_delete_post( $post_id ) {
		if ( in_array( (int) $post_id, self::vybrane(), true ) ) {
			self::smaz_zdroj( 'post', (int) $post_id );
			update_option( self::OPT_VYBER, array_values( array_diff( self::vybrane(), array( (int) $post_id ) ) ), false );
			self::stav_post( (int) $post_id, null );
		}
	}

	private static function smaz_zdroj( $typ, $id ) {
		global $wpdb;
		$wpdb->delete( self::tabulka(), array( 'typ' => $typ, 'zdroj_id' => (int) $id ) );
	}

	/* ---------- Vlastní položky a opravy ---------- */

	public static function polozky( $typ ) {
		global $wpdb;
		$t = self::tabulka();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE typ=%s ORDER BY id DESC", $typ ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Uloží vlastní položku nebo opravu. $id = 0 → nová. Vrací [ok, zprava].
	 * U opravy je $nazev otázka a $text správná odpověď.
	 */
	public static function uloz_polozku( $typ, $id, $nazev, $text, $aktivni = 1 ) {
		global $wpdb;
		$typ = 'oprava' === $typ ? 'oprava' : 'vlastni';
		$nazev = trim( sanitize_text_field( $nazev ) );
		$text = trim( sanitize_textarea_field( $text ) );
		$maxN = 'oprava' === $typ ? self::MAX_OTAZKA : 150;
		$maxT = 'oprava' === $typ ? self::MAX_ODPOVED : self::MAX_POLOZKA;
		if ( '' === $nazev || '' === $text ) {
			return array( false, 'oprava' === $typ ? 'Vyplňte otázku i správnou odpověď.' : 'Vyplňte název i text.' );
		}
		if ( mb_strlen( $nazev ) > $maxN || mb_strlen( $text ) > $maxT ) {
			return array( false, 'Text je delší, než je povoleno (' . ( 'oprava' === $typ ? 'otázka ' . $maxN . ', odpověď ' . $maxT : 'název 150, text ' . $maxT ) . ' znaků).' );
		}
		$t = self::tabulka();
		$puvodni = $id ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT CHAR_LENGTH(text) FROM {$t} WHERE id=%d AND typ=%s", $id, $typ ) ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( self::velikost() - $puvodni + mb_strlen( $text ) > self::MAX_BAZE ) {
			return array( false, 'Znalostní báze je plná (' . number_format_i18n( self::MAX_BAZE ) . ' znaků). Odeberte něco, nebo text zkraťte.' );
		}
		$data = array(
			'typ'      => $typ,
			'nazev'    => $nazev,
			'url'      => '',
			'text'     => $text,
			'hledat'   => self::normalizuj( $nazev . "\n" . $text ),
			'hash'     => md5( $nazev . "\n" . $text ),
			'aktivni'  => $aktivni ? 1 : 0,
			'upraveno' => current_time( 'mysql', true ),
		);
		if ( $id ) {
			$wpdb->update( $t, $data, array( 'id' => (int) $id, 'typ' => $typ ) );
		} else {
			$wpdb->insert( $t, $data );
			$id = (int) $wpdb->insert_id;
		}
		return array( true, 'oprava' === $typ ? 'Oprava uložena.' : 'Položka uložena.', (int) $id );
	}

	public static function smaz_polozku( $id ) {
		global $wpdb;
		$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::tabulka() . " WHERE id=%d AND typ IN ('vlastni','oprava')", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		// Smazaná oprava: konverzace, ze které vznikla, už není „Opraveno“ (odkaz by vedl do prázdna a nešla by opravit znovu).
		if ( $n && class_exists( 'SWC_Konverzace' ) ) {
			SWC_Konverzace::zrus_opravu( (int) $id );
		}
	}

	/* ---------- Souhrny ---------- */

	/** Velikost aktivní báze ve znacích. */
	public static function velikost() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COALESCE(SUM(CHAR_LENGTH(text)),0) FROM ' . self::tabulka() . ' WHERE aktivni=1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function pocet_aktivnich( $n = 0 ) {
		global $wpdb;
		if ( (int) get_option( 'swc_db_verze', 0 ) < 1 ) {
			return 0;
		}
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::tabulka() . ' WHERE aktivni=1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function pocty() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT typ, COUNT(DISTINCT CASE WHEN typ=\'post\' THEN zdroj_id ELSE id END) n FROM ' . self::tabulka() . ' WHERE aktivni=1 GROUP BY typ', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out = array( 'post' => 0, 'vlastni' => 0, 'oprava' => 0 );
		foreach ( (array) $rows as $r ) {
			$out[ $r['typ'] ] = (int) $r['n'];
		}
		return $out;
	}

	/* ---------- Výběr úryvků k dotazu ---------- */

	/**
	 * Kousky, které se k dotazu pošlou Agentovi: [['nazev','url','text'], …].
	 * Opravy jdou vždy a první. Když se celá báze vejde do rozpočtu, pošle se celá;
	 * jinak nejlepší kousky z fulltextu, dokud se vejdou.
	 */
	public static function vyber( $dotaz, $rozpocet = self::VSTUP_ZNAKU, $kontext = '' ) {
		global $wpdb;
		$t = self::tabulka();
		$out = array();
		$zbyva = (int) $rozpocet;
		$pridej = function ( $r ) use ( &$out, &$zbyva ) {
			$text = 'oprava' === $r['typ'] ? 'Otázka: ' . $r['nazev'] . "\nSprávná odpověď: " . $r['text'] : $r['text'];
			$nazev = 'oprava' === $r['typ'] ? 'Opravená odpověď (má přednost)' : $r['nazev'];
			$delka = mb_strlen( $text ) + mb_strlen( $nazev ) + 40;
			if ( $delka > $zbyva ) {
				return false;
			}
			$zbyva -= $delka;
			$out[] = array( 'nazev' => $nazev, 'url' => (string) $r['url'], 'text' => $text );
			return true;
		};
		// Hledá se podle dotazu a (u doplňujících dotazů) i podle předchozího dotazu návštěvníka.
		$ft = self::dotaz_fulltext( trim( $dotaz . ' ' . $kontext ) );
		// Opravy mají přednost, ale smějí zabrat nejvýš polovinu rozpočtu – jinak by pár desítek oprav
		// vytlačilo obsah webu úplně. Když se nevejdou všechny, jdou první ty, které se k dotazu hodí.
		$opravy = (array) $wpdb->get_results( "SELECT id, typ, nazev, url, text FROM {$t} WHERE aktivni=1 AND typ='oprava' ORDER BY id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$strop = (int) floor( $rozpocet / 2 );
		$delka_oprav = 0;
		foreach ( $opravy as $r ) {
			$delka_oprav += mb_strlen( $r['text'] ) + mb_strlen( $r['nazev'] ) + 110;
		}
		if ( $delka_oprav > $strop && '' !== $ft ) {
			$hodi = (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE aktivni=1 AND typ='oprava' AND MATCH(hledat) AGAINST (%s IN BOOLEAN MODE) ORDER BY MATCH(hledat) AGAINST (%s IN BOOLEAN MODE) DESC LIMIT 50", $ft, $ft ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$poradi = array_flip( array_map( 'intval', $hodi ) );
			usort(
				$opravy,
				function ( $a, $b ) use ( $poradi ) {
					$pa = isset( $poradi[ (int) $a['id'] ] ) ? $poradi[ (int) $a['id'] ] : 1000000 - (int) $a['id'];
					$pb = isset( $poradi[ (int) $b['id'] ] ) ? $poradi[ (int) $b['id'] ] : 1000000 - (int) $b['id'];
					return $pa <=> $pb;
				}
			);
		}
		foreach ( $opravy as $r ) {
			if ( $delka_oprav > $strop && $rozpocet - $zbyva + mb_strlen( $r['text'] ) + mb_strlen( $r['nazev'] ) + 110 > $strop ) {
				continue;
			}
			$pridej( $r );
		}
		$celkem = (int) $wpdb->get_var( "SELECT COALESCE(SUM(CHAR_LENGTH(text) + CHAR_LENGTH(nazev) + 40),0) FROM {$t} WHERE aktivni=1 AND typ<>'oprava'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $celkem <= $zbyva ) {
			$vse = $wpdb->get_results( "SELECT typ, nazev, url, text FROM {$t} WHERE aktivni=1 AND typ<>'oprava' ORDER BY typ='post', zdroj_id, poradi", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $vse as $r ) {
				$pridej( $r );
			}
			return $out;
		}
		if ( '' === $ft ) {
			return $out;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT typ, nazev, url, text, MATCH(hledat) AGAINST (%s IN BOOLEAN MODE) skore FROM {$t} WHERE aktivni=1 AND typ<>'oprava' AND MATCH(hledat) AGAINST (%s IN BOOLEAN MODE) ORDER BY skore DESC LIMIT 30", $ft, $ft ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $rows as $r ) {
			$pridej( $r );
		}
		return $out;
	}
}
