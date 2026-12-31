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
 * Validation, extraction and rendering helpers for eXeLearning packages.
 *
 * @package    contenttype_exelearning
 * @copyright  2026 Área de Tecnología Educativa <ate.educacion@gobiernodecanarias.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace contenttype_exelearning\local;

use core_contentbank\content as base_content;
use html_writer;
use moodle_exception;
use moodle_url;
use stored_file;

/**
 * Helper that validates, extracts and renders eXeLearning packages.
 */
class packager {
    /** @var string Frankenstyle component owning the extracted files. */
    public const COMPONENT = 'contenttype_exelearning';

    /** @var string File area where packages are extracted for serving. */
    public const FILEAREA = 'content';

    /** @var string Entry point served inside the iframe. */
    public const ENTRYPOINT = 'index.html';

    /** @var int Maximum compressed size for new packages, in bytes. */
    private const MAX_COMPRESSED_BYTES = 250 * 1048576;

    /** @var int Maximum expanded size supported by the reader, in bytes. */
    private const MAX_EXPANDED_BYTES = 500 * 1048576;

    /** @var int Maximum number of files supported by the reader, excluding directories. */
    private const MAX_FILES = 5000;

    /**
     * Validates that the given file is an eXeLearning package.
     *
     * Independent of the MIME type (.elpx is not a registered Moodle mimetype):
     * the archive is opened as a zip and must contain an index.html entry at its
     * root, the entry point every eXeLearning export includes, and be within the
     * limits.
     *
     * @param stored_file $file The uploaded package (.elpx or .zip).
     * @return bool Always true when valid.
     * @throws moodle_exception When the archive is not a valid eXeLearning package.
     */
    public static function validate(stored_file $file): bool {
        if (!self::archive_has_entrypoint($file, true)) {
            // The content bank does not show the errors of its plugins.
            \core\notification::error(get_string('invalidpackage', 'contenttype_exelearning'));
            throw new moodle_exception('invalidpackage', 'contenttype_exelearning');
        }

        return true;
    }

    /**
     * Whether the archive contains index.html at its root and is within the limits.
     *
     * Apply the storage and expansion checks to all packages. New uploads and replacements
     * must also fit the shared browser reader. Existing packages may still need extraction.
     *
     * @param stored_file $file The package.
     * @param bool $forreader Also apply the shared reader's limits before storing a new upload or replacement.
     * @return bool
     */
    public static function archive_has_entrypoint(stored_file $file, bool $forreader = false): bool {
        $size = $file->get_filesize();
        if ($forreader && $size > self::MAX_COMPRESSED_BYTES) {
            return false;
        }
        $entries = $file->list_files(get_file_packer('application/zip'));
        if (!is_array($entries) || count($entries) > 10000) {
            return false;
        }
        $room = max(10 * 1048576, 100 * $size);
        if ($forreader) {
            $room = min($room, self::MAX_EXPANDED_BYTES);
        }
        $files = 0;
        $folders = [];
        foreach ($entries as $entry) {
            if ($forreader && !$entry->is_directory && ++$files > self::MAX_FILES) {
                return false;
            }
            $room -= $entry->size;
            // Moodle stores the folders of a path, with a slash on each side, and its name in 255 characters each.
            $path = "/$entry->pathname";
            $name = strrpos($path, '/') + 1;
            if (
                $entry->size < 0
                || $room < 0
                || \core_text::strlen(substr($path, 0, $name)) > 255
                || \core_text::strlen(substr($path, $name)) > 255
            ) {
                return false;
            }
            // It also stores a record for each folder.
            for ($dir = dirname($entry->pathname); $dir !== '.' && !isset($folders[$dir]); $dir = dirname($dir)) {
                $folders[$dir] = true;
            }
            if (count($folders) > 10000) {
                return false;
            }
        }

        return in_array(self::ENTRYPOINT, array_column($entries, 'pathname'), true);
    }

    /**
     * Extracts the package into the plugin file area so it can be served.
     *
     * Idempotent: any previously extracted content for this item is cleared first.
     * An archive that is not a package, or is over the limits, is not extracted.
     *
     * @param stored_file $file The stored package to extract.
     * @param int $contextid The context where the content lives.
     * @param int $itemid The content bank content id.
     * @return void
     */
    public static function extract(stored_file $file, int $contextid, int $itemid): void {
        if (!self::archive_has_entrypoint($file)) {
            return;
        }
        $fs = get_file_storage();

        // Clear previous content and re-extract.
        $fs->delete_area_files($contextid, self::COMPONENT, self::FILEAREA, $itemid);

        $packer = get_file_packer('application/zip');
        $file->extract_to_storage($packer, $contextid, self::COMPONENT, self::FILEAREA, $itemid, '/');

        // Mark index.html as the main file (for the file browser).
        $entry = $fs->get_file($contextid, self::COMPONENT, self::FILEAREA, $itemid, '/', self::ENTRYPOINT);
        if ($entry) {
            file_set_sortorder($contextid, self::COMPONENT, self::FILEAREA, $itemid, '/', self::ENTRYPOINT, 1);
        }
    }

    /**
     * Whether the extracted entry point exists for the given content.
     *
     * @param int $contextid The context where the content lives.
     * @param int $itemid The content bank content id.
     * @return bool
     */
    public static function has_extracted_index(int $contextid, int $itemid): bool {
        $fs = get_file_storage();
        $entry = $fs->get_file($contextid, self::COMPONENT, self::FILEAREA, $itemid, '/', self::ENTRYPOINT);

        return $entry && !$entry->is_directory();
    }

    /**
     * Returns the pluginfile URL of the extracted entry point.
     *
     * @param int $contextid The context where the content lives.
     * @param int $itemid The content bank content id.
     * @return moodle_url
     */
    public static function get_entrypoint_url(int $contextid, int $itemid): moodle_url {
        return moodle_url::make_pluginfile_url(
            $contextid,
            self::COMPONENT,
            self::FILEAREA,
            $itemid,
            '/',
            self::ENTRYPOINT
        );
    }

    /**
     * Builds the sandboxed iframe that renders the package.
     *
     * @param base_content $content The content to render.
     * @return string HTML for the content bank visualizer.
     */
    public static function render_iframe(base_content $content): string {
        $itemid = $content->get_id();
        $file = $content->get_file();
        if (!$file || $file->is_directory()) {
            return get_string('packagenotfound', 'contenttype_exelearning');
        }
        if ($file->get_filesize() > self::MAX_COMPRESSED_BYTES) {
            return get_string('packagelimit', 'contenttype_exelearning');
        }
        // Restores can bypass upload validation. Check their directory without extracting the archive on view.
        if (!self::has_extracted_index((int) $content->get_contextid(), $itemid) && !self::archive_has_entrypoint($file)) {
            return get_string('packagenotfound', 'contenttype_exelearning');
        }
        $url = moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename(),
            true
        );
        $module = new moodle_url('/contentbank/contenttype/exelearning/reader/view.js');

        return html_writer::tag('iframe', '', [
            'data-exe-reader' => $url->out(false),
            'data-error' => get_string('packagenotfound', 'contenttype_exelearning'),
            'data-limit' => get_string('packagelimit', 'contenttype_exelearning'),
            'name' => 'contenttype_exelearning_' . $itemid,
            'id' => 'contenttype_exelearning_' . $itemid,
            'title' => format_string($content->get_name()),
            'width' => '100%',
            'height' => '650',
            'allow' => 'fullscreen',
            'sandbox' => 'allow-scripts',
            'class' => 'contenttype-exelearning-frame',
            'style' => 'border: 1px solid var(--bs-border-color, #dee2e6); border-radius: .5rem;',
        ]) . html_writer::tag('script', '', ['type' => 'module', 'src' => $module->out(false)]);
    }
}
