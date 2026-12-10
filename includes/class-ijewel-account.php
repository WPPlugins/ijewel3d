<?php
/**
 * The signed-in iJewel account's files, as the Drive's own pages show them (the Drive frontend's src/shopify/files.js
 * and match.js): folders, models, configurators, the Configurators folder, the hidden record folders; and a
 * configurator's published form from the Drive's public file resolve (what the embed page reads).
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * The account's files.
 */
class Ijewel_Account {

	/** Option: where the account's Drive serves its files (its files/select answer's `files`). */
	const FILES = 'ijewel_3d_files';

	/** Folder tags the Drive's pages hide, and the Configurators folder's tag. */
	const HIDDEN_TAGS = array( '_cst_assets_base', '_cfg_sources', 'configurator-draft' );
	const HOME_TAG    = '_configurators';
	const RING_TYPES  = array( 'RingConfigurator', 'RingBuilder', 'WeddingBandBuilder' );
	const MODEL_EXTS  = '/\.(glb|gltf|vjson|zip|fbx|obj|3dm|stl|usdz)$/i';

	/**
	 * The rows of a folder that an admin page posted (the Drive's files/select rows, as JSON), decoded: only the fields
	 * that item() reads, each one sanitized. A row's meta is decoded before its fields are sanitized, so that a "<" in
	 * the text of the meta cannot break it.
	 *
	 * @param string $json The posted JSON, unslashed.
	 * @return array
	 */
	public static function posted_rows( $json ) {
		$text  = static function ( $value ) {
			return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		};
		// A name is only shown, escaped there: its words as the Drive has them, valid UTF-8 without control characters.
		// (sanitize_text_field would show "Gold <18K" as "Gold &lt;18K" and drop "%20" and the like.)
		$name  = static function ( $value ) {
			return is_scalar( $value ) ? trim( (string) preg_replace( '/[\x00-\x1F\x7F]/u', '', wp_check_invalid_utf8( (string) $value ) ) ) : '';
		};
		// A thumbnail is a file path on the Drive's file host: only the characters of a URL path, "%20" kept.
		$thumb = static function ( $value ) {
			return is_scalar( $value ) ? (string) preg_replace( '#[^A-Za-z0-9._~%/+-]#', '', (string) $value ) : '';
		};
		$rows  = json_decode( (string) $json, true );
		$clean = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$meta    = isset( $row['meta'] ) ? $row['meta'] : array();
			$meta    = is_string( $meta ) ? json_decode( $meta, true ) : $meta;
			$meta    = is_array( $meta ) ? $meta : array();
			$clean[] = array(
				'id'    => $text( $row['id'] ?? '' ),
				'name'  => $name( $row['name'] ?? '' ),
				'path'  => $text( $row['path'] ?? '' ),
				'thumb' => $thumb( $row['thumb'] ?? '' ),
				'tags'  => $text( $row['tags'] ?? '' ),
				'meta'  => array(
					'type' => $text( $meta['type'] ?? '' ),
					'pub'  => ! empty( $meta['pub'] ),
				),
			);
		}
		return $clean;
	}

	/**
	 * A row of the Drive's files/select as the pages show it.
	 *
	 * @param array  $row   The row.
	 * @param string $files Where the instance serves files (thumbnails).
	 * @param string $base  The account's top level.
	 * @return array {id, name, kind, path, public, thumb, home, hidden, link}
	 */
	public static function item( $row, $files, $base ) {
		$meta = isset( $row['meta'] ) ? $row['meta'] : array();
		if ( is_string( $meta ) ) {
			$meta = json_decode( $meta, true );
		}
		$meta  = is_array( $meta ) ? $meta : array();
		$type  = isset( $meta['type'] ) ? (string) $meta['type'] : '';
		$name  = isset( $row['name'] ) ? (string) $row['name'] : '';
		$tags  = array_map( 'trim', explode( ',', isset( $row['tags'] ) ? (string) $row['tags'] : '' ) );
		$kind  = in_array( $type, self::RING_TYPES, true ) ? 'configurator' : ( 'folder' === $type ? 'folder' : ( preg_match( self::MODEL_EXTS, $name ) ? 'model' : 'other' ) );
		$id    = isset( $row['id'] ) ? (string) $row['id'] : '';
		$thumb = isset( $row['thumb'] ) ? (string) $row['thumb'] : '';
		return array(
			'id'     => $id,
			'name'   => $name,
			'kind'   => $kind,
			'path'   => ( isset( $row['path'] ) ? (string) $row['path'] : '' ) . $id . '/',
			'public' => ! empty( $meta['pub'] ),
			'thumb'  => '' !== $thumb && 0 !== strpos( $thumb, 'thumb_' ) ? $files . $thumb : '',
			'home'   => 'folder' === $kind && isset( $row['path'] ) && $row['path'] === $base && in_array( self::HOME_TAG, $tags, true ),
			// A Wedding Band Builder: listed, not sold yet. iJewel publishes no form or price list for it (IJ-1038).
			'band'   => 'WeddingBandBuilder' === $type,
			'hidden' => (bool) array_intersect( self::HIDDEN_TAGS, $tags ),
			'link'   => 'folder' === $kind ? '' : self::link( $id ),
		);
	}

	/**
	 * The share link of a design of the account's workspace.
	 *
	 * @param string $id File id.
	 * @return string
	 */
	public static function link( $id ) {
		return Ijewel_Drive::app_url( 'files/' . rawurlencode( $id ) . '/view' );
	}

	/**
	 * The design behind a link: {workspace, id}, or null (the storefront's designOf()).
	 *
	 * @param string $link A Drive share or embed link, or a bare file id.
	 * @return array|null
	 */
	public static function design_of( $link ) {
		$link = trim( (string) $link );
		if ( preg_match( '/^[A-Za-z0-9_-]{6,64}$/D', $link ) ) {
			return array(
				'workspace' => 'drive',
				'id'        => $link,
			);
		}
		$parts = wp_parse_url( $link );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || 'ijewel3d.com' !== ( $parts['host'] ?? '' ) ) {
			return null;
		}
		$path = array_values( array_filter( explode( '/', $parts['path'] ?? '' ), 'strlen' ) );
		if ( count( $path ) < 3 || 'files' !== $path[1] || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,40}$/D', $path[0] ) ) {
			return null;
		}
		$id = $path[2];
		if ( 'embedded' === $id ) {
			parse_str( $parts['query'] ?? '', $query );
			$id = isset( $query['id'] ) ? (string) $query['id'] : '';
		}
		return preg_match( '/^[A-Za-z0-9_-]{6,64}$/D', $id ) ? array(
			'workspace' => $path[0],
			'id'        => $id,
		) : null;
	}

	/**
	 * One folder of the account as the admin page listed it from the Drive (its own iJewel sign-in, in the browser), in the
	 * Drive page's order: folders (the Configurators folder first), configurators, models. Hidden record folders go.
	 *
	 * @param array  $rows The Drive's files/select rows of the folder.
	 * @param string $base The account's top level.
	 * @return array
	 */
	public static function items( $rows, $base, $files = null ) {
		$files = null === $files ? self::files_base() : (string) $files;
		$items = array();
		foreach ( (array) $rows as $row ) {
			$item = is_array( $row ) ? self::item( $row, $files, (string) $base ) : null;
			if ( $item && '' !== $item['name'] && ! $item['hidden'] ) {
				$items[] = $item;
			}
		}
		$order = array(
			'folder'       => 0,
			'configurator' => 1,
			'model'        => 2,
			'other'        => 3,
		);
		usort(
			$items,
			static function ( $a, $b ) use ( $order ) {
				return array( $order[ $a['kind'] ], $b['home'] ? 1 : 0, strtolower( $a['name'] ) ) <=> array( $order[ $b['kind'] ], $a['home'] ? 1 : 0, strtolower( $b['name'] ) );
			}
		);
		return $items;
	}

	/**
	 * Where the account's Drive serves its files ("https://<instance>.ijewel3d.com/files/"), as its embed page builds a
	 * design's model address from it: the Drive's public drive_config files-api, read once, then kept.
	 *
	 * @return string
	 */
	public static function files_base() {
		$files = (string) get_option( self::FILES, '' );
		if ( '' !== $files ) {
			return $files;
		}
		$response = wp_remote_get( Ijewel_Drive::api() . 'api/raw/v1/drive_config/select?select=id,val', Ijewel_Drive::args( array() ) );
		$rows     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) && isset( $row['id'], $row['val'] ) && 'files-api' === $row['id'] ) {
				$val     = (string) $row['val'];
				$decoded = json_decode( $val, true );
				$files   = is_string( $decoded ) ? $decoded : $val;
			}
		}
		if ( '' === $files ) {
			return 'https://' . Ijewel_Drive::instance() . '.ijewel3d.com/files/';
		}
		update_option( self::FILES, $files, false );
		return $files;
	}

	/**
	 * A design's public record from the Drive's file resolve, or null.
	 *
	 * @param string $id File id.
	 * @return array|null
	 */
	public static function resolve( $id ) {
		$response = wp_remote_get( Ijewel_Drive::api() . 'api/proxy/file-resolve?id=' . rawurlencode( $id ), Ijewel_Drive::args( array() ) );
		$body     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['found'] ) ) {
			return null;
		}
		if ( isset( $body['config'] ) && is_string( $body['config'] ) ) {
			$body['config'] = json_decode( $body['config'], true );
		}
		return $body;
	}

	/**
	 * The published form of a configurator: {name, thumb, v2}, or null when it is not published or not shared.
	 *
	 * @param string $id Folder id.
	 * @return array|null
	 */
	public static function published( $id ) {
		$body = self::resolve( $id );
		$v2   = is_array( $body ) && isset( $body['config']['plugins']['RingConfigurator']['v2'] ) ? $body['config']['plugins']['RingConfigurator']['v2'] : null;
		return is_array( $v2 ) && ! empty( $v2['manifest']['axes'] ) ? array(
			'name'  => isset( $body['name'] ) ? (string) $body['name'] : '',
			'thumb' => isset( $body['thumb'] ) && is_string( $body['thumb'] ) ? $body['thumb'] : '',
			'v2'    => $v2,
		) : null;
	}

	/**
	 * The default build's state of a published configurator (the Drive's defaultState()).
	 *
	 * @param array $v2 The published form.
	 * @return string|null
	 */
	public static function default_state( $v2 ) {
		$manifest = isset( $v2['manifest'] ) && is_array( $v2['manifest'] ) ? $v2['manifest'] : null;
		if ( ! $manifest || empty( $manifest['axes'] ) || ! is_array( $manifest['axes'] ) || empty( $manifest['defaults'] ) || ! is_array( $manifest['defaults'] ) ) {
			return null;
		}
		$parts = array();
		foreach ( $manifest['axes'] as $axis ) {
			if ( ! is_array( $axis ) || ( isset( $axis['kind'] ) && 'hidden' === $axis['kind'] ) || empty( $axis['key'] ) || empty( $manifest['defaults'][ $axis['key'] ] ) ) {
				continue;
			}
			$parts[] = ( ! empty( $axis['code'] ) ? $axis['code'] : $axis['key'] ) . '-' . $manifest['defaults'][ $axis['key'] ];
		}
		return $parts ? 'v2.r' . (int) ( $v2['revision'] ?? 0 ) . '.' . implode( '.', $parts ) : null;
	}

	/**
	 * The configurator's choices as the theme-style look draws them with the page (the Drive's builderAxes()): the
	 * visible steps, their options with icon or swatch, the default (none for a step the shopper must choose).
	 *
	 * @param array $v2 The published form.
	 * @return array {revision, name, axes}
	 */
	public static function builder_axes( $v2 ) {
		$manifest = $v2['manifest'];
		$assets   = isset( $v2['assets'] ) && is_array( $v2['assets'] ) ? $v2['assets'] : array();
		$axes     = array();
		foreach ( $manifest['axes'] as $axis ) {
			if ( ! is_array( $axis ) || empty( $axis['key'] ) || ( isset( $axis['kind'] ) && 'hidden' === $axis['kind'] ) ) {
				continue;
			}
			$options = array();
			foreach ( isset( $axis['options'] ) && is_array( $axis['options'] ) ? $axis['options'] : array() as $option ) {
				if ( ! is_array( $option ) || empty( $option['key'] ) ) {
					continue;
				}
				$sha       = isset( $option['icon']['sha256'] ) ? (string) $option['icon']['sha256'] : '';
				$options[] = array(
					'key'    => (string) $option['key'],
					'label'  => isset( $option['label'] ) && '' !== $option['label'] ? (string) $option['label'] : (string) $option['key'],
					'labels' => isset( $option['labels'] ) && is_array( $option['labels'] ) ? $option['labels'] : array(),
					'icon'   => '' !== $sha && isset( $assets[ $sha ]['url'] ) ? (string) $assets[ $sha ]['url'] : '',
					'swatch' => isset( $option['swatch'] ) ? (string) $option['swatch'] : '',
				);
			}
			$required = ! empty( $axis['required'] );
			$axes[]   = array(
				'key'      => (string) $axis['key'],
				'label'    => isset( $axis['label'] ) && '' !== $axis['label'] ? (string) $axis['label'] : (string) $axis['key'],
				'labels'   => isset( $axis['labels'] ) && is_array( $axis['labels'] ) ? $axis['labels'] : array(),
				'selected' => $required ? '' : (string) ( $manifest['defaults'][ $axis['key'] ] ?? '' ),
				'required' => $required,
				'options'  => $options,
			);
		}
		return array(
			'revision' => (int) ( $v2['revision'] ?? 0 ),
			'name'     => isset( $manifest['title'] ) ? (string) $manifest['title'] : '',
			'axes'     => $axes,
		);
	}

	/**
	 * The account's configurators from its Configurators folder, as the admin page listed it from the Drive: each with
	 * its published form (the Drive's public file resolve: not published, or not shared, is not ready), whether it has a
	 * price list, and the default build's price in the store's currency.
	 *
	 * @param array  $rows The Drive's files/select rows of the Configurators folder.
	 * @param string $base The account's top level.
	 * @return array
	 */
	public static function configurators( $rows, $base ) {
		$list = array();
		foreach ( self::items( $rows, $base ) as $item ) {
			if ( 'configurator' !== $item['kind'] ) {
				continue;
			}
			$list[] = self::with_form( $item );
		}
		return $list;
	}

	/**
	 * A configurator item with its published form: ready, priced, title, revision and the default build's price.
	 *
	 * @param array $item An item (self::item), or {id, name, public, thumb, link}.
	 * @return array
	 */
	public static function with_form( $item ) {
		$form             = self::published( $item['id'] );
		$item['ready']    = $form && $item['public'];
		$item['priced']   = $form && ! empty( $form['v2']['priceUrl'] );
		$item['title']    = $form && ! empty( $form['v2']['manifest']['title'] ) ? (string) $form['v2']['manifest']['title'] : $item['name'];
		$item['revision'] = $form ? (int) ( $form['v2']['revision'] ?? 0 ) : 0;
		$item['price']    = null;
		if ( $item['ready'] && $item['priced'] ) {
			$state         = self::default_state( $form['v2'] );
			$price         = $state ? Ijewel_Drive::price( $item['id'], $state, get_woocommerce_currency() ) : null;
			$item['price'] = is_array( $price ) && isset( $price['price'] ) && is_string( $price['price'] ) ? $price['price'] : null;
		}
		return $item;
	}
}
