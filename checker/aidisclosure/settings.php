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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Settings for the AI disclosure checker.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings->add(new admin_setting_configcheckbox(
        'coursechecker_aidisclosure/checkimages',
        get_string('checkimages', 'coursechecker_aidisclosure'),
        get_string('checkimages_desc', 'coursechecker_aidisclosure'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'coursechecker_aidisclosure/checkvideos',
        get_string('checkvideos', 'coursechecker_aidisclosure'),
        get_string('checkvideos_desc', 'coursechecker_aidisclosure'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'coursechecker_aidisclosure/checkmetadata',
        get_string('checkmetadata', 'coursechecker_aidisclosure'),
        get_string('checkmetadata_desc', 'coursechecker_aidisclosure'),
        1
    ));

    // Inform admins about the dependency on retained provenance metadata.
    // This is informational only: it never disables metadata removal or changes the checker.
    $settings->add(new admin_setting_heading(
        'coursechecker_aidisclosure/metadatapreservationnotice',
        get_string('metadatapreservationnotice', 'coursechecker_aidisclosure'),
        get_string('metadatapreservationnotice_desc', 'coursechecker_aidisclosure')
    ));
        // Optional verification of externally attributed image sources.
    $settings->add(new admin_setting_configcheckbox(
        'coursechecker_aidisclosure/verifyexternalsources',
        get_string('verifyexternalsources', 'coursechecker_aidisclosure'),
        get_string('verifyexternalsources_desc', 'coursechecker_aidisclosure'),
        0
    ));

    // Enable LLM-based disclosure checking.
    $settings->add(new admin_setting_configcheckbox(
        'coursechecker_aidisclosure/llmenabled',
        get_string('llmenabled', 'coursechecker_aidisclosure'),
        get_string('llmenabled_desc', 'coursechecker_aidisclosure'),
        0
    ));

    // Select the academic LLM provider.
    $settings->add(new admin_setting_configselect(
        'coursechecker_aidisclosure/llmprovider',
        get_string('llmprovider', 'coursechecker_aidisclosure'),
        get_string('llmprovider_desc', 'coursechecker_aidisclosure'),
        'mylab',
        [
            'mylab' => 'TH Lübeck MyLab',
            'gwdg' => 'GWDG AcademicCloud',
        ]
    ));

    // API key for GWDG AcademicCloud.
    $settings->add(new admin_setting_configpasswordunmask(
        'coursechecker_aidisclosure/gwdgapikey',
        get_string('gwdgapikey', 'coursechecker_aidisclosure'),
        get_string('gwdgapikey_desc', 'coursechecker_aidisclosure'),
        ''
    ));

    // Optional model override.
    $settings->add(new admin_setting_configtext(
        'coursechecker_aidisclosure/llmmodel',
        get_string('llmmodel', 'coursechecker_aidisclosure'),
        get_string('llmmodel_desc', 'coursechecker_aidisclosure'),
        '',
        PARAM_TEXT
    ));
}
