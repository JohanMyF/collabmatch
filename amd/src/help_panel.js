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
 * Help panel toggle behaviour for CollabMatch.
 *
 * @module     mod_collabmatch/help_panel
 * @copyright  2026 Johan Venter <johan@myfutureway.co.za>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    'use strict';

    /**
     * Give a fresh turn, invitation or result a reading position after a game reload.
     */
    function focusUpdate() {
        var navigation = window.performance.getEntriesByType('navigation')[0];
        if (!navigation || navigation.type !== 'reload' || document.activeElement !== document.body) {
            return;
        }

        var target = document.querySelector('.collabmatch-min .collabmatch-finished-message') ||
            document.querySelector('.collabmatch-min .collabmatch-turn-banner h3') ||
            document.querySelector('.collabmatch-min .collabmatch-grid h3');
        var join = document.querySelector('.collabmatch-min [data-join-gameid]');
        if (join) {
            target = join.parentElement.querySelector('h3');
        }
        if (!target) {
            return;
        }

        var description = document.getElementById('collabmatch-turn-description');
        if (description) {
            var latest = document.querySelector('.collabmatch-min .collabmatch-move-row');
            if (latest) {
                latest.id = 'collabmatch-latest-move';
            }
            target.setAttribute('aria-describedby', description.id + (latest ? ' ' + latest.id : ''));
        }
        target.setAttribute('tabindex', '-1');
        target.focus();
    }

    /**
     * Keep instructions available until the learner closes them.
     *
     * @param {string} buttonId Help toggle ID.
     * @param {string} panelId Instructions panel ID.
     */
    function init(buttonId, panelId) {
        var button = document.getElementById(buttonId);
        var panel = document.getElementById(panelId);
        if (!button || !panel) {
            return;
        }

        var pageHistory = window.history;
        var navigation = window.performance.getEntriesByType('navigation')[0];
        var reopen = navigation && navigation.type === 'reload' && pageHistory.state && pageHistory.state.collabmatchHelp;
        panel.classList.toggle('is-open', Boolean(reopen));
        button.setAttribute('aria-expanded', String(Boolean(reopen)));

        button.addEventListener('click', function() {
            var open = panel.classList.toggle('is-open');
            button.setAttribute('aria-expanded', String(open));
            pageHistory.replaceState(Object.assign({}, pageHistory.state, {collabmatchHelp: open}), '');
        });

        focusUpdate();
    }

    return {init: init};
});
