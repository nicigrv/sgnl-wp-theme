<?php
/**
 * Bilder schlanker ausliefern.
 *
 * - Logo: Der Browser lädt eine Variante in Anzeigegröße statt der 2560-px-Datei.
 * - Kopfbild-Slideshow: höchstens 2048 px breit; nur das erste Bild wird sofort geladen,
 *   die weiteren erst kurz bevor sie gezeigt werden (theme.js).
 * - News-Kacheln (Abfrage-Schleifen): Bildgröße passend zur Kachel statt bildschirmbreit,
 *   erst beim Scrollen laden.
 * - Bilder im Inhalt ohne Größenangaben (z. B. Partnerlogos aus dem alten Theme): bekommen Breite/Höhe,
 *   verkleinerte Varianten (srcset) und werden erst beim Scrollen geladen.
 *
 * @package sgnl-neptun
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Platzhalter (1×1 transparent) für noch nicht geladene Slideshow-Bilder. */
const SGNL_IMG_PLACEHOLDER = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

/**
 * Seitenverhältnis eines Anhangs.
 *
 * @param int $id Anhang.
 * @return float|null Breite / Höhe.
 */
function sgnl_img_ratio( $id ) {
	$m = wp_get_attachment_metadata( $id );
	if ( empty( $m['width'] ) || empty( $m['height'] ) ) {
		return null;
	}
	return (float) $m['width'] / (float) $m['height'];
}

// Logo: angezeigt wird es 52 px hoch (Handy 42 px) – „sizes“ entsprechend, sonst nimmt der Browser 2560 px
add_filter( 'get_custom_logo_image_attributes', function ( $attr, $id ) {
	$r = sgnl_img_ratio( $id );
	if ( $r ) {
		$attr['sizes'] = sprintf( '(max-width: 600px) %dpx, %dpx', (int) ceil( 42 * $r ), (int) ceil( 52 * $r ) );
	}
	return $attr;
}, 10, 2 );

/**
 * Attribute eines Bildes für das Nachladen per JavaScript umbauen.
 *
 * @param string $html <img>.
 * @return string
 */
function sgnl_img_defer( $html ) {
	$html = preg_replace( '/\s(srcset|sizes)="/', ' data-$1="', $html );
	$html = preg_replace( '/\ssrc="/', ' src="' . SGNL_IMG_PLACEHOLDER . '" data-src="', $html, 1 );
	return preg_replace( '/\s(loading|fetchpriority)="[^"]*"/', '', $html );
}

/**
 * Kopfbild in passender Größe (höchstens 2048 px).
 *
 * @param int   $id    Anhang.
 * @param array $attr  Attribute.
 * @param bool  $defer Erst später laden.
 * @return string
 */
function sgnl_hero_image( $id, array $attr, $defer = false ) {
	$cap = function () {
		return 2048;
	};
	add_filter( 'max_srcset_image_width', $cap );
	$meta = wp_get_attachment_metadata( $id );
	$size = ! empty( $meta['sizes']['2048x2048'] ) ? '2048x2048' : 'full';
	$html = wp_get_attachment_image( $id, $size, false, $attr );
	remove_filter( 'max_srcset_image_width', $cap );
	return $defer ? sgnl_img_defer( $html ) : $html;
}

// News-Kacheln u. ä. in Abfrage-Schleifen: Bild in Kachelgröße, erst beim Scrollen laden
add_filter( 'render_block_core/post-featured-image', function ( $html, $block, $instance = null ) {
	if ( ! $instance || empty( $instance->context['queryId'] ) || false === strpos( $html, '<img' ) ) {
		return $html;
	}
	$sizes = '(max-width: 600px) 100vw, (max-width: 1000px) 50vw, 400px';
	$html  = preg_replace( '/\ssizes="[^"]*"/', ' sizes="' . $sizes . '"', $html, 1 );
	if ( false === strpos( $html, ' sizes="' ) ) {
		$html = preg_replace( '/<img\s/', '<img sizes="' . $sizes . '" ', $html, 1 );
	}
	$html = preg_replace( '/\s(loading|fetchpriority)="[^"]*"/', '', $html );
	return preg_replace( '/<img\s/', '<img loading="lazy" ', $html, 1 );
}, 10, 3 );

// Bilder ohne Größenangaben (alte Inhalte): Größe, verkleinerte Varianten und spätes Laden ergänzen
add_filter( 'render_block_core/image', function ( $html, $block ) {
	if ( ! preg_match( '/<img\b[^>]*>/i', $html, $m ) ) {
		return $html;
	}
	$img = $m[0];
	// Bilder mit Mediathek-ID versieht WordPress selbst mit srcset/loading – nur alte Bilder ohne ID
	if ( ! empty( $block['attrs']['id'] ) || ( false !== strpos( $img, ' srcset=' ) && false !== strpos( $img, ' loading=' ) ) ) {
		return $html;
	}
	$new = $img;
	$id  = 0;
	if ( preg_match( '/\ssrc="([^"]+)"/', $img, $s ) && sgnl_is_upload_url( $s[1] ) ) {
		$id = (int) attachment_url_to_postid( $s[1] );
	}
	$logo = false !== strpos( (string) ( $block['attrs']['className'] ?? '' ), 'sgnl-logo' );
	if ( $id && false === strpos( $img, ' srcset=' ) && preg_match( '/\ssrc="([^"]+)"/', $img, $s ) ) {
		$meta = wp_get_attachment_metadata( $id );
		if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
			$srcset = wp_get_attachment_image_srcset( $id, 'full', $meta );
			$w      = (int) $meta['width'];
			$h      = (int) $meta['height'];
			$add    = '';
			if ( false === strpos( $img, ' width=' ) ) {
				$add .= ' width="' . $w . '" height="' . $h . '"';
			}
			if ( $srcset ) {
				$sizes = $logo ? '(max-width: 600px) 40vw, 200px' : sprintf( '(max-width: %1$dpx) 100vw, %1$dpx', $w );
				$add  .= ' srcset="' . esc_attr( $srcset ) . '" sizes="' . esc_attr( $sizes ) . '"';
			}
			$new = preg_replace( '/<img\b/i', '<img' . $add, $new, 1 );
		}
	}
	if ( false === strpos( $new, ' loading=' ) ) {
		$new = preg_replace( '/<img\b/i', '<img loading="lazy"', $new, 1 );
	}
	return $new === $img ? $html : str_replace( $img, $new, $html );
}, 10, 2 );

/**
 * Liegt die Adresse in der eigenen Mediathek?
 *
 * @param string $url Adresse.
 * @return bool
 */
function sgnl_is_upload_url( $url ) {
	$up = wp_get_upload_dir();
	return 0 === strpos( set_url_scheme( $url, 'https' ), set_url_scheme( $up['baseurl'], 'https' ) . '/' );
}
