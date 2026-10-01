<?php
/**
 * Pure-PHP MMDB (MaxMind DB v2) reader for ipinfo.io and MaxMind GeoLite2 files.
 *
 * Adapted from the wp-secure plugin. Reads the binary search tree directly from
 * the downloaded file — no MySQL import. Pointer resolution is scoped per section
 * (metadata pointers are relative to the metadata start; data pointers to the data
 * section start).
 *
 * @link https://maxmind.github.io/MaxMind-DB/
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Minimal MMDB reader focused on country lookups.
 */
class FCR_Mmdb_Reader {

	const METADATA_MARKER = "\xAB\xCD\xEFMaxMind.com";

	const TYPE_POINTER = 1;
	const TYPE_UTF8    = 2;
	const TYPE_DOUBLE  = 3;
	const TYPE_BYTES   = 4;
	const TYPE_UINT16  = 5;
	const TYPE_UINT32  = 6;
	const TYPE_MAP     = 7;
	const TYPE_INT32   = 8;
	const TYPE_UINT64  = 9;
	const TYPE_UINT128 = 10;
	const TYPE_ARRAY   = 11;
	const TYPE_BOOLEAN = 14;
	const TYPE_FLOAT   = 15;

	/** @var string Entire file loaded in memory (GeoLite2-Country ~5-10 MB; the default ipinfo country_asn.mmdb ~24 MB, see issue #13). */
	private $buf;

	/** @var int */
	private $size;

	/** @var array */
	private $metadata;

	/** @var int */
	private $record_size;

	/** @var int */
	private $node_count;

	/** @var int */
	private $node_byte_size;

	/** @var int */
	private $data_start;

	/** @var int */
	private $ip_version;

	/** @var int Pointer base for the section currently being decoded. */
	private $pointer_base = 0;

	/**
	 * Open and parse an MMDB file.
	 *
	 * @param string $path Absolute path to the .mmdb file.
	 * @throws RuntimeException When the file cannot be read or parsed.
	 */
	public function __construct( $path ) {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			throw new RuntimeException( 'MMDB file not readable.' );
		}
		$this->size = (int) filesize( $path );
		if ( $this->size < 512 ) {
			throw new RuntimeException( 'MMDB file too small.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$buf = file_get_contents( $path );
		if ( false === $buf ) {
			throw new RuntimeException( 'Failed to read MMDB file.' );
		}
		$this->buf = $buf;
		$this->read_metadata();
	}

	/**
	 * Look up an IP and return its record (map) or null.
	 *
	 * @param string $ip IPv4 or IPv6 address.
	 * @return array|null
	 */
	public function lookup( $ip ) {
		$packed = @inet_pton( $ip );
		if ( false === $packed ) {
			return null;
		}
		if ( 4 === strlen( $packed ) && 6 === $this->ip_version ) {
			$packed = str_repeat( "\x00", 12 ) . $packed; // IPv4-mapped IPv6.
		}

		$bits = strlen( $packed ) * 8;
		$node = 0;

		for ( $i = 0; $i < $bits; $i++ ) {
			if ( $node >= $this->node_count ) {
				break;
			}
			$byte = ord( $packed[ intdiv( $i, 8 ) ] );
			$bit  = 1 & ( $byte >> ( 7 - ( $i % 8 ) ) );
			$node = $this->read_node( $node, $bit );
		}

		if ( $node === $this->node_count ) {
			return null; // Empty leaf.
		}
		if ( $node > $this->node_count ) {
			$this->pointer_base = $this->data_start;
			$offset             = $node - $this->node_count - 16;
			$decoded            = $this->decode( $this->data_start + $offset );
			return is_array( $decoded[0] ) ? $decoded[0] : null;
		}
		return null;
	}

	/**
	 * Database build time (epoch) from metadata.
	 *
	 * @return int
	 */
	public function build_epoch() {
		return (int) ( $this->metadata['build_epoch'] ?? 0 );
	}

	/**
	 * Database type string from metadata.
	 *
	 * @return string
	 */
	public function database_type() {
		return (string) ( $this->metadata['database_type'] ?? 'unknown' );
	}

	/**
	 * Parse metadata located after the trailing marker.
	 *
	 * @return void
	 * @throws RuntimeException On invalid metadata.
	 */
	private function read_metadata() {
		$marker = strrpos( $this->buf, self::METADATA_MARKER );
		if ( false === $marker ) {
			throw new RuntimeException( 'MMDB metadata marker not found.' );
		}
		$meta_start         = $marker + strlen( self::METADATA_MARKER );
		$this->pointer_base = $meta_start;
		$decoded            = $this->decode( $meta_start );
		$this->metadata     = $decoded[0];

		if ( ! is_array( $this->metadata ) || ! isset( $this->metadata['record_size'], $this->metadata['node_count'] ) ) {
			throw new RuntimeException( 'Invalid MMDB metadata.' );
		}

		$this->record_size    = (int) $this->metadata['record_size'];
		$this->node_count     = (int) $this->metadata['node_count'];
		$this->ip_version     = (int) ( $this->metadata['ip_version'] ?? 6 );
		$this->node_byte_size = intdiv( $this->record_size, 4 );
		$this->data_start     = ( $this->node_count * $this->node_byte_size ) + 16;
		$this->pointer_base   = $this->data_start;
	}

	/**
	 * Read one record (left/right) from a tree node.
	 *
	 * @param int $node      Node index.
	 * @param int $direction 0 (left) or 1 (right).
	 * @return int
	 * @throws RuntimeException On unsupported record size.
	 */
	private function read_node( $node, $direction ) {
		$base = $node * $this->node_byte_size;

		switch ( $this->record_size ) {
			case 24:
				$off = 0 === $direction ? $base : $base + 3;
				return $this->to_int( substr( $this->buf, $off, 3 ) );
			case 28:
				$middle = ord( $this->buf[ $base + 3 ] );
				if ( 0 === $direction ) {
					return ( ( $middle >> 4 ) << 24 ) | $this->to_int( substr( $this->buf, $base, 3 ) );
				}
				return ( ( $middle & 0x0F ) << 24 ) | $this->to_int( substr( $this->buf, $base + 4, 3 ) );
			case 32:
				$off = 0 === $direction ? $base : $base + 4;
				return $this->to_int( substr( $this->buf, $off, 4 ) );
			default:
				throw new RuntimeException( 'Unsupported MMDB record size.' );
		}
	}

	/**
	 * Decode a value at an offset.
	 *
	 * @param int $offset Byte offset.
	 * @return array [value, next_offset]
	 */
	private function decode( $offset ) {
		$ctrl = ord( $this->buf[ $offset ] );
		$type = $ctrl >> 5;
		++$offset;

		if ( 0 === $type ) {
			$type = ord( $this->buf[ $offset ] ) + 7;
			++$offset;
		}

		if ( self::TYPE_POINTER === $type ) {
			return $this->decode_pointer( $ctrl, $offset );
		}

		$size = $ctrl & 0x1F;
		if ( $size >= 29 ) {
			$read = $size - 28;
			$add  = $this->to_int( substr( $this->buf, $offset, $read ) );
			$offset += $read;
			if ( 1 === $read ) {
				$size = 29 + $add;
			} elseif ( 2 === $read ) {
				$size = 285 + $add;
			} else {
				$size = 65821 + $add;
			}
		}

		return $this->decode_typed( $type, $offset, $size );
	}

	/**
	 * Decode a value of a concrete type.
	 *
	 * @param int $type   Type id.
	 * @param int $offset Byte offset (after control bytes).
	 * @param int $size   Payload size.
	 * @return array [value, next_offset]
	 */
	private function decode_typed( $type, $offset, $size ) {
		switch ( $type ) {
			case self::TYPE_MAP:
				$map = array();
				for ( $i = 0; $i < $size; $i++ ) {
					$k   = $this->decode( $offset );
					$v   = $this->decode( $k[1] );
					$map[ $k[0] ] = $v[0];
					$offset       = $v[1];
				}
				return array( $map, $offset );

			case self::TYPE_ARRAY:
				$arr = array();
				for ( $i = 0; $i < $size; $i++ ) {
					$v      = $this->decode( $offset );
					$arr[]  = $v[0];
					$offset = $v[1];
				}
				return array( $arr, $offset );

			case self::TYPE_UTF8:
			case self::TYPE_BYTES:
				return array( substr( $this->buf, $offset, $size ), $offset + $size );

			case self::TYPE_UINT16:
			case self::TYPE_UINT32:
			case self::TYPE_INT32:
				$val = 0 === $size ? 0 : $this->to_int( substr( $this->buf, $offset, $size ) );
				if ( self::TYPE_INT32 === $type && $size > 0 && $val >= ( 1 << ( $size * 8 - 1 ) ) ) {
					$val -= ( 1 << ( $size * 8 ) );
				}
				return array( $val, $offset + $size );

			case self::TYPE_UINT64:
			case self::TYPE_UINT128:
				return array( 0 === $size ? '0' : $this->to_int( substr( $this->buf, $offset, $size ) ), $offset + $size );

			case self::TYPE_DOUBLE:
				return array( unpack( 'E', substr( $this->buf, $offset, 8 ) )[1], $offset + 8 );

			case self::TYPE_FLOAT:
				return array( unpack( 'G', substr( $this->buf, $offset, 4 ) )[1], $offset + 4 );

			case self::TYPE_BOOLEAN:
				return array( 0 !== $size, $offset );

			default:
				return array( null, $offset + $size );
		}
	}

	/**
	 * Decode a pointer and resolve the value it references.
	 *
	 * @param int $ctrl   Control byte.
	 * @param int $offset Byte offset (after control byte).
	 * @return array [value, next_offset]
	 */
	private function decode_pointer( $ctrl, $offset ) {
		$psize = ( $ctrl >> 3 ) & 0x03;
		$base  = $ctrl & 0x07;

		switch ( $psize ) {
			case 0:
				$ptr = ( $base << 8 ) | ord( $this->buf[ $offset ] );
				$next = $offset + 1;
				break;
			case 1:
				$ptr = ( $base << 16 ) | ( ord( $this->buf[ $offset ] ) << 8 ) | ord( $this->buf[ $offset + 1 ] );
				$ptr += 2048;
				$next = $offset + 2;
				break;
			case 2:
				$ptr = ( $base << 24 ) | ( ord( $this->buf[ $offset ] ) << 16 ) | ( ord( $this->buf[ $offset + 1 ] ) << 8 ) | ord( $this->buf[ $offset + 2 ] );
				$ptr += 526336;
				$next = $offset + 3;
				break;
			default:
				$ptr  = $this->to_int( substr( $this->buf, $offset, 4 ) );
				$next = $offset + 4;
				break;
		}

		$resolved = $this->decode( $this->pointer_base + $ptr );
		return array( $resolved[0], $next );
	}

	/**
	 * Big-endian bytes to integer.
	 *
	 * @param string $bytes Raw bytes.
	 * @return int
	 */
	private function to_int( $bytes ) {
		$val = 0;
		$len = strlen( $bytes );
		for ( $i = 0; $i < $len; $i++ ) {
			$val = ( $val << 8 ) | ord( $bytes[ $i ] );
		}
		return $val;
	}
}
