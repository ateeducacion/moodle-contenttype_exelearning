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
 * PHPUnit tests for the eXeLearning content type.
 *
 * @package    contenttype_exelearning
 * @category   test
 * @copyright  2026 Área de Tecnología Educativa
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace contenttype_exelearning;

use contenttype_exelearning\local\packager;

/**
 * Tests for {@see contenttype} and {@see content}.
 *
 * @covers \contenttype_exelearning\contenttype
 * @covers \contenttype_exelearning\content
 * @covers \contenttype_exelearning\local\packager::render_iframe
 */
final class contenttype_test extends \advanced_testcase {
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
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => $filename,
        ];
        return $fs->create_file_from_pathname($record, __DIR__ . '/../fixtures/' . $filename);
    }

    /**
     * Creates a package over the limits: its 11 KB unpack to 11 MB.
     *
     * @return \stored_file
     */
    private function make_oversized_file(): \stored_file {
        return get_file_packer('application/zip')->archive_to_storage(
            ['index.html' => ['<html></html>'], 'zeros.bin' => [str_repeat("\0", 11 * 1048576)]],
            \context_system::instance()->id,
            'user',
            'draft',
            file_get_unused_draft_itemid(),
            '/',
            'oversized.elpx'
        );
    }

    /**
     * The plugin advertises the eXeLearning extensions.
     */
    public function test_manageable_extensions(): void {
        $contenttype = new contenttype(\context_system::instance());
        $extensions = $contenttype->get_manageable_extensions();
        $this->assertContains('.elpx', $extensions);
        $this->assertContains('.zip', $extensions);
    }

    /**
     * Upload, download and copy are supported; the in-browser editor is not.
     */
    public function test_implemented_features(): void {
        $contenttype = new contenttype(\context_system::instance());
        $this->assertTrue($contenttype->is_feature_supported(contenttype::CAN_UPLOAD));
        $this->assertTrue($contenttype->is_feature_supported(contenttype::CAN_DOWNLOAD));
        $this->assertTrue($contenttype->is_feature_supported(contenttype::CAN_COPY));
        $this->assertFalse($contenttype->is_feature_supported(contenttype::CAN_EDIT));
    }

    /**
     * Upload-only content type offers no editor creation options.
     */
    public function test_no_creation_types(): void {
        $contenttype = new contenttype(\context_system::instance());
        $this->assertSame([], $contenttype->get_contenttype_types());
    }

    /**
     * Uploading a real package creates content and extracts its entry point.
     */
    public function test_upload_extracts_package(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $contenttype = new contenttype($context);

        $content = $contenttype->upload_content($this->make_stored_file('sample.elpx'));

        $this->assertInstanceOf(content::class, $content);
        // The original package remains available for download/copy.
        $this->assertNotEmpty($content->get_file());
        // And the package was extracted for rendering.
        $this->assertTrue(packager::has_extracted_index((int) $context->id, $content->get_id()));
    }

    /**
     * Uploading a non-eXeLearning zip is rejected.
     */
    public function test_upload_rejects_invalid_package(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $contenttype = new contenttype(\context_system::instance());

        $this->expectException(\moodle_exception::class);
        $contenttype->upload_content($this->make_stored_file('invalid.zip'));
    }

    /**
     * A package over the limits is rejected before anything is stored, and the user is told.
     */
    public function test_upload_rejects_package_over_the_limits(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $contenttype = new contenttype(\context_system::instance());

        try {
            $contenttype->upload_content($this->make_oversized_file());
            $this->fail('The package was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidpackage', $e->errorcode);
        }

        $this->assertSame(0, $DB->count_records('contentbank_content'));
        $this->assertSame(
            [get_string('invalidpackage', 'contenttype_exelearning')],
            array_map(fn($notification) => $notification->get_message(), \core\notification::fetch())
        );
    }

    /**
     * Replacing a package: one that is rejected leaves the current one as it was.
     */
    public function test_replace_content(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $contenttype = new contenttype($context);
        $content = $contenttype->upload_content($this->make_stored_file('multipage.elpx'));
        $fs = get_file_storage();
        $page = [$context->id, packager::COMPONENT, packager::FILEAREA, $content->get_id(), '/html/', 'page-2.html'];
        $hash = $content->get_file()->get_contenthash();

        // This package fits Moodle storage limits but exceeds the reader's 5,000 files.
        $files = ['index.html' => ['<html></html>']];
        for ($i = 0; $i < 5000; $i++) {
            $files["$i.txt"] = ['x'];
        }
        $manyfiles = get_file_packer('application/zip')->archive_to_storage(
            $files,
            $context->id,
            'user',
            'draft',
            file_get_unused_draft_itemid(),
            '/',
            'manyfiles.elpx'
        );
        $this->assertTrue(packager::archive_has_entrypoint($manyfiles));

        foreach ([$this->make_stored_file('invalid.zip'), $this->make_oversized_file(), $manyfiles] as $file) {
            try {
                $contenttype->replace_content($file, $content);
                $this->fail($file->get_filename() . ' was accepted.');
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidpackage', $e->errorcode);
            }
            $this->assertSame($hash, $content->get_file()->get_contenthash());
            $this->assertTrue($fs->file_exists(...$page));
        }

        $sample = $this->make_stored_file('sample.elpx');
        $contenttype->replace_content($sample, $content);
        $this->assertSame($sample->get_contenthash(), $content->get_file()->get_contenthash());
        $this->assertTrue(packager::has_extracted_index((int) $context->id, $content->get_id()));
        $this->assertFalse($fs->file_exists(...$page));
    }

    /**
     * A package thumbnail replaces the default icon when present at the root.
     */
    public function test_content_icon(): void {
        global $OUTPUT;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $contenttype = new contenttype($context);
        $content = $contenttype->upload_content($this->make_stored_file('multipage.elpx'));
        $this->assertSame($OUTPUT->image_url('icon', packager::COMPONENT)->out(false), $contenttype->get_icon($content));

        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => packager::COMPONENT,
            'filearea' => packager::FILEAREA,
            'itemid' => $content->get_id(),
            'filepath' => '/',
            'filename' => 'screenshot.png',
        ], 'thumbnail');
        $this->assertStringEndsWith('/' . $content->get_id() . '/screenshot.png', $contenttype->get_icon($content));
    }

    /**
     * The file callback rejects unknown areas, missing items and missing package files.
     *
     * @covers ::contenttype_exelearning_pluginfile
     */
    public function test_pluginfile_missing_files(): void {
        global $SITE;

        require_once(__DIR__ . '/../../lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $contenttype = new contenttype($context);
        $content = $contenttype->upload_content($this->make_stored_file('multipage.elpx'));
        $args = [$content->get_id(), 'missing.html'];
        $this->assertFalse(contenttype_exelearning_pluginfile($SITE, null, $context, 'other', $args, false));
        $this->assertFalse(contenttype_exelearning_pluginfile($SITE, null, $context, packager::FILEAREA, $args, false));

        $contenttype->delete_content($content);
        $this->assertFalse(contenttype_exelearning_pluginfile($SITE, null, $context, packager::FILEAREA, $args, false));
    }

    /**
     * A request for the package root resolves to the sandboxed index, even on a cache hit.
     *
     * @covers ::contenttype_exelearning_pluginfile
     * @runInSeparateProcess
     */
    public function test_pluginfile_cached_index(): void {
        global $SITE;

        require_once(__DIR__ . '/../../lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $contenttype = new contenttype($context);
        $content = $contenttype->upload_content($this->make_stored_file('multipage.elpx'));
        $itemid = $content->get_id();
        $index = get_file_storage()->get_file($context->id, packager::COMPONENT, packager::FILEAREA, $itemid, '/', 'index.html');

        // A matching ETag lets Moodle send headers without streaming the file into PHPUnit.
        $_SERVER['HTTP_IF_NONE_MATCH'] = '"' . $index->get_contenthash() . '"';
        contenttype_exelearning_pluginfile($SITE, null, $context, packager::FILEAREA, [$itemid], false, ['dontdie' => true]);
        $this->assertSame(304, http_response_code());
        if (function_exists('xdebug_info') && xdebug_info('mode')) {
            $this->assertContains("Content-Security-Policy: sandbox; default-src 'none'", xdebug_get_headers());
        }
    }

    /**
     * The visualizer returns a sandboxed iframe pointing at the package.
     */
    public function test_view_content_renders_iframe(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $contenttype = new contenttype($context);
        $content = $contenttype->upload_content($this->make_stored_file('sample.elpx'));

        $html = $contenttype->get_view_content($content);
        $this->assertStringContainsString('<iframe', $html);
        $this->assertStringContainsString('sandbox="allow-scripts"', $html);
        $this->assertStringContainsString(get_string('packagelimit', 'contenttype_exelearning'), $html);
        $this->assertStringNotContainsString('allow-same-origin', $html);
        $this->assertStringContainsString('data-exe-reader=', $html);
        $this->assertStringContainsString($content->get_file()->get_filename(), $html);
        $this->assertStringContainsString('/reader/view.js', $html);
        $this->assertStringNotContainsString('/index.html', $html);
    }

    /**
     * Restored packages use the original archive without creating extracted files on first view.
     */
    public function test_view_restored_content_does_not_extract(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $contenttype = new contenttype($context);
        $fs = get_file_storage();
        $content = $contenttype->create_content();
        $this->assertSame(get_string('packagenotfound', packager::COMPONENT), $contenttype->get_view_content($content));
        $fs->create_file_from_storedfile([
            'contextid' => $context->id,
            'component' => 'contentbank',
            'filearea' => 'public',
            'itemid' => $content->get_id(),
        ], $this->make_stored_file('multipage.elpx'));
        $content = (new \core_contentbank\contentbank())->get_content_from_id($content->get_id());
        $html = $contenttype->get_view_content($content);
        $this->assertStringContainsString('data-exe-reader=', $html);
        $this->assertStringContainsString('sandbox="allow-scripts"', $html);
        $this->assertTrue($fs->is_area_empty($context->id, packager::COMPONENT, packager::FILEAREA, $content->get_id()));
    }

    /**
     * A stored package over the limits is not extracted, neither to view it nor to copy it.
     */
    public function test_stored_package_over_the_limits_is_not_extracted(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $contenttype = new contenttype($context);
        $fs = get_file_storage();
        // As a course restore leaves it: stored without going through upload_content().
        $content = $contenttype->create_content();
        $fs->create_file_from_storedfile([
            'contextid' => $context->id,
            'component' => 'contentbank',
            'filearea' => 'public',
            'itemid' => $content->get_id(),
        ], $this->make_oversized_file());
        $copy = \core_contentbank\external\copy_content::execute($content->get_id(), 'Copy');
        $this->assertSame([], $copy['warnings']);

        foreach ([$content->get_id(), $copy['id']] as $id) {
            $html = $contenttype->get_view_content((new \core_contentbank\contentbank())->get_content_from_id($id));
            $this->assertStringNotContainsString('<iframe', $html);
            $this->assertStringContainsString(get_string('packagenotfound', 'contenttype_exelearning'), $html);
            $this->assertTrue($fs->is_area_empty($context->id, packager::COMPONENT, packager::FILEAREA, $id));
        }
    }

    /**
     * Deleting content removes the extracted files.
     */
    public function test_delete_content_cleans_extracted_area(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $contenttype = new contenttype($context);
        $content = $contenttype->upload_content($this->make_stored_file('sample.elpx'));
        $contentid = $content->get_id();

        $this->assertTrue(packager::has_extracted_index((int) $context->id, $contentid));
        $this->assertTrue($contenttype->delete_content($content));
        $this->assertFalse(packager::has_extracted_index((int) $context->id, $contentid));
    }
}
