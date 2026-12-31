# CLAUDE.md

Read and follow the mandatory private testing and stable release policy in [SECURITY.md](SECURITY.md) before any Git, CI, packaging or publication work. For ordinary RC testing follow [docs/private-rc.md](docs/private-rc.md). Only use the main workflow with draft_rc after green CI. Never push an RC tag, publish the draft, attach a public ZIP or update Joomla for an RC. Keep undisclosed fixes in private repositories and CI.

@AGENTS.md

## Protected features and release notes

- Follow the protected-feature and release-note rules in `AGENTS.md`: never remove or disable the Piranha Easter Egg or omit its WebP, including when shrinking an installer; retain replay, the final frame and X/Escape closure. Keep XLSX exports and their required runtime dependencies.
- Every private RC build and public stable release requires matching, non-empty entries for its exact version in `CHANGELOG.md` and `com_breezingformsng_changelog.xml` before any build, tag or publication. Align the GitHub release body with those entries, describe user benefits rather than internal build logs, and verify publication after the changes reach `main` before claiming the public notes are updated.
