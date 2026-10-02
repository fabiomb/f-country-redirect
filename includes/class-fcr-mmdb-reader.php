<?php
/**
 * Pure-PHP MMDB (MaxMind DB v2) reader for ipinfo.io and MaxMind GeoLite2 files.
 *
 * Adapted from the wp-secure plugin. Reads the binary search tree and the data
 * section on demand from an open file handle (fseek/fread), like MaxMind's
 * official pure-PHP reader: opening the file only reads the metadata at its end,
 * so memory use does not depend on the database size. No MySQL import.
 *
 * Pointer resolution is scoped per section (metadata pointers are relative to the
 * metadata start; data pointers to the data section start).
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

	/** Metadata lives at the end of the file and is searched only in this many bytes. */
	const METADATA_MAX_SIZE = 131072;

	/** Size of the 16 zero bytes between the search tree and the data section. */
	const DATA_SECTION_SEPARATOR = 16;

	/** Max nesting / pointer-following depth while decoding (guards corrupt files). */
	const MAX_DEPTH = 64;

	/** Read cache: block size in bytes and number of blocks kept (max 128 KB). */
	const BLOCK_SIZE = 4096;
	const MAX_BLOCKS = 32;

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

	/** @var resource|null Open read-only handle to the .mmdb file. */
	private $fh;

	/** @var int File size in bytes. */
	private $size;

	/** @var array */
	private $metadata;

	/** @var int */
	private $record_size;

	/** @var int */
	private $node_count;

	/** @var int */
	private $node_byte_size;

	/** @var int Size of the binary search tree in bytes. */
	private $search_tree_size;

	/** @var int Offset of the data section. */
	private $data_start;

	/** @var int Offset where the data section ends (start of the metadata marker). */
	private $data_end;

	/** @var int */
	private $ip_version;

	/** @var int|null Node where IPv4 addresses start in an IPv6 tree (cached). */
	private $ipv4_start = null;

	/** @var int Pointer base for the section currently being decoded. */
	private $pointer_base = 0;

	/** @var int End offset (exclusive) of the section currently being decoded. */
	private $section_end = 0;

	/** @var string[] Cached file blocks, keyed by block index (FIFO). */
	private $blocks = array();

	/**
	 * Open an MMDB file and parse its metadata.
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
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$fh = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $fh ) {
			throw new RuntimeException( 'Failed to open MMDB file.' );
		}
		$this->fh = $fh;
		// Random access: without this every seek+read pulls a full 8 KB stream chunk.
		stream_set_read_buffer( $fh, 0 );

		try {
			$this->read_metadata();
		} catch ( RuntimeException $e ) {
			$this->close();
			throw $e;
		}
	}

	/**
	 * Close the file handle.
	 */
	public function __destruct() {
		$this->close();
	}

	/**
	 * Close the file handle (idempotent).
	 *
	 * @return void
	 */
	public function close() {
		if ( is_resource( $this->fh ) ) {
			fclose( $this->fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		$this->fh     = null;
		$this->blocks = array();
	}

	/**
	 * Look up an IP and return its record (map) or null.
	 *
	 * Returns null for unknown/invalid addresses, for IPv6 addresses on an IPv4-only
	 * database and when the file turns out to be corrupt.
	 *
	 * @param string $ip IPv4 or IPv6 address.
	 * @return array|null
	 */
	public function lookup( $ip ) {
		$packed = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $packed || ! is_resource( $this->fh ) ) {
			return null;
		}
		$len = strlen( $packed );
		if ( 16 === $len && 4 === $this->ip_version ) {
			return null; // IPv6 address on an IPv4-only database.
		}

		try {
			$node = ( 4 === $len ) ? $this->ipv4_start_node() : 0;
			$bits = $len * 8;

			for ( $i = 0; $i < $bits && $node < $this->node_count; $i++ ) {
				$bit  = 1 & ( ord( $packed[ $i >> 3 ] ) >> ( 7 - ( $i % 8 ) ) );
				$node = $this->read_node( $node, $bit );
			}

			if ( $node <= $this->node_count ) {
				return null; // Empty leaf (=== node_count) or a tree without a leaf.
			}

			$offset = $node - $this->node_count + $this->search_tree_size;
			if ( $offset < $this->data_start || $offset >= $this->data_end ) {
				throw new RuntimeException( 'MMDB search tree is corrupt.' );
			}

			$this->pointer_base = $this->data_start;
			$this->section_end  = $this->data_end;
			$decoded            = $this->decode( $offset, 0 );
			return is_array( $decoded[0] ) ? $decoded[0] : null;
		} catch ( RuntimeException $e ) {
			return null;
		}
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
	 * Node where the IPv4 subtree starts: 0 in an IPv4 tree, after 96 zero bits
	 * (::/96) in an IPv6 tree. Computed once per reader.
	 *
	 * @return int
	 * @throws RuntimeException On read errors.
	 */
	private function ipv4_start_node() {
		if ( 4 === $this->ip_version ) {
			return 0;
		}
		if ( null === $this->ipv4_start ) {
			$node = 0;
			for ( $i = 0; $i < 96 && $node < $this->node_count; $i++ ) {
				$node = $this->read_node( $node, 0 );
			}
			$this->ipv4_start = $node;
		}
		return $this->ipv4_start;
	}

	/**
	 * Parse the metadata located after the trailing marker (searched only in the
	 * last METADATA_MAX_SIZE bytes) and validate the tree layout.
	 *
	 * @return void
	 * @throws RuntimeException On invalid metadata.
	 */
	private function read_metadata() {
		$tail_len   = min( $this->size, self::METADATA_MAX_SIZE );
		$tail_start = $this->size - $tail_len;
		$tail       = $this->read( $tail_start, $tail_len );
		$marker     = strrpos( $tail, self::METADATA_MARKER );
		if ( false === $marker ) {
			throw new RuntimeException( 'MMDB metadata marker not found.' );
		}
		$this->data_end     = $tail_start + $marker;
		$meta_start         = $this->data_end + strlen( self::METADATA_MARKER );
		$this->pointer_base = $meta_start;
		$this->section_end  = $this->size;
		$decoded            = $this->decode( $meta_start, 0 );
		$this->metadata     = $decoded[0];

		if ( ! is_array( $this->metadata ) || ! isset( $this->metadata['record_size'], $this->metadata['node_count'] ) ) {
			throw new RuntimeException( 'Invalid MMDB metadata.' );
		}

		$this->record_size = (int) $this->metadata['record_size'];
		$this->node_count  = (int) $this->metadata['node_count'];
		$this->ip_version  = (int) ( $this->metadata['ip_version'] ?? 6 );
		if ( ! in_array( $this->record_size, array( 24, 28, 32 ), true ) ) {
			throw new RuntimeException( 'Unsupported MMDB record size.' );
		}
		if ( 4 !== $this->ip_version && 6 !== $this->ip_version ) {
			throw new RuntimeException( 'Unsupported MMDB IP version.' );
		}

		$this->node_byte_size   = intdiv( $this->record_size, 4 );
		$this->search_tree_size = $this->node_count * $this->node_byte_size;
		$this->data_start       = $this->search_tree_size + self::DATA_SECTION_SEPARATOR;
		if ( $this->node_count < 1 || $this->data_start > $this->data_end ) {
			throw new RuntimeException( 'Invalid MMDB search tree size.' );
		}
		$this->pointer_base = $this->data_start;
		$this->section_end  = $this->data_end;
	}

	/**
	 * Read bytes at an absolute offset, with bounds checks.
	 *
	 * @param int $offset Byte offset.
	 * @param int $length Number of bytes.
	 * @return string
	 * @throws RuntimeException When the range is outside the file or the read fails.
	 */
	private function read( $offset, $length ) {
		if ( 0 === $length ) {
			return '';
		}
		if ( $offset < 0 || $length < 0 || $offset + $length > $this->size ) {
			throw new RuntimeException( 'MMDB read out of bounds.' );
		}
		$first = intdiv( $offset, self::BLOCK_SIZE );
		$last  = intdiv( $offset + $length - 1, self::BLOCK_SIZE );
		if ( $last - $first > 1 ) {
			return $this->read_raw( $offset, $length ); // Large read: skip the block cache.
		}
		$bytes = $this->block( $first );
		if ( $last !== $first ) {
			$bytes .= $this->block( $last );
		}
		return substr( $bytes, $offset - $first * self::BLOCK_SIZE, $length );
	}

	/**
	 * Aligned block of the file, kept in a small FIFO cache: a lookup makes many tiny
	 * reads (tree nodes, control bytes, keys shared by every record) close together.
	 *
	 * @param int $index Block index.
	 * @return string
	 * @throws RuntimeException When the read fails.
	 */
	private function block( $index ) {
		if ( isset( $this->blocks[ $index ] ) ) {
			return $this->blocks[ $index ];
		}
		if ( count( $this->blocks ) >= self::MAX_BLOCKS ) {
			unset( $this->blocks[ array_key_first( $this->blocks ) ] );
		}
		$start                  = $index * self::BLOCK_SIZE;
		$this->blocks[ $index ] = $this->read_raw( $start, min( self::BLOCK_SIZE, $this->size - $start ) );
		return $this->blocks[ $index ];
	}

	/**
	 * Read bytes straight from the file.
	 *
	 * @param int $offset Byte offset (already bounds-checked).
	 * @param int $length Number of bytes (> 0).
	 * @return string
	 * @throws RuntimeException When the read fails.
	 */
	private function read_raw( $offset, $length ) {
		if ( ! is_resource( $this->fh ) || 0 !== fseek( $this->fh, $offset ) ) {
			throw new RuntimeException( 'MMDB seek failed.' );
		}
		$bytes = fread( $this->fh, $length ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( false === $bytes || strlen( $bytes ) !== $length ) {
			throw new RuntimeException( 'MMDB read failed.' );
		}
		return $bytes;
	}

	/**
	 * Read one record (left/right) from a tree node.
	 *
	 * @param int $node      Node index.
	 * @param int $direction 0 (left) or 1 (right).
	 * @return int
	 * @throws RuntimeException On unsupported record size or read errors.
	 */
	private function read_node( $node, $direction ) {
		$bytes = $this->read( $node * $this->node_byte_size, $this->node_byte_size );

		switch ( $this->record_size ) {
			case 24:
				return $this->to_int( substr( $bytes, 0 === $direction ? 0 : 3, 3 ) );
			case 28:
				$middle = ord( $bytes[3] );
				if ( 0 === $direction ) {
					return ( ( $middle >> 4 ) << 24 ) | $this->to_int( substr( $bytes, 0, 3 ) );
				}
				return ( ( $middle & 0x0F ) << 24 ) | $this->to_int( substr( $bytes, 4, 3 ) );
			case 32:
				return $this->to_int( substr( $bytes, 0 === $direction ? 0 : 4, 4 ) );
			default:
				throw new RuntimeException( 'Unsupported MMDB record size.' );
		}
	}

	/**
	 * Decode a value at an offset of the current section.
	 *
	 * @param int $offset Byte offset.
	 * @param int $depth  Current nesting / pointer depth.
	 * @return array [value, next_offset]
	 * @throws RuntimeException On corrupt data.
	 */
	private function decode( $offset, $depth ) {
		if ( $depth > self::MAX_DEPTH ) {
			throw new RuntimeException( 'MMDB data nested too deeply (pointer loop?).' );
		}
		if ( $offset < 0 || $offset >= $this->section_end ) {
			throw new RuntimeException( 'MMDB data offset out of bounds.' );
		}

		$ctrl = ord( $this->read( $offset, 1 ) );
		$type = $ctrl >> 5;
		++$offset;

		if ( 0 === $type ) {
			$type = ord( $this->read( $offset, 1 ) ) + 7;
			++$offset;
		}

		if ( self::TYPE_POINTER === $type ) {
			return $this->decode_pointer( $ctrl, $offset, $depth );
		}

		$size = $ctrl & 0x1F;
		if ( $size >= 29 ) {
			$read    = $size - 28;
			$add     = $this->to_int( $this->read( $offset, $read ) );
			$offset += $read;
			if ( 1 === $read ) {
				$size = 29 + $add;
			} elseif ( 2 === $read ) {
				$size = 285 + $add;
			} else {
				$size = 65821 + $add;
			}
		}

		return $this->decode_typed( $type, $offset, $size, $depth );
	}

	/**
	 * Decode a value of a concrete type.
	 *
	 * @param int $type   Type id.
	 * @param int $offset Byte offset (after control bytes).
	 * @param int $size   Payload size (or entry count for maps/arrays).
	 * @param int $depth  Current nesting depth.
	 * @return array [value, next_offset]
	 * @throws RuntimeException On corrupt data.
	 */
	private function decode_typed( $type, $offset, $size, $depth ) {
		switch ( $type ) {
			case self::TYPE_MAP:
				// Each entry takes at least two bytes: a count beyond the section is corrupt.
				if ( $size * 2 > $this->section_end - $offset ) {
					throw new RuntimeException( 'MMDB map size out of bounds.' );
				}
				$map = array();
				for ( $i = 0; $i < $size; $i++ ) {
					$k = $this->decode( $offset, $depth + 1 );
					if ( ! is_string( $k[0] ) && ! is_int( $k[0] ) ) {
						throw new RuntimeException( 'MMDB map key is not a string.' );
					}
					$v            = $this->decode( $k[1], $depth + 1 );
					$map[ $k[0] ] = $v[0];
					$offset       = $v[1];
				}
				return array( $map, $offset );

			case self::TYPE_ARRAY:
				if ( $size > $this->section_end - $offset ) {
					throw new RuntimeException( 'MMDB array size out of bounds.' );
				}
				$arr = array();
				for ( $i = 0; $i < $size; $i++ ) {
					$v      = $this->decode( $offset, $depth + 1 );
					$arr[]  = $v[0];
					$offset = $v[1];
				}
				return array( $arr, $offset );

			case self::TYPE_UTF8:
			case self::TYPE_BYTES:
				return array( $this->read( $offset, $size ), $offset + $size );

			case self::TYPE_UINT16:
			case self::TYPE_UINT32:
			case self::TYPE_INT32:
				if ( $size > ( self::TYPE_UINT16 === $type ? 2 : 4 ) ) {
					throw new RuntimeException( 'MMDB integer size out of bounds.' );
				}
				$val = 0 === $size ? 0 : $this->to_int( $this->read( $offset, $size ) );
				if ( self::TYPE_INT32 === $type && $size > 0 && $val >= ( 1 << ( $size * 8 - 1 ) ) ) {
					$val -= ( 1 << ( $size * 8 ) );
				}
				return array( $val, $offset + $size );

			case self::TYPE_UINT64:
			case self::TYPE_UINT128:
				if ( $size > ( self::TYPE_UINT64 === $type ? 8 : 16 ) ) {
					throw new RuntimeException( 'MMDB integer size out of bounds.' );
				}
				// Decimal string: these may not fit a PHP int.
				return array( $this->to_decimal( $this->read( $offset, $size ) ), $offset + $size );

			case self::TYPE_DOUBLE:
				if ( 8 !== $size ) {
					throw new RuntimeException( 'MMDB double has an invalid size.' );
				}
				return array( unpack( 'E', $this->read( $offset, 8 ) )[1], $offset + 8 );

			case self::TYPE_FLOAT:
				if ( 4 !== $size ) {
					throw new RuntimeException( 'MMDB float has an invalid size.' );
				}
				return array( unpack( 'G', $this->read( $offset, 4 ) )[1], $offset + 4 );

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
	 * @param int $depth  Current nesting depth.
	 * @return array [value, next_offset]
	 * @throws RuntimeException On corrupt data.
	 */
	private function decode_pointer( $ctrl, $offset, $depth ) {
		$psize = ( ( $ctrl >> 3 ) & 0x03 ) + 1;
		$base  = $ctrl & 0x07;
		$bytes = $this->read( $offset, $psize );
		$next  = $offset + $psize;

		switch ( $psize ) {
			case 1:
				$ptr = ( $base << 8 ) | ord( $bytes );
				break;
			case 2:
				$ptr = ( ( $base << 16 ) | $this->to_int( $bytes ) ) + 2048;
				break;
			case 3:
				$ptr = ( ( $base << 24 ) | $this->to_int( $bytes ) ) + 526336;
				break;
			default:
				$ptr = $this->to_int( $bytes );
				break;
		}

		$resolved = $this->decode( $this->pointer_base + $ptr, $depth + 1 );
		return array( $resolved[0], $next );
	}

	/**
	 * Big-endian bytes to integer (up to 4 bytes).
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

	/**
	 * Big-endian unsigned bytes (any length) to a decimal string, without int overflow.
	 *
	 * @param string $bytes Raw bytes.
	 * @return string
	 */
	private function to_decimal( $bytes ) {
		$digits = array( 0 ); // Little-endian base-10 digits.
		$len    = strlen( $bytes );
		for ( $i = 0; $i < $len; $i++ ) {
			$carry = ord( $bytes[ $i ] );
			foreach ( $digits as $d => $digit ) {
				$value        = $digit * 256 + $carry;
				$digits[ $d ] = $value % 10;
				$carry        = intdiv( $value, 10 );
			}
			while ( $carry > 0 ) {
				$digits[] = $carry % 10;
				$carry    = intdiv( $carry, 10 );
			}
		}
		return implode( '', array_reverse( $digits ) );
	}
}
