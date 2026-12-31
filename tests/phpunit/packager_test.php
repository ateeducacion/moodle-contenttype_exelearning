<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * PHPUnit tests for the eXeLearning package helper.
 *
 * @package    contenttype_exelearning
 * @category   test
 * @copyright  2026 Área de Tecnología Educativa
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace contenttype_exelearning\local;

/**
 * Tests for {@see packager}.
 *
 * @covers \contenttype_exelearning\local\packager
 */
final class packager_test extends \advanced_testcase {
    /**
     * Creates a stored_file in the user draft area from a fixture.
     *
     * @param string $filename Fixture filename under tests/fixtures.
     * @return \stored_file
     */
    private function make_stored_file(string $filename): \stored_file {
        $fs = get_file_storage();
        $record = [
            'contextid' => \context_system::instance()->id,
            'component' => 'contenttype_exelearning',
            'filearea' => 'unittest',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ];
        return $fs->create_file_from_pathname($record, __DIR__ . '/../fixtures/' . $filename);
    }

    /**
     * A real eXeLearning package is accepted.
     */
    public function test_validate_accepts_real_package(): void {
        $this->resetAfterTest();
        $file = $this->make_stored_file('sample.elpx');
        $this->assertTrue(packager::archive_has_entrypoint($file));
        $this->assertTrue(packager::validate($file));
    }

    /**
     * A zip without index.html at the root is rejected.
     */
    public function test_validate_rejects_non_package(): void {
        $this->resetAfterTest();
        $file = $this->make_stored_file('invalid.zip');
        $this->assertFalse(packager::archive_has_entrypoint($file));
        $this->expectException(\moodle_exception::class);
        packager::validate($file);
    }

    /**
     * A file that is not a ZIP is rejected.
     */
    public function test_rejects_a_file_that_is_not_a_zip(): void {
        $file = $this->createStub(\stored_file::class);
        $file->method('list_files')->willReturn(false);
        $this->assertFalse(packager::archive_has_entrypoint($file));
    }

    /**
     * Packages at each limit and just over it.
     *
     * @return array[]
     */
    public static function limits_provider(): array {
        $mb = 1048576;
        $files = fn(int $count, string $path) => array_fill_keys(array_map(fn($i) => $i . $path, range(1, $count)), 0);
        $folders = $files(1000, str_repeat('/a', 10));
        return [
            'an ordinary course' => [['content/css/base.css' => 2000], 1000, true],
            '5,000 files plus a folder' => [$files(4999, '') + ['folder/' => 0], 1000, true],
            '5,001 files' => [$files(5000, ''), 1000, true, false],
            '250 MiB compressed' => [[], 250 * $mb, true],
            'over 250 MiB compressed' => [[], 250 * $mb + 1, true, false],
            '500 MiB expanded' => [['clip' => 500 * $mb - 1], 6 * $mb, true],
            'over 500 MiB expanded' => [['clip' => 500 * $mb], 6 * $mb, true, false],
            '10,000 entries' => [$files(9999, ''), 1000, true, false],
            '10,001 entries' => [$files(10000, ''), 1000, false],
            '10,000 folders' => [$folders, 1000, true],
            '10,001 folders' => [$folders + ['last/a' => 0], 1000, false],
            'folders of 253 characters' => [[str_repeat('ñ', 253) . '/a' => 0], 1000, true],
            'folders of 254 characters' => [[str_repeat('ñ', 254) . '/a' => 0], 1000, false],
            'a name of 255 characters' => [['content/resources/' . str_repeat('ñ', 255) => 0], 1000, true],
            'a name of 256 characters' => [[str_repeat('ñ', 256) => 0], 1000, false],
            'an entry without a name' => [['' => 0], 1000, true],
            '10 MB in a small ZIP' => [['a' => 10 * $mb - 1], 1000, true],
            'more than 10 MB in a small ZIP' => [['a' => 10 * $mb], 1000, false],
            '100 times the size of the ZIP' => [['a' => 100 * $mb - 1], $mb, true],
            'more than 100 times the size of the ZIP' => [['a' => 100 * $mb], $mb, false],
            'a negative size' => [['a' => -1], 1000, false],
        ];
    }

    /**
     * What a package may unpack to is limited.
     *
     * @dataProvider limits_provider
     * @param int[] $sizes The size of each entry, by path, besides an index.html of one byte.
     * @param int $zipsize The size of the ZIP.
     * @param bool $accepted Whether a previously stored package can be extracted.
     * @param bool|null $readable Expected result for a new upload if different from extraction.
     */
    public function test_limits_of_a_package(
        array $sizes,
        int $zipsize,
        bool $accepted,
        ?bool $readable = null
    ): void {
        $sizes = ['index.html' => 1] + $sizes;
        $file = $this->createStub(\stored_file::class);
        $file->method('get_filesize')->willReturn($zipsize);
        $file->method('list_files')->willReturn(array_map(
            fn($path, $size) => (object) [
                'pathname' => (string) $path,
                'size' => $size,
                'is_directory' => str_ends_with((string) $path, '/'),
            ],
            array_keys($sizes),
            $sizes
        ));

        $this->assertSame($accepted, packager::archive_has_entrypoint($file));
        $this->assertSame($readable ?? $accepted, packager::archive_has_entrypoint($file, true));
    }

    /**
     * Extraction writes the package files and marks index.html as present.
     */
    public function test_extract_and_has_index(): void {
        $this->resetAfterTest();
        $contextid = \context_system::instance()->id;
        $itemid = 4242;
        $file = $this->make_stored_file('multipage.elpx');

        $this->assertFalse(packager::has_extracted_index($contextid, $itemid));
        packager::extract($file, $contextid, $itemid);
        $this->assertTrue(packager::has_extracted_index($contextid, $itemid));

        $fs = get_file_storage();
        // The index.html at root plus the extra page inside the html/ folder.
        $this->assertNotEmpty(
            $fs->get_file($contextid, packager::COMPONENT, packager::FILEAREA, $itemid, '/', 'index.html')
        );
        $this->assertNotEmpty(
            $fs->get_file($contextid, packager::COMPONENT, packager::FILEAREA, $itemid, '/html/', 'page-2.html')
        );
    }

    /**
     * Re-extracting clears the previous content (idempotent).
     */
    public function test_extract_is_idempotent(): void {
        $this->resetAfterTest();
        $contextid = \context_system::instance()->id;
        $itemid = 99;

        packager::extract($this->make_stored_file('multipage.elpx'), $contextid, $itemid);
        $fs = get_file_storage();
        $this->assertNotEmpty(
            $fs->get_file($contextid, packager::COMPONENT, packager::FILEAREA, $itemid, '/html/', 'page-2.html')
        );

        // Re-extract a package that does not contain html/page-2.html.
        packager::extract($this->make_stored_file('sample.elpx'), $contextid, $itemid);
        $this->assertTrue(packager::has_extracted_index($contextid, $itemid));
        $this->assertFalse(
            (bool) $fs->get_file($contextid, packager::COMPONENT, packager::FILEAREA, $itemid, '/html/', 'page-2.html')
        );

        // An archive that is not a package does not replace it.
        packager::extract($this->make_stored_file('invalid.zip'), $contextid, $itemid);
        $this->assertTrue(packager::has_extracted_index($contextid, $itemid));
    }

    /**
     * An existing package above the reader's compressed size limit shows a warning instead of a frame.
     */
    public function test_render_iframe_rejects_oversized_package(): void {
        $file = $this->createStub(\stored_file::class);
        $file->method('is_directory')->willReturn(false);
        $file->method('get_filesize')->willReturn(250 * 1048576 + 1);
        $content = $this->createStub(\core_contentbank\content::class);
        $content->method('get_file')->willReturn($file);

        $this->assertSame(get_string('packagelimit', packager::COMPONENT), packager::render_iframe($content));
    }

    /**
     * The entry point URL targets the plugin pluginfile callback.
     */
    public function test_get_entrypoint_url(): void {
        $this->resetAfterTest();
        $url = packager::get_entrypoint_url(\context_system::instance()->id, 7);
        $this->assertStringContainsString('/contenttype_exelearning/content/7/index.html', $url->out(false));
    }
}
