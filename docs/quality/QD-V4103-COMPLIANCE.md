# QD-V4103-COMPLIANCE: kariricode/cache

> This record was written while version 7.0.0 was prepared, on the revisions it names.
> It is history: [QD-V4110-COMPLIANCE](QD-V4110-COMPLIANCE.md) holds the gates and the
> decisions of the release.

**Status: FAIL (admission incomplete; not a release).** Candidate 7.0.0,
2026-12-27. Ordinary measurements were taken on
`e4fa64126ddbb27e7df2e8acda8885f8542b7c2a` (tree
`fac28410f21f27bb5c8acf1e70395cffcb5dd680`) before this quality record was
written. [CI run 52120118156](https://github.com/KaririCode-PHP/cache/actions/runs/52120118156)
passed its complete PHP 8.4/Redis 7.4 job. The local native coverage was repeated on e4fa641 and passed. Its
documentary successor `6c0829090318310cb8d97c9a5f5700a9b4febbe1` passed
[CI run 52122624383](https://github.com/KaririCode-PHP/cache/actions/runs/52122624383)
and formal performance; src/tests and the coverage tooling remain
identical to the measured revision. This record does not claim its own commit hash.

**Standards:** engineering target Specification 4.10.3
(`f59288c5ddefe818ded1db41fed4fe1a9058468b`), ARFA 1.3 level 1 and ASVS 5.0 level 1
as declared in composer.json. The existing Specification 4.8.1 declaration
is retained until the target admission is verified. DevKit 1.14.0 is the
pinned engineering runner (PHAR SHA-256
`02abb14ae870e1a0c11c337f031057e48ac8541bba5bc97f5600d2f0f260e86b`).
The already-published 1.14.1 PHAR (SHA-256
`1a2d56325b0b4e39a29f942567ea176c87094dc2cbdd945f2d447c1bf269d62b`)
independently checked the target 4.10.3 manifest and complexity rules.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `kcode run phpstan analyse` | max; zero errors; no baseline | CI quality pass | PASS |
| Code style | `kcode cs:fix --check` | PER-CS3x0; no files to fix | CI quality pass | PASS |
| Complexity | `kcode complexity src tools/complexity-baseline.json` | §13; no breaches | 413 methods, zero accepted breaches (both runners); class public-method soft-budget warnings retained | PASS |
| Algorithmic cost | `kcode perf:audit` | zero findings outside baseline | local exit 0; CI pass | PASS |
| Instruction counts | `kcode --no-docker perf:cachegrind` | PHP 8.4.28; 1% tolerance | get OPcache 2,900,779; get JIT 1,312,121; set OPcache 16,989,899 (all exact committed references); set JIT 14,142,587 vs 14,142,572 (+0.00010%); GC [0,0] on all lanes | PASS |
| All suites | `kcode test` | strict failure flags; no failures | CI 427 unit, 54 conformance, 67 integration tests; Redis 7.4, APCu and filesystem; 111 security tests also passed | PASS |
| Coverage | `kcode test --coverage --coverage-xml build/coverage/branch --path-coverage --coverage-text` | §19.5 line and branch floors | e4fa641 native Xdebug 3.4.5/PHP 8.4.29: 1,227/1,289 lines (95.19%), 1,216/1,318 branches (92.26%), 548 tests/30,186 assertions, Core 839/882 lines (95.12%) and 861/932 branches (92.38%) | PASS |
| Mutation | `kcode run infection` | MSI and covered MSI ≥80% | CI 1,539 generated, 1,368 direct kills, 169 escaped, 2 timeouts; MSI/covered MSI 89.02%, mutation coverage 100% | PASS numerical threshold; residual dispositions open |
| Conformance | `kcode test --testsuite=Conformance` | all rules pass | 54 tests passed in CI and local review | PASS |
| Type coverage | `kcode run psalm` | errorLevel 1; no errors | CI quality pass | PASS |
| Security | `kcode security:scan`, `kcode secret:scan` | complete owner policy and all mandatory providers | hosted G6 receipts for earlier candidate only; exact final source/policy review required | BLOCKED |
| Specification | `kcode spec:check` | zero failed checks | DevKit 1.14.1 reports 4.10.3, pass with historical declaration warning | PASS checks, not target admission |
| Documentation | `kcode docs:verify`, `docs:lint`, `docs:references`, `docs:examples:run` | intact documents and zero failed examples | 69 standalone examples passed; 13 optional examples exercised with actual Redis, APCu, igbinary and pinned PSR packages plus the BindableContainer integration fixture; the independent documentation review also verifies the provider examples using released Dependency Injection 5.3.2; no failed examples | PASS automated and supplemental |

The instruction lanes ran with Debian Security PHP 8.4.28-1~deb13u1
(signed archive metadata and package hashes verified), OPcache/JIT
enabled in the corresponding modes and Valgrind 3.24.0. No committed
performance reference or method was changed.

The native strict candidate's earlier local mutation campaign had 1,539
generated, 1,346 direct kills, 193 escaped and no errors/timeouts (MSI
87.46%, 100% mutation coverage). The subsequent CI campaign reported two
timeouts, which remain open for disposition; the escaped mutations are
not claimed equivalent. No mutation source was narrowed and no mutator
or threshold was removed.

## Production-readiness gates (§29.3)

- G1: incomplete until G6 and the final documentary revision's ordinary checks finish.
- G2: runnable example repair verified, but reviewer content criteria C1–C5 remain open and unscored.
- G3: restrictive native allowed-class contract and documentation changes reviewed in scope; independent no-P0 whole-candidate review remains open and unscored.
- G4: PASS, ARFA and ASVS levels declared.
- G5: conformance and complexity pass; final known-antipattern disposition remains to be reviewed.
- G6: BLOCKED, exact final candidate owner evidence pending.

## Reproduction and provenance

The GitHub run above records exact source, quality, native integration and
mutation. Run the commands from the measured candidate with the committed
locks. The next-major API and migration obligations are documented in
[ADR-019](../adr/ADR-019-strict-native-class-allowlist.md). The security
policy is in [SECURITY.md](../../SECURITY.md). Do not create the signed
7.0.0 release tag before the remaining gates are closed.
