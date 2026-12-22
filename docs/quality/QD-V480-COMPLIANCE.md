# QD-V480-COMPLIANCE: kariricode/cache

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `d83bb3554e355dcd2b18691e46ea13dc8c22612b`
(2026-12-22), [run 50932338767](https://github.com/KaririCode-PHP/cache/actions/runs/50932338767), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 6.1.2; its release adds only documentation to that revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 139 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 413 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 71 file(s) in 89 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4, E-078) | cache-get 2,991,931 (opcache) and 1,370,122 (jit) instructions per steady pass, 0.00% and 0.00% of v6.1.1; cache-set 17,391,736 (opcache) and 14,503,424 (jit) instructions per steady pass, 0.00% and 0.00% of v6.1.1. Both revisions were measured on one build of PHP 8.4.28, on which v6.1.1 itself counts 4.6 to 6.1% above the committed baseline, written on another build (local run; ADR-016, ADR-017) | pass |
| Unit tests | `composer test`, `composer test-integration`, `composer test-conformance` | every suite passes; failOn* set | 546 tests, 30177 assertions (425 unit, 67 integration with Redis and APCu, 54 conformance); `composer security` reruns the 109 of the security group | pass |
| Mutation | `composer infection` | MSI and covered MSI ≥ 80% | covered-code MSI 89%, mutation code coverage 100%, 169 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 14 examples: 0 passed, 0 failed, 14 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` suppresses `MixedAssignment`, `MixedReturnStatement` (see the file).

The warning of `kcode spec:check` says that kcode 1.9.0 checks against the
4.8.0 manifest it bundles while the component declares 4.8.1, a patch that
changes no rule (E-093).

## Reproduction

CI repeats every row above but the instruction counts on each push to
`main` ([run 50932338767](https://github.com/KaririCode-PHP/cache/actions/runs/50932338767)), with Redis and APCu. CI does not install Valgrind:
`composer perf-cachegrind` runs where it is installed, against the baseline in
`tools/quality/devkit-instructions.json` (PHP 8.4.28, OPcache with and without
the JIT; ADR-016).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
| Dependency review in CI needs the repository's dependency graph | author |
| Private constructors, and a class for each code of `BackendException`, `ConfigurationException` and `InvalidKeyException` (§8.4): listed in `tests/Conformance/ExceptionShapeTest.php` | 6.0.0 (ADR-016) |
| `setTagged()` returns `void`; the 5.0 families of the key and store failures go | 6.0.0 (ADR-016) |
