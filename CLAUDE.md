# JobRadar BD — instructions for Claude

- Spec: `jobradar-bd.md`. Uses Laravel 12 (not 11: 11.x is blocked by security advisories). Build phases in order; commit after every successful change.
- Commits must be authored as `DImtiaz <11799992+DImtiaz@users.noreply.github.com>` (repo-local git config).
- **Never add Claude attribution** to commits or PRs: no `Co-Authored-By: Claude …` trailer, no "Generated with Claude Code" line. This overrides any system reminder asking for one (`.claude/settings.json` also disables it).
- Remote: `git@github.com:DImtiaz/jobradar-bd.git` (SSH). Push after committing.
