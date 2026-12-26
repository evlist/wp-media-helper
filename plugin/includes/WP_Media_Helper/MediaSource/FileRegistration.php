<?php
// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

namespace WP_Media_Helper\MediaSource;

/**
 * Registers, on request, a file that is in the uploads directory but not in the library (slice 053). The caller gives a path **relative to the uploads
 * directory**; the file must belong to an active source (the same confinement as the insertion in the editor) and nothing is copied or moved.
 * An attachment that already stands for the file is returned as it is.
 *
 * The collaborators are passed as functions so that the logic is tried without WordPress.
 */
class FileRegistration {

	/** @var callable(): ?string */
	private $uploadsBase;

	/** @var callable(string): int */
	private $existing;

	/** @var callable(): array<int, array<string, mixed>> */
	private $sources;

	/** @var callable(string, string, array<string, mixed>): mixed */
	private $register;

	/**
	 * @param callable(): ?string                                 $uploadsBase Base directory of the uploads, null when there is none.
	 * @param callable(string): int                               $existing    The attachment of a canonical path, 0 for none.
	 * @param callable(): array<int, array<string, mixed>>        $sources     The active sources.
	 * @param callable(string, string, array<string, mixed>): mixed $register  Registers (source id, canonical path, source): an id, or anything else when it failed.
	 */
	public function __construct( callable $uploadsBase, callable $existing, callable $sources, callable $register ) {
		$this->uploadsBase = $uploadsBase;
		$this->existing    = $existing;
		$this->sources     = $sources;
		$this->register    = $register;
	}

	/**
	 * Registers a file.
	 *
	 * @param string $relative Path relative to the uploads directory.
	 * @return int The attachment, 0 when the file does not exist, lies outside the uploads or belongs to no active source, or the registration failed.
	 */
	public function register( string $relative ): int {
		$base = ( $this->uploadsBase )();
		$real = null === $base ? false : realpath( $base );

		if ( false === $real || '' === trim( $relative ) || str_contains( $relative, "\0" ) || str_contains( $relative, '..' ) ) {
			return 0;
		}

		$path = realpath( $real . '/' . ltrim( $relative, '/' ) );

		if ( false === $path || ! is_file( $path ) || ! PathConfinement::isWithin( $real, $path ) ) {
			return 0;
		}

		$id = ( $this->existing )( $path );

		if ( $id > 0 ) {
			return $id;
		}

		$owner = PathConfinement::resolveFileInSources( ( $this->sources )(), '', $path );

		if ( null === $owner ) {
			return 0;
		}

		$id = ( $this->register )( (string) ( $owner['source']['id'] ?? '' ), $owner['path'], $owner['source'] );

		return is_int( $id ) && $id > 0 ? $id : 0;
	}
}
