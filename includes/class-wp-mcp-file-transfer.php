<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Accept ChatGPT file parameters and transfer actual image bytes into local media. */
final class WP_MCP_File_Transfer {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$txt  = array(
			'type'      => 'string',
			'maxLength' => 240,
		);
		$file = self::schema(
			array(
				'download_url' => array( 'type' => 'string' ),
				'file_id'      => array( 'type' => 'string' ),
				'mime_type'    => array( 'type' => 'string' ),
				'file_name'    => array( 'type' => 'string' ),
			),
			array( 'download_url', 'file_id' )
		);
		$meta = array(
			'alt'         => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 240,
			),
			'title'       => $txt,
			'caption'     => $txt,
			'description' => array(
				'type'      => 'string',
				'maxLength' => 20000,
			),
			'filename'    => $txt,
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		);
		$upload_id = array( 'type' => 'string', 'pattern' => '^[a-f0-9]{32}$' );
		$checksum = array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' );
		$document_meta = $meta;
		unset( $document_meta['alt'] );
		return array(
			array( 'wp_start_media_upload', 'Start a private resumable PDF/MP4 upload (max 32 MiB, host limit applies; expires after one hour). Requires owner opt-in.', self::schema( array( 'filename' => $txt, 'title' => $txt, 'bytes' => array( 'type' => 'integer', 'minimum' => 12, 'maximum' => 33554432 ), 'sha256' => $checksum ), array( 'filename', 'bytes', 'sha256' ) ), false ),
			array( 'wp_append_media_chunk', 'Append one sequential base64 chunk up to 512 KiB with its SHA-256 and exact byte offset. Identical previously stored chunks can be safely recognized.', self::schema( array( 'upload_id' => $upload_id, 'offset' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 33554432 ), 'base64' => array( 'type' => 'string', 'maxLength' => 699052 ), 'chunk_sha256' => $checksum ), array( 'upload_id', 'offset', 'base64', 'chunk_sha256' ) ), false ),
			array( 'wp_get_media_upload', 'Read private upload progress or completed result for the owning WordPress user.', self::schema( array( 'upload_id' => $upload_id ), array( 'upload_id' ) ), true ),
			array( 'wp_finish_media_upload', 'Verify the entire staged document checksum and import through native WordPress media. Never retry an uncertain commit blindly.', self::schema( array( 'upload_id' => $upload_id ), array( 'upload_id' ) ), false ),
			array( 'wp_cancel_media_upload', 'Discard an incomplete private upload; cannot cancel an uncertain or completed commit.', self::schema( array( 'upload_id' => $upload_id ), array( 'upload_id' ) ), false ),
			array( 'wp_import_chatgpt_document', 'Import a user-authorized PDF or MP4 from a ChatGPT file reference. Requires owner opt-in, native upload permission and expected SHA-256. Maximum 16 MiB. Files are not malware-scanned.', self::schema( array_merge( array( 'file' => $file ), $document_meta ), array( 'file', 'expected_sha256' ) ), false ),
			array( 'wp_verify_media_file', 'Verify supported original local media bytes in the native media library against an optional expected SHA-256. Does not read arbitrary paths or download external media.', self::schema( array(
				'id' => array( 'type' => 'integer', 'minimum' => 1 ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'id' ) ), true ),
			array( 'wp_import_chatgpt_image', 'Import an actual user-authorized ChatGPT image file into this site media library. File is supplied by the ChatGPT host. Maximum 5 MiB, JPEG/PNG/WebP.', self::schema( array_merge( array( 'file' => $file ), $meta ), array( 'file', 'alt' ) ), false ),
			array(
				'wp_import_image_url',
				'Import an image from an exact administrator-allowlisted public HTTPS host. Confirm image usage rights. No redirects, maximum 5 MiB.',
				self::schema(
					array_merge(
						array(
							'url' => array(
								'type'      => 'string',
								'maxLength' => 8192,
							),
						),
						$meta
					),
					array( 'url', 'alt' )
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
	public static function metadata( $name ) {
		return in_array( $name, array( 'wp_import_chatgpt_image', 'wp_import_chatgpt_document' ), true ) ? array( 'openai/fileParams' => array( 'file' ) ) : array();}
	public static function validate_url( $url, $chatgpt ) {
		if ( ! is_string( $url ) || strlen( $url ) > 8192 || ( strpos( $url, chr( 92 ) ) !== false || preg_match( '/[\x00-\x20\x7f]/', $url ) ) ) {
			throw new Exception( 'Invalid download URL.' );
		}
		$p = wp_parse_url( $url );
		if ( ! is_array( $p ) || ( $p['scheme'] ?? '' ) !== 'https' || empty( $p['host'] ) || isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['fragment'] ) || ( isset( $p['port'] ) && (int) $p['port'] !== 443 ) ) {
			throw new Exception( 'Only public HTTPS download URLs are accepted.' );
		}
		$host = strtolower( $p['host'] );
		if ( strlen( $host ) > 253 || ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host ) || filter_var( $host, FILTER_VALIDATE_IP ) ) {
			throw new Exception( 'Invalid download hostname.' );
		}
		if ( $chatgpt ) {
			// OpenAI-controlled file-serving domain only. Never fetch an
			// arbitrary URL supplied through a file-shaped tool argument.
			if ( $host !== 'files.oaiusercontent.com' && ! preg_match( '/^[a-z0-9-]+(?:\.[a-z0-9-]+)*\.oaiusercontent\.com$/D', $host ) ) {
				throw new Exception( 'Unsupported ChatGPT file host; use multipart upload instead.' );
			}
		} else {
			$hosts = defined( 'WP_MCP_ALLOWED_IMAGE_HOSTS' ) ? WP_MCP_ALLOWED_IMAGE_HOSTS : array();
			if ( ! is_array( $hosts ) || count( $hosts ) > 50 || ! in_array( $host, $hosts, true ) ) {
				throw new Exception( 'Image host not explicitly allowlisted by the site owner.' );
			}
		}
		return $url;
	}
	// Extra defense for explicitly owner-allowed external image hosts.
	// Pin the verified address on the actual direct TLS connection.
	private static function public_address( $ip ) {
		if ( ! is_string( $ip ) || ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$p = array_map( 'intval', explode( '.', $ip ) );
			if ( $p[0] >= 224 || $p[0] === 0 || ( $p[0] === 100 && $p[1] >= 64 && $p[1] <= 127 ) || ( $p[0] === 198 && in_array( $p[1], array( 18, 19 ), true ) ) || ( $p[0] === 192 && $p[1] === 0 ) || ( $p[0] === 198 && $p[1] === 51 && $p[2] === 100 ) || ( $p[0] === 203 && $p[1] === 0 && $p[2] === 113 ) ) {
				return false;
			}
			return true;
		}
		$bytes = inet_pton( $ip );
		return is_string( $bytes ) && strlen( $bytes ) === 16 && ( ord( $bytes[0] ) & 224 ) === 32 && substr( $bytes, 0, 4 ) !== "\x20\x01\x0d\xb8";
	}
	private static function external_dns( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$v4   = @gethostbynamel( $host );
		if ( ! is_array( $v4 ) || ! $v4 || count( $v4 ) > 64 ) {
			throw new Exception( 'Public image hostname could not be resolved.' );
		}
		foreach ( $v4 as $ip ) {
			if ( ! self::public_address( $ip ) ) {
				throw new Exception( 'Private or reserved image destination denied.' );
			}
		}
		$v6 = @dns_get_record( $host, DNS_AAAA );
		if ( ! is_array( $v6 ) || count( $v6 ) > 64 ) {
			throw new Exception( 'Image hostname DNS verification failed.' );
		}
		foreach ( $v6 as $record ) {
			if ( isset( $record['ipv6'] ) && ! self::public_address( $record['ipv6'] ) ) {
				throw new Exception( 'Private or reserved image destination denied.' );
			}
		}
		return $v4[0];
	}
	private static function pinned_options( $url, $address ) {
		// Recheck even the internal resolver result. No user-supplied IP option.
		if ( ! self::public_address( $address ) || ! filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			throw new Exception( 'Private or reserved image destination denied.' );
		}
		$host = strtolower( wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! defined( 'WPINC' ) ) {
			throw new Exception( 'Pinned HTTPS transport unavailable; use multipart upload instead.' );
		}
		$ca = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
		if ( ! is_file( $ca ) || ! is_readable( $ca ) ) {
			throw new Exception( 'Pinned HTTPS transport unavailable; use multipart upload instead.' );
		}
		return array(
			CURLOPT_URL             => $url,
			CURLOPT_RESOLVE         => array( $host . ':443:' . $address ),
			CURLOPT_IPRESOLVE       => CURL_IPRESOLVE_V4,
			CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_FOLLOWLOCATION  => false,
			CURLOPT_MAXREDIRS       => 0,
			CURLOPT_PROXY           => '',
			CURLOPT_NOPROXY         => '*',
			CURLOPT_FRESH_CONNECT   => true,
			CURLOPT_FORBID_REUSE    => true,
			CURLOPT_CONNECTTIMEOUT  => 5,
			CURLOPT_TIMEOUT         => 15,
			CURLOPT_SSL_VERIFYPEER  => true,
			CURLOPT_SSL_VERIFYHOST  => 2,
			CURLOPT_CAINFO          => $ca,
			CURLOPT_HTTPHEADER      => array( 'Accept: image/jpeg,image/png,image/webp' ),
			CURLOPT_HTTPGET         => true,
			CURLOPT_NOSIGNAL        => true,
			CURLOPT_VERBOSE         => false,
		);
	}
	private static function pinned_download( $url, $address ) {
		// This transport deliberately cannot fall back to streams or a proxy
		// which might resolve the hostname a second time. Respect host policy.
		if ( ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			throw new Exception( 'Pinned HTTPS transport unavailable; use multipart upload instead.' );
		}
		if ( ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ) || ( defined( 'WP_PROXY_HOST' ) && WP_PROXY_HOST ) ) {
			throw new Exception( 'Direct image transport blocked by site network policy.' );
		}
		$http = new WP_Http();
		if ( $http->block_request( $url ) ) {
			throw new Exception( 'Direct image transport blocked by site network policy.' );
		}
		$options                           = self::pinned_options( $url, $address );
		$bytes                             = '';
		$headers                           = 0;
		$options[ CURLOPT_HEADERFUNCTION ] = function ( $ch, $line ) use ( &$headers ) {
			$headers += strlen( $line );
			return $headers > 65536 ? 0 : strlen( $line );
		};
		$options[ CURLOPT_WRITEFUNCTION ]  = function ( $ch, $chunk ) use ( &$bytes ) {
			if ( strlen( $bytes ) + strlen( $chunk ) > 5 * 1024 * 1024 ) {
				return 0;
			}
			$bytes .= $chunk;
			return strlen( $chunk );
		};
		$ch                                = curl_init();
		if ( ! $ch ) {
			throw new Exception( 'Pinned HTTPS transport unavailable; use multipart upload instead.' );
		}
		try {
			if ( ! curl_setopt_array( $ch, $options ) ) {
				throw new Exception( 'Pinned HTTPS transport unavailable; use multipart upload instead.' );
			}
			$ok   = curl_exec( $ch );
			$peer = curl_getinfo( $ch, CURLINFO_PRIMARY_IP );
			$port = curl_getinfo( $ch, CURLINFO_PRIMARY_PORT );
			if ( $ok === false || curl_getinfo( $ch, CURLINFO_HTTP_CODE ) !== 200 || ! is_string( $peer ) || inet_pton( $peer ) !== inet_pton( $address ) || (int) $port !== 443 ) {
				throw new Exception( 'File could not be downloaded; request a fresh file reference.' );
			}
			return $bytes;
		} finally {
			curl_close( $ch );}
	}
	/**
	 * Compare a native local original with a source digest without exposing paths.
	 *
	 * @param int $id Attachment ID.
	 * @param string|null $expected Optional source SHA-256.
	 * @return array Bounded verification report.
	 */
	private static function verify_media_file( $id, $expected = null ) {
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) || 'attachment' !== get_post_type( $id ) || ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png', 'image/webp', 'application/pdf', 'video/mp4' ), true ) ) {
			throw new Exception( 'Upload permission required.' );
		}
		if ( null !== $expected && ( ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) ) {
			throw new Exception( 'Invalid expected SHA-256.' );
		}
		$report = array( 'id' => (int) $id, 'verified_local_bytes' => false, 'sha256' => null, 'matches_expected' => null, 'reason' => 'local_original_unavailable' );
		$uploads = wp_get_upload_dir();
		$root = empty( $uploads['error'] ) && is_string( $uploads['basedir'] ?? null ) ? realpath( $uploads['basedir'] ) : false;
		$file = get_attached_file( $id, true );
		$meta = wp_get_attachment_metadata( $id, true );
		if ( ! is_string( $file ) || '' === $file || false === $root ) {
			return $report;
		}
		if ( wp_attachment_is_image( $id ) && is_array( $meta ) && isset( $meta['original_image'] ) ) {
			$original = $meta['original_image'];
			if ( ! is_string( $original ) || '' === $original || basename( $original ) !== $original || false !== strpos( $original, chr( 92 ) ) || in_array( $original, array( '.', '..' ), true ) ) {
				return $report;
			}
			$file = dirname( $file ) . DIRECTORY_SEPARATOR . $original;
		}
		clearstatcache( true );
		$path = realpath( $file );
		$prefix = rtrim( $root, '/\\' ) . DIRECTORY_SEPARATOR;
		if ( false === $path || 0 !== strpos( $path, $prefix ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $report;
		}
		// Verify the canonical path and opened inode, not only its reported size.
		$before = @lstat( $path );
		if ( ! is_array( $before ) || ( $before['mode'] & 0170000 ) !== 0100000 || is_link( $file ) || realpath( $file ) !== $path ) {
			$report['reason'] = 'local_original_path_changed';
			return $report;
		}
		$handle = @fopen( $path, 'rb' );
		if ( false === $handle ) {
			return $report;
		}
		try {
			$stat = fstat( $handle );
			if ( ! is_array( $stat ) || ( $stat['mode'] & 0170000 ) !== 0100000 || $stat['dev'] !== $before['dev'] || $stat['ino'] !== $before['ino'] || $stat['size'] < 1 || $stat['size'] > 32 * 1024 * 1024 ) {
				$report['reason'] = 'local_original_size_out_of_range';
				return $report;
			}
			$hash = hash_init( 'sha256' );
			$read = hash_update_stream( $hash, $handle, $stat['size'] + 1 );
			$after = fstat( $handle );
			clearstatcache( true );
			$current = @lstat( $path );
			if ( $read !== $stat['size'] || ! is_array( $after ) || ! is_array( $current ) || ( $current['mode'] & 0170000 ) !== 0100000 || $after['dev'] !== $stat['dev'] || $after['ino'] !== $stat['ino'] || $current['dev'] !== $stat['dev'] || $current['ino'] !== $stat['ino'] || $after['size'] !== $stat['size'] || $current['size'] !== $stat['size'] || $after['mtime'] !== $stat['mtime'] || $after['ctime'] !== $stat['ctime'] || $current['mtime'] !== $stat['mtime'] || $current['ctime'] !== $stat['ctime'] || is_link( $file ) || realpath( $file ) !== $path ) {
				$report['reason'] = 'local_original_changed_during_read';
				return $report;
			}
			$report['sha256'] = hash_final( $hash );
			$report['verified_local_bytes'] = true;
			$report['matches_expected'] = null === $expected ? null : hash_equals( $expected, $report['sha256'] );
			$report['bytes'] = $read;
			$report['reason'] = null;
			return $report;
		} finally {
			fclose( $handle );
		}
	}

	/**
	 * Import a bounded document/video from a host-provided file reference.
	 * Do not execute or render the file, and never persist its signed URL.
	 *
	 * @param array $a Validated tool arguments.
	 * @return array Attachment and readback report.
	 */
	private static function import_document( $a ) {
		if ( ! defined( 'WP_MCP_ALLOW_DOCUMENT_IMPORT' ) || true !== WP_MCP_ALLOW_DOCUMENT_IMPORT || ! current_user_can( 'upload_files' ) ) {
			throw new Exception( 'Document import requires owner opt-in and upload permission.' );
		}
		$file = $a['file'] ?? null;
		$expected = $a['expected_sha256'] ?? null;
		if ( ! is_array( $file ) || ! is_string( $file['file_id'] ?? null ) || strlen( $file['file_id'] ) < 1 || strlen( $file['file_id'] ) > 256 || ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) {
			throw new Exception( 'Valid file reference and SHA-256 required.' );
		}
		$url = self::validate_url( $file['download_url'] ?? '', true );
		$max = min( 16 * 1024 * 1024, (int) wp_max_upload_size() );
		if ( $max < 1 || ! class_exists( 'finfo' ) ) {
			throw new Exception( 'Document validation unavailable.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = wp_tempnam( 'mcp-document' );
		if ( ! is_string( $tmp ) || '' === $tmp ) {
			throw new Exception( 'Temporary file unavailable.' );
		}
		try {
			$r = wp_safe_remote_get( $url, array( 'timeout' => 30, 'redirection' => 0, 'sslverify' => true, 'stream' => true, 'filename' => $tmp, 'limit_response_size' => $max + 1, 'headers' => array( 'Accept' => 'application/pdf,video/mp4' ) ) );
			clearstatcache( true, $tmp );
			$size = filesize( $tmp );
			if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) || ! is_int( $size ) || $size < 12 || $size > $max ) {
				throw new Exception( 'Document download failed or exceeds size limit.' );
			}
			$digest = hash_file( 'sha256', $tmp );
			if ( ! is_string( $digest ) || ! hash_equals( $expected, $digest ) ) {
				throw new Exception( 'Downloaded file SHA-256 mismatch.' );
			}
			$a['filename'] = $a['filename'] ?? $file['file_name'] ?? 'mcp-document';
			return self::store_document( $tmp, $size, $digest, $a, 'chatgpt_document_bytes' );
		} finally {
			if ( is_file( $tmp ) ) {
				wp_delete_file( $tmp );
			}
		}
	}

	/** Validate and store a private document through native media APIs. */
	private static function store_document( $tmp, $size, $digest, $a, $transfer ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$info = new finfo( FILEINFO_MIME_TYPE );
		$mime = $info->file( $tmp );
		$head = file_get_contents( $tmp, false, null, 0, 12 );
		$allowed = array( 'application/pdf' => 'pdf', 'video/mp4' => 'mp4' );
		if ( ! is_string( $head ) || ! is_string( $mime ) || ! isset( $allowed[ $mime ] ) || ( 'application/pdf' === $mime && 0 !== strpos( $head, '%PDF-' ) ) || ( 'video/mp4' === $mime && 'ftyp' !== substr( $head, 4, 4 ) ) ) {
			throw new Exception( 'Only actual PDF and MP4 files are accepted.' );
		}
		$provided_name = $a['filename'] ?? 'mcp-document';
		if ( ! is_string( $provided_name ) || strlen( $provided_name ) > 240 ) {
			throw new Exception( 'Invalid file name.' );
		}
		$base = sanitize_file_name( pathinfo( sanitize_file_name( $provided_name ), PATHINFO_FILENAME ) );
		$name = ( '' === $base ? 'mcp-document' : $base ) . '.' . $allowed[ $mime ];
		$native = wp_check_filetype_and_ext( $tmp, $name, get_allowed_mime_types() );
		if ( $mime !== ( $native['type'] ?? null ) || $allowed[ $mime ] !== ( $native['ext'] ?? null ) ) {
			throw new Exception( 'File type denied by WordPress upload policy.' );
		}
		$fields = array( 'post_title' => sanitize_text_field( $a['title'] ?? $base ), 'post_excerpt' => sanitize_textarea_field( $a['caption'] ?? '' ), 'post_content' => sanitize_textarea_field( $a['description'] ?? '' ), 'post_status' => 'inherit', 'post_mime_type' => $mime );
		$upload = array( 'name' => $name, 'tmp_name' => $tmp, 'size' => $size, 'error' => UPLOAD_ERR_OK, 'type' => $mime );
		$stored = wp_handle_sideload( $upload, array( 'test_form' => false, 'mimes' => array( $allowed[ $mime ] => $mime ) ) );
		if ( ! empty( $stored['error'] ) || empty( $stored['file'] ) || $mime !== ( $stored['type'] ?? null ) ) {
			throw new Exception( 'Native document upload failed; inspect before retrying.' );
		}
		$id = wp_insert_attachment( wp_slash( $fields ), $stored['file'], 0, true );
		if ( is_wp_error( $id ) || ! $id ) {
			// Do not delete an ambiguous provider-owned path after a failed insert.
			throw new Exception( 'Native attachment creation failed; inspect uploads before retrying.' );
		}
		return array( 'attachment' => WordPress_MCP_Bridge::media_data( get_post( $id ) ), 'source_sha256' => $digest, 'local_verification' => self::verify_media_file( $id, $digest ), 'malware_scanned' => false, 'preview_generated' => false, 'transfer' => $transfer );
	}

	/** Owner-opt-in bounded sequential resumable uploads. */
	private static function chunk_operation( $name, $a ) {
		if ( ! defined( 'WP_MCP_ALLOW_DOCUMENT_IMPORT' ) || true !== WP_MCP_ALLOW_DOCUMENT_IMPORT || ! current_user_can( 'upload_files' ) || ! class_exists( 'finfo' ) ) {
			throw new Exception( 'Document import requires owner opt-in and upload permission.' );
		}
		$principal = WordPress_MCP_Bridge::media_principal();
		if ( ! is_string( $principal ) || ! preg_match( '/^[a-f0-9]{64}$/D', $principal ) ) {
			throw new Exception( 'Authenticated media session required.' );
		}
		$max = min( 32 * 1024 * 1024, (int) wp_max_upload_size() );
		if ( 'wp_start_media_upload' === $name ) {
			$size = $a['bytes'] ?? null;
			$digest = $a['sha256'] ?? null;
			$filename = $a['filename'] ?? null;
			if ( ! is_int( $size ) || $size < 12 || $size > $max || ! is_string( $digest ) || ! preg_match( '/^[a-f0-9]{64}$/D', $digest ) || ! is_string( $filename ) || strlen( $filename ) > 240 || ! in_array( strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ), array( 'pdf', 'mp4' ), true ) ) {
				throw new Exception( 'Invalid upload size, type or checksum.' );
			}
			$file = WP_MCP_Temp::create();
			try {
				$state = array( 'type' => 'chunked_document_v2', 'principal' => $principal, 'user_id' => get_current_user_id(), 'bytes' => $size, 'sha256' => $digest, 'filename' => sanitize_file_name( $filename ), 'title' => sanitize_text_field( $a['title'] ?? '' ), 'expires' => time() + HOUR_IN_SECONDS, 'status' => 'receiving' );
				WP_MCP_Temp::save_state( $file, $state );
				return array( 'upload_id' => WP_MCP_Temp::lease_id( $file ), 'received_bytes' => 0, 'total_bytes' => $size, 'chunk_max_bytes' => 524288, 'expires_utc' => gmdate( 'c', $state['expires'] ) );
			} catch ( Throwable $e ) {
				WP_MCP_Temp::release( $file );
				throw $e;
			} finally {
				WP_MCP_Temp::pause( $file );
			}
		}
		$file = WP_MCP_Temp::resume( $a['upload_id'] ?? '' );
		try {
			$state = WP_MCP_Temp::load_state( $file );
			if ( 'chunked_document_v2' !== ( $state['type'] ?? null ) || ! is_string( $state['principal'] ?? null ) || ! hash_equals( $state['principal'], $principal ) || get_current_user_id() !== ( $state['user_id'] ?? null ) || time() >= ( $state['expires'] ?? 0 ) ) {
				throw new Exception( 'Upload lease unavailable.' );
			}
			if ( 'wp_cancel_media_upload' === $name ) {
				if ( 'receiving' !== $state['status'] ) {
					throw new Exception( 'Upload already finalized or requires review.' );
				}
				WP_MCP_Temp::release( $file );
				return array( 'cancelled' => true );
			}
			if ( 'complete' === $state['status'] && 'wp_get_media_upload' === $name ) {
				return array( 'status' => 'complete', 'result' => $state['result'] );
			}
			if ( 'receiving' !== $state['status'] ) {
				throw new Exception( 'Upload requires review before retrying.' );
			}
			clearstatcache( true, $file );
			$received = is_file( $file ) ? filesize( $file ) : false;
			if ( ! is_int( $received ) || $received < 0 || $received > $state['bytes'] || $state['bytes'] > $max ) {
				throw new Exception( 'Invalid upload state.' );
			}
			if ( 'wp_append_media_chunk' === $name ) {
				$offset = $a['offset'] ?? null;
				$encoded = $a['base64'] ?? null;
				$chunk = is_string( $encoded ) && strlen( $encoded ) <= 699052 ? base64_decode( $encoded, true ) : false;
				if ( ! is_int( $offset ) || $offset < 0 || ! is_string( $chunk ) || strlen( $chunk ) < 1 || strlen( $chunk ) > 524288 || $offset + strlen( $chunk ) > $state['bytes'] || ! is_string( $a['chunk_sha256'] ?? null ) || ! hash_equals( hash( 'sha256', $chunk ), $a['chunk_sha256'] ) ) {
					throw new Exception( 'Invalid upload chunk.' );
				}
				if ( $offset < $received && $offset + strlen( $chunk ) <= $received ) {
					$existing = file_get_contents( $file, false, null, $offset, strlen( $chunk ) );
					if ( ! is_string( $existing ) || ! hash_equals( $chunk, $existing ) ) {
						throw new Exception( 'Upload chunk conflicts with stored bytes.' );
					}
				} elseif ( $offset === $received ) {
					$fh = fopen( $file, 'r+b' );
					if ( ! $fh ) {
						throw new Exception( 'Upload payload unavailable.' );
					}
					try {
						if ( 0 !== fseek( $fh, $received ) || fwrite( $fh, $chunk ) !== strlen( $chunk ) || ! fflush( $fh ) || ( function_exists( 'fsync' ) && ! fsync( $fh ) ) ) {
							throw new Exception( 'Upload write incomplete; read status before retrying.' );
						}
					} finally {
						fclose( $fh );
					}
					clearstatcache( true, $file );
					$next_size = $received + strlen( $chunk );
					$written = is_file( $file ) && ! is_link( $file ) && filesize( $file ) === $next_size ? file_get_contents( $file, false, null, $received, strlen( $chunk ) ) : false;
					if ( ! is_string( $written ) || ! hash_equals( $chunk, $written ) ) {
						throw new Exception( 'Upload chunk readback failed; inspect stored bytes before retrying.' );
					}
					$received = $next_size;
				} else {
					throw new Exception( 'Upload offset mismatch; read status before retrying.' );
				}
			} elseif ( 'wp_finish_media_upload' === $name ) {
				$digest = $received === $state['bytes'] && ! is_link( $file ) ? hash_file( 'sha256', $file ) : false;
				if ( ! is_string( $digest ) || ! hash_equals( $state['sha256'], $digest ) ) {
					throw new Exception( 'Upload incomplete or SHA-256 mismatch.' );
				}
				$state['status'] = 'committing';
				WP_MCP_Temp::save_state( $file, $state );
				clearstatcache( true, $file );
				if ( ! is_file( $file ) || is_link( $file ) || filesize( $file ) !== $received || hash_file( 'sha256', $file ) !== $digest ) {
					throw new Exception( 'Upload payload changed after commit preparation; manual review required.' );
				}
				$result = self::store_document( $file, $received, $digest, $state, 'chunked_document_bytes' );
				$state['status'] = 'complete';
				$state['result'] = $result;
				WP_MCP_Temp::save_state( $file, $state );
				return $result;
			} elseif ( 'wp_get_media_upload' !== $name ) {
				throw new Exception( 'Unknown transfer tool.' );
			}
			return array( 'status' => 'receiving', 'received_bytes' => $received, 'total_bytes' => $state['bytes'], 'progress_percent' => round( 100 * $received / $state['bytes'], 2 ), 'expires_utc' => gmdate( 'c', $state['expires'] ) );
		} finally {
			WP_MCP_Temp::pause( $file );
		}
	}

	public static function dispatch( $n, $a ) {
		if ( in_array( $n, array( 'wp_start_media_upload', 'wp_append_media_chunk', 'wp_get_media_upload', 'wp_finish_media_upload', 'wp_cancel_media_upload' ), true ) ) {
			return self::chunk_operation( $n, $a );
		}
		if ( 'wp_import_chatgpt_document' === $n ) {
			return self::import_document( $a );
		}
		if ( 'wp_verify_media_file' === $n ) {
			return self::verify_media_file( $a['id'], $a['expected_sha256'] ?? null );
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			throw new Exception( 'Upload permission required.' );
		}
		$chatgpt = $n === 'wp_import_chatgpt_image';
		if ( ! $chatgpt && $n !== 'wp_import_image_url' ) {
			throw new Exception( 'Unknown transfer tool.' );
		}
		if ( $chatgpt ) {
			$file = $a['file'];
			if ( ! is_array( $file ) || ! is_string( $file['file_id'] ?? null ) || strlen( $file['file_id'] ) < 1 || strlen( $file['file_id'] ) > 256 ) {
				throw new Exception( 'Valid host file reference required.' );
			}
			$url = $file['download_url'] ?? '';
		} else {
			$url  = $a['url'];
			$file = array();}
		$url     = self::validate_url( $url, $chatgpt );
		$address = $chatgpt ? null : self::external_dns( $url );
		$alt     = trim( sanitize_text_field( $a['alt'] ?? '' ) );
		if ( $alt === '' ) {
			throw new Exception( 'Meaningful ALT required.' );
		}
		// URL may contain a temporary signed credential. Never persist or echo it.
		if ( $chatgpt ) {
			// Preserve the host-controlled ChatGPT file-reference integration.
			$r = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 15,
					'redirection'         => 0,
					'sslverify'           => true,
					'limit_response_size' => 5 * 1024 * 1024 + 1,
					'headers'             => array( 'Accept' => 'image/jpeg,image/png,image/webp' ),
				)
			);
			if ( is_wp_error( $r ) || wp_remote_retrieve_response_code( $r ) !== 200 ) {
				throw new Exception( 'File could not be downloaded; request a fresh file reference.' );
			}
			$bytes = wp_remote_retrieve_body( $r );
		} else {
			$bytes = self::pinned_download( $url, $address );
		}
		if ( ! is_string( $bytes ) || strlen( $bytes ) < 1 || strlen( $bytes ) > 5 * 1024 * 1024 ) {
			throw new Exception( 'Invalid image size; maximum 5 MiB.' );
		}
		$digest = hash( 'sha256', $bytes );
		if ( isset( $a['expected_sha256'] ) && ( ! is_string( $a['expected_sha256'] ) || ! hash_equals( $digest, $a['expected_sha256'] ) ) ) {
			throw new Exception( 'Downloaded file SHA-256 mismatch.' );
		}
		$image = @getimagesizefromstring( $bytes );
		$ext   = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		$mime  = $image['mime'] ?? '';
		if ( ! isset( $ext[ $mime ] ) ) {
			throw new Exception( 'Actual image must be JPEG, PNG or WebP.' );
		}
		$filename = sanitize_file_name( $a['filename'] ?? $file['file_name'] ?? 'chatgpt-image' );
		$base     = pathinfo( $filename, PATHINFO_FILENAME );
		if ( $base === '' ) {
			$base = 'mcp-image';
		}
		$data = array(
			'filename' => $base . '.' . $ext[ $mime ],
			'base64'   => base64_encode( $bytes ),
			'alt'      => $alt,
		);
		foreach ( array( 'title', 'caption', 'description' ) as $k ) {
			if ( isset( $a[ $k ] ) ) {
				$data[ $k ] = sanitize_textarea_field( $a[ $k ] );
			}
		}
		try {
			$result = WP_MCP_Store_Tools::dispatch( 'wp_upload_image', $data );} catch ( Throwable $e ) {
			throw new Exception( 'Native media import failed; verify image type, dimensions and upload permission.' );}
			if ( empty( $result['id'] ) || ! wp_attachment_is_image( $result['id'] ) ) {
				throw new Exception( 'Native image readback failed.' );
			}
			return array(
				'attachment' => $result,
				'transfer'   => 'actual_image_bytes',
				'sha256'     => $digest,
				'local_verification' => self::verify_media_file( (int) $result['id'], $digest ),
				'source'     => $chatgpt ? 'chatgpt_file_reference' : 'approved_image_host',
			);
	}
}
