<?php
// This file is part of Moodle - https://moodle.org/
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

namespace theme_customboost\admin;

/**
 * An image upload setting that checks the file on the server when it is saved.
 *
 * Core's stored file setting leaves validation to the file picker, and the picker does not apply the size limit to
 * users who can ignore it, which includes every administrator. This class checks the size, the extension, the real
 * content (an HTML page renamed to .jpg is refused) and the dimensions (a small file can expand to gigabytes when it is
 * decoded).
 *
 * @package    theme_customboost
 * @copyright  2026 Ayoze de Paz
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_image extends \admin_setting_configstoredfile {
    /** @var int Largest file, in bytes (1 MB). */
    public const MAX_BYTES = 1048576;

    /** @var int Most pixels an image may have: 40 megapixels need about 160 MB of memory to decode. */
    public const MAX_PIXELS = 40000000;

    /** @var string[] Raster formats accepted, by their real content. */
    protected const MIMETYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/avif'];

    /**
     * Constructor.
     *
     * @param string $name 'plugin/name'.
     * @param string $visiblename
     * @param string $description
     * @param string $filearea
     * @param string[] $types Accepted extensions, with the dot.
     */
    public function __construct($name, $visiblename, $description, $filearea, array $types) {
        parent::__construct($name, $visiblename, $description, $filearea, 0, [
            'maxfiles' => 1,
            'maxbytes' => self::MAX_BYTES,
            'accepted_types' => $types,
        ]);
    }

    /**
     * Save the uploaded file if it passes the checks; otherwise keep the one in use.
     *
     * @param mixed $data Draft item id.
     * @return string Empty, or the error.
     */
    public function write_setting($data) {
        global $USER;
        if (!empty($data) && is_number($data)) {
            $usercontext = \context_user::instance($USER->id);
            $drafts = get_file_storage()->get_area_files($usercontext->id, 'user', 'draft', $data, 'id', false);
            foreach ($drafts as $file) {
                // The form sends every setting back: a file already in use is not checked again, so that an image saved
                // by an earlier version does not stop the administrator from saving the other settings.
                if (!$this->is_in_use($file) && ($error = $this->check($file)) !== '') {
                    return $error;
                }
            }
        }
        return parent::write_setting($data);
    }

    /**
     * Whether the draft file is the one already stored in this setting.
     *
     * @param \stored_file $draft
     * @return bool
     */
    protected function is_in_use(\stored_file $draft): bool {
        $current = get_file_storage()->get_file(
            \context_system::instance()->id,
            $this->plugin,
            $this->filearea,
            $this->itemid,
            $draft->get_filepath(),
            $draft->get_filename()
        );
        return $current && $current->get_contenthash() === $draft->get_contenthash();
    }

    /**
     * Check one uploaded file.
     *
     * @param \stored_file $file
     * @return string Empty when it is accepted, or the error.
     */
    protected function check(\stored_file $file): string {
        $name = $file->get_filename();
        $extension = '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, $this->options['accepted_types'], true)) {
            return get_string('imagetype', 'theme_customboost', $name);
        }
        if ($file->get_filesize() > self::MAX_BYTES) {
            return get_string('maxbytesfile', 'error', ['file' => $name, 'size' => display_size(self::MAX_BYTES, 0)]);
        }
        if ($extension === '.svg') {
            // Not decoded on the server. Moodle always serves SVG as a download and the theme only shows it in an img
            // element, where browsers do not run scripts.
            return '';
        }
        $info = @getimagesizefromstring($file->get_content());
        if (!$info || !in_array($info['mime'], self::MIMETYPES, true)) {
            return get_string('imagetype', 'theme_customboost', $name);
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            return get_string('imagepixels', 'theme_customboost', [
                'file' => $name,
                'size' => $info[0] . ' × ' . $info[1],
                'max' => self::MAX_PIXELS / 1000000,
            ]);
        }
        return '';
    }
}
