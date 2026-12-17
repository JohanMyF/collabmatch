# CollabMatch · Collaborative Match

**Moodle activity • mod_collabmatch • 0.3 Stable • 17 December 2026**

A learner can practise matching independently or invite a partner to take turns on a shared set of questions. The teacher supplies the items and categories. Players choose which item to tackle next. After the game, ask partners why they left certain items for one another. This gives the teacher a way to explore how learners make decisions together.

Try the activity in a sandbox before deploying it. The proposed educational benefits still need classroom evaluation.

## Create a short activity

1. Add **Collaborative Match** to a course. Give it a distinctive name so learners can recognise invitations.
2. Enter a prompt such as “Match each animal to its group.”
3. In **Target zones**, put each category on its own line.

```text
Bird
Mammal
```

4. In **Match pairs**, use one unique item per line, a single vertical bar and a category spelled exactly as above.

```text
Owl|Bird
Otter|Mammal
```

5. Write the learner instructions. For the first round, switch off the timer and remove any reference to a deadline. For a timed round, set 5 to 600 seconds and check that the instructions agree.
6. Save and display. To try paired play, have both learners visit the course and open the activity in separate signed-in sessions. The invitation list uses recent course access and permissions. One learner invites the other, who accepts and waits for the first move.

## What the marks mean

Each correct match earns the player one point. For a finished game, Moodle uses each learner’s correct matches divided by **all pairs in the activity**. The best finished percentage for that learner in this activity is scaled to the grade maximum.

With two pairs and a maximum of 100, one correct match each gives both partners 50. A solo learner who correctly matches both earns 100. A learner with a previous 100 retains it after a lower result. Decide whether this scoring model suits your assessment before using marks for credit. Keep the question set fixed once graded play begins. Changing the number of pairs can change recalculated marks.

## Install or upgrade in a sandbox

Back up the database, Moodle data directory and existing code together. Record a sample of current instructions, games and grades. Confirm that the installed build is older than 2026121701. Avoid uninstalling an existing activity to upgrade it.

Use the Moodle plugin installer with the ZIP containing only the collabmatch directory. For a manual installation place that directory under the site's active mod directory alongside other activities. On a standard Moodle 5.2 layout this is public/mod/collabmatch. Replace the previous code directory during maintenance and complete the upgrade through Site administration → Notifications. Purge caches and confirm the build under Plugins overview. To roll back, restore the matching backup of code, database and data files.

The declared minimum build remains 2024042200. The compatibility workflow targets selected PHP and database combinations for Moodle 4.5, 5.1, 5.2 and 5.3. Moodle 4.4 and 5.0 are outside that matrix. The 30-environment run covered RC1. Version 0.3 Stable changes only release metadata and documentation from RC1.

## Operations and privacy

Moodle stores player IDs, invitations and game state, choices, correctness and timestamps. Gradebook entries and notifications use Moodle services. Review privacy exports, deletion and course backup settings against local policy. Use synthetic accounts during acceptance.

The activity checks game state at roughly three-second intervals on relevant open pages. Configure Moodle cron. The daily cleanup task removes invitations older than 48 hours, untouched active or waiting games older than seven days and active or waiting games with a last move older than fourteen days. It processes candidates in batches of up to 500 and removes associated moves. Finished games remain outside this cleanup policy.

## Acceptance checklist

| Exercise | Evidence to record |
|---|---|
| Upgrade an existing activity | Original custom instructions, content, timer and sampled grades survive. |
| Play alone and with a partner | Turns change without manual refresh. The result and Gradebook match the scoring example. |
| Revisit after a connection interruption | The correct activity and latest saved move appear without a duplicate move. |
| Try a timed turn, keyboard, screen reader, mobile and zoom | Record where focus goes, whether the turn and result are understandable and any controls that cannot be reached. |
| Restore a backed-up course | Check files, instructions and the intended inclusion or exclusion of learner data. |
| Ask learners to explain their choices | Record whether turn-taking helped them discuss the categories and where they needed assistance. |

Record build, browser, role, observed result and any blocking defect. Automated accessibility scans do not certify conformance. Controlled concurrency measurements on a temporary runner do not establish hosting capacity.

## Development and testing

The repository keeps six GitHub Actions workflows for code checks and PHPUnit, compatibility, Behat, live browser and accessibility checks, historical data benchmarks and concurrent session testing. The install ZIP retains plugin tests and excludes GitHub workflows. See [CHANGELOG.md](CHANGELOG.md) for changes and limitations.

Developed by Johan Venter with AI assistance and Moodle developer documentation. Licensed under the [GNU GPL v3 or later](https://www.gnu.org/licenses/gpl-3.0.html).
