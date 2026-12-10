<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Read-only metadata from the owner-operated local backup scheduler. */
final class WP_MCP_Backup_Dashboard {
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );}
	public static function menu() {
		add_options_page( 'MCP Backups', 'MCP نسخه‌های پشتیبان', 'manage_options', 'wp-mcp-backups', array( __CLASS__, 'page' ) );}
	private static function inside( $p, $root ) {
		return $p === $root || strpos( $p, $root . DIRECTORY_SEPARATOR ) === 0;}
	private static function root() {
		if ( ! defined( 'WP_MCP_BACKUP_STATUS_DIR' ) || ! is_string( WP_MCP_BACKUP_STATUS_DIR ) ) {
			return null;
		}
		clearstatcache( true );
		$p = WP_MCP_BACKUP_STATUS_DIR;
		if ( ! is_dir( $p ) || is_link( $p ) || realpath( $p ) !== $p || ( fileperms( $p ) & 0777 ) !== 0700 ) {
			throw new Exception( 'Private backup status directory unavailable.' );
		}
		$roots = array( realpath( ABSPATH ), realpath( WP_CONTENT_DIR ) );
		// Treat the server-provided document root as a filesystem identity,
		// never normalize it with a text sanitizer that changes path bytes.
		$document_root = $_SERVER['DOCUMENT_ROOT'] ?? '';
		if ( '' !== $document_root ) {
			if ( ! is_string( $document_root ) || strlen( $document_root ) > 4096 || false !== strpos( $document_root, "\0" ) ) {
				throw new Exception( 'Invalid server document root.' );
			}
			$roots[] = realpath( $document_root );
		}
		foreach ( $roots as $r ) {
			if ( ! is_string( $r ) || '' === $r || ! is_dir( $r ) ) {
				throw new Exception( 'Cannot verify public filesystem boundaries.' );
			}
			if ( $r === DIRECTORY_SEPARATOR || self::inside( $p, $r ) || self::inside( $r, $p ) ) {
				throw new Exception( 'Unsafe backup status directory.' );
			}
		}
		return $p;
	}
	private static function inventory() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		$root = self::root();
		if ( ! $root ) {
			return array( 'configured' => false );
		}
		$status = $root . '/.mcp-backup-status.json';
		clearstatcache( true );
		$s = null;
		if ( file_exists( $status ) || is_link( $status ) ) {
			$s = json_decode( WP_MCP_Stable_File::snapshot( $status, 8192 ), true, 8 );
			if ( ! is_array( $s ) || ( $s['schema'] ?? null ) !== 1 || ! in_array( $s['state'] ?? null, array( 'running', 'created', 'failed' ), true ) || ! is_int( $s['started_at'] ?? null ) || ! is_int( $s['interval_hours'] ?? null ) || $s['interval_hours'] < 1 || $s['interval_hours'] > 168 ) {
				throw new Exception( 'Invalid backup status.' );
			}
		}
		$last       = $s['last_success'] ?? null;
		$valid_name = function ( $n ) {
			return is_string( $n ) && preg_match( '/^wordpress-[0-9]{8}T[0-9]{6}Z-\.mcp-backup\.[A-Za-z0-9]+\.tar\.age$/D', $n );
		};
		$success    = null;
		if ( $last !== null ) {
			if ( ! is_array( $last ) || ! $valid_name( $last['archive'] ?? null ) || ! is_int( $last['bytes'] ?? null ) || $last['bytes'] < 1 || ! is_int( $last['finished_at'] ?? null ) || ! is_string( $last['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $last['sha256'] ) ) {
				throw new Exception( 'Invalid backup status.' );
			}
			$path    = $root . '/' . $last['archive'];
			$st      = @lstat( $path );
			$success = array(
				'archive'      => $last['archive'],
				'bytes'        => $last['bytes'],
				'finished_at'  => $last['finished_at'],
				'sha256'       => $last['sha256'],
				'size_matches' => WP_MCP_Stable_File::regular( $st ) && ! is_link( $path ) && $st['size'] === $last['bytes'],
			);
		}
		// Bounded scan, never open encrypted archive contents in PHP.
		$files     = array();
		$scanned   = 0;
		$truncated = false;
		foreach ( new DirectoryIterator( $root ) as $f ) {
			if ( ++$scanned > 500 ) {
				$truncated = true;
				break;}
			if ( ! $valid_name( $f->getFilename() ) || $f->isLink() || ! $f->isFile() ) {
				continue;
			}
			$files[] = array(
				'name'  => $f->getFilename(),
				'bytes' => $f->getSize(),
				'mtime' => $f->getMTime(),
			);
		}
		usort(
			$files,
			function ( $a, $b ) {
				return $b['mtime'] <=> $a['mtime'];
			}
		);
		return array(
			'configured' => true,
			'status'     => $s ? array(
				'state'          => $s['state'],
				'started_at'     => $s['started_at'],
				'interval_hours' => $s['interval_hours'],
			) : null,
			'last'       => $success,
			'files'      => array_slice( $files, 0, 50 ),
			'truncated'  => $truncated || count( $files ) > 50,
		);
	}
	// Host attestation is deliberately separate from a creation report.
	// The owner verifies the encrypted archive offline before setting this
	// exact digest in protected configuration; no key is exposed to PHP.
	public static function require_verified_backup( $digest ) {
		if ( ! is_string( $digest ) || ! preg_match( '/^[a-f0-9]{64}$/D', $digest ) || ! defined( 'WP_MCP_VERIFIED_BACKUP_SHA256' ) || ! is_string( WP_MCP_VERIFIED_BACKUP_SHA256 ) || ! hash_equals( WP_MCP_VERIFIED_BACKUP_SHA256, $digest ) ) {
			throw new WP_MCP_Public_Error( 'Host-verified full backup required.' );
		}
		$r    = self::inventory();
		$last = $r['last'] ?? null;
		if ( ! $last || ! $last['size_matches'] || ( $r['status']['state'] ?? null ) !== 'created' || ! hash_equals( $last['sha256'], $digest ) || $last['finished_at'] < time() - 3600 || $last['finished_at'] > time() ) {
			throw new WP_MCP_Public_Error( 'Recent host-verified full backup required.' );
		}
		return $last['sha256'];
	}
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		nocache_headers();
		echo '<div class="wrap" dir="rtl"><h1>نسخه‌های پشتیبان رمزگذاری‌شده MCP</h1><p>این پنل فقط اطلاعات گزارش میزبان را نمایش می‌دهد. دانلود، رمزگشایی، حذف یا بازگردانی زنده از مرورگر امکان‌پذیر نیست.</p>';
		try {
			$r = self::inventory();} catch ( Throwable $e ) {
			echo '<p>اطلاعات بکاپ در دسترس نیست؛ تنظیمات و مجوزهای میزبان را بررسی کنید.</p></div>';
			return;}
			if ( ! $r['configured'] ) {
				echo '<p>مدیر هاست باید مسیر خصوصی گزارش بکاپ را پیکربندی کند.</p></div>';
				return;}
			$s    = $r['status'];
			$last = $r['last'];
			if ( $s ) {
				echo '<p>آخرین وضعیت گزارش‌شده: ' . esc_html( $s['state'] ) . ' | زمان شروع UTC: ' . esc_html( gmdate( 'Y-m-d H:i:s', $s['started_at'] ) ) . ' | فاصله برنامه: ' . esc_html( $s['interval_hours'] ) . ' ساعت.</p>';
			} else {
				echo '<p>هنوز گزارش زمان‌بندی ثبت نشده است.</p>';
			}
			if ( $last ) {
				echo '<p>آخرین آرشیو گزارش‌شده: <code>' . esc_html( $last['archive'] ) . '</code> | اندازه ' . esc_html( size_format( $last['bytes'] ) ) . ' | زمان UTC ' . esc_html( gmdate( 'Y-m-d H:i:s', $last['finished_at'] ) ) . '</p><p>تطابق اندازه فایل: ' . esc_html( $last['size_matches'] ? 'بله' : 'خیر' ) . '</p><p>SHA-256 گزارش‌شده: <code>' . esc_html( $last['sha256'] ) . '</code></p>';
				if ( ! $last['size_matches'] || ( $s && time() - $last['finished_at'] > ( $s['interval_hours'] + 2 ) * HOUR_IN_SECONDS ) ) {
					echo '<div class="notice notice-warning inline"><p>آرشیو موجود نیست، اندازه تغییر کرده یا برنامه عقب افتاده است؛ میزبان را بررسی کنید.</p></div>';
				}
			}
			echo '<p>این وضعیت اثبات رمزگشایی یا موفقیت بازیابی نیست. اگر وضعیت running قدیمی مانده، احتمال توقف پردازش وجود دارد. زمان‌بندی واقعی در میزبان باید فعال و پایش شود.</p><table class="widefat striped"><thead><tr><th>آرشیو</th><th>اندازه</th><th>زمان فایل UTC</th></tr></thead><tbody>';
			foreach ( $r['files'] as $f ) {
				echo '<tr><td dir="ltr">' . esc_html( $f['name'] ) . '</td><td>' . esc_html( size_format( $f['bytes'] ) ) . '</td><td>' . esc_html( gmdate( 'Y-m-d H:i:s', $f['mtime'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( $r['truncated'] ) {
				echo '<p>فهرست محدود است؛ برای همه آرشیوها از میزبان استفاده کنید.</p>';
			}
			echo '</div>';
	}
}
