<?php
// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

use PHPUnit\Framework\TestCase;
use WP_Media_Helper\MediaSource\FileRegistration;

class FileRegistrationTest extends TestCase {

	private string $base;

	/** @var array<int, array<int, string>> */
	private array $registered = [];

	protected function setUp(): void {
		$this->base = realpath( sys_get_temp_dir() ) . '/wpmh_register_' . uniqid();
		mkdir( $this->base . '/photos', 0755, true );
		mkdir( $this->base . '/other', 0755, true );
		touch( $this->base . '/photos/a.jpg' );
		touch( $this->base . '/photos/known.jpg' );
		touch( $this->base . '/other/b.jpg' );
	}

	protected function tearDown(): void {
		foreach ( [ '/photos/a.jpg', '/photos/known.jpg', '/other/b.jpg' ] as $file ) {
			@unlink( $this->base . $file );
		}
		@rmdir( $this->base . '/photos' );
		@rmdir( $this->base . '/other' );
		@rmdir( $this->base );
	}

	private function service( $result = 77 ): FileRegistration {
		return new FileRegistration(
			fn() => $this->base,
			fn( string $path ) => $path === $this->base . '/photos/known.jpg' ? 5 : 0,
			fn() => [ [ 'id' => 'photos', 'root' => $this->base . '/photos', 'exclusions' => [] ] ],
			function ( string $sourceId, string $path, array $source ) use ( $result ) {
				$this->registered[] = [ $sourceId, $path ];

				return $result;
			}
		);
	}

	public function test_a_file_of_a_source_is_registered(): void {
		$this->assertSame( 77, $this->service()->register( 'photos/a.jpg' ) );
		$this->assertSame( [ [ 'photos', $this->base . '/photos/a.jpg' ] ], $this->registered );
	}

	public function test_a_file_that_is_already_in_the_library_is_not_registered_again(): void {
		$this->assertSame( 5, $this->service()->register( 'photos/known.jpg' ) );
		$this->assertSame( [], $this->registered );
	}

	public function test_a_file_of_no_active_source_is_refused(): void {
		$this->assertSame( 0, $this->service()->register( 'other/b.jpg' ) );
		$this->assertSame( [], $this->registered );
	}

	public function test_a_missing_file_or_an_escape_is_refused(): void {
		$this->assertSame( 0, $this->service()->register( 'photos/none.jpg' ) );
		$this->assertSame( 0, $this->service()->register( '../x.jpg' ) );
		$this->assertSame( 0, $this->service()->register( '' ) );
		$this->assertSame( 0, $this->service()->register( '/etc/passwd' ) );
	}

	public function test_a_failed_registration_gives_zero(): void {
		$this->assertSame( 0, $this->service( new stdClass() )->register( 'photos/a.jpg' ) );
	}
}
