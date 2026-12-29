<?php
/**
 * Plugin Name: Tutorial Uncinetto – SEO Italia
 * Description: Complète les données structurées de Rank Math : zone desservie, langue et service client.
 * Version:     1.0.0
 * License:     GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'rank_math/json_ld',
	function ( $data ) {
		if ( empty( $data['publisher'] ) || ! is_array( $data['publisher'] ) ) {
			return $data;
		}
		$data['publisher']['areaServed']    = array(
			'@type' => 'Country',
			'name'  => 'Italia',
		);
		$data['publisher']['knowsLanguage'] = 'it-IT';
		$data['publisher']['contactPoint']  = array(
			'@type'             => 'ContactPoint',
			'contactType'       => 'customer support',
			'email'             => 'contatto@tutorial-uncinetto.co',
			'areaServed'        => 'IT',
			'availableLanguage' => 'it',
		);
		return $data;
	},
	99
);
