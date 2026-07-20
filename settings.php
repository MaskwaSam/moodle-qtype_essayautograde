<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Site settings for the Essay (auto-grade) question type.
 *
 * @package    qtype_essayautograde
 * @copyright  2026 Sam Patterson
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $component = 'qtype_essayautograde';

    $settings->add(new admin_setting_heading(
        'qtype_essayautograde/deferredsettings',
        get_string('deferredsettings', $component),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'qtype_essayautograde/deferredcronenabled',
        get_string('deferredcronenabled', $component),
        get_string('deferredcronenabled_desc', $component),
        1
    ));

    $settings->add(new admin_setting_configtext(
        'qtype_essayautograde/deferredwindowstart',
        get_string('deferredwindowstart', $component),
        get_string('deferredwindowstart_desc', $component),
        '01:00',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configtext(
        'qtype_essayautograde/deferredwindowend',
        get_string('deferredwindowend', $component),
        get_string('deferredwindowend_desc', $component),
        '05:00',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configtext(
        'qtype_essayautograde/deferredmaxperrun',
        get_string('deferredmaxperrun', $component),
        get_string('deferredmaxperrun_desc', $component),
        25,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'qtype_essayautograde/deferredmaxretries',
        get_string('deferredmaxretries', $component),
        get_string('deferredmaxretries_desc', $component),
        3,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'qtype_essayautograde/deferredretrydelay',
        get_string('deferredretrydelay', $component),
        get_string('deferredretrydelay_desc', $component),
        900,
        PARAM_INT
    ));
}
