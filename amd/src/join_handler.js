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
 * Handles joining invited games in CollabMatch.
 *
 * @module     mod_collabmatch/join_handler
 * @copyright  2026 Johan Venter <johan@myfutureway.co.za>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax', 'core/notification', 'core/str'], function(Ajax, Notification, Str) {
    'use strict';

    /**
     * Initialise join-game handling.
     *
     * @param {number} cmid
     */
    function init(cmid) {
        var buttons = document.querySelectorAll('[data-join-gameid]');

        if (!buttons.length) {
            return;
        }

        buttons.forEach(function(button) {
            button.addEventListener('click', function(e) {
                e.preventDefault();

                var gameid = parseInt(button.getAttribute('data-join-gameid'), 10);

                if (!gameid) {
                    Notification.alert(
                        'CollabMatch',
                        Str.get_string('jsinvalidgameselected', 'mod_collabmatch'),
                        Str.get_string('ok', 'moodle')
                    );
                    return;
                }

                if (button.disabled) {
                    return;
                }

                button.disabled = true;

                Ajax.call([{
                    methodname: 'mod_collabmatch_join_game',
                    args: {
                        cmid: cmid,
                        gameid: gameid
                    }
                }])[0]
                    .then(function(response) {
                        if (response && response.success) {
                            window.location.reload();
                            return null;
                        }

                        button.disabled = false;

                        return Promise.all([
                            Str.get_string('pluginname', 'mod_collabmatch'),
                            Str.get_string('jsgamenotjoined', 'mod_collabmatch'),
                            Str.get_string('ok', 'moodle')
                        ]);
                    })
                    .then(function(strings) {
                        if (strings) {
                            Notification.alert(strings[0], strings[1], strings[2]);
                        }
                        return null;
                    })
                    .catch(function(error) {
                        button.disabled = false;
                        Notification.exception(error);
                    });
            });
        });
    }

    return {
        init: init
    };
});
