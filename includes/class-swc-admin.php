<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Administrace: vlastní položka v menu hned pod Stránkami, vzhled podle SW Design System
 * (hero s verzí, pill licence, karty s radiusem 18 px, přepínače) a záložky jako u Smart
 * Sale Window. Fonty ani základní styly WordPressu se nepřepisují.
 */
class SWC_Admin {

	const SLUG = 'sw-chatbot';

	private static $instance = null;
	private $hook = '';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_swc_ulozit', array( $this, 'handle_ulozit' ) );
		add_action( 'admin_post_swc_klic', array( $this, 'handle_klic' ) );
		add_action( 'admin_post_swc_overit', array( $this, 'handle_overit' ) );
		add_action( 'admin_post_swc_zkouska', array( $this, 'handle_zkouska' ) );
	}

	public static function zalozky() {
		return array(
			'nastaveni'  => 'Nastavení',
			'vzhled'     => 'Vzhled a texty',
			'znalosti'   => 'Znalosti',
			'konverzace' => 'Konverzace',
			'vyuziti'    => 'Licence a využití',
		);
	}

	public function menu() {
		$this->hook = add_menu_page( 'Chatbot', 'Chatbot', 'manage_options', self::SLUG, array( $this, 'render' ), 'dashicons-format-chat', 21 );
	}

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'swc-admin', SWC_URL . 'assets/admin.css', array(), SWC_VERSION );
		wp_enqueue_script( 'swc-admin', SWC_URL . 'assets/admin.js', array(), SWC_VERSION, true );
	}

	private static function odkaz( $tab, array $navic = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $navic ), admin_url( 'admin.php' ) );
	}

	private static function zpet( $tab, $zprava, $druh = 'ok' ) {
		wp_safe_redirect( self::odkaz( $tab, array( 'swc_msg' => rawurlencode( $zprava ), 'swc_druh' => $druh ) ) );
		exit;
	}

	private static function opravneni( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Nedostatečná oprávnění.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce, 'swc_nonce' );
	}

	/* ---------- Akce ---------- */

	public function handle_ulozit() {
		self::opravneni( 'swc_ulozit' );
		if ( ! SWC_Licence::je_platna() ) {
			self::zpet( 'nastaveni', 'Bez platné licence je nastavení jen pro čtení.', 'warn' );
		}
		$in = isset( $_POST['swc'] ) && is_array( $_POST['swc'] ) ? wp_unslash( $_POST['swc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitizuje SWC_Nastaveni::sanitize()
		$stare = SWC_Nastaveni::get();
		$nove = SWC_Nastaveni::sanitize( $in );
		// Bot se nezapne, dokud není z čeho odpovídat (znalostní báze přibude v další verzi).
		$bez_znalosti = $nove['zapnuto'] && (int) apply_filters( 'swc_pocet_znalosti', 0 ) < 1;
		if ( $bez_znalosti ) {
			$nove['zapnuto'] = 0;
		}
		SWC_Nastaveni::save( $nove );
		// Změněný e-mail pro upozornění hned předáme Agentovi.
		if ( $nove['email'] !== $stare['email'] ) {
			SWC_Licence::instance()->checkin();
		}
		if ( $bez_znalosti ) {
			self::zpet( 'nastaveni', 'Nastavení uloženo, ale chatbot zůstává vypnutý – nejdřív přidejte něco do Znalostí.', 'warn' );
		}
		self::zpet( 'nastaveni', 'Nastavení uloženo.' );
	}

	public function handle_klic() {
		self::opravneni( 'swc_klic' );
		$klic = isset( $_POST['klic'] ) ? sanitize_text_field( wp_unslash( $_POST['klic'] ) ) : '';
		$s = SWC_Licence::nastav_klic( $klic );
		if ( '' === $s['klic'] ) {
			self::zpet( 'vyuziti', 'Licenční klíč odebrán.' );
		}
		if ( SWC_Licence::je_platna() ) {
			self::zpet( 'vyuziti', 'Licence ověřena.' );
		}
		self::zpet( 'vyuziti', SWC_Licence::popis() ?: 'Licenci se nepodařilo ověřit.', 'warn' );
	}

	public function handle_overit() {
		self::opravneni( 'swc_overit' );
		SWC_Licence::instance()->checkin();
		$p = SWC_Licence::popis();
		self::zpet( 'vyuziti', SWC_Licence::je_platna() ? 'Stav licence obnoven.' : ( $p ?: 'Licence není platná.' ), SWC_Licence::je_platna() ? 'ok' : 'warn' );
	}

	public function handle_zkouska() {
		self::opravneni( 'swc_zkouska' );
		$r = SWC_Licence::spustit_zkousku();
		if ( ! empty( $r['ok'] ) ) {
			self::zpet( 'vyuziti', 'Zkušební období je spuštěné. Teď vyberte ve Znalostech, z čeho má chatbot odpovídat.' );
		}
		self::zpet( 'vyuziti', isset( $r['message'] ) && '' !== $r['message'] ? $r['message'] : 'Zkušební období se nepodařilo spustit.', 'warn' );
	}

	/* ---------- Stránka ---------- */

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'nastaveni'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( self::zalozky()[ $tab ] ) ) {
			$tab = 'nastaveni';
		}
		$msg  = isset( $_GET['swc_msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['swc_msg'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$druh = ( isset( $_GET['swc_druh'] ) && 'warn' === $_GET['swc_druh'] ) ? 'warn' : 'ok'; // phpcs:ignore WordPress.Security.NonceVerification
		list( $pill, $pill_mod ) = SWC_Licence::pill();
		$platna = SWC_Licence::je_platna();
		?>
		<div class="wrap swc-wrap" id="swc-wrap">
			<div class="swc-hero">
				<div class="swc-hero-deco" aria-hidden="true"></div>
				<div class="swc-hero-main">
					<span class="swc-badge">Smart Websites</span>
					<h1 class="swc-hero-title">Chatbot</h1>
					<p class="swc-hero-sub">AI asistent pro návštěvníky webu. Odpovídá jen z obsahu, který mu tady vyberete, a když odpověď nezná, nabídne kontaktní formulář.</p>
					<span class="swc-pill swc-pill--<?php echo esc_attr( $pill_mod ); ?>"><?php echo esc_html( $pill ); ?></span>
				</div>
				<div class="swc-hero-version">
					<span class="swc-hero-version-num"><?php echo esc_html( SWC_VERSION ); ?></span>
					<span class="swc-hero-version-label">Verze pluginu</span>
				</div>
			</div>

			<div class="swc-inner">
				<div class="swc-page-notices"><hr class="wp-header-end"></div>

				<nav class="swc-tabs" aria-label="Sekce pluginu">
					<?php foreach ( self::zalozky() as $k => $l ) : ?>
						<a class="swc-tab<?php echo $k === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::odkaz( $k ) ); ?>"<?php echo $k === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $l ); ?></a>
					<?php endforeach; ?>
				</nav>

				<?php if ( '' !== $msg ) : ?>
					<div class="swc-inline-notice swc-inline-notice--<?php echo esc_attr( $druh ); ?>" role="status"><?php echo esc_html( $msg ); ?></div>
				<?php endif; ?>

				<?php if ( ! $platna && 'vyuziti' !== $tab ) : ?>
					<div class="swc-inline-notice swc-inline-notice--warn">
						<?php echo esc_html( SWC_Licence::popis() ?: 'Licence není platná.' ); ?>
						<a href="<?php echo esc_url( self::odkaz( 'vyuziti' ) ); ?>">Licence a využití</a>
					</div>
				<?php endif; ?>

				<?php
				if ( 'nastaveni' === $tab ) {
					$this->tab_nastaveni( $platna );
				} elseif ( 'vyuziti' === $tab ) {
					$this->tab_vyuziti();
				} else {
					$this->tab_pripravujeme( $tab );
				}
				?>
			</div>
		</div>
		<?php
	}

	private function tab_nastaveni( $platna ) {
		$s = SWC_Nastaveni::get();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="swc_ulozit">
			<?php wp_nonce_field( 'swc_ulozit', 'swc_nonce' ); ?>
			<fieldset class="swc-fieldset"<?php disabled( ! $platna ); ?>>

			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Chatbot na webu</h2>
						<p class="swc-card-sub">Vypnutý chatbot návštěvníkům zobrazuje jen kontaktní formulář.</p>
					</div>
				</div>
				<label class="swc-switch-row">
					<span class="swc-switch"><input type="checkbox" name="swc[zapnuto]" value="1" <?php checked( $s['zapnuto'] ); ?>><span class="swc-slider" aria-hidden="true"></span></span>
					<span>Odpovídat návštěvníkům pomocí AI</span>
				</label>
				<p class="description">Lze zapnout pouze když ve Znalostech bude zadána aspoň jedna položka.</p>
			</div>

			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Komunikace</h2>
						<p class="swc-card-sub">Jak bot s návštěvníky mluví.</p>
					</div>
				</div>
				<div class="swc-grid">
					<div class="swc-field">
						<span class="swc-label" id="swc-osl">Oslovení</span>
						<div class="swc-radios" role="radiogroup" aria-labelledby="swc-osl">
							<label><input type="radio" name="swc[osloveni]" value="vykani" <?php checked( $s['osloveni'], 'vykani' ); ?>> Vykání</label>
							<label><input type="radio" name="swc[osloveni]" value="tykani" <?php checked( $s['osloveni'], 'tykani' ); ?>> Tykání</label>
						</div>
					</div>
					<div class="swc-field">
						<label class="swc-label" for="swc-ton">Tón</label>
						<select id="swc-ton" name="swc[ton]" class="swc-input">
							<?php foreach ( SWC_Nastaveni::tony() as $k => $t ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['ton'], $k ); ?>><?php echo esc_html( $t[0] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
				<div class="swc-field">
					<label class="swc-label" for="swc-instr">Pokyny pro komunikaci</label>
					<textarea id="swc-instr" name="swc[instrukce]" class="swc-input swc-textarea" rows="4" maxlength="<?php echo (int) SWC_Nastaveni::MAX_INSTRUKCE; ?>" data-swc-pocitadlo="swc-instr-n" placeholder="Ceny uváděj vždy bez DPH. Pro objednávky odkazuj na stránku Kontakt."><?php echo esc_textarea( $s['instrukce'] ); ?></textarea>
					<p class="description"><span id="swc-instr-n"><?php echo (int) mb_strlen( $s['instrukce'] ); ?></span> / <?php echo (int) SWC_Nastaveni::MAX_INSTRUKCE; ?> znaků. Pokyny upřesňují chování chatbota, fakta je potřeba uvést do Znalostí.</p>
				</div>
			</div>

			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Kontaktní formulář</h2>
						<p class="swc-card-sub">Kdy má chatbot nabídnout kontaktní formulář.</p>
					</div>
				</div>
				<div class="swc-volby">
					<?php foreach ( SWC_Nastaveni::formulare() as $k => $f ) : ?>
						<label class="swc-volba">
							<input type="radio" name="swc[formular]" value="<?php echo esc_attr( $k ); ?>" <?php checked( $s['formular'], $k ); ?>>
							<span><strong><?php echo esc_html( $f[0] ); ?></strong><span class="swc-volba-popis"><?php echo esc_html( $f[1] ); ?></span></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="swc-field">
					<label class="swc-label" for="swc-email">E-mail pro zprávy z formuláře a upozornění</label>
					<input type="email" id="swc-email" name="swc[email]" class="swc-input" value="<?php echo esc_attr( $s['email'] ); ?>" required>
					<p class="description">Na tuto adresu bude chatbot odesílat zprávy návštěvníků a upozornění.</p>
				</div>
				<label class="swc-switch-row">
					<span class="swc-switch"><input type="checkbox" name="swc[potvrzeni]" value="1" <?php checked( $s['potvrzeni'] ); ?>><span class="swc-slider" aria-hidden="true"></span></span>
					<span>Poslat návštěvníkovi potvrzení, že zpráva dorazila</span>
				</label>
			</div>

			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Odinstalace</h2>
					</div>
				</div>
				<label class="swc-switch-row">
					<span class="swc-switch"><input type="checkbox" name="swc[smazat_data]" value="1" <?php checked( $s['smazat_data'] ); ?>><span class="swc-slider" aria-hidden="true"></span></span>
					<span>Při smazání pluginu smazat i nastavení, znalosti a konverzace</span>
				</label>
				<p class="description">Vypnuté = data zůstanou pro případnou novou instalaci.</p>
			</div>

			</fieldset>
			<?php if ( $platna ) : ?>
				<div class="swc-actions"><button type="submit" class="button button-primary swc-btn">Uložit nastavení</button></div>
			<?php endif; ?>
		</form>
		<?php
	}

	private function tab_vyuziti() {
		$s = SWC_Licence::get();
		$v = $s['vyuziti'];
		$pct = ( ! empty( $v['limit'] ) ) ? min( 100, (int) round( $v['pouzito'] / $v['limit'] * 100 ) ) : 0;
		list( $pill, $pill_mod ) = SWC_Licence::pill();
		$zk = SWC_Nastaveni_Zkousky::get();
		?>
		<?php if ( '' === $s['klic'] ) : ?>
		<div class="swc-card swc-card--zkouska">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Vyzkoušejte chatbota zdarma</h2>
					<p class="swc-card-sub">Zkušební období na <?php echo (int) $zk['dni']; ?> dní s <?php echo (int) $zk['zprav']; ?> zprávami. Nic se neplatí a nic se automaticky neobjednává – když budete chtít pokračovat, ozvěte se nám.</p>
				</div>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="swc_zkouska">
				<?php wp_nonce_field( 'swc_zkouska', 'swc_nonce' ); ?>
				<button type="submit" class="button button-primary swc-btn">Spustit zkušební období</button>
			</form>
			<p class="description">Zkušební období jde pro jeden web spustit jen jednou. Upozornění pošleme na <?php echo esc_html( SWC_Nastaveni::get()['email'] ); ?> (po spuštění ho můžete změnit v Nastavení).</p>
		</div>
		<?php endif; ?>
		<div class="swc-card">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Licence</h2>
					<p class="swc-card-sub">Licence je vázaná na doménu <?php echo esc_html( SWC_Agent::domena() ); ?>.</p>
				</div>
				<span class="swc-pill swc-pill--<?php echo esc_attr( $pill_mod ); ?>"><?php echo esc_html( $pill ); ?></span>
			</div>
			<?php if ( '' !== $s['klic'] ) : ?>
				<div class="swc-licence-grid">
					<div class="swc-licence-item"><span class="swc-licence-label">Balíček</span><span class="swc-licence-value"><?php echo esc_html( $s['balicek'] ?: '—' ); ?></span></div>
					<div class="swc-licence-item"><span class="swc-licence-label">Platnost do</span><span class="swc-licence-value"><?php echo esc_html( $s['platnost_text'] ?: '—' ); ?></span></div>
					<div class="swc-licence-item"><span class="swc-licence-label">Poslední ověření</span><span class="swc-licence-value"><?php echo $s['uspech'] ? esc_html( wp_date( 'j. n. Y H:i', (int) $s['uspech'] ) ) : '—'; ?></span></div>
				</div>
			<?php endif; ?>
			<?php $popis = SWC_Licence::popis(); if ( '' !== $popis ) : ?>
				<p class="swc-licence-note"><?php echo esc_html( $popis ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swc-licence-form">
				<input type="hidden" name="action" value="swc_klic">
				<?php wp_nonce_field( 'swc_klic', 'swc_nonce' ); ?>
				<label class="swc-label" for="swc-klic">Licenční klíč</label>
				<div class="swc-licence-actions">
					<input type="text" id="swc-klic" name="klic" class="swc-input swc-input--klic" value="" placeholder="<?php echo esc_attr( '' !== $s['klic'] ? SWC_Licence::klic_maskovany() : 'SWC-XXXXXX-XXXXXX-XXXXXX' ); ?>" autocomplete="off" spellcheck="false">
					<button type="submit" class="button button-primary swc-btn"><?php echo '' !== $s['klic'] ? 'Změnit klíč' : 'Ověřit a uložit'; ?></button>
				</div>
				<?php if ( '' !== $s['klic'] ) : ?>
					<p class="description">Zadaný klíč se kvůli bezpečnosti nezobrazuje celý. Prázdné pole a „Změnit klíč“ klíč odebere.</p>
				<?php endif; ?>
			</form>
			<?php if ( '' !== $s['klic'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swc-licence-overit">
					<input type="hidden" name="action" value="swc_overit">
					<?php wp_nonce_field( 'swc_overit', 'swc_nonce' ); ?>
					<button type="submit" class="button swc-btn">Ověřit teď</button>
				</form>
			<?php endif; ?>
		</div>

		<div class="swc-card">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Využití zpráv</h2>
					<p class="swc-card-sub">Zpráva = jeden dotaz návštěvníka a odpověď chatbota. Odeslání zprávy z formuláře se do limitu nepočítá.</p>
				</div>
			</div>
			<?php if ( ! empty( $v['limit'] ) ) : ?>
				<p class="swc-vyuziti"><strong><?php echo (int) $v['pouzito']; ?> z <?php echo (int) $v['limit']; ?> zpráv</strong><?php echo $v['obnova_text'] ? ', ' . ( ! empty( $v['zkusebni'] ) ? 'zkušební období do ' : 'obnova ' ) . esc_html( $v['obnova_text'] ) : ''; ?></p>
				<div class="swc-bar<?php echo $pct >= 100 ? ' is-full' : ( $pct >= 80 ? ' is-warn' : '' ); ?>" role="progressbar" aria-valuenow="<?php echo (int) $pct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Využití zpráv"><span style="width:<?php echo (int) $pct; ?>%"></span></div>
				<p class="description">Dnes <?php echo (int) $v['dnes']; ?> z <?php echo (int) $v['denni_limit']; ?> (denní strop, ať jeden den nespotřebuje celý měsíc). Po vyčerpání chatbot nabídne návštěvníkům formulář.</p>
			<?php else : ?>
				<p class="description">Využití se ukáže, jakmile bude licence platná.</p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function tab_pripravujeme( $tab ) {
		$co = array(
			'vzhled'     => 'Barvy, velikost a tvar ikony, umístění a všechny texty chatovacího okna.',
			'znalosti'   => 'Výběr stránek a příspěvků, vlastní položky a opravy odpovědí – z toho bot odpovídá.',
			'konverzace' => 'Historie konverzací za 30 dní, filtr „bez odpovědi“ a oprava odpovědi jedním klikem.',
		);
		?>
		<div class="swc-card swc-blank">
			<h2><?php echo esc_html( self::zalozky()[ $tab ] ); ?></h2>
			<p><?php echo esc_html( isset( $co[ $tab ] ) ? $co[ $tab ] : '' ); ?></p>
			<p class="description">Přibude v další verzi pluginu.</p>
		</div>
		<?php
	}
}
