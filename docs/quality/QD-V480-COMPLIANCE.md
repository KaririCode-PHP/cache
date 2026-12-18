# QD-V480-COMPLIANCE: kariricode/cache

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `7cfb9ac4ac064cf8b55d9ba7076af6898299b24b`
(2026-12-17), [run 50200729672](https://github.com/KaririCode-PHP/cache/actions/runs/50200729672), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 6.0.0, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 137 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 408 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 70 file(s) in 94 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4, E-078) | cache-get 2,859,008 (opcache) and 1,314,353 (jit), cache-set 16,451,744 (opcache) and 13,722,517 (jit) instructions per steady pass, PHP 8.4.28, +0.63%, +0.38%, +0.11% and +0.35% of the 5.1.0 baseline with `opcache.file_update_protection=0`; every key check now calls `Core\Key\KeyValidator` (local run; ADR-016, ADR-017) | pass |
| Unit tests | `composer test`, `composer test-integration`, `composer test-conformance` | every suite passes; failOn* set | 548 tests, 29912 assertions (428 unit, 66 integration with Redis and APCu, 54 conformance); `composer security` reruns the 109 of the security group | pass |
| Mutation | `composer infection` | MSI and covered MSI ≥ 80% | covered-code MSI 89%, mutation code coverage 100%, 155 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 14 examples: 0 passed, 0 failed, 14 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` suppresses `MixedAssignment`, `MixedReturnStatement` (see the file).

The warning of `kcode spec:check` says that kcode 1.9.0 checks against the
4.8.0 manifest it bundles while the component declares 4.8.1, a patch that
changes no rule (E-093).

## Reproduction

CI repeats every row above but the instruction counts on each push to
`main` ([run 50200729672](https://github.com/KaririCode-PHP/cache/actions/runs/50200729672)), with Redis and APCu. CI does not install Valgrind:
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
