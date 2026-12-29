# QD-V4110-COMPLIANCE: kariricode/cache

Quality record of version 7.0.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`a21d0d59c`](https://github.com/KaririCode-PHP/cache/commit/a21d0d59ceaf5ea03ea25facca9225c187ab7cd5),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 145 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 421 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 71 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | cache-get: 2,788,772 opcache (-3.86%), 1,292,116 jit (-1.52%); cache-set: 16,574,892 opcache (-2.44%), 13,817,727 jit (-2.30%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 486 tests, 28,235 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 96.15% (1,298 of 1,350), domain 96.24% (921 of 957); branches: 92.55% (1,243 of 1,343), domain 92.37% (920 of 996); counted on a copy of `src/` in which the 22 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist (a lower bound: 9 tests that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer infection` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 91%, 1,711 mutants, 145 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 54 tests, 1,822 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 138 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 71 run, 13 illustrative | pass |

## Reproduction

[CI run 52422289221](https://github.com/KaririCode-PHP/cache/actions/runs/52422289221) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`d8f4f01506be0c222deaec519a7af475bee2a5ec`. The reviewer is an AI agent (Claude) that wrote
none of the changes, apart from the wording of the corrections it asked for. Another such agent had
reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | Earlier reviews compared the README, the changelog, SECURITY.md and the docblocks with the code, the last of them at commit b656477, and that acceptance stands. This review read the two later commits, which change three documents, one test dependency and the lock file, read the README, SECURITY.md and the 7.0.0 section of the changelog as a user who upgrades, and followed the upgrade steps with a store that version 6.1.2 had written: every step was right. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect is known at this commit, and no executable code has changed since the earlier reviews accepted it. This review compared the code with that of 6.1.2 once more and attacked the class list of PhpSerializer: of two million generated values it refused exactly those that held an object outside the list and gave the others back unchanged, and none of 2.4 million damaged payloads built an unlisted object. Tags agreed with a simple model in five million operations, one caller refreshes a locked entry while the others get the stored value, and the file store left the files of others alone. |
| G4: the declared levels have evidence | Accepted | The earlier review compared the ASVS table in SECURITY.md with the code and its tests, and no row and no declared level has changed since. This review checked that every test named as evidence exists, repeated the rows on deserialization and file paths with its own probes, and ran the conformance tests that check the declaration of ARFA 1.3 level 1 and ASVS 5.0 level 1. |

The decision covers the commits after that revision as well: they add 3 corrections of documents in the reviewer's own words and this record,
and change nothing else.

The final check ran without Redis, APCu and igbinary, so it does not repeat the tests that need them; the CI job installs the three. IgbinarySerializer and APCu have no class list, and a store that untrusted programs can write to stays outside what the library can protect. An object whose class is missing from the list raises no error, its entry is only never found, so an application has to check its list. Two scopes of which one begins with the other plus a colon can share keys; the README says how to name scopes to avoid it. Four follow-up points are kept in a public issue.
