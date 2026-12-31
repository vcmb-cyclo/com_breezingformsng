# AGENTS.md

Read and follow the mandatory private testing and stable release policy in [SECURITY.md](SECURITY.md) before any Git, CI, packaging or publication work. For ordinary RC testing follow [docs/private-rc.md](docs/private-rc.md). Only use the main workflow with draft_rc after green CI. Never push an RC tag, publish the draft, attach a public ZIP or update Joomla for an RC. Keep undisclosed fixes in private repositories and CI.

## Development budget and local execution (Gilles, 2026-12-20)

- Default workflow: inspect only relevant code, make the requested changes, review the diff, and stop. Build a local ZIP once only when requested. A local RC/ZIP request does not authorize local testing.
- Run tests ONLY in GitHub Actions for PRs/RCs. Do not run local PHPUnit, Playwright, browser journeys, linters, static analysis, syntax checks, package-validation scripts or ad hoc test scripts unless Gilles explicitly requests that specific local verification.
- Do not create/start Docker test environments, background processes, screenshots, PNGs or visual test artifacts without an explicit request. Do not test mobile layouts: this product is used on desktop; mobile testing requires an explicit request.
- All models and agents MUST NOT create any instance, container, Docker/Compose project or replacement test environment without Gilles's formal, explicit authorization for that creation. Authorization to test locally applies only to the existing instance named by Gilles; it never authorizes creating another instance. If that instance is unavailable, stop and ask instead of creating one.
- Use one agent by default. Do not spawn subagents or parallel agent work unless Gilles explicitly asks for it. Avoid repeated searches, checks and rebuilds, and keep tool output and reports concise.
- Existing acceptance checklists and test matrices describe coverage for GitHub CI, not permission to execute locally. Report CI as pending/not run when appropriate; do not block an explicitly requested local ZIP on unrequested local verification.
- These rules take precedence over conflicting verification, visual-validation and delegation instructions in repository guides or skills. Preserve application security and test coverage; move execution to CI rather than silently dropping it.

## Scope and sources

- Target Joomla 6.2 and PHP 8.4 in production; code must also be compatible with PHP 8.5. Use native, non-deprecated APIs and modern conventions. No compatibility code for older versions: no fallbacks, polyfills, shims or runtime version checks.
- Before editing, read `docs/best-practices/README.md` and only the relevant thematic guides it lists. Verify API signatures against the installed CMS source or versioned official documentation; do not assume external documentation matches the installed patch release.
- Follow higher-priority instructions when they conflict with this file, and flag repository-level conflicts.

## Changes

- Identify the task boundaries, existing design, persistence effects, security threats and test plan. Change only what the task requires; avoid unrelated formatting, refactoring, dependency upgrades and translation changes.
- For UI requests, turn every written and annotated requirement into a concise acceptance checklist before editing. Inventory and preserve existing controls and persisted choices unless removal is explicit. Save/reload and functional verification run in GitHub CI; clearly report pending verification when delivering local changes or a requested ZIP.
- Preserve data, forms, URLs, ACL behavior, translations, public interfaces and migration paths unless the task explicitly changes them.
- In the administrator forms list, display the modified/created date without a time component; do not restore the time in later UI changes.
- Use namespaced MVC, the extension service provider / DI and official APIs for new Joomla code. Follow native Joomla 6 administrator patterns; keep custom CSS and JavaScript minimal, separate MVC responsibilities, and preserve a non-AJAX fallback when practical.
- Validate authorization server-side; protect state-changing web actions against CSRF; validate input; escape output by context; bind untrusted SQL values and allowlist SQL identifiers. Never leak secrets or log sensitive submitted form data.
- Do not run destructive schema changes, data deletion, mass renames or installer cleanup without explicit authorization and a migration/rollback plan. Keep installers idempotent and handle existing installations, upgrades and reinstalls conservatively.

## Translations

- Route user-facing strings through translation keys. Update `en-GB`, `fr-FR`, `de-DE`, `it-IT`, `es-ES`, `hu-HU`, `nl-NL` and `tr-TR` together for every translation change. Keep wording aligned, with correct spelling, grammar, typography and accents in each language. Preserve keys and placeholders.
- In translation conflicts, follow explicit instructions from Gilles and this file before the translation skill and Joomla conventions.

## Verification and report

- Run verification in GitHub Actions only and require green CI before merge or stable publication. Local execution requires an explicit request under the development-budget rules above. Report failures and skips.
- Only when local frontend verification is explicitly requested, load the installed Node.js toolchain with `source ~/.nvm/nvm.sh && nvm use 22`. Do not launch toolchain discovery or setup for unrequested checks.
- When a test fails, diagnose its cause before rerunning it. Do not repeat an unchanged failing command. Limit retries to a targeted correction or a materially different approach, and report a persistent blocker promptly instead of looping. Do not declare a required check passed without a successful run.
- Add or update relevant tests for GitHub CI when necessary. Run PHP syntax checks, PHPCS, PHPStan, PHPUnit and functional checks in GitHub Actions, not locally. Do not generate ad hoc local test scripts or artifacts without an explicit request.
- Since BF 6.1.0, all ordinary tests and all Gilles's sites run exclusively in native Joomla 6 mode: every Joomla compatibility plugin (`behaviour/compat`, `behaviour/compat6`) and BF compatibility plugin (`system/bfcompat`) MUST be disabled. An enabled plugin on a local site is a historical oversight: disable it; do not restore that enabled state after ordinary tests. Apply this to every model/agent and every local/CI test process.
- The only exception is an explicitly named compatibility-mode test series on Joomla 6. That series MUST enable both `behaviour/compat6` and `system/bfcompat`, assert their actual state and execution, and exercise BF editing, import, rendering and submission. It supplements the pure-mode suite and never substitutes for it. Never enable compatibility on Gilles's local site unless he explicitly requests that compatibility test.
- Every code path that runs only when an optional extension is enabled (add-on plugins Dropbox, Mailchimp, Salesforce, event listeners, integrations) must be executed by at least one GitHub CI test, on the real Joomla classes, with that extension enabled. A source-text test or a run with the extension disabled does not cover it. Explicitly requested manual runs must restore the previous state, except compatibility plugins which must remain disabled outside an explicitly authorized compatibility test.
- Put every locally built release ZIP in `build/`.
- When Gilles requests local Joomla testing, use only the existing instance he identifies. Use the `joomla6-joomla-1` instance at `http://localhost:9080` first when it exists; otherwise the BreezingForms NG instance, Docker project `breezingforms-ng`, container `bfng_joomla`, at `http://localhost:8082`. Confirm the installed version before testing. Check Docker Desktop first and ask Gilles to start it if its engine is unavailable. Never create an instance to replace an unavailable one. Docker is not required for a Git push or pull request.
- Use private CI for confidential changes. Ordinary reviewed changes may use public CI with the unpublished draft procedure.
- After a PR is merged into `main` and GitHub CI passes on the merged commit, automatically delete the remote source branch (including RC and Dependabot branches) unless Gilles asks to keep it. First verify that its current tip is included in `main`, no open PR uses it, and it is neither protected nor the default branch. Delete only the verified tip and confirm removal on GitHub. If any check fails or the branch changes, keep it and report why. Preserve local branches, tags and releases.
- After copying installed application files into the explicitly authorized existing Joomla container, restore them to `www-data:www-data` with normal file permissions so Joomla updates remain writable.
- In GitHub CI, verify installer/DB changes with fresh install, upgrade and idempotence against disposable databases. Verify view/form changes with relevant frontend/administrator paths, ACL, CSRF, translations and light/dark desktop layouts. No local execution or mobile testing is implied.
- For GitHub CI visual coverage or explicitly requested local desktop validation, use the Windows reference displays: 1920 × 1080 physical pixels at 150% scaling (1280 × 720 logical CSS pixels) and 125% scaling (1536 × 864 logical CSS pixels). Account for browser chrome, taskbar and window borders. Do not produce local captures unless explicitly requested.
- Report changed files, functional and migration impact, security considerations, checks run with pass/fail/not-run results, and remaining risks. Never claim a check passed unless executed.

## Agent workflow

- Work with one agent. Subagents require an explicit request from Gilles; when authorized, assign disjoint ownership and avoid duplicate investigation or checks.
- If a commit is requested, make one coherent commit; do not let subagents commit independently. Verification remains in GitHub CI unless local execution is explicitly requested.

## Output

- Complete the requested task, then stop. Return code directly when requested; keep explanations concise and avoid legacy alternatives or pseudocode.

## Protected features and release notes

- Preserve the administrator installation/update summary screen (logo/version, installed extensions and enabled states, release notes, sample-form and navigation links). It MUST remain available after successful install, update and reinstall. Never remove, suppress or make it optional to reduce installer output or speed up tests. CLI/JSON responses must keep their native format; cover Joomla's update-manager path, ZIP installation and grouped updates in GitHub CI so the summary cannot silently disappear.
- Never remove, disable or omit the About Piranha Easter Egg or its WebP animation. This also applies to package-size optimizations. Preserve its five-click logo trigger, replay from the beginning, final-frame display and user-controlled X/Escape closure.
- Preserve XLSX spreadsheet exports and their required runtime dependencies when reducing package size.
- For every release, including every RC and stable version, create a non-empty entry for the exact release version in both `CHANGELOG.md` and `com_breezingformsng_changelog.xml` before building, tagging or publishing it. Review the complete diff and commit history from the previous release; for a stable release, aggregate the full cycle since the previous stable tag, including all RC changes.
- Keep the Markdown changelog, XML changelog and GitHub release body semantically aligned. Write concise plain-English entries under public categories such as Added, Changed, Fixed and Security, describing observable behavior or administrator benefit. Exclude internal build logs, release mechanics and development-only dependency changes.
- In public release notes and installation changelogs, describe the form editor features directly without a “QuickMode” prefix. Name QuickMode, Classic or EasyMode when necessary to explain legacy forms or conversion.
- Security fixes follow SECURITY.md: never describe an undisclosed fix in the Markdown changelog, XML changelog, release body, PR or commit of an RC or any unreleased build; the non-empty entry for an RC then uses neutral wording only. The stable entry lists every security fix explicitly under Security, with none omitted and no vague "Security update" line.
- Do not claim the public changelog is updated until the change is merged into `main` and the published GitHub release body has been read back and verified.
- When excluding files shipped by earlier versions, add idempotent installer cleanup for the exact obsolete paths and cover protected assets/user data in GitHub CI. Report deletion failures; never sweep entire runtime dependency directories.
