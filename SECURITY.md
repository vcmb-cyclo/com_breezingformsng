# Security Policy

## Private testing and public releases

For ordinary, non-sensitive work, [the private RC workflow](docs/private-rc.md) may create an unpublished release draft with a ZIP accessible to collaborators with write access. Source code and CI logs remain public. The exception covers only the draft and its attachment.

- These rules apply to every contributor and AI assistant, including delegated tasks. Read SECURITY.md before release work. They take precedence over older release examples.
- Ordinary non-sensitive work may use public PRs. Keep every release candidate private. Unpublished GitHub release drafts for RCs are allowed in the public repository, including privately attached RC ZIPs and neutral draft notes, provided access remains restricted to authorised collaborators. Never publish these drafts or expose RC tags, branches, ZIPs, links, notes or CI artifacts publicly. A release draft does not make its target Git history private: do not push an RC tag, branch or undisclosed fix to the public repository to prepare a draft. Stop if confidentiality cannot be verified.
- Use GitHub private vulnerability reporting. Handle undisclosed reports, code, tests, commits, PRs, logs and security-sensitive draft notes only in a verified private workspace or advisory fork. The release-draft exception above permits neutral notes only; it does not permit undisclosed vulnerability details. Use private CI with restricted logs and artifacts. Stop if confidentiality cannot be verified.
- Build each requested test package from the current source with the official production scripts under build/. Never reuse an earlier ZIP. Share only with authorised testers over a private channel. After publication remove obsolete test artifacts, preserving stable releases and user data.
- Require explicit approval from Gilles for the exact stable version and green CI on the reviewed commit. For security fixes, coordinate publication of source, stable ZIP, Joomla update, changelog, CVEs and credit in one release window. Never disclose a new fix through a public review before the installable update is ready.
- Attackers read release notes. Before the stable release is installable by every site, no public text may reveal an undisclosed security fix: changelog, release body, PR title or description, commit message, branch name, issue, test name, code comment or CI log. Keep the real description in the private workspace and, in the changelog of a private RC build, use only neutral wording that names no extension, component, flaw type or affected input. Never list a security fix in an RC that ships before the stable version, and never revise an earlier RC's security scope afterwards.
- Saying too little is a failure as well. The stable release must describe every security fix under Security (affected area, kind of flaw, fixed version, CVE and reporter credit if wished), with none omitted, so that a site owner can tell what was fixed. Answer each reporter, confirm the fix to them and ask whether they want credit.
- Only stable numeric versions may be published; preparing an unpublished RC release draft does not authorise publication. Never move a published tag or replace a published ZIP. Verify the public release, SHA-256, Joomla stable feed and download after publication. If any check fails, stop and report it before announcing success.

BreezingForms NG is a community-maintained form builder for Joomla 6. This policy covers the
component and the module and plugins installed with its package.

## Supported Versions

Security fixes are published in a new release of the current version line. Earlier versions do not
receive them, so upgrade to the latest release.

| Version                                       | Supported          |
| --------------------------------------------- | ------------------ |
| Latest stable 6.1.x version | :white_check_mark: |
| < 6.1                                         | :x:                |

The supported versions require Joomla 6 and PHP 8.4 or later.

## Reporting a Vulnerability

Do not report a vulnerability in a public issue, pull request or discussion.

Report it privately through GitHub: on the repository, open the **Security** tab and choose
**Report a vulnerability**. Include:

- the affected version, and your Joomla and PHP versions;
- the affected screen, URL or file;
- the steps to reproduce it, and what an attacker can achieve;
- the access it needs: anonymous visitor, registered user or administrator.

Do not send real submitted form data, payment details, passwords or API keys. Test only on a site
you own or are allowed to test.

## What to Expect

The project is maintained on a best-effort basis, without a guaranteed response time. After your
report:

- we confirm that we received it and check whether we can reproduce it;
- if we accept it, we prepare a fix and publish it in a new release, then describe the issue in the
  changelog or a security advisory;
- if we decline it, we explain why.

Please keep the report private until the fix is released. We credit you in the changelog or the
advisory if you wish.

## Scope

These are outside this policy:

- **Joomla itself:** report it to the Joomla Security Strike Team.
- **Stripe, PayPal, other services and third-party extensions:** report it to their maintainers.
- **Scripts added to a form by its administrators:** these PHP and JavaScript scripts run on the
  site by design, so a flaw in one belongs to whoever wrote it.
- **Development tools:** the npm packages used to test this repository are not part of the installed
  package. Report them only if they affect the released package or its build.
