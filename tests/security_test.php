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

use theme_customboost\local\settings_io;
use theme_customboost\output\dashboard;

/**
 * Security checks of the plan that are not covered by the tests of each class (SEG-01, 02, 04, 07, 13, 14, 17, 19).
 *
 * @package    theme_customboost
 * @category   test
 * @copyright  2026 Ayoze de Paz
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class security_test extends \advanced_testcase {
    /** @var string[] Markup that must never reach a page as markup. */
    private const PAYLOADS = [
        '<script>alert(1)</script>',
        '"><img src=x onerror=alert(1)>',
        "' onmouseover='alert(1)",
        '<a href="javascript:alert(1)">x</a>',
        '<img src=x onerror=alert(1) ',
        '&lt;script&gt;alert(1)&lt;/script&gt;',
        '{{{sitename}}}{{#js}}alert(1){{/js}}',
    ];

    /**
     * Assert that a fragment has no scripts, event handlers or javascript: links.
     *
     * @param string $html
     * @param string $message
     */
    private function assert_harmless(string $html, string $message): void {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//script')->length, "$message: script");
        $this->assertSame(0, $xpath->query('//@*[starts-with(name(), "on")]')->length, "$message: event handler");
        $links = $xpath->query('//@*[starts-with(translate(normalize-space(.), "JAVSCRIPT", "javscript"), "javascript:")]');
        $this->assertSame(0, $links->length, "$message: javascript link");
    }

    /**
     * The personal area with hostile user, course and category names and texts (SEG-01).
     */
    public function test_dashboard_payloads(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        foreach (self::PAYLOADS as $i => $payload) {
            // Written to the database directly: Moodle would clean the name, and the theme must not depend on that.
            $user = $gen->create_user();
            $DB->set_field('user', 'firstname', $payload, ['id' => $user->id]);
            $user = \core_user::get_user($user->id);
            $category = $gen->create_category(['name' => $payload]);
            $course = $gen->create_course(['fullname' => $payload, 'shortname' => "c$i", 'category' => $category->id]);
            $gen->enrol_user($user->id, $course->id, 'student');
            set_config('dashboardgreeting', $i % 2 ? $payload . '{firstname}' : '', 'theme_customboost');
            set_config('dashboardsubtitle', $payload, 'theme_customboost');
            $this->setUser($user);
            $renderer = $PAGE->get_renderer('core');
            $dashboard = new dashboard($user, 6, 'all', options::CARD_ELEMENTS);
            $html = $renderer->render_from_template('theme_customboost/dashboard', $dashboard->export_for_template($renderer));
            $this->assertStringContainsString('ct-course-card-title', $html);
            $this->assert_harmless($html, $payload);
        }
    }

    /**
     * Course images with quotes in the file name stay inside their attribute (SEG-02).
     */
    public function test_course_image_name(): void {
        global $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $image = imagecreatetruecolor(10, 10);
        ob_start();
        imagepng($image);
        get_file_storage()->create_file_from_string(['contextid' => \context_course::instance($course->id)->id,
            'component' => 'course', 'filearea' => 'overviewfiles', 'itemid' => 0, 'filepath' => '/',
            'filename' => "a' onerror='alert(1)' x=.png"], ob_get_clean());
        $this->setUser($user);
        $renderer = $PAGE->get_renderer('core');
        $html = $renderer->render_from_template(
            'theme_customboost/dashboard',
            (new dashboard($user))->export_for_template($renderer)
        );
        $this->assertStringContainsString('overviewfiles', $html);
        $this->assert_harmless($html, 'file name');
    }

    /**
     * Every unescaped variable of the templates is in this reviewed list; a new one has to be reviewed too (SEG-01).
     */
    public function test_unescaped_template_variables(): void {
        $reviewed = [
            // HTML generated by core, or cleaned with format_text() before the template.
            'admin_preview' => [],
            'dashboard' => [],
            'login' => ['bodyattributes', 'leftinstructions', 'loginfootertext', 'output.main_content',
                'output.standard_top_of_body_html'],
            // Same variables as Boost's template, plus the footer text (".", from ct_footer_text()).
            'theme_boost/footer' => ['.', 'output.communication_link', 'output.debug_footer_html', 'output.login_info',
                'output.moodle_release', 'output.page_doc_link', 'output.services_support_link',
                'output.standard_end_of_body_html', 'output.standard_footer_html', 'output.supportemail',
                'output.telemetry_traceid'],
            'theme_boost/navbar' => ['.', 'config.homeurl', 'output.edit_switch', 'output.page_heading_menu',
                'output.search_box'],
            'theme_boost/admin_setting_tabs' => ['html'],
        ];
        $found = [];
        $root = dirname(__DIR__) . '/templates/';
        foreach (array_merge(glob($root . '*.mustache'), glob($root . '*/*.mustache')) as $file) {
            preg_match_all('/\{\{(?:\{\s*([^}\s]+)\s*\}|&\s*([^}\s]+)\s*)\}\}/', file_get_contents($file), $matches);
            $names = array_unique(array_filter(array_merge($matches[1], $matches[2])));
            sort($names);
            $found[substr($file, strlen($root), -strlen('.mustache'))] = $names;
        }
        ksort($found);
        ksort($reviewed);
        $this->assertSame($reviewed, $found);
    }

    /**
     * The administrator's SCSS cannot read files outside the theme directories (SEG-04).
     */
    public function test_scss_cannot_read_other_files(): void {
        global $CFG;
        $this->resetAfterTest();
        $secret = make_request_directory() . '/secret.scss';
        file_put_contents($secret, '.leaked { color: red; }');
        $php = $CFG->dirroot . '/theme/customboost/version.php';
        foreach ([$secret, 'file://' . $secret, $php, 'http://127.0.0.1:9/x.scss'] as $path) {
            set_config('scss', "@import \"$path\";", 'theme_customboost');
            try {
                $css = \theme_config::load('customboost')->get_css_content_debug('scss', null, null);
            } catch (\Exception $e) {
                // Refused by the compiler: nothing was read either.
                $css = '';
            }
            $this->resetDebugging();
            $this->assertStringNotContainsString('.leaked', $css, $path);
            $this->assertStringNotContainsString('MOODLE_INTERNAL', $css, $path);
        }
    }

    /**
     * Cards never show courses the user cannot enter: hidden, suspended, expired, future or not enrolled (SEG-07).
     */
    public function test_cards_only_show_accessible_courses(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $courses = [];
        foreach (['open', 'hidden', 'suspended', 'expired', 'future', 'none', 'left'] as $name) {
            $courses[$name] = $gen->create_course(['fullname' => $name, 'visible' => $name !== 'hidden']);
        }
        $gen->enrol_user($user->id, $courses['open']->id, 'student');
        $gen->enrol_user($user->id, $courses['hidden']->id, 'student');
        $gen->enrol_user($user->id, $courses['suspended']->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $gen->enrol_user($user->id, $courses['expired']->id, 'student', 'manual', time() - WEEKSECS, time() - DAYSECS);
        $gen->enrol_user($user->id, $courses['future']->id, 'student', 'manual', time() + DAYSECS);
        $this->setUser($user);
        $favourites = \core_favourites\service_factory::get_service_for_user_context(\context_user::instance($user->id));
        foreach ($courses as $course) {
            // The worst case: all of them were visited and starred before.
            $DB->insert_record('user_lastaccess', ['userid' => $user->id, 'courseid' => $course->id, 'timeaccess' => time()]);
            $favourites->create_favourite('core_course', 'courses', $course->id, \context_course::instance($course->id));
        }

        foreach (options::DASHBOARD_SOURCES as $source) {
            $data = (new dashboard($user, 12, $source))->export_for_template($PAGE->get_renderer('core'));
            $this->assertSame(['open'], array_column($data['courses'], 'fullname'), $source);
        }
    }

    /**
     * A deleted course, a missing category and a missing course image leave the personal area working (SEG-19).
     */
    public function test_missing_data(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $kept = $gen->create_course(['fullname' => 'Kept']);
        $deleted = $gen->create_course(['fullname' => 'Deleted']);
        foreach ([$kept, $deleted] as $course) {
            $gen->enrol_user($user->id, $course->id, 'student');
            $DB->insert_record('user_lastaccess', ['userid' => $user->id, 'courseid' => $course->id, 'timeaccess' => time()]);
        }
        delete_course($deleted, false);
        $DB->set_field('course', 'category', 999999, ['id' => $kept->id]);
        $this->setUser($user);

        foreach (options::DASHBOARD_SOURCES as $source) {
            $data = (new dashboard($user, 6, $source))->export_for_template($PAGE->get_renderer('core'));
            $this->assertSame($source === 'starred' ? [] : ['Kept'], array_column($data['courses'], 'fullname'), $source);
        }
    }

    /**
     * The import takes hostile values as data: raw HTML is cleaned when shown and nothing outside the theme changes
     * (SEG-13, SEG-14).
     */
    public function test_import_is_confined(): void {
        global $CFG, $PAGE;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $admins = $CFG->siteadmins;
        $evil = '<p>Legal</p><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">x</a>';
        $result = settings_io::import(json_encode(['format' => settings_io::FORMAT, 'settings' => [
            'footertext' => $evil,
            'logintitle' => $evil,
            'siteadmins' => '2,3',
            'core/siteadmins' => '2,3',
            'version' => '1',
            'loginimage' => '/../../config.php',
            'scss' => 'a { color: ',
        ]]));

        $this->assertSame(['footertext'], $result['applied']);
        $this->assertEqualsCanonicalizing(['logintitle', 'scss'], array_keys($result['rejected']));
        $this->assertEqualsCanonicalizing(['siteadmins', 'core/siteadmins', 'version', 'loginimage'], $result['unknown']);
        $this->assertSame($admins, $CFG->siteadmins);
        $this->assertNotSame('1', get_config('theme_customboost', 'version'));

        $page = new \moodle_page();
        $page->set_context(\context_system::instance());
        $page->set_url('/');
        $page->force_theme('customboost');
        $footer = $page->get_renderer('core', null, RENDERER_TARGET_GENERAL)->ct_footer_text();
        $this->assertStringContainsString('Legal', $footer);
        $this->assert_harmless($footer, 'footer');
    }
}
