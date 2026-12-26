<?php
// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

namespace WP_Media_Helper\MediaSource;

use WP_Media_Helper\Settings\ActiveSources;

/**
 * The filter `wp_media_helper_register_file` (slice 053): `apply_filters( 'wp_media_helper_register_file', 0, 'photos/a.jpg' )` registers a file of the uploads
 * directory that is not in the library and gives the attachment, or 0. Another plugin (for example the transfer of a section of Otherguise) calls it without
 * depending on this plugin's classes.
 */
class FileRegistrationFilter {

	public const HOOK = 'wp_media_helper_register_file';

	public static function register(): void {
		add_filter( self::HOOK, [ self::class, 'answer' ], 10, 2 );
	}

	/**
	 * @param mixed $id       What an earlier answer gave (kept when it is an attachment id).
	 * @param mixed $relative Path relative to the uploads directory.
	 */
	public static function answer( $id, $relative ): int {
		if ( is_int( $id ) && $id > 0 ) {
			return $id;
		}

		$registry  = new AttachmentRegistry();
		$registrar = new AttachmentRegistrar( $registry );
		$service   = new FileRegistration(
			static fn(): ?string => $registry->uploads()['basedir'] ?? null,
			static function ( string $path ) use ( $registry ): int {
				$found = $registry->findByPath( $path );

				return [] === $found ? 0 : (int) $found[0]['id'];
			},
			static fn(): array => ActiveSources::all(),
			static fn( string $sourceId, string $path, array $source ) => $registrar->register( $sourceId, $path, $source )
		);

		return $service->register( (string) $relative );
	}
}
