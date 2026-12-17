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
 * English language strings for CollabMatch.
 *
 * @package    mod_collabmatch
 * @category   string
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['active'] = 'Active';
$string['choice'] = 'Choice';
$string['chooseanswer'] = '2. Choose the best answer';
$string['chooseanswerdesc'] = 'Choose the answer that best matches the selected question.';
$string['choosequestion'] = '1. Choose a question';
$string['choosequestiondesc'] = 'Read the list and choose the question you want to play this turn.';
$string['chosenby'] = 'Chosen by';
$string['cleanupstalegamestask'] = 'Cleanup stale CollabMatch games';
$string['collabmatch:addinstance'] = 'Add a new Collaborative Match activity';
$string['collabmatch:manage'] = 'Manage Collaborative Match';
$string['collabmatch:play'] = 'Play Collaborative Match';
$string['collabmatch:view'] = 'View Collaborative Match';
$string['collabmatchcontent'] = 'Collaborative Match content';
$string['collabmatchname'] = 'Activity name';
$string['collabmatchname_help'] = 'Enter a meaningful name for this Collaborative Match activity.';
$string['collabmatchsettings'] = 'Collaborative Match settings';
$string['configureditems'] = 'Configured items';
$string['configuredzones'] = 'Configured zones';
$string['correct'] = 'Correct';
$string['currentturn'] = 'Current turn';
$string['defaulthowitworkstext'] = 'You have {seconds} seconds to choose your question and your answer. Choose the ones you know your opponent will find easy to do.';
$string['defaultprompttext'] = 'Choose the most appropriate collaborative move.';
$string['descriptionguidance'] = 'Put full learner instructions in the Description box above and tick "Display description on course page" if you want learners to see the instructions before opening the activity.';
$string['draw'] = 'Draw';
$string['errorhowitworkstextrequired'] = 'Please enter the How it works text.';
$string['errorpaircount'] = 'Please enter at least one match pair.';
$string['errorpairemptyparts'] = 'Each match pair must contain both an item and a correct zone.';
$string['errorpairformat'] = 'Each match pair must use exactly one pipe character, like this: Springbok|South Africa';
$string['errorpromptrequired'] = 'Please enter a prompt or instruction for learners.';
$string['errortimesecondsmax'] = 'The timer must not exceed 600 seconds.';
$string['errortimesecondsmin'] = 'The timer must be at least 5 seconds.';
$string['errorzonecount'] = 'Please enter at least one target zone.';
$string['eventcoursemoduleviewed'] = 'Collaborative Match activity viewed';
$string['finished'] = 'Finished';
$string['finishedstatedraw'] = 'It was a draw.';
$string['finishedstatelost'] = 'You lost.';
$string['finishedstatemulti'] = 'Game Over! {$a->youname} scored {$a->youscore} and {$a->partnername} scored {$a->partnerscore}. {$a->result}';
$string['finishedstatesolo'] = 'Game Over! Your last score was {$a->score} out of {$a->total} correct.';
$string['finishedstatewon'] = 'You won!';
$string['gamecannotbejoined'] = 'This game can no longer be joined.';
$string['gamejoined'] = 'You have joined the game.';
$string['gameprogress'] = 'Game progress';
$string['gradingguidance'] = 'Use Moodle’s standard grading controls above. Set the maximum grade there, and if you want completion by pass, set the Grade to pass in the gradebook or grading settings.';
$string['howitworksbutton'] = 'ℹ How it works';
$string['howitworkstext'] = 'How it works text';
$string['howitworkstext_help'] = 'This text is shown when learners click the How it works button. You may refer to the timer in your instructions.';
$string['incorrect'] = 'Incorrect';
$string['interactivitymovedlater'] = 'Interactive move controls will be connected in a later build step.';
$string['invalidinvitee'] = 'The selected learner cannot be invited.';
$string['invaliditem'] = 'The selected item is not valid.';
$string['invalidzone'] = 'The selected zone is not valid.';
$string['invite'] = 'Invite';
$string['inviteanotherlearner'] = 'Invite another learner';
$string['invited'] = 'Invited';
$string['inviteenotenrolled'] = 'The selected learner is not enrolled in this course.';
$string['invitefullmessage'] = 'has invited you to join a Collaborative Match game.';
$string['invitesent'] = 'Invitation sent to {$a}.';
$string['invitesmallmessage'] = 'Game invitation from {$a}';
$string['invitesubject'] = 'Game invitation: {$a}';
$string['itemalreadyused'] = 'That item has already been used.';
$string['joingame'] = 'Join game';
$string['joingamedesc'] = 'Click Join game to start the shared activity.';
$string['jsgamenotjoined'] = 'The game could not be joined.';
$string['jsinvalidgameselected'] = 'Invalid game selected.';
$string['jsinvaliduserselected'] = 'Invalid user selected.';
$string['jsinvitationnotsent'] = 'Invitation could not be sent.';
$string['jsitemzonebothrequired'] = 'Please choose both an item and a zone.';
$string['jsmovesubmitfailed'] = 'The move could not be submitted.';
$string['jssending'] = 'Sending...';
$string['jssingleplayerstartfailed'] = 'The single-player game could not be started.';
$string['lastsharedmove'] = 'Last shared move';
$string['makethebestmatch'] = 'Make the best match';
$string['makethebestmatchdesc'] = 'Choose a question, choose the best answer, then submit your move.';
$string['matchpairs'] = 'Match pairs';
$string['matchpairs_help'] = 'Enter one pair per line in the format Item | Zone.';
$string['messageprovider:gameinvite'] = 'Game invitation';
$string['modulename'] = 'Collaborative Match';
$string['modulename_help'] = 'Collaborative Match is a turn-based shared-state activity for one learner or two learners.';
$string['modulenameplural'] = 'Collaborative Matches';
$string['movesubmittedsuccessfully'] = 'Move submitted successfully.';
$string['multiplayermode'] = 'Multiplayer mode';
$string['noactivegamefound'] = 'No active game found.';
$string['noavailablelearners'] = 'No available learners have been active in this course in the last few minutes.';
$string['nogame'] = 'No active game was found for you in this activity.';
$string['nogameyet'] = 'No game yet';
$string['noinstances'] = 'There are no Collaborative Match activities in this course.';
$string['nomovesyet'] = 'No moves yet';
$string['notinvitedtothisgame'] = 'You were not invited to this game.';
$string['notyourturn'] = 'It is not your turn.';
$string['participant'] = 'Participant';
$string['partner'] = 'Partner';
$string['pendinginvites'] = 'Pending invitations';
$string['playera'] = 'Player A';
$string['playeralreadybusy'] = 'One of these learners is already busy in another game.';
$string['playerb'] = 'Player B';
$string['playmode'] = 'Play mode';
$string['playsolo'] = 'Play solo';
$string['playsolodesc'] = 'Start a one-player round and work through the matches at your own pace.';
$string['pleasewait'] = 'Please wait';
$string['pluginadministration'] = 'Collaborative Match administration';
$string['pluginname'] = 'Collaborative Match';
$string['pluginname_help'] = 'Collaborative Match is a turn-based shared-state activity for one learner or two learners.';
$string['privacy:collabmatchdata'] = 'CollabMatch data';
$string['privacy:metadata:collabmatch_game'] = 'Information about shared and single-player CollabMatch game instances.';
$string['privacy:metadata:collabmatch_game:currentturn'] = 'The user ID whose turn it currently is.';
$string['privacy:metadata:collabmatch_game:lastmove'] = 'The last recorded move in the game.';
$string['privacy:metadata:collabmatch_game:lastmovetime'] = 'The time when the last move was made.';
$string['privacy:metadata:collabmatch_game:lastplayer'] = 'The user ID who made the last move.';
$string['privacy:metadata:collabmatch_game:playera'] = 'The user ID of player A in the game.';
$string['privacy:metadata:collabmatch_game:playerb'] = 'The user ID of player B in the game.';
$string['privacy:metadata:collabmatch_game:timecreated'] = 'The time when the game record was created.';
$string['privacy:metadata:collabmatch_game:timemodified'] = 'The time when the game record was last modified.';
$string['privacy:metadata:collabmatch_move'] = 'Information about individual moves made in CollabMatch.';
$string['privacy:metadata:collabmatch_move:choice'] = 'The move choice recorded for the learner.';
$string['privacy:metadata:collabmatch_move:correct'] = 'Whether the recorded move was correct.';
$string['privacy:metadata:collabmatch_move:timecreated'] = 'The time when the move was recorded.';
$string['privacy:metadata:collabmatch_move:userid'] = 'The user ID of the learner who made the move.';
$string['privacy:metadata:core_grades'] = 'CollabMatch sends grade information to Moodle\'s gradebook subsystem.';
$string['privacy:you'] = 'You';
$string['prompttext'] = 'Prompt text';
$string['prompttext_help'] = 'Introductory text shown to learners before they make a move.';
$string['property'] = 'Property';
$string['recentmoves'] = 'Recent moves';
$string['remainingitems'] = 'Remaining items';
$string['result'] = 'Result';
$string['score'] = 'Score';
$string['setting'] = 'Setting';
$string['singleplayergamereused'] = 'Your existing single-player game has been reopened.';
$string['singleplayergamestarted'] = 'A new single-player game has been started.';
$string['singleplayermode'] = 'Single-player mode';
$string['singleplayernotenabled'] = 'Single-player mode is not enabled for this activity.';
$string['startsingleplayergame'] = 'Start single-player game';
$string['status'] = 'Status';
$string['submitmove'] = 'Submit move';
$string['targetzones'] = 'Target zones';
$string['targetzones_help'] = 'Enter one target zone per line.';
$string['teacherinfotext'] = 'Teacher information';
$string['teacherinfotext_desc'] = 'Enter one target zone per line, and one item-to-zone pair per line using the format Item|Zone. These settings define the playable content of the activity.';
$string['timerenabled'] = 'Enable turn timer';
$string['timerenabled_desc'] = 'Show a turn timer in the learner interface.';
$string['timerenabled_help'] = 'When enabled, learners will see a time limit for each turn.';
$string['timeseconds'] = 'Time per turn (seconds)';
$string['timeseconds_help'] = 'Enter the number of seconds learners have for each turn.';
$string['turnalreadychanged'] = 'Turn already changed.';
$string['turnexpiredmessage'] = '{$a} ran out of time. No point scored. Turn passed.';
$string['value'] = 'Value';
$string['versus'] = 'vs';
$string['viewonly'] = 'You can view this activity, but you do not have permission to play.';
$string['viewphpnointactions'] = 'This page is currently using the new compliant architecture. Some interactive actions may still be under construction.';
$string['waiting'] = 'Waiting';
$string['waitingmessage'] = 'Waiting for the other learner to complete the next move.';
$string['winner'] = 'Winner';
$string['winneris'] = 'Winner: {$a}';
$string['winners'] = 'Winner';
$string['you'] = 'You';
$string['yourturn'] = 'Your turn';
$string['yourturnmessage'] = 'Choose the best answer and submit your move.';
