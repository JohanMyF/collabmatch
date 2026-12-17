# CollabMatch change history

## 0.3 Stable · 2026121701 · 17 December 2026

This build updates release metadata and documentation after the RC1 sandbox play-through. Game logic, database handling and tests are unchanged from RC1.

## 0.3 RC1 · 2026121700 · 17 December 2026

Sandbox candidate following 0.2 Alpha. The changes below describe the development cycle. The author subsequently confirmed successful sandbox gameplay.

- Update both players’ grades when a game finishes and preserve the best result across repeated attempts and bulk recalculation.
- Calculate the best individual score in the database. Process stale games in bounded batches and recheck expiry.
- Coordinate competing invitations, acceptance, solo starts, moves and turn expiry with Moodle locks.
- Keep help available until closed, add explicit answer feedback and improve keyboard focus after game updates.
- Restore timer settings, custom instructions, description files and grade settings through backup and restore.
- Extend privacy handling for listing users and deleting selected users’ data.
- Retain the existing upgrade steps for missing instructions and the previously saved default instruction placeholder.
- Supply the missing English message for a course without activities.
- Add automated checks for permissions, scoring, isolation, upgrade, backup, privacy, browser interaction, accessibility, database growth and overlapping requests.

### Upgrade notes

The last database savepoint is 2026121400. This candidate increments the plugin version without introducing a new schema migration. Use the normal Moodle upgrade process. Review any existing affected marks before deciding whether to recalculate them. Concurrency safeguards do not retrospectively repair duplicate games.

### Known limits

Invitations may have indistinguishable subjects when activities share a title. Use distinct titles for clarity. Verify the latest browser reports, remaining manual accessibility checks and real hosting behaviour before deployment.
