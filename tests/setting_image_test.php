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

namespace theme_customboost;

use theme_customboost\admin\setting_image;

/**
 * Tests for the image settings: what may be uploaded (SEG-06).
 *
 * @package    theme_customboost
 * @category   test
 * @copyright  2026 Ayoze de Paz
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(setting_image::class)]
final class setting_image_test extends \advanced_testcase {
    /**
     * Load the settings tree as an administrator, who can ignore the upload limits of the file picker.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Upload a file to a setting as the settings page does.
     *
     * @param string $name Setting name.
     * @param string $filename
     * @param string $content
     * @return string The error, empty when it was saved.
     */
    private function upload(string $name, string $filename, string $content): string {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $filename,
            'userid' => $USER->id,
        ], $content);
        $setting = $this->setting($name);
        $error = $setting->write_setting($draftid);
        $setting->post_write_settings('');
        return $error;
    }

    /**
     * A setting of the theme, from the real settings page.
     *
     * @param string $name
     * @return \admin_setting
     */
    private function setting(string $name): \admin_setting {
        foreach (admin_get_root()->locate('themesettingcustomboost')->settings as $setting) {
            if ($setting->name === $name) {
                return $setting;
            }
        }
        $this->fail("Setting $name not found");
    }

    /**
     * A real image.
     *
     * @param string $format jpeg, png or webp.
     * @param int $width
     * @return string
     */
    private static function image(string $format, int $width = 200): string {
        $image = imagecreatetruecolor($width, 100);
        ob_start();
        ('image' . $format)($image);
        return ob_get_clean();
    }

    /**
     * A PNG header that declares the given size: enough for every check made before decoding.
     *
     * @param int $width
     * @param int $height
     * @return string
     */
    private static function png_header(int $width, int $height): string {
        $chunk = fn(string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNC5', $width, $height, 8, 2, 0, 0, 0)) . $chunk('IEND', '');
    }

    /**
     * Images of the accepted types are saved.
     */
    public function test_accepted(): void {
        foreach (['jpeg' => 'a.jpg', 'png' => 'b.PNG', 'webp' => 'c.webp'] as $format => $filename) {
            $this->assertSame('', $this->upload('loginimage', $filename, self::image($format)), $filename);
            $this->assertSame('/' . $filename, get_config('theme_customboost', 'loginimage'));
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>';
        $this->assertSame('', $this->upload('logodark', 'logo.svg', $svg));
        $this->assertSame('/logo.svg', get_config('theme_customboost', 'logodark'));
    }

    /**
     * Anything else is refused and the image in use stays.
     *
     * @param string $setting
     * @param string $filename
     * @param string $content
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rejected_provider')]
    public function test_rejected(string $setting, string $filename, string $content): void {
        $this->assertSame('', $this->upload($setting, 'good.png', self::image('png')));

        $this->assertNotSame('', $this->upload($setting, $filename, $content));

        $this->assertSame('/good.png', get_config('theme_customboost', $setting));
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'theme_customboost',
            $setting,
            0,
            'id',
            false
        );
        $this->assertSame(['good.png'], array_values(array_map(fn($file) => $file->get_filename(), $files)));
    }

    /**
     * Files that must not be accepted.
     *
     * @return array
     */
    public static function rejected_provider(): array {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        return [
            'page renamed to jpg' => ['loginimage', 'x.jpg', '<html><script>alert(1)</script></html>'],
            'svg renamed to png' => ['loginimage', 'x.png', $svg],
            'svg as login image' => ['loginimage', 'x.svg', $svg],
            'html page' => ['loginimage', 'x.html', '<script>alert(1)</script>'],
            'gif renamed to jpg' => ['loginimage', 'x.jpg', self::image('gif')],
            'over 1 MB' => ['loginimage', 'x.jpg', self::image('jpeg') . str_repeat('x', setting_image::MAX_BYTES)],
            'too many pixels' => ['loginimage', 'x.png', self::png_header(20000, 20000)],
            'logo over 1 MB' => ['logodark', 'x.png', self::image('png') . str_repeat('x', setting_image::MAX_BYTES)],
            'page renamed as logo' => ['logocompactdark', 'x.png', '<html></html>'],
        ];
    }

    /**
     * An image stored by an earlier version, now over the limit, does not stop the page from being saved.
     */
    public function test_file_in_use_is_kept(): void {
        $content = self::image('jpeg') . str_repeat('x', setting_image::MAX_BYTES);
        get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'theme_customboost', 'filearea' => 'loginimage', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'old.jpg'], $content);
        set_config('loginimage', '/old.jpg', 'theme_customboost');

        $this->assertSame('', $this->upload('loginimage', 'old.jpg', $content));
        $this->assertSame('/old.jpg', get_config('theme_customboost', 'loginimage'));
    }

    /**
     * An empty setting stays empty and an image can be removed.
     */
    public function test_empty(): void {
        $this->assertSame('', $this->setting('loginimage')->write_setting(''));
        $this->assertSame('', $this->upload('loginimage', 'a.png', self::image('png')));
        $draftid = file_get_unused_draft_itemid();
        $usercontext = \context_user::instance(get_admin()->id);
        get_file_storage()->create_directory($usercontext->id, 'user', 'draft', $draftid, '/');
        $this->assertSame('', $this->setting('loginimage')->write_setting($draftid));
        $this->assertSame('', get_config('theme_customboost', 'loginimage'));
    }

    /**
     * A damaged image wide enough to be scaled down is kept as it is, without an error page (SEG-19).
     */
    public function test_damaged_image_does_not_break_saving(): void {
        $error = @$this->upload('loginimage', 'cut.jpg', substr(self::image('jpeg', 3000), 0, 300));
        $this->assertSame('', $error);
        $this->assertDebuggingCalled();
        $this->assertSame('/cut.jpg', get_config('theme_customboost', 'loginimage'));
    }

    /**
     * An image with too many pixels that is already stored is never decoded.
     */
    public function test_huge_stored_image_is_not_decoded(): void {
        get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'theme_customboost', 'filearea' => 'loginimage', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'huge.png'], self::png_header(20000, 20000));
        theme_customboost_process_login_image('theme_customboost/loginimage');
        // Trying to decode it would leave a debugging message: the file has no pixels.
        $this->assertDebuggingNotCalled();
    }
}
