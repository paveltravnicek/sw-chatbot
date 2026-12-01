<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nastavení chatbota (jedna volba swc_nastaveni).
 *
 * Co se tu nastaví, posílá plugin s každým dotazem Agentovi (oslovení, tón, pokyny,
 * předvolba formuláře) – Agent z toho skládá prompt. Délky jsou omezené tady i v Agentovi.
 */
class SWC_Nastaveni {

	const OPTION        = 'swc_nastaveni';
	const MAX_INSTRUKCE = 1000;

	/** Tóny k výběru: klíč => [popisek, text pro prompt]. */
	public static function tony() {
		return array(
			'vecny'     => array( 'Věcný a vlídný', 'věcný, vysvětlující a vlídný, ale ne přehnaně přátelský' ),
			'pratelsky' => array( 'Přátelský a uvolněný', 'přátelský, uvolněný a pozitivní, ale pořád věcný' ),
			'formalni'  => array( 'Formální', 'formální, zdvořilý a profesionální' ),
			'strucny'   => array( 'Co nejstručnější', 'co nejstručnější – jen to podstatné, bez zdvořilostních frází' ),
		);
	}

	/** Předvolby formuláře: klíč => [název, popis]. Klíče zná Agent. */
	public static function formulare() {
		return array(
			'zjistit'  => array( 'Pokusit se vyřešit dotaz sám', 'Bot se snaží poradit sám. Formulář nabídne, jen když odpověď neví nebo si o něj návštěvník řekne.' ),
			'vyvazena' => array( 'Vyvážená komunikace', 'Ikona obálky je vždy v hlavičce chatu. Bot e-mail nabídne po dvou odpovědích, se kterými nepomohl, a u individuálních dotazů.' ),
			'aktivne'  => array( 'Aktivně nabízet e-mail', 'Formulář je vidět hned a bot ho nabízí u každého dotazu na cenu, termín nebo řešení na míru.' ),
		);
	}

	public static function vychozi() {
		return array(
			'zapnuto'     => 0,
			'osloveni'    => 'vykani',
			'vystupovani' => 'my',
			'ton'         => 'vecny',
			'instrukce'   => '',
			'formular'    => 'vyvazena',
			'email'       => '',   // bez výchozí hodnoty: e-mail správce WP bývá náš, ne klientův
			'potvrzeni'   => 0,
			'smazat_data' => 0,
		);
	}

	public static function get() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::vychozi() );
	}

	public static function sanitize( array $in ) {
		$v = self::vychozi();
		$out = array(
			'zapnuto'     => empty( $in['zapnuto'] ) ? 0 : 1,
			'osloveni'    => ( isset( $in['osloveni'] ) && 'tykani' === $in['osloveni'] ) ? 'tykani' : 'vykani',
			'vystupovani' => ( isset( $in['vystupovani'] ) && 'ja' === $in['vystupovani'] ) ? 'ja' : 'my',
			'ton'         => ( isset( $in['ton'] ) && isset( self::tony()[ $in['ton'] ] ) ) ? $in['ton'] : $v['ton'],
			'instrukce'   => isset( $in['instrukce'] ) ? mb_substr( sanitize_textarea_field( (string) $in['instrukce'] ), 0, self::MAX_INSTRUKCE ) : '',
			'formular'    => ( isset( $in['formular'] ) && isset( self::formulare()[ $in['formular'] ] ) ) ? $in['formular'] : $v['formular'],
			'email'       => isset( $in['email'] ) ? sanitize_email( (string) $in['email'] ) : '',
			'potvrzeni'   => empty( $in['potvrzeni'] ) ? 0 : 1,
			'smazat_data' => empty( $in['smazat_data'] ) ? 0 : 1,
		);
		if ( '' !== $out['email'] && ! is_email( $out['email'] ) ) {
			$out['email'] = '';
		}
		return $out;
	}

	/** Uloží jen e-mail (z karty zkušebního období) – zbytek nastavení zůstane. */
	public static function uloz_email( $email ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return false;
		}
		$s = self::get();
		$s['email'] = $email;
		self::save( $s );
		return true;
	}

	/** Je vyplněný e-mail pro zprávy z formuláře a upozornění? Bez něj se widget nezobrazí. */
	public static function ma_email() {
		return is_email( self::get()['email'] ) ? true : false;
	}

	public static function save( array $s ) {
		update_option( self::OPTION, $s, false );
	}

	/** Část dotazu pro Agenta (sekce „nastaveni“ v kchat/v1/chat). */
	public static function pro_agenta() {
		$s = self::get();
		$t = self::tony();
		return array(
			'osloveni'    => $s['osloveni'],
			'vystupovani' => $s['vystupovani'],
			'ton'        => isset( $t[ $s['ton'] ] ) ? $t[ $s['ton'] ][1] : '',
			'instrukce'  => $s['instrukce'],
			'formular'   => $s['formular'],
			'nazev_webu' => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}
}

/** Údaje o zkušebním období pro text v administraci (skutečné hodnoty určuje Agent). */
class SWC_Nastaveni_Zkousky {
	public static function get() {
		return array( 'dni' => 14, 'zprav' => 50 );
	}
}
