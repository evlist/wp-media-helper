<?php
// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

namespace WP_Media_Helper\Admin;

use DateTimeInterface;
use InvalidArgumentException;
use WP_Media_Helper\Index\DayIndex;
use WP_Media_Helper\MediaSource\FileTypes;

class MediaPanelState {

	private ?DayIndex $dayIndex;

	public static function resolveMediaType( string $filename ): string {
		return FileTypes::category( $filename );
	}

	/**
	 * @param array<int, string> $filePaths
	 * @return array<int, array<string, mixed>>
	 */
	public static function enrichFiles( array $filePaths, ?string $sourceId = null, ?string $date = null ): array {
		$entries = [];
		foreach ( $filePaths as $path ) {
			if ( ! is_string( $path ) || '' === trim( $path ) ) {
				continue;
			}

			$name = basename( $path );
			$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			$type = '' === $extension ? 'other' : $extension;

			$entries[] = [
				'id' => md5( $path ),
				'name' => $name,
				'path' => $path,
				'type' => $type,
				'media_type' => self::resolveMediaType( $name ),
				'source_id' => $sourceId,
				'date' => $date,
				'is_imported' => false,
				'is_attached_to_current_post' => false,
			];
		}

		return $entries;
	}

	/**
	 * Tells, for each item, whether the file can be imported and, when it cannot, why. The check is the
	 * one of the import, so that the panel does not offer an action that will fail.
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param callable(string): array{ext:string|false, type:string|false} $checker wp_check_filetype().
	 * @return array<int, array<string, mixed>>
	 */
	public static function markImportable( array $items, callable $checker ): array {
		foreach ( $items as $index => $item ) {
			$name    = (string) ( $item['name'] ?? '' );
			$blocker = FileTypes::importBlocker( $name, $checker( $name ) );
			if ( null !== $blocker ) {
				$items[ $index ]['can_import']      = false;
				$items[ $index ]['import_blocker'] = $blocker;
			}
		}

		return $items;
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, string> $selectedTypes
	 * @return array<int, array<string, mixed>>
	 */
	public static function filterByMediaType( array $items, array $selectedTypes ): array {
		return array_values( array_filter( $items, static function ( $item ) use ( $selectedTypes ): bool {
			if ( ! is_array( $item ) ) {
				return false;
			}

			$mediaType = (string) ( $item['media_type'] ?? self::resolveMediaType( (string) ( $item['name'] ?? $item['path'] ?? '' ) ) );
			return in_array( $mediaType, $selectedTypes, true );
		} ) );
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @return array<int, array<string, mixed>>
	 */
	public static function filterByFilename( array $items, string $query ): array {
		if ( '' === $query ) {
			return $items;
		}

		return array_values( array_filter( $items, static function ( $item ) use ( $query ): bool {
			if ( ! is_array( $item ) ) {
				return false;
			}

			$filename = (string) ( $item['name'] ?? $item['path'] ?? '' );
			$basename = basename( str_replace( '\\', '/', $filename ) );
			if ( function_exists( 'mb_stripos' ) ) {
				return false !== mb_stripos( $basename, $query, 0, 'UTF-8' );
			}

			return false !== stripos( $basename, $query );
		} ) );
	}

	/**
	 * @param array<int, array<string, mixed>|string> $current
	 * @param array<int, array<string, mixed>|string> $incoming
	 * @return array<int, array<string, mixed>>
	 */
	public static function mergeFiles( array $current, array $incoming ): array {
		$merged = [];
		foreach ( array_merge( $current, $incoming ) as $entry ) {
			if ( is_string( $entry ) ) {
				$normalized = self::enrichFiles( [ $entry ] );
				if ( [] === $normalized ) {
					continue;
				}
				$entry = $normalized[0];
			}

			if ( ! is_array( $entry ) ) {
				continue;
			}

			$path = (string) ( $entry['path'] ?? $entry['name'] ?? '' );
			if ( '' === $path ) {
				continue;
			}

			$id = (string) ( $entry['id'] ?? md5( $path ) );
			$merged[ $id ] = $entry;
		}

		return array_values( $merged );
	}

	/**
	 * The files of several sources in one order: by date and time (the date the plugin shows), then by name, as inside one source. The sort is
	 * stable, so files without a date keep the order they came in.
	 *
	 * @param array<int, array<string, mixed>> $files
	 * @return array<int, array<string, mixed>>
	 */
	public static function sortByDate( array $files ): array {
		usort(
			$files,
			static fn ( array $a, array $b ): int => [ (string) ( $a['effective_date'] ?? '' ), (string) ( $a['name'] ?? '' ) ] <=> [ (string) ( $b['effective_date'] ?? '' ), (string) ( $b['name'] ?? '' ) ]
		);

		return $files;
	}

	/**
	 * Items are matched to attachments by exact file identity, never by file
	 * name: two files with the same name in different directories are different
	 * media. The paths given here are the paths of the listed items.
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, string> $importedPaths
	 * @return array<int, array<string, mixed>>
	 */
	public static function setImportState( array $items, array $importedPaths ): array {
		return self::setFlag( $items, $importedPaths, 'is_imported' );
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, string> $attachedPaths
	 * @return array<int, array<string, mixed>>
	 */
	public static function setAttachmentState( array $items, array $attachedPaths ): array {
		return self::setFlag( $items, $attachedPaths, 'is_attached_to_current_post' );
	}

	/**
	 * Gives the imported items the identifiers of their attachments, so the panel can tell which
	 * one is the featured image of the post.
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param array<string, int[]>             $idsByPath Keyed by the path of the listed item.
	 * @return array<int, array<string, mixed>>
	 */
	public static function setAttachmentIds( array $items, array $idsByPath ): array {
		foreach ( $items as $index => $item ) {
			$ids = $idsByPath[ (string) ( $item['path'] ?? $item['name'] ?? '' ) ] ?? null;
			if ( is_array( $item ) && null !== $ids && [] !== $ids ) {
				$items[ $index ]['attachment_ids'] = $ids;
			}
		}

		return $items;
	}

	/**
	 * Applies the filters on the fields of the link (slice 042): a file stays when, for each filtered field, one of its values
	 * is selected. A link with no value in the field, and a file that is not attached to the current post (it has no link), match
	 * `_none`. Files attached the WordPress way (both mechanisms in use) match `_native`.
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, array<string, mixed>> $fields    As returned by `Fields::normalize()`.
	 * @param array<string, string[]>          $selection Selected values, keyed by field key.
	 * @param bool                             $cohabitation Both mechanisms are in use (the first filter also has `_native`).
	 * @return array<int, array<string, mixed>>
	 */
	public static function filterByLinkFields( array $items, array $fields, array $selection, bool $cohabitation = false ): array {
		$filtered   = [];
		$nativeKey  = null;
		foreach ( $fields as $field ) {
			$key = (string) $field['key'];
			if ( empty( $field['filter'] ) || ! isset( $selection[ $key ] ) ) {
				continue;
			}

			// With both mechanisms in use, the first filter also says which of the files attached the WordPress way are shown.
			$nativeKey = $cohabitation && null === $nativeKey ? $key : $nativeKey;
			$all       = array_merge( array_column( $field['options'], 'value' ), [ \WP_Media_Helper\Attachment\Fields::NONE ], $nativeKey === $key ? [ \WP_Media_Helper\Attachment\Fields::NATIVE ] : [] );
			// Everything selected filters nothing.
			if ( count( array_diff( $all, $selection[ $key ] ) ) > 0 ) {
				$filtered[ $key ] = $selection[ $key ];
			}
		}
		if ( [] === $filtered ) {
			return $items;
		}

		return array_values( array_filter( $items, static function ( $item ) use ( $filtered, $nativeKey ): bool {
			if ( ! is_array( $item ) ) {
				return false;
			}

			// A file that is not attached to this post has no link, so no value: it answers `_none`, like a link with no value. Selecting
			// only some values of a field therefore hides it; selecting `_none` (or everything) shows it, to attach it.
			if ( empty( $item['is_attached_to_current_post'] ) ) {
				foreach ( $filtered as $selected ) {
					if ( ! in_array( \WP_Media_Helper\Attachment\Fields::NONE, $selected, true ) ) {
						return false;
					}
				}

				return true;
			}

			// A file attached the WordPress way has no link data: it only answers the value `_native`.
			if ( ! empty( $item['attached_natively_only'] ) ) {
				return null === $nativeKey || ! isset( $filtered[ $nativeKey ] ) || in_array( \WP_Media_Helper\Attachment\Fields::NATIVE, $filtered[ $nativeKey ], true );
			}

			foreach ( $filtered as $key => $selected ) {
				$value  = is_array( $item['attachment_data'] ?? null ) ? ( $item['attachment_data'][ $key ] ?? null ) : null;
				$values = is_array( $value ) ? array_map( 'strval', $value ) : ( null === $value || '' === $value ? [] : [ (string) $value ] );
				$values = [] === $values ? [ \WP_Media_Helper\Attachment\Fields::NONE ] : $values;
				if ( [] === array_intersect( $values, $selected ) ) {
					return false;
				}
			}

			return true;
		} ) );
	}

	/**
	 * Marks the files that are attached to the current post only the WordPress way (`post_parent`) while another attachment
	 * method is in use: the method does not know them yet, and the panel offers to convert them.
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param string[]                         $paths Paths of the listed items.
	 * @return array<int, array<string, mixed>>
	 */
	public static function setNativeOnly( array $items, array $paths ): array {
		if ( [] === $paths ) {
			return $items;
		}

		$known = array_flip( $paths );
		foreach ( $items as $index => $item ) {
			if ( is_array( $item ) && isset( $known[ (string) ( $item['path'] ?? '' ) ] ) ) {
				$items[ $index ]['attached_natively_only'] = true;
			}
		}

		return $items;
	}

	/**
	 * Gives the files attached to the current post the data of their link (the declared fields of the
	 * attachment method: modes, position...), to show and to edit.
	 *
	 * @param array<int, array<string, mixed>>     $items
	 * @param array<string, array<string, mixed>> $dataByPath Keyed by the path of the listed item.
	 * @return array<int, array<string, mixed>>
	 */
	public static function setAttachmentData( array $items, array $dataByPath ): array {
		foreach ( $items as $index => $item ) {
			$data = $dataByPath[ (string) ( $item['path'] ?? '' ) ] ?? null;
			if ( is_array( $item ) && null !== $data && [] !== $data ) {
				$items[ $index ]['attachment_data'] = $data;
			}
		}

		return $items;
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @param array<string, array{post_id:int}> $otherPostByPath keyed by the path of the listed item
	 * @return array<int, array<string, mixed>>
	 */
	public static function setOtherPostState( array $items, array $otherPostByPath ): array {
		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$path = (string) ( $item['path'] ?? $item['name'] ?? '' );
			$info = $otherPostByPath[ $path ] ?? null;
			$items[ $index ]['is_attached_to_other_post'] = is_array( $info );
			$items[ $index ]['other_post_id'] = is_array( $info ) ? (int) ( $info['post_id'] ?? 0 ) : 0;
			if ( is_array( $info ) && isset( $info['post_ids'] ) && is_array( $info['post_ids'] ) ) {
				$items[ $index ]['other_post_ids'] = array_values( array_map( 'intval', $info['post_ids'] ) );
			}
		}

		return $items;
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, string> $paths
	 * @return array<int, array<string, mixed>>
	 */
	private static function setFlag( array $items, array $paths, string $flag ): array {
		$known = array_fill_keys( array_filter( $paths, 'is_string' ), true );

		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$path = (string) ( $item['path'] ?? $item['name'] ?? '' );
			$items[ $index ][ $flag ] = isset( $known[ $path ] );
		}

		return $items;
	}

	/**
	 * Resolves the single attachment_scope state ("unattached", "current", or
	 * "other") that an enriched item currently belongs to.
	 *
	 * @param array<string, mixed> $item
	 */
	public static function resolveAttachmentScopeState( array $item ): string {
		if ( ! empty( $item['is_attached_to_current_post'] ) ) {
			return 'current';
		}

		if ( ! empty( $item['is_attached_to_other_post'] ) ) {
			return 'other';
		}

		return 'unattached';
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @param array<int, string> $selectedStates
	 * @return array<int, array<string, mixed>>
	 */
	public static function filterByAttachmentScope( array $items, array $selectedStates ): array {
		return array_values( array_filter( $items, static function ( $item ) use ( $selectedStates ): bool {
			if ( ! is_array( $item ) ) {
				return false;
			}

			return in_array( self::resolveAttachmentScopeState( $item ), $selectedStates, true );
		} ) );
	}

	/**
	 * Slices an item list into one page. The requested page is clamped to the
	 * available range so an out-of-date page number never yields an empty view.
	 *
	 * @param array<int, mixed> $items
	 * @return array{items:array<int, mixed>, page:int, per_page:int, total:int, total_pages:int}
	 */
	public static function paginate( array $items, int $page, int $perPage ): array {
		$perPage = max( 1, $perPage );
		$total = count( $items );
		$totalPages = max( 1, (int) ceil( $total / $perPage ) );
		$page = min( max( 1, $page ), $totalPages );

		return [
			'items' => array_slice( array_values( $items ), ( $page - 1 ) * $perPage, $perPage ),
			'page' => $page,
			'per_page' => $perPage,
			'total' => $total,
			'total_pages' => $totalPages,
		];
	}

	/**
	 * Returns $value when it is a real calendar date written as Y-m-d, else $fallback.
	 */
	public static function normalizeDate( string $value, string $fallback ): string {
		$value = trim( $value );
		$parsed = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $value ) : false;

		return false !== $parsed && $parsed->format( 'Y-m-d' ) === $value ? $value : $fallback;
	}

	/**
	 * Gives the items what the detail sheet shows: the size of the file, its date as the index
	 * has it and where that date comes from (`name`, `embedded`, `mtime`).
	 *
	 * @param array<int, array<string, mixed>>                                     $items
	 * @param array<string, array{size:int, date:string|null, date_source:string}> $details By path.
	 * @return array<int, array<string, mixed>>
	 */
	public static function markDetails( array $items, array $details ): array {
		foreach ( $items as $index => $item ) {
			$entry = $details[ (string) ( $item['path'] ?? '' ) ] ?? null;
			if ( null !== $entry ) {
				$items[ $index ]['file_size']      = $entry['size'];
				$items[ $index ]['effective_date'] = $entry['date'];
				$items[ $index ]['date_source']    = $entry['date_source'];
			}
		}

		return $items;
	}

	/**
	 * Gives the images their dimensions, as displayed, for the layout of the gallery.
	 *
	 * @param array<int, array<string, mixed>>     $items
	 * @param array<string, array{0:int, 1:int}> $dimensions By path.
	 * @return array<int, array<string, mixed>>
	 */
	public static function markDimensions( array $items, array $dimensions ): array {
		foreach ( $items as $index => $item ) {
			$size = $dimensions[ (string) ( $item['path'] ?? '' ) ] ?? null;
			if ( null !== $size ) {
				$items[ $index ]['width']  = $size[0];
				$items[ $index ]['height'] = $size[1];
			}
		}

		return $items;
	}

	/**
	 * Marks the items whose file is in the trash.
	 *
	 * @param array<int, array<string, mixed>> $items
	 * @param string[]                         $hiddenPaths
	 * @return array<int, array<string, mixed>>
	 */
	public static function markHidden( array $items, array $hiddenPaths ): array {
		if ( [] === $hiddenPaths ) {
			return $items;
		}

		$hidden = array_flip( $hiddenPaths );
		foreach ( $items as $index => $item ) {
			if ( isset( $hidden[ (string) ( $item['path'] ?? '' ) ] ) ) {
				$items[ $index ]['is_trashed'] = true;
			}
		}

		return $items;
	}

	public function __construct( ?DayIndex $dayIndex = null ) {
		$this->dayIndex = $dayIndex;
	}

	private function dayIndex(): DayIndex {
		if ( null === $this->dayIndex ) {
			$this->dayIndex = DayIndex::forWordPress();
		}

		return $this->dayIndex;
	}

	/**
	 * The files of a source for a day, from the index.
	 *
	 * @param array<string, mixed> $source
	 * @return array{
	 *   source_id:string,
	 *   date:string,
	 *   date_range:array{start:string, end:string}|null,
	 *   status:string,
	 *   refresh_required:bool,
	 *   stale:bool,
	 *   reason:string|null,
	 *   files:array<int, array<string, mixed>>,
	 *   directory:string
	 * }
	 */
	public function resolve( array $source, DateTimeInterface $date, ?string $context = null, ?DateTimeInterface $dateEnd = null, bool $includeHidden = false ): array {
		return $this->state( $source, $date, $context, $dateEnd, false, $includeHidden );
	}

	/**
	 * Like resolve(), for the *Refresh* button: the directories the path pattern points to
	 * are read again, and a pass over the whole source is requested.
	 *
	 * @param array<string, mixed> $source
	 * @return array{
	 *   source_id:string,
	 *   date:string,
	 *   date_range:array{start:string, end:string}|null,
	 *   status:string,
	 *   refresh_required:bool,
	 *   stale:bool,
	 *   reason:string|null,
	 *   files:array<int, array<string, mixed>>,
	 *   directory:string
	 * }
	 */
	public function requestRefresh( array $source, DateTimeInterface $date, ?string $context = null, ?DateTimeInterface $dateEnd = null, bool $includeHidden = false ): array {
		return $this->state( $source, $date, $context, $dateEnd, true, $includeHidden );
	}

	/**
	 * @param array<string, mixed> $source
	 * @return array<string, mixed>
	 */
	private function state( array $source, DateTimeInterface $date, ?string $context, ?DateTimeInterface $dateEnd, bool $force, bool $includeHidden = false ): array {
		$sourceId = (string) ( $context ?? $source['id'] ?? '' );
		if ( '' === $sourceId ) {
			throw new InvalidArgumentException( 'Source identifier is required for media panel state.' );
		}

		// With an end, the window from the start to the end (dates and times); without one, the day.
		$result    = null === $dateEnd
			? $this->dayIndex()->forDay( array_merge( $source, [ 'id' => $sourceId ] ), $date, $force, $includeHidden )
			: $this->dayIndex()->forRange( array_merge( $source, [ 'id' => $sourceId ] ), $date, $dateEnd, $force, $includeHidden );
		$dateValue = $date->format( 'Y-m-d' );

		return [
			'source_id' => $sourceId,
			'date' => $dateValue,
			'date_range' => null === $dateEnd ? null : [
				'start' => $dateValue,
				'end' => $dateEnd->format( 'Y-m-d' ),
			],
			'status' => $result['refresh_required'] ? 'stale' : 'fresh',
			'refresh_required' => $result['refresh_required'],
			'stale' => $result['stale'],
			'reason' => $result['reason'],
			'files' => self::markDetails( self::markDimensions( self::markHidden( self::enrichFiles( $result['files'], $sourceId, $dateValue ), $result['hidden'] ?? [] ), $result['dimensions'] ?? [] ), $result['details'] ?? [] ),
			'directory' => '',
		];
	}
}
