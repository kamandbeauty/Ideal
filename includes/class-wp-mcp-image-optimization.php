<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Lossy optimization creates a separate attachment; never replaces live assets. */
final class WP_MCP_Image_Optimization {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$id = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		return array(
			array( 'wp_image_optimization_status', 'Discover actual WordPress WebP encoder support.', self::schema( array() ), true ),
			array( 'wp_get_image_optimization_info', 'Read local image size, dimensions and source SHA256, without changing media.', self::schema( array( 'id' => $id ), array( 'id' ) ), true ),
			array(
				'wp_create_webp_copies',
				'Create optimized separate WebP attachments from up to five explicitly selected JPEG/PNG media IDs and source hashes. Original media and references are preserved.',
				self::schema(
					array(
						'images'    => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 5,
							'items'    => self::schema(
								array(
									'id'              => $id,
									'expected_sha256' => array(
										'type'    => 'string',
										'pattern' => '^[a-f0-9]{64}$',
									),
								),
								array( 'id', 'expected_sha256' )
							),
						),
						'quality'   => array(
							'type'    => 'integer',
							'minimum' => 50,
							'maximum' => 95,
						),
						'max_width' => array(
							'type'    => 'integer',
							'minimum' => 320,
							'maximum' => 2400,
						),
					),
					array( 'images' )
				),
				false,
			),
		);
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}
		return null;}
	private static function source( $id ) {
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) ) {
			throw new Exception( 'Media edit permission required.' );
		}
		$p = get_post( $id );
		if ( ! $p || $p->post_type !== 'attachment' || $p->post_status === 'trash' || ! in_array( $p->post_mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
			throw new Exception( 'JPEG or PNG attachment required.' );
		}
		if ( $p->post_parent ) {
			$parent = get_post( $p->post_parent );
			if ( ! $parent || $parent->post_status !== 'publish' || $parent->post_password !== '' || ! current_user_can( 'read_post', $parent->ID ) ) {
				throw new Exception( 'Protected parent media excluded.' );
			}
		}
		clearstatcache( true );
		$up   = wp_get_upload_dir();
		$root = realpath( $up['basedir'] );
		$file = get_attached_file( $id, true );
		$path = $file ? realpath( $file ) : false;
		if ( ! $root || ! $path || strpos( $path, $root . DIRECTORY_SEPARATOR ) !== 0 || is_link( $file ) || ! is_file( $path ) || filesize( $path ) > 5 * 1024 * 1024 ) {
			throw new Exception( 'Local upload up to 5 MiB required.' );
		}
		$bytes = WP_MCP_Stable_File::snapshot( $path, 5 * 1024 * 1024 );
		$im    = @getimagesizefromstring( $bytes );
		if ( ! $im || $im['mime'] !== $p->post_mime_type || $im[0] > 6000 || $im[1] > 6000 || $im[0] * $im[1] > 16000000 ) {
			throw new Exception( 'Unsupported image dimensions or format.' );
		}
		// APNG is excluded rather than silently losing its animation.
		if ( $im['mime'] === 'image/png' ) {
			$pos  = 8;
			$size = strlen( $bytes );
			while ( $pos + 8 <= $size ) {
				$length = unpack( 'N', substr( $bytes, $pos, 4 ) )[1];
				$type   = substr( $bytes, $pos + 4, 4 );
				if ( $type === 'acTL' ) {
					throw new Exception( 'Animated PNG is not eligible.' );
				}
				if ( $type === 'IDAT' || $type === 'IEND' ) {
					break;
				}
				if ( $length > $size - $pos - 12 ) {
					throw new Exception( 'Invalid PNG chunk.' );
				}
				$pos += 12 + $length;
			}
		}
		return array(
			'post'   => $p,
			'path'   => $path,
			'id'     => $id,
			'bytes'  => strlen( $bytes ),
			'width'  => $im[0],
			'height' => $im[1],
			'sha256' => hash( 'sha256', $bytes ),
			'data'   => $bytes,
		);
	}
	private static function public_info( $s ) {
		unset( $s['post'], $s['path'], $s['data'] );
		return $s;}
	private static function convert( $a, $quality, $width ) {
		$s = self::source( $a['id'] );
		if ( ! hash_equals( $s['sha256'], $a['expected_sha256'] ) ) {
			throw new Exception( 'Source image changed.' );
		}
		$p   = $s['post'];
		$alt = trim( (string) get_post_meta( $p->ID, '_wp_attachment_image_alt', true ) );
		if ( $alt === '' ) {
			throw new Exception( 'Set meaningful ALT on source first.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$temp = WP_MCP_Temp::create();
		if ( ! $temp ) {
			throw new Exception( 'Cannot create temporary image.' );
		}
		$out = $temp . '.webp';
		try {
			if ( ! chmod( $temp, 0600 ) || file_put_contents( $temp, $s['data'] ) !== strlen( $s['data'] ) ) {
				throw new Exception( 'Cannot create temporary image.' );
			}
			$ed = wp_get_image_editor( $temp );
			if ( is_wp_error( $ed ) ) {
				throw new Exception( 'Image editor unavailable.' );
			}
			$q = $ed->set_quality( $quality );
			if ( is_wp_error( $q ) ) {
				throw new Exception( 'Encoder quality not supported.' );
			}
			if ( $s['width'] > $width ) {
				$r = $ed->resize( $width, null, false );
				if ( is_wp_error( $r ) ) {
					throw new Exception( 'Resize failed.' );
				}
			}
			$r = $ed->save( $out, 'image/webp' );
			if ( is_wp_error( $r ) || ( $r['path'] ?? null ) !== $out || ! is_file( $out ) ) {
				throw new Exception( 'WebP conversion failed.' );
			}
			$data = WP_MCP_Stable_File::snapshot( $out, 5 * 1024 * 1024 );
			$im   = is_string( $data ) ? @getimagesizefromstring( $data ) : false;
			if ( ! $im || $im['mime'] !== 'image/webp' || strlen( $data ) > 5 * 1024 * 1024 ) {
				throw new Exception( 'Invalid encoder output.' );
			}
			if ( ! hash_equals( $s['sha256'], hash( 'sha256', WP_MCP_Stable_File::snapshot( $s['path'], 5 * 1024 * 1024 ) ) ) ) {
				throw new Exception( 'Source changed during conversion.' );
			}
			if ( strlen( $data ) >= $s['bytes'] ) {
				return array(
					'id'              => $p->ID,
					'state'           => 'not_smaller',
					'original_bytes'  => $s['bytes'],
					'candidate_bytes' => strlen( $data ),
				);
			}
			$result = WP_MCP_Store_Tools::dispatch(
				'wp_upload_image',
				array(
					'filename'    => sanitize_file_name( pathinfo( basename( $s['path'] ), PATHINFO_FILENAME ) ) . '-optimized.webp',
					'base64'      => base64_encode( $data ),
					'alt'         => $alt,
					'title'       => $p->post_title,
					'caption'     => $p->post_excerpt,
					'description' => $p->post_content,
				)
			);
			$id     = (int) ( $result['id'] ?? 0 );
			if ( ! $id || get_post_mime_type( $id ) !== 'image/webp' ) {
				throw new Exception( 'Media readback failed; inspect library.' );
			}
			update_post_meta( $id, '_wp_mcp_optimized_from', $p->ID );
			return array(
				'id'                 => $p->ID,
				'state'              => 'created',
				'attachment_id'      => $id,
				'original_bytes'     => $s['bytes'],
				'optimized_bytes'    => strlen( $data ),
				'saved_bytes'        => $s['bytes'] - strlen( $data ),
				'source_sha256'      => $s['sha256'],
				'original_preserved' => true,
				'references_changed' => false,
			);
		} finally {
			WP_MCP_Temp::release( $temp );}
	}
	public static function dispatch( $n, $a ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			throw new Exception( 'Upload permission required.' );
		}
		if ( $n === 'wp_image_optimization_status' ) {
			return array(
				'webp_encoder' => wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ),
				'scope'        => 'separate_optimized_copies_only',
			);
		}
		if ( $n === 'wp_get_image_optimization_info' ) {
			return self::public_info( self::source( $a['id'] ) );
		}
		if ( $n !== 'wp_create_webp_copies' || ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			throw new Exception( 'WebP encoder unavailable.' );
		}
		if ( count( $a['images'] ) > 5 || count( array_unique( array_column( $a['images'], 'id' ) ) ) !== count( $a['images'] ) ) {
			throw new Exception( 'Select up to five distinct images.' );
		}
		$quality = $a['quality'] ?? 82;
		$width   = $a['max_width'] ?? 1600;
		if ( $quality < 50 || $quality > 95 || $width < 320 || $width > 2400 ) {
			throw new Exception( 'Invalid encoding settings.' );
		}
		$rows = array();foreach ( $a['images'] as $image ) {
			$key = 'wp_mcp_webp_lock_' . (int) $image['id'];if ( ! WP_MCP_Lock::acquire( $key ) ) {
				$rows[] = array(
					'id'    => $image['id'],
					'state' => 'busy',
				);
				continue;}
			try {
				$rows[] = self::convert( $image, $quality, $width );} catch ( Throwable $e ) {
				$rows[] = array(
					'id'      => $image['id'],
					'state'   => 'failed_or_uncertain',
					'message' => 'Inspect source/encoder and media library before retrying.',
				);} finally {
					WP_MCP_Lock::release( $key );}
		}
		return array(
			'items'                   => $rows,
			'originals_replaced'      => false,
			'live_references_changed' => false,
		);
	}
}
