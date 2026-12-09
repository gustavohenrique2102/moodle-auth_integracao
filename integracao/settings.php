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
 * Administration menu registration for partner platforms.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$sectionname = $plugininfo->get_settings_section_name();
$partnersurl = new moodle_url('/auth/integracao/partners.php');
$settingsurl = new moodle_url('/admin/settings.php', ['section' => $sectionname]);

// Manage authentication links to admin/settings.php even when the plugin registers an external page.
if ($PAGE->has_set_url() && $PAGE->url->compare($settingsurl, URL_MATCH_EXACT)) {
    require_capability('moodle/site:config', context_system::instance());
    redirect($partnersurl);
}

$ADMIN->add('authsettings', new admin_externalpage(
    $sectionname,
    new lang_string('pluginname', 'auth_integracao'),
    $partnersurl,
    'moodle/site:config',
));

$settings = null;
